<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Website;
use App\Services\AuditLogger;
use App\Services\ShopifyConnectorService;
use App\Services\SigningService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class ShopifyAppController extends Controller
{
    public function __construct(
        private readonly ShopifyConnectorService $shopify,
        private readonly SigningService $signer,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Step 1 of Shopify App OAuth 2.0 1-Click Install.
     * Supports both authenticated ShieldPass staff AND direct merchant install links carrying an sp_api_... key.
     */
    public function install(Request $request): RedirectResponse|Response
    {
        $creds = $this->shopify->getAppCredentials();
        if (! $creds['configured']) {
            return response()->view('shopify.embedded', [
                'shopDomain' => '',
                'website' => null,
                'recentLogs' => collect(),
                'errorMessage' => 'Shopify App Client ID and Client Secret are not configured yet. Configure them under ShieldPass → Integration Settings → Shopify App.',
                'installedJustNow' => false,
            ], 503);
        }

        $shop = $this->shopify->normalizeMyshopifyDomain((string) $request->query('shop', ''));
        if ($shop === null) {
            return response()->view('shopify.embedded', [
                'shopDomain' => '',
                'website' => null,
                'recentLogs' => collect(),
                'errorMessage' => 'Provide a valid Shopify store domain (e.g. your-store.myshopify.com) via ?shop=your-store.myshopify.com.',
                'installedJustNow' => false,
            ], 422);
        }

        $companyId = null;
        $branchId = null;
        $actorId = null;
        $returnToPlatform = false;

        /** @var User|null $actor */
        $actor = $request->user();
        $portableKey = trim((string) $request->query('key', ''));
        $scope = $portableKey === '' ? null : $this->resolveScopeFromApiKey($portableKey);
        if ($portableKey !== '') {
            abort_if($scope === null, 403);
            $companyId = $scope['company_id'];
            $branchId = $scope['branch_id'];
        }

        if ($actor && $portableKey === '') {
            abort_unless($this->canManageShopify($request, $actor), 403);
            $actorId = $actor->id;
            $branchId = $request->filled('branch_id') ? $request->integer('branch_id') : $actor->effectiveBranchId();
            $branch = $branchId ? Branch::query()->findOrFail($branchId) : null;
            $companyId = $request->filled('company_id')
                ? $request->integer('company_id')
                : ($branch?->company_id ?? $actor->effectiveCompanyId());
            abort_unless($actor->canAccessCompany($companyId) && $actor->canAccessBranch($branchId, $companyId), 403);
            $returnToPlatform = true;
        }

        $this->validateScope($companyId, $branchId);

        $state = bin2hex(random_bytes(24));
        Cache::put("shieldpass.shopify_oauth.{$state}", [
            'shop' => $shop,
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'actor_id' => $actorId,
            'return_to_platform' => $returnToPlatform,
            'scoped' => $returnToPlatform || $scope !== null,
        ], now()->addMinutes(15));

        $redirectUri = rtrim((string) config('app.url'), '/').'/shopify/callback';
        $authorizeUrl = "https://{$shop}/admin/oauth/authorize?".http_build_query([
            'client_id' => $creds['client_id'],
            'scope' => $creds['scopes'],
            'redirect_uri' => $redirectUri,
            'state' => $state,
        ]);

        return redirect()->away($authorizeUrl);
    }

    /**
     * Step 2 of Shopify App OAuth 2.0 Install Callback.
     * Verifies HMAC-SHA256 signature, consumes CSRF state, exchanges code for permanent encrypted Admin API token,
     * registers/connects the store in ShieldPass, syncs live telemetry, and subscribes real-time webhooks.
     */
    public function callback(Request $request): RedirectResponse|Response
    {
        $creds = $this->shopify->getAppCredentials();
        if (! $creds['configured']) {
            abort(503, 'Shopify App is not configured on this ShieldPass server.');
        }

        $shop = $this->shopify->normalizeMyshopifyDomain((string) $request->query('shop', ''));
        $code = trim((string) $request->query('code', ''));
        $state = trim((string) $request->query('state', ''));

        if ($shop === null || $code === '' || $state === '') {
            abort(400, 'Missing required Shopify OAuth callback parameters (shop, code, state).');
        }

        if (! $this->shopify->verifyOAuthHmac($request->query(), $creds['client_secret'])) {
            $this->audit->log('security', 'shopify.oauth_hmac_failed', "Rejected Shopify OAuth callback with invalid HMAC for {$shop}.", [
                'source' => 'shopify',
                'metadata' => ['shop' => $shop],
            ], 'critical', 'failure', $request);

            abort(403, 'Invalid Shopify OAuth HMAC signature.');
        }

        abort_unless(preg_match('/^[a-f0-9]{48}$/D', $state) === 1, 403);
        $stateKey = "shieldpass.shopify_oauth.{$state}";
        $statePayload = Cache::lock($stateKey.'.consume', 10)->get(fn () => Cache::pull($stateKey));
        if (! is_array($statePayload) || ($statePayload['shop'] ?? '') !== $shop) {
            abort(403, 'Shopify OAuth state expired or mismatched. Please restart installation.');
        }

        $companyId = $statePayload['company_id'] ?? null;
        $branchId = $statePayload['branch_id'] ?? null;
        $actorId = $statePayload['actor_id'] ?? null;
        $this->validateScope($companyId, $branchId);

        if ($actorId !== null) {
            $actor = $request->user();
            abort_unless($actor && $actor->id === $actorId && $this->canManageShopify($request, $actor)
                && $actor->canAccessCompany($companyId) && $actor->canAccessBranch($branchId, $companyId), 403);
        }

        $website = $this->shopWebsite($shop);
        if ($website && ! empty($statePayload['scoped']) && ($website->company_id !== $companyId || $website->branch_id !== $branchId)) {
            abort(403, 'The store belongs to a different ShieldPass workspace.');
        }
        if ($website) {
            $this->validateScope($website->company_id, $website->branch_id);
        }

        // Exchange authorization code for permanent Offline Admin API access token
        try {
            $tokenResp = Http::timeout(15)
                ->acceptJson()
                ->withoutRedirecting()
                ->post("https://{$shop}/admin/oauth/access_token", [
                    'client_id' => $creds['client_id'],
                    'client_secret' => $creds['client_secret'],
                    'code' => $code,
                ]);
        } catch (\Throwable $e) {
            abort(502, 'Could not reach the Shopify OAuth token endpoint.');
        }

        $tokenData = $tokenResp->json();
        $accessToken = is_array($tokenData) ? trim((string) ($tokenData['access_token'] ?? '')) : '';
        $grantedScopes = is_array($tokenData) ? trim((string) ($tokenData['scope'] ?? $creds['scopes'])) : $creds['scopes'];

        if (! $tokenResp->successful() || $accessToken === '') {
            abort(502, 'Shopify rejected OAuth access token exchange.');
        }

        $handle = substr($shop, 0, -strlen('.myshopify.com'));
        $storeUrl = "https://{$shop}";

        $existingConfig = is_array($website?->platform_config) ? $website->platform_config : [];
        $existingCreds = [];
        if ($website) {
            try {
                $existingCreds = is_array($website->platform_credentials) ? $website->platform_credentials : [];
            } catch (\Throwable) {
                $existingCreds = [];
            }
        }

        $mergedConfig = array_merge($existingConfig, [
            'shop_domain' => $shop,
            'store_handle' => $handle,
            'api_version' => $creds['api_version'],
            'auth_mode' => $existingConfig['auth_mode'] ?? Website::SHOPIFY_AUTH_ADMIN_API,
            'installed_via_oauth' => true,
            'oauth_scopes' => $grantedScopes,
            'app_installed_at' => now()->toIso8601String(),
        ]);

        $mergedCreds = array_merge($existingCreds, [
            'admin_api_token' => $accessToken,
        ]);

        if ($website) {
            $website->forceFill([
                'platform_config' => $mergedConfig,
                'platform_credentials' => $mergedCreds,
                'connection_status' => Website::STATUS_CONNECTED,
                'is_https' => true,
                'last_connected_at' => now(),
                'last_error' => null,
            ])->save();
        } else {
            $website = Website::query()->create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'name' => ucwords(str_replace('-', ' ', $handle)),
                'url' => $storeUrl,
                'admin_path' => '/admin',
                'platform_type' => Website::PLATFORM_SHOPIFY,
                'platform_config' => $mergedConfig,
                'platform_credentials' => $mergedCreds,
                'environment' => 'production',
                'tier_priority' => Website::TIER_2,
                'site_key' => $this->signer->generateSiteKey(),
                'site_secret' => $this->signer->generateSiteSecret(),
                'connection_status' => Website::STATUS_CONNECTED,
                'is_active' => true,
                'is_https' => true,
                'last_connected_at' => now(),
                'created_by' => $actorId,
            ]);
        }

        // Pull live shop.json & themes.json immediately and subscribe real-time webhooks
        $actor = $actorId ? User::query()->find($actorId) : null;
        $this->shopify->verifyConnection($website, $actor, isHealthCheck: false);
        $registeredWebhooks = $this->shopify->registerDefaultWebhooks($website->fresh(), $accessToken);

        $cfgAfter = is_array($website->fresh()->platform_config) ? $website->fresh()->platform_config : [];
        $cfgAfter['webhooks'] = $registeredWebhooks;
        $website->forceFill(['platform_config' => $cfgAfter])->save();

        $this->audit->log('website', 'website.shopify_app_installed', "ShieldPass Shopify App installed via OAuth on {$website->name} ({$shop}).", [
            'actor_id' => $actorId,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'source' => 'shopify',
            'metadata' => [
                'shop' => $shop,
                'scopes' => $grantedScopes,
                'webhooks' => $registeredWebhooks,
            ],
        ], 'info', 'success', $request);

        if (! empty($statePayload['return_to_platform']) && $request->user()) {
            return redirect()->route('websites.show', $website)
                ->with('success', "ShieldPass Shopify App installed and connected for {$website->name} ({$shop}).");
        }

        return redirect()->route('shopify.app', [
            'shop' => $shop,
        ])->with('shopify_install_receipt', $shop);
    }

    /**
     * Embedded Shopify Admin App View (rendered inside Shopify Admin -> Apps -> ShieldPass Connect).
     */
    public function embedded(Request $request): Response
    {
        $shop = $this->shopify->normalizeMyshopifyDomain((string) $request->query('shop', ''));
        $creds = $this->shopify->getAppCredentials();
        $bearer = $request->bearerToken();
        $verifiedShop = $bearer === null ? null : $this->verifiedShop($bearer, $creds);
        abort_if($bearer !== null && ($verifiedShop === null || ($shop !== null && $verifiedShop !== $shop)), 401);
        $shop = $verifiedShop ?? $shop;
        $actor = $request->user();
        $verifiedActor = $actor && $actor->is_active && (! $actor->hasTwoFactorEnabled() || $request->session()->get('shieldpass_2fa_verified'));
        $website = null;
        $recentLogs = collect();

        if ($shop !== null && ($verifiedShop !== null || $verifiedActor)) {
            $website = $this->shopWebsite($shop);
            if ($website && $verifiedShop === null) {
                abort_unless($actor->viewableWebsitesQuery()->whereKey($website->id)->exists(), 403);
            }
            if ($website && $verifiedShop !== null && (! $website->is_active
                || ! $website->platformConfigValue('installed_via_oauth') || ! $website->hasShopifyApiToken()
                || ($website->company_id && ! $website->company?->isActive())
                || ($website->branch_id && ! $website->branch?->isActive()))) {
                $website = null;
            }
            if ($website) {
                $website->load(['company:id,name,code', 'branch:id,name,code']);
                $recentLogs = ActivityLog::query()->where('website_id', $website->id)->latest('created_at')->limit(8)->get();
            }
        }

        $frameAncestors = $shop !== null
            ? "frame-ancestors https://{$shop} https://admin.shopify.com;"
            : "frame-ancestors https://admin.shopify.com;";

        return response()
            ->view('shopify.embedded', [
                'shopDomain' => $shop ?? '',
                'website' => $website,
                'recentLogs' => $recentLogs,
                'errorMessage' => null,
                'installedJustNow' => $shop !== null && $request->session()->get('shopify_install_receipt') === $shop,
                'appBridgeClientId' => $website === null && $bearer === null && $creds['configured'] ? $creds['client_id'] : null,
            ])
            ->header('Cache-Control', 'private, no-store')
            ->header('Content-Security-Policy', $frameAncestors);
    }

    private function canManageShopify(Request $request, User $actor): bool
    {
        return $actor->is_active && $actor->hasPermission('websites.manage')
            && (! $actor->hasTwoFactorEnabled() || $request->session()->get('shieldpass_2fa_verified'));
    }

    private function validateScope(?int $companyId, ?int $branchId): void
    {
        if ($companyId !== null) {
            abort_unless(Company::query()->find($companyId)?->isActive(), 403);
        }

        if ($branchId !== null) {
            $branch = Branch::query()->find($branchId);
            abort_unless($branch && $branch->isActive() && $branch->company_id === $companyId, 403);
        }
    }

    private function shopWebsite(string $shop): ?Website
    {
        return Website::query()
            ->where('platform_type', Website::PLATFORM_SHOPIFY)
            ->where(fn ($query) => $query->whereRaw('LOWER(url) = ?', ["https://{$shop}"])
                ->orWhere('platform_config->shop_domain', $shop))
            ->first();
    }

    private function verifiedShop(string $token, array $credentials): ?string
    {
        $parts = explode('.', $token);
        if (! $credentials['configured'] || count($parts) !== 3 || strlen($token) > 8192) {
            return null;
        }

        [$header, $payload, $signature] = $parts;
        $expected = $this->signer->base64UrlEncode(hash_hmac('sha256', $header.'.'.$payload, $credentials['client_secret'], true));
        if (! hash_equals($expected, $signature)) {
            return null;
        }

        $algorithm = json_decode($this->signer->base64UrlDecode($header) ?: '{}', true);
        $claims = json_decode($this->signer->base64UrlDecode($payload) ?: '{}', true);
        if (($algorithm['alg'] ?? null) !== 'HS256' || ($claims['aud'] ?? null) !== $credentials['client_id']
            || ! is_int($claims['nbf'] ?? null) || $claims['nbf'] > time()
            || ! is_int($claims['exp'] ?? null) || $claims['exp'] <= time()
            || ! is_string($claims['sub'] ?? null) || $claims['sub'] === ''
            || ! is_string($claims['dest'] ?? null)) {
            return null;
        }

        $shop = $this->shopify->normalizeMyshopifyDomain($claims['dest']);

        return $shop !== null && $claims['dest'] === "https://{$shop}"
            && ($claims['iss'] ?? null) === "https://{$shop}/admin" ? $shop : null;
    }

    /**
     * Decode a portable sp_api_... key into company_id / branch_id scope for merchant-initiated OAuth installs.
     *
     * @return array{company_id: int|null, branch_id: int|null}|null
     */
    private function resolveScopeFromApiKey(string $incomingKey): ?array
    {
        $rawKey = $incomingKey;
        if (str_starts_with($rawKey, 'sp_api_')) {
            $decodedJson = $this->signer->base64UrlDecode(substr($rawKey, 7));
            $decoded = is_string($decodedJson) ? json_decode($decodedJson, true) : null;
            if (is_array($decoded) && ! empty($decoded['key'])) {
                $rawKey = trim((string) $decoded['key']);
            }
        }

        if ($rawKey === '') {
            return null;
        }

        $globalKey = (string) SystemSetting::getValue('site_registration_key', '');
        if ($globalKey !== '' && hash_equals($globalKey, $rawKey)) {
            return ['company_id' => null, 'branch_id' => null];
        }

        $company = Company::findActiveByRegistrationKey($rawKey);
        if ($company !== null) {
            return ['company_id' => $company->id, 'branch_id' => null];
        }

        $branch = Branch::findActiveByRegistrationKey($rawKey);
        if ($branch !== null && (! $branch->company || $branch->company->isActive())) {
            return ['company_id' => $branch->company_id, 'branch_id' => $branch->id];
        }

        return null;
    }
}
