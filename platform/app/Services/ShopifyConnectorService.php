<?php

namespace App\Services;

use App\Models\LoginToken;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Website;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ShopifyConnectorService
{
    public function __construct(
        private readonly SigningService $signer,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Verify connection & pull live store telemetry from Shopify Admin REST API (or HTTPS probe in portal-only mode).
     *
     * @return array{ok: bool, message: string, latency_ms: int, data?: array<string, mixed>}
     */
    public function verifyConnection(Website $website, ?User $actor = null, bool $isHealthCheck = false): array
    {
        $requireHttps = SystemSetting::getBool('require_https', (bool) config('shieldpass.security.require_https', true));
        if ($requireHttps && ! str_starts_with(strtolower($website->url), 'https://')) {
            return [
                'ok' => false,
                'latency_ms' => 0,
                'message' => 'HTTPS-only policy is enabled. Shopify store URL must start with https://.',
            ];
        }

        $timeout = max(5, min(60, SystemSetting::getInt('http_timeout_seconds', (int) config('shieldpass.security.http_timeout_seconds', 15))));
        $apiToken = trim((string) $website->platformCredentialValue('admin_api_token', ''));
        $shopDomain = $website->shopifyStoreDomain();
        $apiVersion = trim((string) $website->platformConfigValue('api_version', '2025-01')) ?: '2025-01';

        if ($apiToken !== '' && $shopDomain !== '') {
            return $this->probeShopifyAdminApi($website, $shopDomain, $apiVersion, $apiToken, $timeout, $actor, $isHealthCheck);
        }

        return $this->probeStorefrontAvailability($website, $timeout, $actor, $isHealthCheck);
    }

    /**
     * Launch an audited Shopify Admin or Shopify Plus Multipass SSO session for an authorized user.
     *
     * @return array{mode: string, redirect_url: string, jti: string, wp_role: string, admin_label: string}
     */
    public function launchSession(User $user, Website $website, ?Request $request = null): array
    {
        if (! $user->is_active) {
            $this->audit->log('security', 'sso.login.blocked', 'Deactivated employee attempted Shopify login.', [
                'actor_id' => $user->id,
                'website_id' => $website->id,
                'project_id' => $website->project_id,
            ], 'critical', 'failure', $request);

            throw new RuntimeException('Your account is deactivated.');
        }

        if (! $website->is_active || $website->connection_status !== Website::STATUS_CONNECTED) {
            throw new RuntimeException('This Shopify store is not currently connected or active. Verify connection first.');
        }

        $target = $user->permittedWpLoginTargetFor($website);
        if ($target === null) {
            $this->audit->log('security', 'sso.login.unauthorized', "Unauthorized Shopify login attempt by {$user->email} for {$website->name}.", [
                'actor_id' => $user->id,
                'website_id' => $website->id,
                'project_id' => $website->project_id,
            ], 'critical', 'failure', $request);

            throw new RuntimeException('You are not authorized to access this Shopify store.');
        }

        $mode = $website->connectorMode();
        $jti = $this->signer->generateJti();
        $role = $target['wp_role'];
        $launchMode = 'admin_portal';

        if ($mode === Website::SHOPIFY_AUTH_MULTIPASS && $website->hasShopifyMultipassSecret()) {
            $redirectUrl = $this->buildMultipassUrl($website, $user, $request?->ip());
            $launchMode = 'shopify_multipass';
        } else {
            $redirectUrl = $website->resolvedAdminUrl();
        }

        LoginToken::query()->create([
            'jti' => $jti,
            'user_id' => $user->id,
            'website_id' => $website->id,
            'wp_role' => $role,
            'token_hash' => hash('sha256', $jti.'|'.$redirectUrl),
            'status' => LoginToken::STATUS_CONSUMED,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'expires_at' => now()->addSeconds(60),
            'consumed_at' => now(),
        ]);

        $this->audit->log('sso', 'sso.shopify.launched', "{$user->email} launched Shopify session ({$launchMode}) for {$website->name} ({$role}).", [
            'actor_id' => $user->id,
            'target_user_id' => $user->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'source' => 'shopify',
            'metadata' => [
                'jti' => $jti,
                'launch_mode' => $launchMode,
                'role' => $role,
                'shop_domain' => $website->shopifyStoreDomain(),
                'store_handle' => $website->shopifyStoreHandle(),
            ],
        ], 'info', 'success', $request);

        return [
            'mode' => 'redirect',
            'redirect_url' => $redirectUrl,
            'jti' => $jti,
            'wp_role' => $role,
            'admin_label' => 'Shopify Admin',
        ];
    }

    /**
     * Generate a cryptographically valid Shopify Plus Multipass SSO URL (AES-128-CBC + HMAC-SHA256).
     */
    public function buildMultipassUrl(Website $website, User $user, ?string $remoteIp = null): string
    {
        $secret = trim((string) $website->platformCredentialValue('multipass_secret', ''));
        if ($secret === '') {
            throw new RuntimeException('Shopify Plus Multipass secret is not configured for this store.');
        }

        $keyMaterial = hash('sha256', $secret, true);
        $encryptionKey = substr($keyMaterial, 0, 16);
        $signatureKey = substr($keyMaterial, 16, 16);

        $nameParts = preg_split('/\s+/', trim($user->name), 2) ?: [$user->name];
        $payload = array_filter([
            'email' => $user->email,
            'created_at' => now()->toIso8601String(),
            'first_name' => $nameParts[0] ?? null,
            'last_name' => $nameParts[1] ?? null,
            'remote_ip' => $remoteIp,
            'return_to' => $website->resolvedAdminUrl(),
        ], static fn ($v) => $v !== null && $v !== '');

        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $iv = random_bytes(16);
        $encrypted = openssl_encrypt($json, 'AES-128-CBC', $encryptionKey, OPENSSL_RAW_DATA, $iv);
        if (! is_string($encrypted)) {
            throw new RuntimeException('Failed to encrypt Shopify Multipass payload.');
        }

        $cipherText = $iv.$encrypted;
        $signature = hash_hmac('sha256', $cipherText, $signatureKey, true);
        $token = strtr(base64_encode($cipherText.$signature), '+/', '-_');

        $domain = $website->shopifyStoreDomain() ?: parse_url($website->url, PHP_URL_HOST);

        return "https://{$domain}/account/login/multipass/{$token}";
    }

    /**
     * @return array{ok: bool, message: string, latency_ms: int, data?: array<string, mixed>}
     */
    private function probeShopifyAdminApi(
        Website $website,
        string $shopDomain,
        string $apiVersion,
        string $apiToken,
        int $timeout,
        ?User $actor,
        bool $isHealthCheck
    ): array {
        $baseApi = "https://{$shopDomain}/admin/api/{$apiVersion}";
        $start = microtime(true);

        try {
            $resp = Http::timeout($timeout)
                ->acceptJson()
                ->withHeaders(['X-Shopify-Access-Token' => $apiToken])
                ->get("{$baseApi}/shop.json");
        } catch (\Throwable $e) {
            return $this->recordFailure($website, 'Could not reach Shopify Admin API: '.$e->getMessage(), 0, $actor, $isHealthCheck);
        }

        $latencyMs = (int) round((microtime(true) - $start) * 1000);
        $json = $resp->json();
        $shop = is_array($json['shop'] ?? null) ? $json['shop'] : null;

        if (! $resp->successful() || ! is_array($shop)) {
            $err = is_array($json) && ! empty($json['errors'])
                ? (is_string($json['errors']) ? $json['errors'] : json_encode($json['errors']))
                : "Shopify Admin API returned HTTP {$resp->status()}. Verify your Admin API Access Token and Store Domain.";

            return $this->recordFailure($website, (string) $err, $latencyMs, $actor, $isHealthCheck);
        }

        // Best-effort themes inventory fetch
        $themes = [];
        try {
            $themesResp = Http::timeout(min($timeout, 8))
                ->acceptJson()
                ->withHeaders(['X-Shopify-Access-Token' => $apiToken])
                ->get("{$baseApi}/themes.json");

            if ($themesResp->successful() && is_array($themesResp->json('themes'))) {
                foreach ($themesResp->json('themes') as $t) {
                    if (! is_array($t) || empty($t['name'])) {
                        continue;
                    }
                    $themes[] = [
                        'slug' => (string) ($t['id'] ?? ''),
                        'name' => (string) $t['name'],
                        'version' => (string) ($t['role'] ?? 'unpublished'),
                        'new_version' => null,
                        'update_available' => false,
                        'is_active' => ($t['role'] ?? '') === 'main',
                        'author' => 'Shopify Theme',
                    ];
                }
            }
        } catch (\Throwable) {
            // Optional scope: read_themes
        }

        $plan = (string) ($shop['plan_display_name'] ?? $shop['plan_name'] ?? 'Shopify');
        $myshopifyDomain = strtolower((string) ($shop['myshopify_domain'] ?? $shopDomain));
        $handle = str_ends_with($myshopifyDomain, '.myshopify.com')
            ? substr($myshopifyDomain, 0, -strlen('.myshopify.com'))
            : $website->shopifyStoreHandle();

        $cfg = is_array($website->platform_config) ? $website->platform_config : [];
        $cfg['shop_domain'] = $myshopifyDomain;
        $cfg['store_handle'] = $handle;
        $cfg['api_version'] = $apiVersion;
        $cfg['plan_name'] = $plan;
        $cfg['currency'] = (string) ($shop['currency'] ?? ($cfg['currency'] ?? 'USD'));
        $cfg['shop_owner'] = (string) ($shop['shop_owner'] ?? '');
        $cfg['primary_domain'] = (string) ($shop['domain'] ?? $myshopifyDomain);

        $website->forceFill([
            'connection_status' => Website::STATUS_CONNECTED,
            'last_connected_at' => now(),
            'last_health_check_at' => now(),
            'last_health_latency_ms' => $latencyMs,
            'last_error' => null,
            'wp_version' => "{$plan} (API {$apiVersion})",
            'plugin_version' => "Shopify API {$apiVersion}",
            'php_version' => 'Shopify Cloud',
            'is_https' => true,
            'platform_config' => $cfg,
        ]);

        if ($themes !== []) {
            $website->applyInventoryPayload(['installed_themes' => $themes]);
        }
        $website->save();

        $event = $isHealthCheck ? 'website.health_ok' : 'website.verified';
        $this->audit->log('website', $event, "Shopify store {$website->name} verified via Admin API ({$plan}, {$latencyMs}ms).", [
            'actor_id' => $actor?->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'source' => 'shopify',
            'metadata' => [
                'plan' => $plan,
                'api_version' => $apiVersion,
                'shop_domain' => $myshopifyDomain,
                'latency_ms' => $latencyMs,
            ],
        ]);

        return [
            'ok' => true,
            'latency_ms' => $latencyMs,
            'message' => "Shopify Admin API verified ({$plan}, {$latencyMs}ms).",
            'data' => [
                'shop' => $shop,
                'themes_count' => count($themes),
            ],
        ];
    }

    /**
     * @return array{ok: bool, message: string, latency_ms: int, data?: array<string, mixed>}
     */
    private function probeStorefrontAvailability(Website $website, int $timeout, ?User $actor, bool $isHealthCheck): array
    {
        $start = microtime(true);
        try {
            $resp = Http::timeout($timeout)->get(rtrim($website->url, '/').'/meta.json');
        } catch (\Throwable $e) {
            return $this->recordFailure($website, 'Shopify storefront unreachable: '.$e->getMessage(), 0, $actor, $isHealthCheck);
        }

        $latencyMs = (int) round((microtime(true) - $start) * 1000);
        // 200 (public store) or 401/403 (password-protected dev store) both confirm live Shopify endpoint
        if ($resp->status() >= 500) {
            return $this->recordFailure($website, "Shopify store returned HTTP {$resp->status()}.", $latencyMs, $actor, $isHealthCheck);
        }

        $meta = $resp->successful() ? $resp->json() : null;
        $cfg = is_array($website->platform_config) ? $website->platform_config : [];
        if (is_array($meta)) {
            if (! empty($meta['myshopify_domain'])) {
                $cfg['shop_domain'] = strtolower((string) $meta['myshopify_domain']);
            }
            if (! empty($meta['currency'])) {
                $cfg['currency'] = (string) $meta['currency'];
            }
        }

        $website->forceFill([
            'connection_status' => Website::STATUS_CONNECTED,
            'last_connected_at' => now(),
            'last_health_check_at' => now(),
            'last_health_latency_ms' => $latencyMs,
            'last_error' => null,
            'wp_version' => 'Shopify (Portal Mode)',
            'plugin_version' => 'Portal Link',
            'php_version' => 'Shopify Cloud',
            'is_https' => str_starts_with(strtolower($website->url), 'https://'),
            'platform_config' => $cfg,
        ])->save();

        $event = $isHealthCheck ? 'website.health_ok' : 'website.verified';
        $this->audit->log('website', $event, "Shopify store {$website->name} verified reachable in Portal Mode ({$latencyMs}ms).", [
            'actor_id' => $actor?->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'source' => 'shopify',
            'metadata' => ['latency_ms' => $latencyMs, 'http_status' => $resp->status()],
        ]);

        return [
            'ok' => true,
            'latency_ms' => $latencyMs,
            'message' => "Shopify storefront verified reachable ({$latencyMs}ms). Add an Admin API Token for deep telemetry.",
            'data' => ['http_status' => $resp->status()],
        ];
    }

    /**
     * @return array{ok: bool, message: string, latency_ms: int}
     */
    private function recordFailure(Website $website, string $error, int $latencyMs, ?User $actor, bool $isHealthCheck): array
    {
        $website->forceFill([
            'connection_status' => Website::STATUS_ERROR,
            'last_health_check_at' => now(),
            'last_health_latency_ms' => $latencyMs,
            'last_error' => $error,
        ])->save();

        $this->audit->log('website', $isHealthCheck ? 'website.health_failed' : 'website.verify_failed', "Shopify check failed for {$website->name}: {$error}", [
            'actor_id' => $actor?->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'source' => 'shopify',
        ], 'warning', 'failure');

        return [
            'ok' => false,
            'latency_ms' => $latencyMs,
            'message' => $error,
        ];
    }

    /**
     * Read ShieldPass Shopify Partners App configuration (client_secret stored encrypted at rest).
     *
     * @return array{configured: bool, client_id: string, client_secret: string, scopes: string, api_version: string}
     */
    public function getAppCredentials(): array
    {
        $clientId = trim((string) SystemSetting::getValue('shopify_app_client_id', (string) config('shieldpass.shopify_app.client_id', '')));
        $clientSecret = trim((string) SystemSetting::getValue('shopify_app_client_secret', (string) config('shieldpass.shopify_app.client_secret', '')));
        $scopes = trim((string) SystemSetting::getValue('shopify_app_scopes', (string) config('shieldpass.shopify_app.scopes', 'read_themes,read_content'))) ?: 'read_themes,read_content';
        $apiVersion = trim((string) SystemSetting::getValue('shopify_app_api_version', (string) config('shieldpass.shopify_app.api_version', '2025-01'))) ?: '2025-01';

        return [
            'configured' => $clientId !== '' && $clientSecret !== '',
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'scopes' => $scopes,
            'api_version' => $apiVersion,
        ];
    }

    /**
     * Safe public metadata for UI panels & embedded views (never exposes client_secret).
     *
     * @return array<string, mixed>
     */
    public function safeAppMetadata(): array
    {
        $creds = $this->getAppCredentials();
        $base = rtrim((string) config('app.url'), '/');

        return [
            'configured' => $creds['configured'],
            'client_id' => $creds['client_id'],
            'has_client_secret' => $creds['client_secret'] !== '',
            'scopes' => $creds['scopes'],
            'api_version' => $creds['api_version'],
            'app_url' => "{$base}/shopify/app",
            'install_url' => "{$base}/shopify/install",
            'callback_url' => "{$base}/shopify/callback",
            'webhook_url' => "{$base}/api/v1/shopify/webhooks",
            'gdpr_url' => "{$base}/api/v1/shopify/gdpr",
            'download_url' => route('connectors.download', 'shopify'),
        ];
    }

    public function normalizeMyshopifyDomain(string $raw): ?string
    {
        $trimmed = strtolower(trim($raw));
        if ($trimmed === '') {
            return null;
        }

        if (str_contains($trimmed, '://')) {
            $host = parse_url($trimmed, PHP_URL_HOST);
            $trimmed = strtolower(trim((string) $host));
        } else {
            $trimmed = explode('/', $trimmed)[0];
        }

        if (! str_contains($trimmed, '.') && preg_match('/^[a-z0-9][a-z0-9-]*$/', $trimmed)) {
            $trimmed .= '.myshopify.com';
        }

        return preg_match('/^[a-z0-9][a-z0-9-]*\.myshopify\.com$/', $trimmed) ? $trimmed : null;
    }

    /**
     * Verify Shopify OAuth callback HMAC-SHA256 query signature using constant-time comparison.
     *
     * @param  array<string, mixed>  $queryParams
     */
    public function verifyOAuthHmac(array $queryParams, string $clientSecret): bool
    {
        $providedHmac = (string) ($queryParams['hmac'] ?? '');
        if ($providedHmac === '' || $clientSecret === '') {
            return false;
        }

        $filtered = $queryParams;
        unset($filtered['hmac'], $filtered['signature']);
        ksort($filtered);

        $pairs = [];
        foreach ($filtered as $k => $v) {
            if (is_array($v)) {
                $v = '["'.implode('", "', array_map('strval', $v)).'"]';
            }
            $pairs[] = $k.'='.(string) $v;
        }

        $message = implode('&', $pairs);
        $expected = hash_hmac('sha256', $message, $clientSecret);

        return hash_equals($expected, $providedHmac);
    }

    /**
     * Verify Shopify Webhook X-Shopify-Hmac-Sha256 header against the raw JSON body.
     */
    public function verifyWebhookHmac(string $rawBody, string $hmacHeader, string $clientSecret): bool
    {
        if ($hmacHeader === '' || $clientSecret === '') {
            return false;
        }

        $computed = base64_encode(hash_hmac('sha256', $rawBody, $clientSecret, true));

        return hash_equals($computed, trim($hmacHeader));
    }

    /**
     * Register real-time ShieldPass webhooks on a newly installed Shopify store.
     *
     * @return list<string>
     */
    public function registerDefaultWebhooks(Website $website, string $accessToken): array
    {
        $creds = $this->getAppCredentials();
        $apiVersion = (string) ($website->platformConfigValue('api_version', $creds['api_version']) ?: '2025-01');
        $shopDomain = $website->shopifyStoreDomain();
        $webhookAddress = rtrim((string) config('app.url'), '/').'/api/v1/shopify/webhooks';

        if ($shopDomain === '' || $accessToken === '') {
            return [];
        }

        $topics = ['app/uninstalled', 'shop/update', 'themes/publish'];
        $registered = [];

        foreach ($topics as $topic) {
            try {
                $resp = Http::timeout(10)
                    ->acceptJson()
                    ->withHeaders(['X-Shopify-Access-Token' => $accessToken])
                    ->post("https://{$shopDomain}/admin/api/{$apiVersion}/webhooks.json", [
                        'webhook' => [
                            'topic' => $topic,
                            'address' => $webhookAddress,
                            'format' => 'json',
                        ],
                    ]);

                if ($resp->successful() || $resp->status() === 422) {
                    $registered[] = $topic;
                }
            } catch (\Throwable) {
                // Best-effort registration; merchant store still stays connected
            }
        }

        return $registered;
    }
}
