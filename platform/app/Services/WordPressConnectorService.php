<?php

namespace App\Services;

use App\Models\LoginToken;
use App\Models\RevocationTask;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteWpCredential;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class WordPressConnectorService
{
    public function __construct(
        private readonly SigningService $signer,
        private readonly AuditLogger $audit,
        private readonly WpSecurityPolicyService $wpSecurity,
        private readonly ShopifyConnectorService $shopify,
        private readonly MagentoRestConnectorService $magentoRest,
    ) {}

    /**
     * Issue a short-lived, single-use signed login token (or audited redirect for Shopify/Portal modes).
     *
     * @return array<string, mixed>
     */
    public function issueLoginToken(User $user, Website $website, ?Request $request = null): array
    {
        if ($website->isShopify()) {
            return $this->shopify->launchSession($user, $website, $request);
        }

        if ($website->isMagentoRestMode() || $website->isPortalOnlyMode()) {
            return $this->magentoRest->launchPortalSession($user, $website, $request);
        }
        if (! $user->is_active) {
            $this->audit->log('security', 'sso.login.blocked', 'Deactivated employee attempted one-click website login.', [
                'actor_id' => $user->id,
                'website_id' => $website->id,
                'project_id' => $website->project_id,
            ], 'critical', 'failure', $request);

            throw new RuntimeException('Your account is deactivated.');
        }

        if (! $website->is_active || $website->connection_status !== Website::STATUS_CONNECTED) {
            throw new RuntimeException('This website is not currently connected or active.');
        }

        $requireHttps = SystemSetting::getBool('require_https', (bool) config('shieldpax.security.require_https', true));
        if ($requireHttps && ! str_starts_with(strtolower($website->url), 'https://')) {
            $this->audit->log('security', 'sso.login.https_required', "Blocked login to non-HTTPS website {$website->name}.", [
                'actor_id' => $user->id,
                'website_id' => $website->id,
                'project_id' => $website->project_id,
            ], 'warning', 'failure', $request);

            throw new RuntimeException('HTTPS-only policy is enabled. This website must use HTTPS.');
        }

        $target = $user->permittedWpLoginTargetFor($website);
        if ($target === null) {
            $this->audit->log('security', 'sso.login.unauthorized', "Unauthorized website login attempt by {$user->email} for {$website->name}.", [
                'actor_id' => $user->id,
                'website_id' => $website->id,
                'project_id' => $website->project_id,
            ], 'critical', 'failure', $request);

            throw new RuntimeException('You are not authorized to access this website.');
        }

        $wpRole = $target['wp_role'];
        $wpUserId = $target['wp_user_id'];
        $wpUserLogin = $target['wp_user_login'];
        $autoCreateWpUser = (bool) ($target['auto_create_wp_user'] ?? false);

        $ttl = max(15, min(300, SystemSetting::getInt('token_ttl_seconds', (int) config('shieldpax.security.token_ttl_seconds', 60))));
        $now = time();
        $expiresAt = $now + $ttl;
        $jti = $this->signer->generateJti();

        $wpSecurityPolicy = $this->wpSecurity->toPluginPayload($website);

        $payload = [
            'ver' => 1,
            'iss' => rtrim((string) config('app.url'), '/'),
            'site_key' => $website->site_key,
            'jti' => $jti,
            'iat' => $now,
            'exp' => $expiresAt,
            'employee_id' => $user->id,
            'employee_email' => $user->email,
            'employee_name' => $user->name,
            'wp_role' => $wpRole,
            'wp_user_id' => $wpUserId,
            'wp_user_login' => $wpUserLogin,
            'auto_create_wp_user' => $autoCreateWpUser,
            'redirect_to' => $website->admin_path ?: $website->defaultAdminPath(),
            'wp_security_policy' => $website->isWordPressFamily() ? $wpSecurityPolicy : null,
        ];

        $signedToken = $this->signer->signLoginPayload($payload, $website->site_secret);

        LoginToken::query()->create([
            'jti' => $jti,
            'user_id' => $user->id,
            'website_id' => $website->id,
            'wp_role' => $wpRole,
            'token_hash' => hash('sha256', $signedToken),
            'status' => LoginToken::STATUS_ISSUED,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'expires_at' => now()->addSeconds($ttl),
        ]);

        $this->audit->log('sso', 'sso.token.issued', "One-click login token issued for {$user->email} to {$website->name} ({$wpRole}).", [
            'actor_id' => $user->id,
            'target_user_id' => $user->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'metadata' => [
                'jti' => $jti,
                'wp_role' => $wpRole,
                'wp_user_id' => $wpUserId,
                'wp_user_login' => $wpUserLogin,
                'ttl' => $ttl,
            ],
        ], 'info', 'success', $request);

        return [
            'mode' => 'post_handoff',
            'token' => $signedToken,
            'jti' => $jti,
            'callback_url' => $website->ssoCallbackUrl(),
            'expires_at' => now()->addSeconds($ttl)->toIso8601String(),
            'ttl' => $ttl,
            'wp_role' => $wpRole,
            'wp_user_login' => $wpUserLogin,
            'platform_label' => $website->platformLabel(),
            'admin_label' => $website->adminLabel(),
        ];
    }

    /**
     * Verify connection with the website's connector plugin, package, module, or cloud API.
     *
     * @return array{ok: bool, message: string, data?: array<string, mixed>}
     */
    public function verifyConnection(Website $website, ?User $actor = null): array
    {
        if ($website->isShopify()) {
            return $this->shopify->verifyConnection($website, $actor, isHealthCheck: false);
        }

        if ($website->isMagentoRestMode() || $website->isPortalOnlyMode()) {
            return $this->magentoRest->verifyOrCheckHealth($website, $actor, isHealthCheck: false);
        }

        $path = $website->restEndpointPath('verify');
        $payload = [
            'platform_url' => rtrim((string) config('app.url'), '/'),
            'site_key' => $website->site_key,
            'callback_confirm_url' => rtrim((string) config('app.url'), '/').'/api/v1/plugin/confirm-login',
            'wp_security_policy' => $website->isWordPressFamily() ? $this->wpSecurity->toPluginPayload($website) : null,
            ...app(BrandingService::class)->connectorBranding(),
        ];

        $result = $this->sendSignedPost($website, $path, $payload);

        if ($result['ok']) {
            $data = $result['data'];
            $platformCfg = $this->mergeConnectorPlatformConfig($website, $data);
            $website->forceFill([
                'connection_status' => Website::STATUS_CONNECTED,
                'last_connected_at' => now(),
                'last_health_check_at' => now(),
                'last_health_latency_ms' => $result['latency_ms'],
                'last_error' => null,
                'wp_version' => $data['wp_version'] ?? $website->wp_version,
                'plugin_version' => $data['plugin_version'] ?? $website->plugin_version,
                'php_version' => $data['php_version'] ?? $website->php_version,
                'is_https' => (bool) ($data['is_https'] ?? str_starts_with(strtolower($website->url), 'https://')),
                'platform_config' => $platformCfg,
                'pairing_token_hash' => null,
                'pairing_token_expires_at' => null,
            ]);
            $website->applyInventoryPayload($data);
            $website->applyWpUsersPayload($data);
            $website->save();
            $this->ingestWordPressLogs($website, $data['recent_logs'] ?? []);
            $this->ingestEncryptedWpCredentials($website, $data['wp_rotated_credentials'] ?? []);

            $this->audit->log('website', 'website.verified', "Verified connection with {$website->name} ({$website->platformLabel()}).", [
                'actor_id' => $actor?->id,
                'website_id' => $website->id,
                'project_id' => $website->project_id,
                'source' => $website->logSource(),
                'metadata' => [
                    'platform_type' => $website->platform_type,
                    'wp_version' => $website->wp_version,
                    'plugin_version' => $website->plugin_version,
                    'latency_ms' => $result['latency_ms'],
                ],
            ]);

            return [
                'ok' => true,
                'message' => 'Website connection verified successfully.',
                'data' => $data,
            ];
        }

        $website->forceFill([
            'connection_status' => Website::STATUS_ERROR,
            'last_health_check_at' => now(),
            'last_health_latency_ms' => $result['latency_ms'],
            'last_error' => $result['error'],
        ])->save();

        $this->audit->log('website', 'website.verify_failed', "Failed to verify {$website->name}: {$result['error']}", [
            'actor_id' => $actor?->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'source' => $website->logSource(),
        ], 'warning', 'failure');

        return [
            'ok' => false,
            'message' => $result['error'],
        ];
    }

    /**
     * Run a health check against a connected website across any supported platform.
     *
     * @return array{ok: bool, message: string, latency_ms: int, data?: array<string, mixed>}
     */
    public function checkHealth(Website $website, ?User $actor = null, bool $forceRefreshUpdates = false): array
    {
        if ($website->isShopify()) {
            return $this->shopify->verifyConnection($website, $actor, isHealthCheck: true);
        }

        if ($website->isMagentoRestMode() || $website->isPortalOnlyMode()) {
            return $this->magentoRest->verifyOrCheckHealth($website, $actor, isHealthCheck: true);
        }

        $path = $website->restEndpointPath('health');
        $result = $this->sendSignedPost($website, $path, [
            'site_key' => $website->site_key,
            'checked_at' => now()->toIso8601String(),
            'force_refresh' => $forceRefreshUpdates,
            'wp_security_policy' => $website->isWordPressFamily() ? $this->wpSecurity->toPluginPayload($website) : null,
            ...app(BrandingService::class)->connectorBranding(),
        ]);

        if ($result['ok']) {
            $data = $result['data'];
            $platformCfg = $this->mergeConnectorPlatformConfig($website, $data);
            $website->forceFill([
                'connection_status' => Website::STATUS_CONNECTED,
                'last_connected_at' => now(),
                'last_health_check_at' => now(),
                'last_health_latency_ms' => $result['latency_ms'],
                'last_error' => null,
                'wp_version' => $data['wp_version'] ?? $website->wp_version,
                'plugin_version' => $data['plugin_version'] ?? $website->plugin_version,
                'php_version' => $data['php_version'] ?? $website->php_version,
                'is_https' => (bool) ($data['is_https'] ?? str_starts_with(strtolower($website->url), 'https://')),
                'platform_config' => $platformCfg,
            ]);
            $website->applyInventoryPayload($data);
            $website->applyWpUsersPayload($data);
            $website->save();
            $this->ingestWordPressLogs($website, $data['recent_logs'] ?? []);
            $this->ingestEncryptedWpCredentials($website, $data['wp_rotated_credentials'] ?? []);

            $this->audit->log('website', 'website.health_ok', "Health check passed for {$website->name} ({$result['latency_ms']}ms).", [
                'actor_id' => $actor?->id,
                'website_id' => $website->id,
                'project_id' => $website->project_id,
                'metadata' => [
                    'latency_ms' => $result['latency_ms'],
                    'wp_version' => $website->wp_version,
                    'plugin_version' => $website->plugin_version,
                ],
            ]);

            return [
                'ok' => true,
                'message' => "Healthy ({$result['latency_ms']}ms)",
                'latency_ms' => $result['latency_ms'],
                'data' => $data,
            ];
        }

        $website->forceFill([
            'connection_status' => Website::STATUS_ERROR,
            'last_health_check_at' => now(),
            'last_health_latency_ms' => $result['latency_ms'],
            'last_error' => $result['error'],
        ])->save();

        $this->audit->log('website', 'website.health_failed', "Health check failed for {$website->name}: {$result['error']}", [
            'actor_id' => $actor?->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
        ], 'warning', 'failure');

        return [
            'ok' => false,
            'message' => $result['error'],
            'latency_ms' => $result['latency_ms'],
        ];
    }

    /**
     * Rotate a website's encryption secret without disconnecting an active WordPress site.
     *
     * @return array{ok: bool, remote_synced: bool, message: string, pairing_token?: string}
     */
    public function rotateSiteSecret(Website $website, ?User $actor = null, ?User $authorizer = null): array
    {
        if (! $website->usesSignedConnector()) {
            return [
                'ok' => false,
                'remote_synced' => false,
                'message' => "Site secret rotation applies only to signed connectors (WordPress, Laravel Connector, Magento Connector). Update API credentials under Platform Settings for {$website->platformLabel()}.",
            ];
        }

        $newSecret = $this->signer->generateSiteSecret();
        $wasConnected = $website->connection_status === Website::STATUS_CONNECTED;

        if ($wasConnected) {
            try {
                $remoteResult = $this->sendSignedPost($website, $website->restEndpointPath('rotate-secret'), [
                    'site_key' => $website->site_key,
                    'new_secret' => $newSecret,
                ], credentialsInBody: true);
            } catch (\Throwable) {
                $remoteResult = [
                    'ok' => false,
                    'latency_ms' => 0,
                    'data' => [],
                    'error' => 'Credential rotation request failed.',
                ];
            }

            if (! $remoteResult['ok'] || ($remoteResult['data']['status'] ?? null) !== 'rotated') {
                $remoteResult['error'] = $remoteResult['error'] ?: 'The connector did not acknowledge the new key.';
                $this->audit->log('security', 'website.credentials_rotate_aborted', "Aborted secret rotation for {$website->name} to avoid disconnecting the live site: {$remoteResult['error']}", [
                    'actor_id' => $actor?->id,
                    'website_id' => $website->id,
                    'project_id' => $website->project_id,
                    'metadata' => [
                        'authorized_by_id' => $authorizer?->id,
                        'remote_error' => $remoteResult['error'],
                    ],
                ], 'warning', 'failure');

                return [
                    'ok' => false,
                    'remote_synced' => false,
                    'message' => "Site secret rotation cancelled so '{$website->name}' stays connected: WordPress could not receive the new secret ({$remoteResult['error']}). Update ShieldPax Connect on WordPress to v1.1.3 or check connectivity first.",
                ];
            }

            $oldSecret = $website->site_secret;
            $website->forceFill([
                'previous_site_secret' => $oldSecret,
                'site_secret' => $newSecret,
                'pairing_token_hash' => null,
                'pairing_token_expires_at' => null,
                'connection_status' => Website::STATUS_CONNECTED,
                'last_connected_at' => now(),
                'last_error' => null,
            ])->save();

            $this->audit->log('security', 'website.credentials_rotated', "Rotated site secret for {$website->name} seamlessly without disconnecting.", [
                'actor_id' => $actor?->id,
                'website_id' => $website->id,
                'project_id' => $website->project_id,
                'metadata' => [
                    'remote_synced' => true,
                    'authorized_by_id' => $authorizer?->id,
                ],
            ], 'warning', 'success');

            return [
                'ok' => true,
                'remote_synced' => true,
                'message' => "Site secret rotated on both ShieldPax and {$website->name}. Website remains connected seamlessly.",
            ];
        }

        $pairingToken = $this->signer->generatePairingToken();
        $pairingTtl = (int) config('shieldpax.security.pairing_ttl_minutes', 30);

        $oldSecret = null;
        try {
            $oldSecret = $website->site_secret;
        } catch (\Throwable) {
            $oldSecret = null;
        }

        $website->forceFill([
            'previous_site_secret' => is_string($oldSecret) && $oldSecret !== '' ? $oldSecret : $website->previous_site_secret,
            'site_secret' => $newSecret,
            'pairing_token_hash' => hash('sha256', $pairingToken),
            'pairing_token_expires_at' => now()->addMinutes($pairingTtl),
        ])->save();

        $this->audit->log('security', 'website.credentials_rotated', "Rotated integration credentials for {$website->name} (status kept {$website->connection_status}).", [
            'actor_id' => $actor?->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'metadata' => [
                'remote_synced' => false,
                'authorized_by_id' => $authorizer?->id,
            ],
        ], 'warning', 'success');

        return [
            'ok' => true,
            'remote_synced' => false,
            'message' => 'Integration credentials rotated without changing connection status. Use these credentials when pairing WordPress.',
            'pairing_token' => $pairingToken,
        ];
    }

    /**
     * Securely disconnect a client website and revoke pending tokens.
     */
    public function disconnect(Website $website, ?User $actor = null): array
    {
        if (! $website->usesSignedConnector()) {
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

            $this->audit->log('website', 'website.disconnected', "Disconnected {$website->platformLabel()} website {$website->name}.", [
                'actor_id' => $actor?->id,
                'website_id' => $website->id,
                'project_id' => $website->project_id,
                'source' => $website->logSource(),
            ], 'warning', 'success');

            return [
                'ok' => true,
                'remote_acknowledged' => true,
                'message' => "{$website->platformLabel()} website disconnected in ShieldPax.",
            ];
        }

        try {
            $remoteResult = $this->sendSignedPost($website, $website->restEndpointPath('disconnect'), [
                'site_key' => $website->site_key,
                'reason' => 'disconnected_by_admin',
            ], allowHttpFallback: true);
        } catch (\Throwable $e) {
            $remoteResult = [
                'ok' => false,
                'latency_ms' => 0,
                'data' => [],
                'error' => $e->getMessage(),
            ];
        }

        LoginToken::query()
            ->where('website_id', $website->id)
            ->where('status', LoginToken::STATUS_ISSUED)
            ->update([
                'status' => LoginToken::STATUS_REVOKED,
                'revoked_at' => now(),
            ]);

        $website->forceFill([
            'connection_status' => Website::STATUS_DISCONNECTED,
            'last_error' => $remoteResult['ok'] ? null : 'Disconnected locally; remote notice pending WP sync: '.$remoteResult['error'],
        ])->save();

        $this->audit->log('website', 'website.disconnected', "Disconnected website {$website->name}.", [
            'actor_id' => $actor?->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'metadata' => [
                'remote_acknowledged' => $remoteResult['ok'],
                'remote_error' => $remoteResult['ok'] ? null : $remoteResult['error'],
            ],
        ], 'warning', 'success');

        return [
            'ok' => true,
            'remote_acknowledged' => $remoteResult['ok'],
            'message' => $remoteResult['ok']
                ? 'Website securely disconnected and unlocked on both ShieldPax and WordPress.'
                : 'Website disconnected in ShieldPax (remote WordPress unlock failed: '.$remoteResult['error'].'). WordPress will auto-unlock on its next sync/heartbeat, or click "Retry Remote WP Unlock".',
        ];
    }

    /**
     * Revoke an employee's active WordPress sessions on a connected website (with retry persistence).
     */
    public function revokeEmployeeOnWebsite(
        User $employee,
        Website $website,
        string $reason = 'permission_revoked',
        ?User $actor = null,
        ?RevocationTask $task = null
    ): RevocationTask {
        $task ??= RevocationTask::query()->create([
            'user_id' => $employee->id,
            'website_id' => $website->id,
            'triggered_by' => $actor?->id,
            'reason' => $reason,
            'status' => RevocationTask::STATUS_PENDING,
            'attempts' => 0,
            'max_attempts' => 10,
        ]);

        if (! $website->usesSignedConnector()) {
            $task->forceFill([
                'status' => RevocationTask::STATUS_COMPLETED,
                'attempts' => $task->attempts + 1,
                'last_attempt_at' => now(),
                'completed_at' => now(),
                'next_retry_at' => null,
                'last_error' => null,
            ])->save();

            $this->audit->log('revocation', 'revocation.completed', "Revoked central ShieldPax access for {$employee->email} on {$website->name} ({$website->platformLabel()}). Remove remote staff/collaborator access in {$website->adminLabel()} if required.", [
                'actor_id' => $actor?->id,
                'target_user_id' => $employee->id,
                'website_id' => $website->id,
                'project_id' => $website->project_id,
                'source' => $website->logSource(),
                'metadata' => ['reason' => $reason, 'platform_type' => $website->platform_type],
            ]);

            return $task;
        }

        $result = $this->sendSignedPost($website, $website->restEndpointPath('revoke'), [
            'site_key' => $website->site_key,
            'employee_id' => $employee->id,
            'employee_email' => $employee->email,
            'reason' => $reason,
            'disable_user' => true,
        ], allowHttpFallback: true);

        $attempts = $task->attempts + 1;

        if ($result['ok']) {
            $task->forceFill([
                'status' => RevocationTask::STATUS_COMPLETED,
                'attempts' => $attempts,
                'last_attempt_at' => now(),
                'completed_at' => now(),
                'next_retry_at' => null,
                'last_error' => null,
            ])->save();

            $this->audit->log('revocation', 'revocation.completed', "Revoked WordPress sessions for {$employee->email} on {$website->name}.", [
                'actor_id' => $actor?->id,
                'target_user_id' => $employee->id,
                'website_id' => $website->id,
                'project_id' => $website->project_id,
                'metadata' => [
                    'reason' => $reason,
                    'sessions_destroyed' => $result['data']['sessions_destroyed'] ?? null,
                ],
            ]);

            return $task;
        }

        $exhausted = $attempts >= $task->max_attempts;
        $backoffMinutes = min(60, (int) (2 ** min($attempts, 6)));

        $task->forceFill([
            'status' => $exhausted ? RevocationTask::STATUS_FAILED : RevocationTask::STATUS_PENDING,
            'attempts' => $attempts,
            'last_attempt_at' => now(),
            'next_retry_at' => $exhausted ? null : now()->addMinutes($backoffMinutes),
            'last_error' => $result['error'],
        ])->save();

        $this->audit->log('revocation', 'revocation.failed', "Session revocation attempt #{$attempts} failed for {$employee->email} on {$website->name}: {$result['error']}", [
            'actor_id' => $actor?->id,
            'target_user_id' => $employee->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'metadata' => ['attempts' => $attempts, 'reason' => $reason],
        ], $exhausted ? 'critical' : 'warning', 'failure');

        return $task;
    }

    /**
     * Restore a previously locked managed WordPress account when an employee is reactivated or re-granted access.
     */
    public function restoreEmployeeOnWebsite(User $employee, Website $website, string $wpRole, ?User $actor = null): array
    {
        if (! $website->usesSignedConnector()) {
            return ['ok' => true, 'message' => "Access restored in ShieldPax for {$website->platformLabel()}."];
        }

        if ($website->connection_status !== Website::STATUS_CONNECTED) {
            return ['ok' => false, 'message' => 'Website not connected.'];
        }

        $result = $this->sendSignedPost($website, $website->restEndpointPath('restore'), [
            'site_key' => $website->site_key,
            'employee_id' => $employee->id,
            'employee_email' => $employee->email,
            'wp_role' => $wpRole,
        ]);

        if ($result['ok']) {
            $this->audit->log('permission', 'website.user_restored', "Restored managed account for {$employee->email} on {$website->name} ({$website->platformLabel()}).", [
                'actor_id' => $actor?->id,
                'target_user_id' => $employee->id,
                'website_id' => $website->id,
                'project_id' => $website->project_id,
                'source' => $website->logSource(),
            ]);
        }

        return [
            'ok' => $result['ok'],
            'message' => $result['ok'] ? "Restored on {$website->platformLabel()}." : $result['error'],
        ];
    }

    /**
     * Remotely provision (or update role for) a ShieldPax-managed user account on a connected website.
     *
     * @return array{ok: bool, created?: bool, wp_user_id?: int|null, wp_user_login?: string|null, wp_user_email?: string|null, message: string}
     */
    public function provisionWpUserOnWebsite(User $employee, Website $website, string $wpRole, ?User $actor = null): array
    {
        if (! $website->usesSignedConnector()) {
            return ['ok' => false, 'message' => "Remote user provisioning is not applicable in {$website->platformLabel()} API/Portal mode."];
        }

        if ($website->connection_status !== Website::STATUS_CONNECTED) {
            return ['ok' => false, 'message' => 'Website not connected — account will be created automatically on first SSO login.'];
        }

        try {
            $result = $this->sendSignedPost($website, $website->restEndpointPath('provision-user'), [
                'site_key' => $website->site_key,
                'employee_id' => $employee->id,
                'employee_email' => $employee->email,
                'employee_name' => $employee->name,
                'wp_role' => $wpRole,
                'actor_email' => $actor?->email,
            ]);
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'message' => 'Remote provisioning unavailable: '.$e->getMessage(),
            ];
        }

        if (! $result['ok']) {
            return [
                'ok' => false,
                'message' => $result['error'] ?: 'WordPress did not provision the user remotely.',
            ];
        }

        $data = $result['data'];
        if (! empty($data['wp_users']) && is_array($data['wp_users'])) {
            $website->applyWpUsersPayload($data);
            $website->save();
        }

        $wpUser = is_array($data['wp_user'] ?? null) ? $data['wp_user'] : [];
        $wpUserId = isset($wpUser['id']) && is_numeric($wpUser['id']) ? (int) $wpUser['id'] : null;
        $wpUserLogin = ! empty($wpUser['user_login']) ? (string) $wpUser['user_login'] : null;
        $wpUserEmail = ! empty($wpUser['user_email']) ? (string) $wpUser['user_email'] : null;
        $created = (bool) ($data['created'] ?? false);

        $this->audit->log('permission', 'website.wp_user_provisioned', ($created ? 'Created' : 'Synced')." managed WordPress '{$wpRole}' account".($wpUserLogin ? " (@{$wpUserLogin})" : '')." for {$employee->email} on {$website->name}.", [
            'actor_id' => $actor?->id,
            'target_user_id' => $employee->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'metadata' => [
                'wp_role' => $wpRole,
                'wp_user_id' => $wpUserId,
                'wp_user_login' => $wpUserLogin,
                'created' => $created,
            ],
        ]);

        return [
            'ok' => true,
            'created' => $created,
            'wp_user_id' => $wpUserId,
            'wp_user_login' => $wpUserLogin,
            'wp_user_email' => $wpUserEmail,
            'message' => $created
                ? "Created WordPress {$wpRole} user @{$wpUserLogin} on {$website->name}."
                : "Updated WordPress {$wpRole} user @{$wpUserLogin} on {$website->name}.",
        ];
    }

    /**
     * Ingest WordPress activity logs into central activity_logs table idempotently.
     *
     * @param  array<int, array<string, mixed>>  $logs
     */
    public function ingestWordPressLogs(Website $website, array $logs): int
    {
        $imported = 0;
        foreach ($logs as $item) {
            if (! is_array($item) || empty($item['event']) || empty($item['message'])) {
                continue;
            }

            $externalId = isset($item['id']) && is_numeric($item['id']) ? (int) $item['id'] : null;
            if ($externalId !== null && \App\Models\ActivityLog::query()->where('website_id', $website->id)->where('external_log_id', $externalId)->exists()) {
                continue;
            }

            $event = mb_substr((string) $item['event'], 0, 80);
            $status = in_array((string) ($item['status'] ?? 'success'), ['success', 'failure', 'pending'], true)
                ? (string) $item['status']
                : 'success';

            $severity = 'info';
            if ($status === 'failure' || str_starts_with($event, 'security.')) {
                $severity = str_starts_with($event, 'security.') ? 'critical' : 'warning';
            } elseif (in_array($event, ['session.revoked', 'wp.plugin_deactivated', 'wp.user_deleted', 'wp.user_role_changed', 'wp.settings_changed', 'wp.theme_switched', 'wp.post_trashed'], true)) {
                $severity = 'warning';
            }

            $category = str_starts_with($event, 'wp.')
                ? 'wp_activity'
                : (str_starts_with($event, 'security.') ? 'security' : (str_starts_with($event, 'sso.') ? 'sso' : 'website'));

            $actorId = null;
            if (! empty($item['employee_id']) && is_numeric($item['employee_id'])) {
                $actorId = User::query()->where('id', (int) $item['employee_id'])->value('id');
            } elseif (! empty($item['employee_email'])) {
                $actorId = User::query()->where('email', strtolower(trim((string) $item['employee_email'])))->value('id');
            }

            $createdAt = now();
            if (! empty($item['created_at'])) {
                try {
                    $createdAt = \Illuminate\Support\Carbon::parse((string) $item['created_at'], 'UTC');
                } catch (\Throwable) {
                    $createdAt = now();
                }
            }

            try {
                \App\Models\ActivityLog::query()->create([
                    'actor_id' => $actorId,
                    'target_user_id' => $actorId,
                    'website_id' => $website->id,
                    'project_id' => $website->project_id,
                    'source' => 'wordpress',
                    'external_log_id' => $externalId,
                    'category' => $category,
                    'event' => $event,
                    'severity' => $severity,
                    'status' => $status,
                    'message' => mb_substr((string) $item['message'], 0, 500),
                    'ip_address' => ! empty($item['ip_address']) ? mb_substr((string) $item['ip_address'], 0, 45) : null,
                    'metadata' => array_filter([
                        'wp_user_id' => $item['wp_user_id'] ?? null,
                        'wp_role' => $item['wp_role'] ?? null,
                        'wp_actor_email' => $item['employee_email'] ?? null,
                    ], fn ($v) => $v !== null && $v !== ''),
                    'created_at' => $createdAt,
                ]);
                $imported++;
            } catch (\Illuminate\Database\QueryException) {
                // Concurrent sync race on unique (website_id, external_log_id) — safe to skip
                continue;
            }
        }

        return $imported;
    }

    /**
     * Low-level signed HTTPS POST helper.
     *
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, latency_ms: int, data: array<string, mixed>, error: string}
     */
    private function sendSignedPost(Website $website, string $path, array $payload, bool $allowHttpFallback = false, bool $credentialsInBody = false): array
    {
        $requireHttps = SystemSetting::getBool('require_https', (bool) config('shieldpax.security.require_https', true));
        if (($credentialsInBody || ($requireHttps && ! $allowHttpFallback)) && ! str_starts_with(strtolower($website->url), 'https://')) {
            return [
                'ok' => false,
                'latency_ms' => 0,
                'data' => [],
                'error' => 'HTTPS-only enforcement blocked request to non-HTTPS website URL.',
            ];
        }

        try {
            $siteSecret = $website->site_secret;
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'latency_ms' => 0,
                'data' => [],
                'error' => 'Site secret could not be decrypted: '.$e->getMessage(),
            ];
        }

        if (! is_string($siteSecret) || $siteSecret === '') {
            return [
                'ok' => false,
                'latency_ms' => 0,
                'data' => [],
                'error' => 'Website site secret is missing.',
            ];
        }

        $timeout = max(5, min(60, SystemSetting::getInt('http_timeout_seconds', (int) config('shieldpax.security.http_timeout_seconds', 15))));
        $rawBody = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $baseUrl = rtrim($website->url, '/');

        $candidateUrls = [$baseUrl.$path];
        if (preg_match('#^/wp-json(/shieldpass/v1/([a-z0-9_-]+))$#i', $path, $matches)) {
            $slug = $matches[2];
            $candidateUrls[] = "{$baseUrl}/?rest_route={$matches[1]}";
            $candidateUrls[] = "{$baseUrl}/?shieldpass_api={$slug}";
            $candidateUrls[] = "{$baseUrl}/wp-admin/admin-ajax.php?action=shieldpass_api&endpoint={$slug}";
        }

        $lastError = 'No response from WordPress plugin.';
        $totalLatency = 0;

        foreach ($candidateUrls as $index => $targetUrl) {
            $hopTimeout = $index === 0 ? $timeout : min($timeout, 8);
            $start = microtime(true);

            try {
                $response = $this->postPreservingMethodOnRedirects(
                    $targetUrl,
                    fn (): array => $this->signer->buildRequestHeaders($website->site_key, $siteSecret, 'POST', $path, $rawBody),
                    $rawBody,
                    $hopTimeout,
                    $credentialsInBody,
                );

                $latencyMs = (int) round((microtime(true) - $start) * 1000);
                $totalLatency = $latencyMs;
                $json = $response->json();

                if ($response->successful() && is_array($json)) {
                    return [
                        'ok' => true,
                        'latency_ms' => $latencyMs,
                        'data' => $json,
                        'error' => '',
                    ];
                }

                $errorMsg = (is_array($json) ? ($json['message'] ?? $json['error'] ?? null) : null)
                    ?? ('HTTP '.$response->status().' from WordPress plugin.');
                $lastError = $credentialsInBody ? 'Credential rotation returned HTTP '.$response->status().'.' : (string) $errorMsg;

                $shouldRetry = $index < (count($candidateUrls) - 1) && (
                    in_array($response->status(), [301, 302, 303, 307, 308, 401, 403, 404, 405, 500, 502, 503], true)
                    || ! is_array($json)
                );

                if (! $shouldRetry) {
                    return [
                        'ok' => false,
                        'latency_ms' => $latencyMs,
                        'data' => [],
                        'error' => $lastError,
                    ];
                }
            } catch (\Throwable $e) {
                $totalLatency = (int) round((microtime(true) - $start) * 1000);
                $lastError = $credentialsInBody ? 'Secure credential rotation connection failed.' : 'Connection error: '.$e->getMessage();
            }
        }

        return [
            'ok' => false,
            'latency_ms' => $totalLatency,
            'data' => [],
            'error' => $lastError,
        ];
    }

    /**
     * Send an HTTP POST request and preserve the POST method + signed headers across 301/302/307/308 redirects.
     *
     * @param  callable(): array<string, string>  $headerBuilder
     */
    private function postPreservingMethodOnRedirects(string $url, callable $headerBuilder, string $rawBody, int $timeout, bool $sameHttpsOrigin = false): \Illuminate\Http\Client\Response
    {
        $currentUrl = $url;
        $origin = \GuzzleHttp\Psr7\Uri::fromParts(parse_url($url));

        for ($hop = 0; $hop < 3; $hop++) {
            $headers = $headerBuilder();
            $response = Http::timeout($timeout)
                ->withoutRedirecting()
                ->withHeaders(array_merge($headers, [
                    'Accept' => 'application/json',
                    'User-Agent' => 'ShieldPax/1.0',
                ]))
                ->withBody($rawBody, 'application/json')
                ->post($currentUrl);

            $status = $response->status();
            $location = trim((string) $response->header('Location'));

            if ($hop < 2 && $location !== '' && in_array($status, [301, 302, 303, 307, 308], true)) {
                $currentUrl = $this->resolveRedirectUrl($currentUrl, $location);
                if ($sameHttpsOrigin) {
                    $target = new \GuzzleHttp\Psr7\Uri($currentUrl);
                    if ($target->getScheme() !== 'https' || $target->getHost() !== $origin->getHost()
                        || $target->getPort() !== $origin->getPort() || $target->getUserInfo() !== '') {
                        throw new \RuntimeException('Credential rotation requires a same-origin HTTPS redirect.');
                    }
                }

                continue;
            }

            return $response;
        }

        throw new \RuntimeException('Exceeded redirect limit.');
    }

    private function resolveRedirectUrl(string $baseUrl, string $location): string
    {
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }

        $parsed = parse_url($baseUrl);
        $scheme = $parsed['scheme'] ?? 'https';
        $host = $parsed['host'] ?? '';
        $port = isset($parsed['port']) ? ':'.$parsed['port'] : '';

        if (str_starts_with($location, '//')) {
            return "{$scheme}:{$location}";
        }

        $origin = "{$scheme}://{$host}{$port}";
        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }

        $basePath = rtrim(dirname($parsed['path'] ?? '/'), '/');

        return "{$origin}{$basePath}/{$location}";
    }

    /**
     * Decrypt site-encrypted WordPress rotated password entries synced from the connector plugin
     * and store them encrypted-at-rest in website_wp_credentials.
     *
     * @param  array<int, mixed>  $items
     */
    public function ingestEncryptedWpCredentials(Website $website, array $items, ?string $secretOverride = null): int
    {
        if ($items === []) {
            return 0;
        }

        $candidateSecrets = array_values(array_unique(array_filter([
            $secretOverride,
            $website->site_secret,
            $website->previous_site_secret,
        ])));

        if ($candidateSecrets === []) {
            return 0;
        }

        $stored = 0;

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $wpUserId = (int) ($item['wp_user_id'] ?? 0);
            $wpLogin = trim((string) ($item['wp_user_login'] ?? ''));
            $encoded = trim((string) ($item['password_enc'] ?? ''));

            if ($wpUserId <= 0 || $wpLogin === '' || $encoded === '') {
                continue;
            }

            $plaintext = null;
            foreach ($candidateSecrets as $secret) {
                $decrypted = $this->signer->decryptFromSite($encoded, (string) $secret);
                if ($decrypted !== null) {
                    $plaintext = $decrypted;
                    break;
                }
            }

            if ($plaintext === null) {
                continue;
            }

            $rotatedAt = now();
            if (! empty($item['rotated_at']) && is_string($item['rotated_at'])) {
                try {
                    $rotatedAt = Carbon::parse($item['rotated_at']);
                } catch (\Throwable) {
                    $rotatedAt = now();
                }
            }

            $loginState = match ($item['password_login_state'] ?? null) {
                'recovery' => 'recovery',
                'unavailable' => 'unavailable',
                default => null,
            };
            $revision = filter_var($item['password_revision'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;

            DB::transaction(function () use ($website, $wpUserId, $wpLogin, $item, $plaintext, $rotatedAt, $loginState, $revision): void {
                // Lock the parent so concurrent first uploads for the same user are also ordered.
                Website::query()->whereKey($website->id)->lockForUpdate()->firstOrFail();
                $credential = $website->wpCredentials()->firstOrNew(['wp_user_id' => $wpUserId]);
                if (($credential->password_revision !== null && ($revision === null || $revision < $credential->password_revision))
                    || ($revision === null && $credential->rotated_at?->gt($rotatedAt))
                    || ($credential->password_revision !== null && $revision === $credential->password_revision
                        && $credential->password_login_state === 'unavailable' && $loginState !== 'unavailable')) {
                    return;
                }

                $credential->fill([
                    'wp_user_login' => mb_substr($wpLogin, 0, 120),
                    'wp_user_email' => ! empty($item['wp_user_email']) ? mb_substr(trim((string) $item['wp_user_email']), 0, 190) : null,
                    'wp_role' => ! empty($item['wp_role']) ? mb_substr(trim((string) $item['wp_role']), 0, 64) : null,
                    'password_encrypted' => $plaintext,
                    'rotation_reason' => ! empty($item['rotation_reason']) ? mb_substr(trim((string) $item['rotation_reason']), 0, 64) : 'rotated',
                    'rotated_at' => $rotatedAt,
                    'password_login_state' => $loginState,
                    'password_revision' => $revision,
                ])->save();
            }, 3);

            $stored++;
        }

        return $stored;
    }

    /**
     * Request a live WordPress password rotation for a specific WP user on a connected website
     * and store the newly generated encrypted password in ShieldPax.
     *
     * @return array{ok: bool, message: string, credential?: WebsiteWpCredential|null}
     */
    public function rotateRemoteWpPassword(Website $website, int $wpUserId, User $actor): array
    {
        if (! $website->is_active || $website->connection_status !== Website::STATUS_CONNECTED) {
            return [
                'ok' => false,
                'message' => 'Website must be connected and active to rotate a WordPress user password.',
            ];
        }

        $result = $this->sendSignedPost($website, '/wp-json/shieldpass/v1/rotate-wp-password', [
            'wp_user_id' => $wpUserId,
            'actor_id' => $actor->id,
            'actor_email' => $actor->email,
        ]);

        if (! $result['ok']) {
            $err = (string) ($result['error'] ?? '');
            $looksOutdated = preg_match('/unknown shieldpa(?:ss|x) api endpoint/i', $err) === 1
                || str_contains(strtolower($err), 'rest_no_route')
                || str_contains(strtolower($err), 'http 404');

            if ($looksOutdated) {
                $this->checkHealth($website, $actor, false);
                $website->refresh();
                $installedVer = $website->plugin_version ?: 'older than 1.2.2';

                return [
                    'ok' => false,
                    'message' => "WordPress site '{$website->name}' is running ShieldPax Connect v{$installedVer}, which does not include the v1.2.2 password rotation endpoint yet. Please update the ShieldPax Connect plugin on WordPress to v1.2.2+ (via WP Admin -> Plugins -> Check for updates, or upload shieldpax-connect.zip from Integration Settings) and click Sync.",
                ];
            }

            return [
                'ok' => false,
                'message' => $err ?: 'WordPress did not confirm password rotation (ensure ShieldPax Connect v1.2.2+ is installed).',
            ];
        }

        $data = $result['data'];
        $ingested = $this->ingestEncryptedWpCredentials($website, $data['wp_rotated_credentials'] ?? []);
        $cred = WebsiteWpCredential::query()
            ->where('website_id', $website->id)
            ->where('wp_user_id', $wpUserId)
            ->first();

        if ($ingested === 0 || ! $cred) {
            return [
                'ok' => false,
                'message' => 'WordPress rotated the account but did not return an encrypted credential payload. Verify plugin v1.2.2+ is active.',
            ];
        }

        return [
            'ok' => true,
            'message' => "Rotated WordPress password for @{$cred->wp_user_login}.",
            'credential' => $cred,
        ];
    }

    /**
     * Merge non-secret telemetry reported by Laravel / Magento connectors into platform_config.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function mergeConnectorPlatformConfig(Website $website, array $data): array
    {
        $cfg = is_array($website->platform_config) ? $website->platform_config : [];

        foreach ([
            'app_env' => 'app_env',
            'auth_guard' => 'auth_guard',
            'user_model' => 'user_model',
            'laravel_version' => 'laravel_version',
            'magento_edition' => 'edition',
            'magento_version' => 'magento_version',
            'admin_frontname' => 'admin_frontname',
        ] as $sourceKey => $targetKey) {
            if (! empty($data[$sourceKey]) && is_scalar($data[$sourceKey])) {
                $cfg[$targetKey] = (string) $data[$sourceKey];
            }
        }

        return $cfg;
    }
}
