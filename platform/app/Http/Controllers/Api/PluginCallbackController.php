<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Company;
use App\Models\LoginToken;
use App\Models\PluginRelease;
use App\Models\SiteUnlockTombstone;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Website;
use App\Services\AuditLogger;
use App\Services\SigningService;
use App\Services\SuperAdminAuthorizer;
use App\Services\WordPressConnectorService;
use App\Services\WordPressPluginArchive;
use App\Services\WpSecurityPolicyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PluginCallbackController extends Controller
{
    public function __construct(
        private readonly SigningService $signer,
        private readonly AuditLogger $audit,
        private readonly WordPressConnectorService $connector,
        private readonly SuperAdminAuthorizer $superAdminAuth,
        private readonly WpSecurityPolicyService $wpSecurity,
    ) {}

    /**
     * One-time secure pairing called by the WordPress plugin when an administrator enters
     * the Site Key + Pairing Token in WP Admin -> Settings -> ShieldPax Connect.
     */
    public function pair(Request $request): JsonResponse
    {
        abort_if(app()->isProduction() && ! $request->isSecure(), 403, 'Connector enrollment requires HTTPS.');

        $validated = $request->validate([
            'site_key' => ['required', 'string', 'max:64'],
            'pairing_token' => ['required', 'string', 'max:120'],
            'connection_secret' => ['required', 'regex:/^[a-f0-9]{64}$/D'],
            'site_url' => ['required', 'url', 'max:255'],
            'wp_version' => ['nullable', 'string', 'max:32'],
            'plugin_version' => ['nullable', 'string', 'max:32'],
            'php_version' => ['nullable', 'string', 'max:32'],
            'is_https' => ['nullable', 'boolean'],
        ]);

        $website = Website::query()->where('site_key', $validated['site_key'])->first();

        if (! $website || ! $website->isWordPressFamily() || ! $website->is_active
            || ($website->company_id && ! $website->company?->isActive())
            || ($website->branch_id && ! $website->branch?->isActive())
            || ! $website->pairing_token_hash || ! $website->pairing_token_expires_at || $website->pairing_token_expires_at->isPast()) {
            $this->audit->log('security', 'plugin.pair_rejected', 'Rejected invalid or expired WordPress plugin pairing request.', [
                'website_id' => $website?->id,
                'metadata' => ['site_key' => $validated['site_key'], 'site_url' => $validated['site_url']],
            ], 'warning', 'failure', $request);

            return response()->json(['message' => 'Invalid or expired pairing credentials.'], 401);
        }

        $candidateHash = hash('sha256', $validated['pairing_token']);
        if (! hash_equals($website->pairing_token_hash, $candidateHash)) {
            $this->audit->log('security', 'plugin.pair_rejected', "Pairing token mismatch for {$website->name}.", [
                'website_id' => $website->id,
            ], 'warning', 'failure', $request);

            return response()->json(['message' => 'Pairing token mismatch.'], 401);
        }

        // Verify normalized domain matches registered website URL
        $registeredHost = strtolower((string) parse_url($website->url, PHP_URL_HOST));
        $incomingHost = strtolower((string) parse_url($validated['site_url'], PHP_URL_HOST));
        if ($registeredHost === '' || $registeredHost !== $incomingHost) {
            $this->audit->log('security', 'plugin.pair_host_mismatch', "Pairing host mismatch for {$website->name} ({$incomingHost} vs {$registeredHost}).", [
                'website_id' => $website->id,
            ], 'critical', 'failure', $request);

            return response()->json(['message' => 'WordPress site host does not match registered website URL.'], 403);
        }

        DB::transaction(function () use ($website, $candidateHash, $validated, $request): void {
            $claimed = Website::query()->whereKey($website->id)
                ->where('pairing_token_hash', $candidateHash)
                ->where('pairing_token_expires_at', '>', now())
                ->update(['pairing_token_hash' => null, 'pairing_token_expires_at' => null]);
            abort_unless($claimed === 1, 401, 'Invalid or expired pairing credentials.');

            $website->forceFill([
                'pairing_token_hash' => null,
                'site_secret' => $validated['connection_secret'],
                'pairing_token_expires_at' => null,
                'connection_status' => Website::STATUS_CONNECTED,
                'last_connected_at' => now(),
                'last_health_check_at' => now(),
                'last_error' => null,
                'wp_version' => $validated['wp_version'] ?? $website->wp_version,
                'plugin_version' => $validated['plugin_version'] ?? $website->plugin_version,
                'php_version' => $validated['php_version'] ?? $website->php_version,
                'is_https' => (bool) ($validated['is_https'] ?? str_starts_with(strtolower($validated['site_url']), 'https://')),
            ]);
            $website->applyInventoryPayload($request->only(['installed_plugins', 'installed_themes', 'wp_new_version']));
            $website->applyWpUsersPayload($request->only(['wp_users', 'default_wp_user']));
            $website->save();
        });

        if (is_array($request->input('recent_logs'))) {
            $this->connector->ingestWordPressLogs($website, $request->input('recent_logs'));
        }
        if (is_array($request->input('wp_rotated_credentials'))) {
            $this->connector->ingestEncryptedWpCredentials($website, $request->input('wp_rotated_credentials'));
        }

        $this->audit->log('website', 'website.paired', "WordPress site {$website->name} paired via ShieldPax Connect.", [
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'metadata' => [
                'wp_version' => $website->wp_version,
                'plugin_version' => $website->plugin_version,
            ],
        ], 'info', 'success', $request);

        return response()->json([
            'status' => 'connected',
            'site_key' => $website->site_key,
            'default_wp_user_id' => $website->default_wp_user_id,
            'default_wp_user_login' => $website->default_wp_user_login,
            'default_wp_role' => $website->default_wp_role,
            'wp_security_policy' => $this->wpSecurity->toPluginPayload($website),
            'platform_url' => rtrim((string) config('app.url'), '/'),
            'confirm_endpoint' => rtrim((string) config('app.url'), '/').'/api/v1/plugin/confirm-login',
            ...app(\App\Services\BrandingService::class)->connectorBranding(),
        ]);
    }

    /**
     * One-click auto-connect & website registration called directly from the WordPress plugin.
     * Requires either the central Agency Registration Key OR Super Admin / Admin credentials.
     * Once connected, only an Admin / Super Admin in ShieldPax can disconnect the website.
     */
    public function autoConnect(Request $request): JsonResponse
    {
        abort_if(app()->isProduction() && ! $request->isSecure(), 403, 'Connector enrollment requires HTTPS.');

        $validated = $request->validate([
            'api_key' => ['nullable', 'string', 'max:512'],
            'registration_key' => ['nullable', 'string', 'max:512'],
            'connection_secret' => ['nullable', 'regex:/^[a-f0-9]{64}$/D'],
            'admin_email' => ['nullable', 'email', 'max:190'],
            'admin_password' => ['nullable', 'string', 'max:190'],
            'site_name' => ['required', 'string', 'max:150'],
            'site_url' => ['required', 'url', 'max:255'],
            'admin_path' => ['nullable', 'string', 'max:120'],
            'platform_type' => ['nullable', Rule::in(array_keys(config('shieldpax.platforms')))],
            'platform_config' => ['nullable', 'array'],
            'wp_version' => ['nullable', 'string', 'max:64'],
            'plugin_version' => ['nullable', 'string', 'max:32'],
            'php_version' => ['nullable', 'string', 'max:32'],
            'is_https' => ['nullable', 'boolean'],
        ]);

        $requireHttps = SystemSetting::getBool('require_https', (bool) config('shieldpax.security.require_https', true));
        $normalizedUrl = rtrim(trim($validated['site_url']), '/');
        if ($requireHttps && ! str_starts_with(strtolower($normalizedUrl), 'https://')) {
            return response()->json(['message' => 'HTTPS-only security policy requires an https:// WordPress URL.'], 403);
        }

        $actor = null;
        $matchedCompany = null;
        $matchedBranch = null;
        $authorized = false;
        $authMethod = 'none';

        $incomingKey = trim((string) ($validated['api_key'] ?? $validated['registration_key'] ?? ''));
        if (str_starts_with($incomingKey, 'sp_api_')) {
            $decodedJson = $this->signer->base64UrlDecode(substr($incomingKey, 7));
            $decoded = is_string($decodedJson) ? json_decode($decodedJson, true) : null;
            if (is_array($decoded) && ! empty($decoded['key'])) {
                $incomingKey = trim((string) $decoded['key']);
            }
        }

        if ($incomingKey !== '') {
            $storedKey = (string) SystemSetting::getValue('site_registration_key', '');
            if ($storedKey !== '' && hash_equals($storedKey, $incomingKey)) {
                $authorized = true;
                $authMethod = 'api_key';
            } else {
                $matchedCompany = Company::findActiveByRegistrationKey($incomingKey);
                if ($matchedCompany !== null) {
                    $authorized = true;
                    $authMethod = 'company_api_key';
                } else {
                    $matchedBranch = Branch::findActiveByRegistrationKey($incomingKey);
                    if ($matchedBranch !== null) {
                        $parentCompany = $matchedBranch->company;
                        if ($parentCompany === null || $parentCompany->isActive()) {
                            $matchedCompany = $parentCompany;
                            $authorized = true;
                            $authMethod = 'branch_api_key';
                        }
                    }
                }
            }
        } elseif (! empty($validated['admin_email']) && ! empty($validated['admin_password'])) {
            $candidate = User::query()
                ->where('email', strtolower(trim($validated['admin_email'])))
                ->where('is_active', true)
                ->first();

            $companyActive = ! $candidate?->company_id || ($candidate->company && $candidate->company->isActive());

            if ($candidate && $companyActive && $candidate->hasPermission('websites.manage') && Hash::check($validated['admin_password'], $candidate->password)) {
                $authorized = true;
                $actor = $candidate;
                if ($candidate->company_id) {
                    $matchedCompany = $candidate->company;
                }
                if ($candidate->isBranchScoped() && $candidate->branch_id) {
                    $matchedBranch = Branch::query()->find($candidate->branch_id);
                }
                $authMethod = 'admin_credentials';
            }
        }

        if (! $authorized) {
            $this->audit->log('security', 'plugin.auto_connect_rejected', "Rejected unauthorized WordPress auto-connect attempt from {$normalizedUrl}.", [
                'metadata' => ['site_url' => $normalizedUrl],
            ], 'warning', 'failure', $request);

            return response()->json([
                'message' => 'Authentication failed. Provide a valid Server, Company, or Branch API Key or authorized credentials.',
            ], 403);
        }

        $existing = Website::query()->where('url', $normalizedUrl)->first();
        if ($existing && $existing->connection_status === Website::STATUS_CONNECTED) {
            $this->audit->log('security', 'plugin.auto_connect_conflict', "Blocked reconnect attempt for already-connected site {$existing->name}.", [
                'actor_id' => $actor?->id,
                'website_id' => $existing->id,
            ], 'warning', 'failure', $request);

            return response()->json([
                'message' => 'This website is already connected and locked in ShieldPax. An Administrator must disconnect it in ShieldPax first.',
            ], 409);
        }

        if (! $existing && $matchedCompany && ! $matchedCompany->canAddWebsite()) {
            return response()->json([
                'message' => "Company '{$matchedCompany->name}' has reached its maximum website limit ({$matchedCompany->max_websites}).",
            ], 403);
        }

        if ($existing && (($matchedCompany && $existing->company_id !== $matchedCompany->id)
            || ($matchedBranch && $existing->branch_id !== $matchedBranch->id)
            || ($actor && (! $actor->canAccessCompany($existing->company_id)
                || ! $actor->canAccessBranch($existing->branch_id, $existing->company_id))))) {
            return response()->json(['message' => 'The registered website belongs to a different ShieldPax workspace.'], 403);
        }

        $siteKey = $existing ? $existing->site_key : $this->signer->generateSiteKey();
        if (empty($validated['connection_secret'])) {
            return response()->json(['message' => 'Update your ShieldPax connector before enrolling this website.'], 422);
        }
        $siteSecret = $validated['connection_secret'];

        $resolvedPlatform = (string) ($validated['platform_type'] ?? $existing?->platform_type ?? Website::PLATFORM_WORDPRESS);
        $defaultAdminPath = (string) config("shieldpax.platform_meta.{$resolvedPlatform}.default_admin_path", '/wp-admin/');
        $incomingPlatformConfig = is_array($validated['platform_config'] ?? null) ? $validated['platform_config'] : [];

        if ($existing) {
            $mergedConfig = array_merge(is_array($existing->platform_config) ? $existing->platform_config : [], $incomingPlatformConfig);
            $existing->forceFill([
                'name' => $validated['site_name'],
                'admin_path' => ($validated['admin_path'] ?? null) ?: $defaultAdminPath,
                'platform_type' => $resolvedPlatform,
                'platform_config' => $mergedConfig !== [] ? $mergedConfig : $existing->platform_config,
                'site_secret' => $siteSecret,
                'pairing_token_hash' => null,
                'pairing_token_expires_at' => null,
                'connection_status' => Website::STATUS_CONNECTED,
                'is_active' => true,
                'last_connected_at' => now(),
                'last_health_check_at' => now(),
                'last_error' => null,
                'wp_version' => $validated['wp_version'] ?? $existing->wp_version,
                'plugin_version' => $validated['plugin_version'] ?? $existing->plugin_version,
                'php_version' => $validated['php_version'] ?? $existing->php_version,
                'is_https' => (bool) ($validated['is_https'] ?? str_starts_with(strtolower($normalizedUrl), 'https://')),
            ])->save();
            $website = $existing;
        } else {
            $website = Website::query()->create([
                'company_id' => $matchedCompany?->id ?? $matchedBranch?->company_id,
                'branch_id' => $matchedBranch?->id,
                'name' => $validated['site_name'],
                'url' => $normalizedUrl,
                'admin_path' => ($validated['admin_path'] ?? null) ?: $defaultAdminPath,
                'platform_type' => $resolvedPlatform,
                'platform_config' => $incomingPlatformConfig !== [] ? $incomingPlatformConfig : null,
                'environment' => 'production',
                'site_key' => $siteKey,
                'site_secret' => $siteSecret,
                'connection_status' => Website::STATUS_CONNECTED,
                'is_active' => true,
                'last_connected_at' => now(),
                'last_health_check_at' => now(),
                'wp_version' => $validated['wp_version'] ?? null,
                'plugin_version' => $validated['plugin_version'] ?? null,
                'php_version' => $validated['php_version'] ?? null,
                'is_https' => (bool) ($validated['is_https'] ?? str_starts_with(strtolower($normalizedUrl), 'https://')),
                'created_by' => $actor?->id,
            ]);
        }

        $website->applyInventoryPayload($request->only(['installed_plugins', 'installed_themes', 'wp_new_version']));
        $website->applyWpUsersPayload($request->only(['wp_users', 'default_wp_user']));
        $website->save();
        if (is_array($request->input('recent_logs'))) {
            $this->connector->ingestWordPressLogs($website, $request->input('recent_logs'));
        }
        if (is_array($request->input('wp_rotated_credentials'))) {
            $this->connector->ingestEncryptedWpCredentials($website, $request->input('wp_rotated_credentials'));
        }

        $this->audit->log('website', 'website.auto_connected', "WordPress site {$website->name} ({$website->url}) auto-registered and connected via {$authMethod}.", [
            'actor_id' => $actor?->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'metadata' => [
                'auth_method' => $authMethod,
                'wp_version' => $website->wp_version,
                'plugin_version' => $website->plugin_version,
            ],
        ], 'info', 'success', $request);

        return response()->json([
            'status' => 'connected',
            'website_id' => $website->id,
            'site_key' => $website->site_key,
            'company_name' => $matchedCompany?->name ?? $website->company?->name,
            'branch_name' => $matchedBranch?->name ?? $website->branch?->name,
            'default_wp_user_id' => $website->default_wp_user_id,
            'default_wp_user_login' => $website->default_wp_user_login,
            'default_wp_role' => $website->default_wp_role,
            'wp_security_policy' => $this->wpSecurity->toPluginPayload($website),
            'platform_url' => rtrim((string) config('app.url'), '/'),
            'confirm_endpoint' => rtrim((string) config('app.url'), '/').'/api/v1/plugin/confirm-login',
            ...app(\App\Services\BrandingService::class)->connectorBranding(),
        ]);
    }

    /**
     * Signed callback invoked by the WordPress plugin when an SSO token is consumed or rejected.
     */
    public function confirmLogin(Request $request): JsonResponse
    {
        $website = $this->resolveWebsiteOrUnlock($request, '/api/v1/plugin/confirm-login');
        if ($website instanceof JsonResponse) {
            return $website;
        }

        $validated = $request->validate([
            'jti' => ['required', 'string', 'max:64'],
            'outcome' => ['required', 'in:consumed,rejected'],
            'reason' => ['nullable', 'string', 'max:255'],
            'wp_user_id' => ['nullable', 'integer'],
            'client_ip' => ['nullable', 'string', 'max:45'],
        ]);

        $token = LoginToken::query()
            ->where('jti', $validated['jti'])
            ->where('website_id', $website->id)
            ->first();

        if (! $token) {
            $this->audit->log('security', 'sso.callback_unknown_jti', "Plugin reported unknown token JTI on {$website->name}.", [
                'website_id' => $website->id,
                'metadata' => ['jti' => $validated['jti'], 'outcome' => $validated['outcome']],
            ], 'warning', 'failure', $request);

            return response()->json(['message' => 'Token record not found.'], 404);
        }

        if ($validated['outcome'] === 'consumed') {
            $token->forceFill([
                'status' => LoginToken::STATUS_CONSUMED,
                'consumed_at' => now(),
            ])->save();

            $website->forceFill(['last_connected_at' => now()])->save();

            if (is_array($request->input('wp_rotated_credentials'))) {
                $matchedSecret = (string) ($request->attributes->get('shieldpass_matched_secret') ?: $website->site_secret);
                $this->connector->ingestEncryptedWpCredentials($website, $request->input('wp_rotated_credentials'), $matchedSecret);
            }

            $this->audit->log('sso', 'sso.login.confirmed', "WordPress session established for user #{$token->user_id} on {$website->name} ({$token->wp_role}).", [
                'actor_id' => $token->user_id,
                'target_user_id' => $token->user_id,
                'website_id' => $website->id,
                'project_id' => $website->project_id,
                'ip_address' => $validated['client_ip'] ?? $request->ip(),
                'metadata' => [
                    'jti' => $token->jti,
                    'wp_user_id' => $validated['wp_user_id'] ?? null,
                    'wp_role' => $token->wp_role,
                ],
            ], 'info', 'success', $request);
        } else {
            $token->forceFill(['status' => LoginToken::STATUS_REJECTED])->save();

            $this->audit->log('security', 'sso.login.rejected', "WordPress plugin rejected login token on {$website->name}: ".($validated['reason'] ?? 'unknown reason'), [
                'actor_id' => $token->user_id,
                'target_user_id' => $token->user_id,
                'website_id' => $website->id,
                'project_id' => $website->project_id,
                'ip_address' => $validated['client_ip'] ?? $request->ip(),
                'metadata' => [
                    'jti' => $token->jti,
                    'reason' => $validated['reason'] ?? null,
                ],
            ], 'warning', 'failure', $request);
        }

        return response()->json(['acknowledged' => true]);
    }

    /**
     * Lightweight connection status check polled by WP Admin / Plugins page to detect remote disconnects or deletions immediately.
     */
    public function statusCheck(Request $request): JsonResponse
    {
        $resolved = $this->resolveWebsiteOrUnlock($request, '/api/v1/plugin/status');
        if ($resolved instanceof JsonResponse) {
            return $resolved;
        }

        return response()->json([
            'status' => 'connected',
            'connection_status' => $resolved->connection_status,
            'wp_security_policy' => $this->wpSecurity->toPluginPayload($resolved),
            'server_time' => time(),
            ...app(\App\Services\BrandingService::class)->connectorBranding(),
        ]);
    }

    public function remoteDisconnect(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'site_key' => ['nullable', 'string', 'max:64'],
            'password' => ['nullable', 'string', 'max:190'],
            'super_admin_password' => ['nullable', 'string', 'max:190'],
            'wp_admin_verified' => ['nullable', 'boolean'],
            'disconnect_challenge' => ['nullable', 'string', 'max:128'],
            'wp_user_login' => ['nullable', 'string', 'max:80'],
            'wp_user_email' => ['nullable', 'email', 'max:190'],
        ]);

        $submittedPassword = (string) ($validated['password'] ?? $validated['super_admin_password'] ?? '');
        $wpAdminVerified = (bool) ($validated['wp_admin_verified'] ?? false);
        $challenge = trim((string) ($validated['disconnect_challenge'] ?? ''));

        $resolved = $this->resolveWebsiteOrUnlock($request, '/api/v1/plugin/remote-disconnect');

        // Normal HMAC-signed match (current secret or previous_site_secret)
        if ($resolved instanceof Website) {
            $authorizer = null;

            if (! $wpAdminVerified) {
                $auth = $this->superAdminAuth->authorizeFromPlugin($resolved, $request, $submittedPassword);
                if (! $auth['ok']) {
                    return response()->json(['message' => $auth['message']], $auth['status']);
                }
                $authorizer = $auth['user'];
            }

            LoginToken::query()
                ->where('website_id', $resolved->id)
                ->where('status', LoginToken::STATUS_ISSUED)
                ->update([
                    'status' => LoginToken::STATUS_REVOKED,
                    'revoked_at' => now(),
                ]);

            $resolved->forceFill([
                'connection_status' => Website::STATUS_DISCONNECTED,
                'last_error' => null,
            ])->save();

            $actorDesc = $authorizer
                ? "authorized by {$authorizer->email}"
                : 'authorized by WordPress Admin ('.($validated['wp_user_email'] ?? $validated['wp_user_login'] ?? 'wp_admin').')';

            $this->audit->log('website', 'website.disconnected_from_wp', "Disconnected website {$resolved->name} directly from WordPress plugin ({$actorDesc}).", [
                'actor_id' => $authorizer?->id,
                'website_id' => $resolved->id,
                'project_id' => $resolved->project_id,
                'metadata' => [
                    'authorized_by_id' => $authorizer?->id,
                    'wp_admin_verified' => $wpAdminVerified,
                    'wp_user_login' => $validated['wp_user_login'] ?? null,
                    'wp_user_email' => $validated['wp_user_email'] ?? null,
                ],
            ], 'warning', 'success', $request);

            $signingSecret = (string) ($request->attributes->get('shieldpass_matched_secret') ?: $resolved->site_secret);

            return $this->signedUnlockResponseFor($resolved->site_key, $signingSecret, 200);
        }

        // If already returned 410 signed unlock response via tombstone or disconnected status, return directly
        if ($resolved->getStatusCode() === 410) {
            return $resolved;
        }

        // Recovery fallback when site_secret drifted during an older rotation: verify password + disconnect challenge
        $siteKey = trim((string) ($request->header('X-ShieldPass-Site-Key') ?: ($validated['site_key'] ?? '')));
        if ($siteKey !== '' && strlen($challenge) >= 16) {
            $website = Website::query()->where('site_key', $siteKey)->first();
            $auth = $website
                ? $this->superAdminAuth->authorizeFromPlugin($website, $request, $submittedPassword)
                : $this->superAdminAuth->authorizeAdminForRecovery($request, $siteKey, $submittedPassword);

            if (! $auth['ok']) {
                return response()->json(['message' => $auth['message']], $auth['status']);
            }

            /** @var User $authorizer */
            $authorizer = $auth['user'];

            if ($website) {
                LoginToken::query()
                    ->where('website_id', $website->id)
                    ->where('status', LoginToken::STATUS_ISSUED)
                    ->update([
                        'status' => LoginToken::STATUS_REVOKED,
                        'revoked_at' => now(),
                    ]);

                $website->forceFill([
                    'connection_status' => Website::STATUS_DISCONNECTED,
                    'last_error' => null,
                ])->save();
            }

            $this->audit->log('website', 'website.disconnected_from_wp_recovery', 'Authorized password recovery disconnect from WordPress plugin for site_key '.$siteKey.'.', [
                'actor_id' => $authorizer->id,
                'website_id' => $website?->id,
                'project_id' => $website?->project_id,
                'metadata' => [
                    'authorized_by_id' => $authorizer->id,
                    'site_key' => $siteKey,
                    'wp_user_login' => $validated['wp_user_login'] ?? null,
                    'wp_user_email' => $validated['wp_user_email'] ?? null,
                ],
            ], 'warning', 'success', $request);

            $ts = (string) time();
            $proof = hash_hmac('sha256', "recovery\n{$siteKey}\n{$ts}", $challenge);

            return response()->json([
                'status' => 'disconnected',
                'action' => 'unlock',
                'message' => 'Recovery disconnect authorized. WordPress plugin unlocked.',
                'ts' => $ts,
                'recovery_proof' => $proof,
            ], 200);
        }

        return $resolved;
    }

    /**
     * Signed heartbeat from WordPress connector plugin.
     */
    public function heartbeat(Request $request): JsonResponse
    {
        $website = $this->resolveWebsiteOrUnlock($request, '/api/v1/plugin/heartbeat');
        if ($website instanceof JsonResponse) {
            return $website;
        }

        $validated = $request->validate([
            'wp_version' => ['nullable', 'string', 'max:32'],
            'plugin_version' => ['nullable', 'string', 'max:32'],
            'php_version' => ['nullable', 'string', 'max:32'],
            'is_https' => ['nullable', 'boolean'],
        ]);

        $website->forceFill([
            'connection_status' => Website::STATUS_CONNECTED,
            'last_connected_at' => now(),
            'last_health_check_at' => now(),
            'last_error' => null,
            'wp_version' => $validated['wp_version'] ?? $website->wp_version,
            'plugin_version' => $validated['plugin_version'] ?? $website->plugin_version,
            'php_version' => $validated['php_version'] ?? $website->php_version,
            'is_https' => isset($validated['is_https']) ? (bool) $validated['is_https'] : $website->is_https,
        ]);
        $website->applyInventoryPayload($request->only(['installed_plugins', 'installed_themes', 'wp_new_version']));
        $website->applyWpUsersPayload($request->only(['wp_users', 'default_wp_user']));
        $website->save();
        if (is_array($request->input('recent_logs'))) {
            $this->connector->ingestWordPressLogs($website, $request->input('recent_logs'));
        }
        if (is_array($request->input('wp_rotated_credentials'))) {
            $this->connector->ingestEncryptedWpCredentials($website, $request->input('wp_rotated_credentials'));
        }

        return response()->json([
            'status' => 'ok',
            'wp_security_policy' => $this->wpSecurity->toPluginPayload($website),
            'server_time' => time(),
            ...app(\App\Services\BrandingService::class)->connectorBranding(),
        ]);
    }

    /**
     * Signed WordPress activity log push endpoint so all WordPress events appear in central Activity Logs.
     */
    public function syncLogs(Request $request): JsonResponse
    {
        $website = $this->resolveWebsiteOrUnlock($request, '/api/v1/plugin/sync-logs');
        if ($website instanceof JsonResponse) {
            return $website;
        }

        $validated = $request->validate([
            'logs' => ['required', 'array', 'max:100'],
            'logs.*.id' => ['nullable', 'integer'],
            'logs.*.event' => ['required', 'string', 'max:80'],
            'logs.*.status' => ['nullable', 'string', 'max:20'],
            'logs.*.message' => ['required', 'string', 'max:500'],
            'logs.*.employee_id' => ['nullable', 'integer'],
            'logs.*.employee_email' => ['nullable', 'string', 'max:190'],
            'logs.*.wp_user_id' => ['nullable', 'integer'],
            'logs.*.wp_role' => ['nullable', 'string', 'max:40'],
            'logs.*.ip_address' => ['nullable', 'string', 'max:45'],
            'logs.*.created_at' => ['nullable', 'string', 'max:40'],
        ]);

        $imported = $this->connector->ingestWordPressLogs($website, $validated['logs']);
        $website->forceFill(['last_connected_at' => now()])->save();

        return response()->json([
            'status' => 'synced',
            'imported' => $imported,
        ]);
    }

    /**
     * Signed encrypted WP password sync called by WordPress after scheduled or logout password rotation.
     */
    public function syncWpCredentials(Request $request): JsonResponse
    {
        $website = $this->resolveWebsiteOrUnlock($request, '/api/v1/plugin/sync-wp-credentials');
        if ($website instanceof JsonResponse) {
            return $website;
        }

        $validated = $request->validate([
            // An empty batch lets WordPress check the vault endpoint before changing a password.
            'wp_rotated_credentials' => ['present', 'array', 'max:200'],
            'wp_rotated_credentials.*.wp_user_id' => ['required', 'integer', 'min:1'],
            'wp_rotated_credentials.*.wp_user_login' => ['required', 'string', 'max:120'],
            'wp_rotated_credentials.*.wp_user_email' => ['nullable', 'string', 'max:190'],
            'wp_rotated_credentials.*.wp_role' => ['nullable', 'string', 'max:64'],
            'wp_rotated_credentials.*.password_enc' => ['required', 'string', 'max:512'],
            'wp_rotated_credentials.*.rotation_reason' => ['nullable', 'string', 'max:64'],
            'wp_rotated_credentials.*.rotated_at' => ['nullable', 'string', 'max:40'],
            'wp_rotated_credentials.*.password_login_state' => ['nullable', 'in:recovery,unavailable'],
            'wp_rotated_credentials.*.password_revision' => ['nullable', 'integer', 'min:1'],
        ]);

        $matchedSecret = (string) ($request->attributes->get('shieldpass_matched_secret') ?: $website->site_secret);
        $stored = $this->connector->ingestEncryptedWpCredentials($website, $validated['wp_rotated_credentials'], $matchedSecret);
        $website->forceFill(['last_connected_at' => now()])->save();

        return response()->json([
            'status' => 'synced',
            'stored' => $stored,
            'connection_status' => $website->connection_status,
        ]);
    }

    /**
     * Signed update check endpoint polled by ShieldPax Connect on WordPress.
     */
    public function checkUpdate(Request $request): JsonResponse
    {
        $website = $this->resolveWebsiteOrUnlock($request, '/api/v1/plugin/update/check');
        if ($website instanceof JsonResponse) {
            return $website;
        }

        $currentVersion = (string) $request->input('current_version', '0.0.0');
        if ($currentVersion !== '' && $currentVersion !== '0.0.0') {
            $website->forceFill([
                'plugin_version' => mb_substr($currentVersion, 0, 32),
                'wp_version' => $request->input('wp_version') ? mb_substr((string) $request->input('wp_version'), 0, 32) : $website->wp_version,
                'php_version' => $request->input('php_version') ? mb_substr((string) $request->input('php_version'), 0, 32) : $website->php_version,
                'last_connected_at' => now(),
            ])->save();
        }

        $release = PluginRelease::syncBundledReleaseIfNewer();
        if (! $release || ! is_file($release->absoluteFilePath())) {
            return response()->json([
                'update_available' => false,
                'version' => $currentVersion,
                'message' => 'No active plugin release published.',
            ]);
        }

        $currentLayout = $request->input('plugin_basename') === WordPressPluginArchive::CURRENT;
        $entry = $currentLayout ? WordPressPluginArchive::CURRENT : WordPressPluginArchive::LEGACY;
        $path = WordPressPluginArchive::forEntry($release->absoluteFilePath(), $entry);
        if ($path === null) {
            return response()->json(['message' => 'Plugin release is unavailable for this installation.'], 503);
        }

        $updateAvailable = version_compare($currentVersion, $release->version, '<');
        $expires = time() + 600;
        $sig = $this->updateDownloadSignature($release, $website, (string) $expires, $currentLayout);
        $query = [
            'site_key' => $website->site_key,
            'expires' => $expires,
            'sig' => $sig,
        ];
        if ($currentLayout) {
            $query['layout'] = 'shieldpax';
        }
        $downloadUrl = rtrim((string) config('app.url'), '/')."/api/v1/plugin/update/download/{$release->id}?".http_build_query($query);

        $appBase = rtrim((string) config('app.url'), '/');

        return response()->json([
            'slug' => dirname($entry),
            'plugin' => $entry,
            'name' => 'ShieldPax Connect',
            'version' => $release->version,
            'current_version' => $currentVersion,
            'update_available' => $updateAvailable,
            'download_url' => $downloadUrl,
            'sha256' => hash_file('sha256', $path),
            'requires' => $release->requires_wp,
            'tested' => $release->tested_up_to,
            'requires_php' => $release->requires_php,
            'changelog' => $release->changelog,
            'last_updated' => $release->published_at?->toIso8601String(),
            'icons' => [
                'svg' => $appBase.'/brand/shieldpax-icon.svg',
                '2x' => $appBase.'/brand/shieldpax-icon-256.png',
                '1x' => $appBase.'/brand/shieldpax-icon-256.png',
                'default' => $appBase.'/brand/shieldpax-icon-256.png',
            ],
        ]);
    }

    /**
     * Time-limited HMAC-signed plugin ZIP download endpoint used by WordPress native Plugin Upgrader.
     */
    public function downloadUpdate(Request $request, PluginRelease $release): BinaryFileResponse|JsonResponse
    {
        $siteKey = (string) $request->query('site_key', '');
        $expires = (string) $request->query('expires', '');
        $sig = (string) $request->query('sig', '');

        if ($siteKey === '' || $sig === '' || ! ctype_digit($expires) || time() > (int) $expires) {
            return response()->json(['message' => 'Download link is invalid or expired.'], 403);
        }

        $website = Website::query()->where('site_key', $siteKey)->where('is_active', true)->first();
        if (! $website) {
            return response()->json(['message' => 'Unknown or inactive website.'], 403);
        }

        $layout = $request->query('layout');
        if ($layout !== null && $layout !== 'shieldpax') {
            return response()->json(['message' => 'Invalid download layout.'], 403);
        }
        $currentLayout = $layout === 'shieldpax';
        $expected = $this->updateDownloadSignature($release, $website, $expires, $currentLayout);
        if (! hash_equals($expected, $sig)) {
            $this->audit->log('security', 'plugin.update_download_rejected', "Rejected invalid update download signature for {$website->name}.", [
                'website_id' => $website->id,
            ], 'warning', 'failure', $request);

            return response()->json(['message' => 'Invalid download signature.'], 403);
        }

        $entry = $currentLayout ? WordPressPluginArchive::CURRENT : WordPressPluginArchive::LEGACY;
        $path = WordPressPluginArchive::forEntry($release->absoluteFilePath(), $entry);
        if ($path === null) {
            return response()->json(['message' => 'Release archive missing on server.'], 404);
        }

        $release->increment('download_count');

        $this->audit->log('website', 'plugin.update_downloaded', "WordPress site {$website->name} downloaded ShieldPax Connect v{$release->version}.", [
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'metadata' => ['version' => $release->version],
        ], 'info', 'success', $request);

        return response()->download($path, "shieldpax-connect-{$release->version}.zip", [
            'Content-Type' => 'application/zip',
        ]);
    }

    private function updateDownloadSignature(PluginRelease $release, Website $website, string $expires, bool $currentLayout): string
    {
        $payload = "download\n{$release->id}\n{$website->site_key}\n{$expires}";
        if ($currentLayout) {
            $payload .= "\nshieldpax";
        }

        return hash_hmac('sha256', $payload, $website->site_secret);
    }

    private function resolveWebsiteOrUnlock(Request $request, string $path): Website|JsonResponse
    {
        $siteKey = (string) $request->header('X-ShieldPass-Site-Key', '');
        $timestamp = (string) $request->header('X-ShieldPass-Timestamp', '');
        $nonce = (string) $request->header('X-ShieldPass-Nonce', '');
        $signature = (string) $request->header('X-ShieldPass-Signature', '');

        if ($siteKey === '' || $signature === '') {
            return response()->json(['message' => 'Invalid request signature.'], 401);
        }

        $website = Website::query()->where('site_key', $siteKey)->first();
        if (! $website) {
            $tombstone = SiteUnlockTombstone::query()
                ->where('site_key', $siteKey)
                ->where(function ($q): void {
                    $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
                })
                ->first();

            if ($tombstone) {
                try {
                    $tombSecret = $tombstone->site_secret;
                    if (is_string($tombSecret) && $tombSecret !== '' && $this->signer->verifyIncomingRequest(
                        $tombSecret,
                        $request->method(),
                        $path,
                        $timestamp,
                        $nonce,
                        $signature,
                        $request->getContent()
                    )) {
                        return $this->signedUnlockResponseFor($tombstone->site_key, $tombSecret);
                    }
                } catch (\Throwable) {
                    // Fall through to 401
                }
            }

            $this->audit->log('security', 'plugin.unknown_site_key', "Rejected signed API call with unknown site_key {$siteKey}.", [], 'warning', 'failure', $request);

            return response()->json(['message' => 'Invalid request signature.'], 401);
        }

        try {
            $siteSecret = $website->site_secret;
        } catch (\Throwable) {
            return response()->json(['message' => 'Site secret unavailable.'], 401);
        }

        $candidateSecrets = array_values(array_filter([$siteSecret]));
        try {
            $prevSecret = $website->previous_site_secret;
            if (is_string($prevSecret) && $prevSecret !== '' && ! in_array($prevSecret, $candidateSecrets, true)) {
                $candidateSecrets[] = $prevSecret;
            }
        } catch (\Throwable) {
            // Ignore unreadable previous secret
        }

        $matchedSecret = null;
        foreach ($candidateSecrets as $candidate) {
            if ($this->signer->verifyIncomingRequest(
                $candidate,
                $request->method(),
                $path,
                $timestamp,
                $nonce,
                $signature,
                $request->getContent()
            )) {
                $matchedSecret = $candidate;
                break;
            }
        }

        if ($matchedSecret === null) {
            $this->audit->log('security', 'plugin.invalid_signature', "Rejected API call with invalid/replayed HMAC signature for {$website->name}.", [
                'website_id' => $website->id,
            ], 'critical', 'failure', $request);

            return response()->json(['message' => 'Invalid request signature.'], 401);
        }

        $request->attributes->set('shieldpass_matched_secret', $matchedSecret);

        if (! $website->is_active || $website->connection_status === Website::STATUS_DISCONNECTED) {
            return $this->signedUnlockResponseFor($website->site_key, $matchedSecret);
        }

        return $website;
    }

    /**
     * Return a cryptographically signed unlock instruction when WordPress polls a disconnected or deleted site.
     */
    private function signedUnlockResponseFor(string $siteKey, string $siteSecret, int $statusCode = 410): JsonResponse
    {
        $ts = (string) time();
        $sig = hash_hmac('sha256', "unlock\n{$siteKey}\n{$ts}", $siteSecret);

        return response()->json([
            'status' => 'disconnected',
            'action' => 'unlock',
            'message' => 'This website was disconnected or removed by an Administrator on ShieldPax.',
            'ts' => $ts,
            'unlock_sig' => $sig,
        ], $statusCode);
    }
}
