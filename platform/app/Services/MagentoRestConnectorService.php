<?php

namespace App\Services;

use App\Models\LoginToken;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Website;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class MagentoRestConnectorService
{
    public function __construct(
        private readonly SigningService $signer,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Verify connectivity for Magento / Adobe Commerce in REST API Token mode (or Portal-Only mode for Laravel/Magento).
     *
     * @return array{ok: bool, message: string, latency_ms: int, data?: array<string, mixed>}
     */
    public function verifyOrCheckHealth(Website $website, ?User $actor = null, bool $isHealthCheck = false): array
    {
        $requireHttps = SystemSetting::getBool('require_https', (bool) config('shieldpass.security.require_https', true));
        if ($requireHttps && ! str_starts_with(strtolower($website->url), 'https://')) {
            return [
                'ok' => false,
                'latency_ms' => 0,
                'message' => 'HTTPS-only policy is enabled. Website URL must start with https://.',
            ];
        }

        $timeout = max(5, min(60, SystemSetting::getInt('http_timeout_seconds', (int) config('shieldpass.security.http_timeout_seconds', 15))));

        if ($website->isMagentoRestMode()) {
            $token = trim((string) $website->platformCredentialValue('rest_api_token', ''));
            if ($token === '') {
                return $this->recordFailure($website, 'Magento 2 Integration Bearer Token is missing. Configure it in Platform Settings or switch to ShieldPass_Connect Module mode.', 0, $actor, $isHealthCheck);
            }

            $endpoint = rtrim($website->url, '/').'/rest/V1/store/storeViews';
            $start = microtime(true);
            try {
                $resp = Http::timeout($timeout)->acceptJson()->withToken($token)->get($endpoint);
            } catch (\Throwable $e) {
                return $this->recordFailure($website, 'Could not reach Magento 2 REST API: '.$e->getMessage(), 0, $actor, $isHealthCheck);
            }

            $latencyMs = (int) round((microtime(true) - $start) * 1000);
            $views = $resp->json();

            if (! $resp->successful() || ! is_array($views)) {
                $msg = is_array($views) && ! empty($views['message'])
                    ? (string) $views['message']
                    : "Magento 2 REST API returned HTTP {$resp->status()}. Verify your Integration Access Token.";

                return $this->recordFailure($website, $msg, $latencyMs, $actor, $isHealthCheck);
            }

            $count = count($views);
            $edition = (string) $website->platformConfigValue('edition', 'Adobe Commerce / Magento 2');
            $website->forceFill([
                'connection_status' => Website::STATUS_CONNECTED,
                'last_connected_at' => now(),
                'last_health_check_at' => now(),
                'last_health_latency_ms' => $latencyMs,
                'last_error' => null,
                'wp_version' => "{$edition} ({$count} store view".($count === 1 ? '' : 's').')',
                'plugin_version' => 'REST API Token',
                'is_https' => str_starts_with(strtolower($website->url), 'https://'),
            ])->save();

            $this->audit->log('website', $isHealthCheck ? 'website.health_ok' : 'website.verified', "Magento REST API verified for {$website->name} ({$count} store view(s), {$latencyMs}ms).", [
                'actor_id' => $actor?->id,
                'website_id' => $website->id,
                'project_id' => $website->project_id,
                'source' => 'magento',
                'metadata' => ['store_views' => $count, 'latency_ms' => $latencyMs],
            ]);

            return [
                'ok' => true,
                'latency_ms' => $latencyMs,
                'message' => "Magento 2 REST API connected ({$count} store view(s), {$latencyMs}ms).",
                'data' => ['store_views' => $count],
            ];
        }

        // Portal-Only HTTPS reachability probe (used by Laravel / Magento when operating in Portal-Only mode)
        $targetUrl = $website->resolvedAdminUrl();
        $start = microtime(true);
        try {
            $resp = Http::timeout($timeout)->get($targetUrl);
        } catch (\Throwable $e) {
            return $this->recordFailure($website, 'Admin portal unreachable: '.$e->getMessage(), 0, $actor, $isHealthCheck);
        }

        $latencyMs = (int) round((microtime(true) - $start) * 1000);
        if ($resp->status() >= 500) {
            return $this->recordFailure($website, "Admin portal returned HTTP {$resp->status()}.", $latencyMs, $actor, $isHealthCheck);
        }

        $website->forceFill([
            'connection_status' => Website::STATUS_CONNECTED,
            'last_connected_at' => now(),
            'last_health_check_at' => now(),
            'last_health_latency_ms' => $latencyMs,
            'last_error' => null,
            'wp_version' => $website->platformLabel().' (Portal Mode)',
            'plugin_version' => 'Portal Link',
            'is_https' => str_starts_with(strtolower($website->url), 'https://'),
        ])->save();

        $this->audit->log('website', $isHealthCheck ? 'website.health_ok' : 'website.verified', "{$website->platformLabel()} admin portal verified reachable for {$website->name} ({$latencyMs}ms).", [
            'actor_id' => $actor?->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'source' => $website->logSource(),
            'metadata' => ['latency_ms' => $latencyMs, 'http_status' => $resp->status()],
        ]);

        return [
            'ok' => true,
            'latency_ms' => $latencyMs,
            'message' => "{$website->platformLabel()} admin portal verified reachable ({$latencyMs}ms).",
            'data' => ['http_status' => $resp->status()],
        ];
    }

    /**
     * Launch an audited direct Admin Portal redirect (for Magento REST API mode or Portal-Only mode).
     *
     * @return array{mode: string, redirect_url: string, jti: string, wp_role: string, admin_label: string}
     */
    public function launchPortalSession(User $user, Website $website, ?Request $request = null): array
    {
        if (! $user->is_active) {
            throw new RuntimeException('Your account is deactivated.');
        }

        if (! $website->is_active || $website->connection_status !== Website::STATUS_CONNECTED) {
            throw new RuntimeException('This website is not currently connected or active.');
        }

        $target = $user->permittedWpLoginTargetFor($website);
        if ($target === null) {
            throw new RuntimeException('You are not authorized to access this website.');
        }

        $redirectUrl = $website->resolvedAdminUrl();
        $jti = $this->signer->generateJti();

        LoginToken::query()->create([
            'jti' => $jti,
            'user_id' => $user->id,
            'website_id' => $website->id,
            'wp_role' => $target['wp_role'],
            'token_hash' => hash('sha256', $jti.'|'.$redirectUrl),
            'status' => LoginToken::STATUS_CONSUMED,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'expires_at' => now()->addSeconds(60),
            'consumed_at' => now(),
        ]);

        $this->audit->log('sso', "sso.{$website->logSource()}.launched", "{$user->email} launched {$website->adminLabel()} for {$website->name} ({$target['wp_role']}).", [
            'actor_id' => $user->id,
            'target_user_id' => $user->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'source' => $website->logSource(),
            'metadata' => [
                'jti' => $jti,
                'mode' => $website->connectorMode(),
                'role' => $target['wp_role'],
            ],
        ], 'info', 'success', $request);

        return [
            'mode' => 'redirect',
            'redirect_url' => $redirectUrl,
            'jti' => $jti,
            'wp_role' => $target['wp_role'],
            'admin_label' => $website->adminLabel(),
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

        $this->audit->log('website', $isHealthCheck ? 'website.health_failed' : 'website.verify_failed', "{$website->platformLabel()} check failed for {$website->name}: {$error}", [
            'actor_id' => $actor?->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'source' => $website->logSource(),
        ], 'warning', 'failure');

        return [
            'ok' => false,
            'latency_ms' => $latencyMs,
            'message' => $error,
        ];
    }
}
