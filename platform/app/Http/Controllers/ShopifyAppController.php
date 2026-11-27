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
        if ($actor && $actor->is_active && $actor->hasPermission('websites.manage')) {
            $actorId = $actor->id;
            $companyId = $request->filled('company_id') && $actor->hasGlobalCompanyScope()
                ? (int) $request->query('company_id')
                : $actor->effectiveCompanyId();
            $branchId = $request->filled('branch_id') && ! $actor->isBranchScoped()
                ? (int) $request->query('branch_id')
                : $actor->effectiveBranchId();
            $returnToPlatform = true;
        }

        // Optional portable sp_api_... workspace key allows merchant-initiated 1-click installs directly into the right Company/Branch
        $portableKey = trim((string) $request->query('key', ''));
        if ($portableKey !== '') {
            $resolvedScope = $this->resolveScopeFromApiKey($portableKey);
            if ($resolvedScope !== null) {
                $companyId = $resolvedScope['company_id'] ?? $companyId;
                $branchId = $resolvedScope['branch_id'] ?? $branchId;
            }
        }

        $state = bin2hex(random_bytes(24));
        Cache::put("shieldpass.shopify_oauth.{$state}", [
            'shop' => $shop,
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'actor_id' => $actorId,
            'return_to_platform' => $returnToPlatform,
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

        $statePayload = Cache::pull("shieldpass.shopify_oauth.{$state}");
        if (! is_array($statePayload) || ($statePayload['shop'] ?? '') !== $shop) {
            abort(403, 'Shopify OAuth state expired or mismatched. Please restart installation.');
        }

        // Exchange authorization code for permanent Offline Admin API access token
        try {
            $tokenResp = Http::timeout(15)
                ->acceptJson()
                ->post("https://{$shop}/admin/oauth/access_token", [
                    'client_id' => $creds['client_id'],
                    'client_secret' => $creds['client_secret'],
                    'code' => $code,
                ]);
        } catch (\Throwable $e) {
            abort(502, 'Could not reach Shopify OAuth token endpoint: '.$e->getMessage());
        }

        $tokenData = $tokenResp->json();
        $accessToken = is_array($tokenData) ? trim((string) ($tokenData['access_token'] ?? '')) : '';
        $grantedScopes = is_array($tokenData) ? trim((string) ($tokenData['scope'] ?? $creds['scopes'])) : $creds['scopes'];

        if (! $tokenResp->successful() || $accessToken === '') {
            abort(502, 'Shopify rejected OAuth access token exchange.');
        }

        $handle = substr($shop, 0, -strlen('.myshopify.com'));
        $storeUrl = "https://{$shop}";

        // Locate existing website by URL or by shop_domain inside platform_config
        $website = Website::query()
            ->where('platform_type', Website::PLATFORM_SHOPIFY)
            ->where(function ($q) use ($storeUrl, $shop): void {
                $q->whereRaw('LOWER(url) = ?', [strtolower($storeUrl)])
                    ->orWhere('platform_config->shop_domain', $shop);
            })
            ->first();

        $companyId = $statePayload['company_id'] ?? $website?->company_id;
        $branchId = $statePayload['branch_id'] ?? $website?->branch_id;
        $actorId = $statePayload['actor_id'] ?? null;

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
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'platform_config' => $mergedConfig,
                'platform_credentials' => $mergedCreds,
                'connection_status' => Website::STATUS_CONNECTED,
                'is_active' => true,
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
            'installed' => 1,
        ]);
    }

    /**
     * Embedded Shopify Admin App View (rendered inside Shopify Admin -> Apps -> ShieldPass Connect).
     */
    public function embedded(Request $request): Response
    {
        $shop = $this->shopify->normalizeMyshopifyDomain((string) $request->query('shop', ''));
        $website = null;
        $recentLogs = collect();

        if ($shop !== null) {
            $storeUrl = "https://{$shop}";
            $website = Website::query()
                ->with(['company:id,name,code', 'branch:id,name,code'])
                ->where('platform_type', Website::PLATFORM_SHOPIFY)
                ->where(function ($q) use ($storeUrl, $shop): void {
                    $q->whereRaw('LOWER(url) = ?', [strtolower($storeUrl)])
                        ->orWhere('platform_config->shop_domain', $shop);
                })
                ->first();

            if ($website) {
                $recentLogs = ActivityLog::query()
                    ->where('website_id', $website->id)
                    ->latest('created_at')
                    ->limit(8)
                    ->get();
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
                'installedJustNow' => (bool) $request->query('installed', false),
            ])
            ->header('Content-Security-Policy', $frameAncestors);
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
