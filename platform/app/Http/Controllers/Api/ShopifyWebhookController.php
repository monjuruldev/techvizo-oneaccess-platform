<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Website;
use App\Services\AuditLogger;
use App\Services\ShopifyConnectorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShopifyWebhookController extends Controller
{
    public function __construct(
        private readonly ShopifyConnectorService $shopify,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Receive real-time Shopify Admin Webhooks (app/uninstalled, shop/update, themes/publish)
     * strictly authenticated with X-Shopify-Hmac-Sha256.
     */
    public function handle(Request $request): JsonResponse
    {
        $creds = $this->shopify->getAppCredentials();
        $rawBody = $request->getContent();
        $hmacHeader = (string) $request->header('X-Shopify-Hmac-Sha256', '');

        if (! $creds['configured'] || ! $this->shopify->verifyWebhookHmac($rawBody, $hmacHeader, $creds['client_secret'])) {
            $this->audit->log('security', 'shopify.webhook_hmac_failed', 'Rejected Shopify webhook with invalid HMAC signature.', [
                'source' => 'shopify',
                'metadata' => [
                    'topic' => $request->header('X-Shopify-Topic'),
                    'shop' => $request->header('X-Shopify-Shop-Domain'),
                ],
            ], 'warning', 'failure', $request);

            return response()->json(['message' => 'Invalid Shopify webhook HMAC signature.'], 401);
        }

        $topic = strtolower(trim((string) $request->header('X-Shopify-Topic', '')));
        $shop = $this->shopify->normalizeMyshopifyDomain((string) $request->header('X-Shopify-Shop-Domain', ''));
        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            $payload = [];
        }

        $website = $shop !== null ? $this->findWebsiteByShop($shop) : null;

        if ($topic === 'app/uninstalled' && $website) {
            $credsArr = [];
            try {
                $credsArr = is_array($website->platform_credentials) ? $website->platform_credentials : [];
            } catch (\Throwable) {
                $credsArr = [];
            }
            unset($credsArr['admin_api_token']);

            $cfg = is_array($website->platform_config) ? $website->platform_config : [];
            $cfg['installed_via_oauth'] = false;
            $cfg['app_uninstalled_at'] = now()->toIso8601String();

            $website->forceFill([
                'connection_status' => Website::STATUS_DISCONNECTED,
                'platform_config' => $cfg,
                'platform_credentials' => $credsArr !== [] ? $credsArr : null,
                'last_error' => 'ShieldPass Connect app was uninstalled from Shopify Admin.',
            ])->save();

            $this->audit->log('website', 'shopify.app_uninstalled', "ShieldPass App was uninstalled from Shopify store {$website->name} ({$shop}).", [
                'website_id' => $website->id,
                'project_id' => $website->project_id,
                'source' => 'shopify',
                'metadata' => ['shop' => $shop, 'topic' => $topic],
            ], 'warning', 'success', $request);
        } elseif ($topic === 'shop/update' && $website) {
            $cfg = is_array($website->platform_config) ? $website->platform_config : [];
            if (! empty($payload['plan_display_name'])) {
                $cfg['plan_name'] = (string) $payload['plan_display_name'];
            }
            if (! empty($payload['currency'])) {
                $cfg['currency'] = (string) $payload['currency'];
            }
            if (! empty($payload['domain'])) {
                $cfg['primary_domain'] = (string) $payload['domain'];
            }
            $website->forceFill([
                'platform_config' => $cfg,
                'last_health_check_at' => now(),
            ])->save();

            $this->audit->log('website', 'shopify.shop_updated', "Shopify store settings updated for {$website->name} ({$shop}).", [
                'website_id' => $website->id,
                'project_id' => $website->project_id,
                'source' => 'shopify',
                'metadata' => ['shop' => $shop, 'plan' => $cfg['plan_name'] ?? null],
            ], 'info', 'success', $request);
        } elseif ($topic === 'themes/publish' && $website) {
            $themeName = (string) ($payload['name'] ?? 'New Theme');
            $this->audit->log('website', 'shopify.theme_published', "Published Shopify theme '{$themeName}' on {$website->name} ({$shop}).", [
                'website_id' => $website->id,
                'project_id' => $website->project_id,
                'source' => 'shopify',
                'metadata' => ['shop' => $shop, 'theme_id' => $payload['id'] ?? null, 'theme_name' => $themeName],
            ], 'info', 'success', $request);
        }

        return response()->json(['status' => 'ok', 'topic' => $topic]);
    }

    /**
     * Mandatory Shopify GDPR Compliance Webhook Endpoint
     * (customers/data_request, customers/redact, shop/redact).
     */
    public function gdpr(Request $request): JsonResponse
    {
        $creds = $this->shopify->getAppCredentials();
        $rawBody = $request->getContent();
        $hmacHeader = (string) $request->header('X-Shopify-Hmac-Sha256', '');

        if (! $creds['configured'] || ! $this->shopify->verifyWebhookHmac($rawBody, $hmacHeader, $creds['client_secret'])) {
            return response()->json(['message' => 'Invalid Shopify GDPR HMAC signature.'], 401);
        }

        $topic = strtolower(trim((string) $request->header('X-Shopify-Topic', '')));
        $payload = json_decode($rawBody, true);
        $shopRaw = (string) ($request->header('X-Shopify-Shop-Domain') ?: (is_array($payload) ? ($payload['shop_domain'] ?? '') : ''));
        $shop = $this->shopify->normalizeMyshopifyDomain($shopRaw);

        if ($topic === 'shop/redact' && $shop !== null) {
            $website = $this->findWebsiteByShop($shop);
            if ($website) {
                $website->forceFill([
                    'platform_credentials' => null,
                    'connection_status' => Website::STATUS_DISCONNECTED,
                ])->save();
            }
        }

        $this->audit->log('security', 'shopify.gdpr_processed', "Processed Shopify GDPR webhook '{$topic}'".($shop ? " for {$shop}" : '').'.', [
            'source' => 'shopify',
            'metadata' => ['topic' => $topic, 'shop' => $shop],
        ], 'info', 'success', $request);

        return response()->json(['status' => 'acknowledged', 'topic' => $topic]);
    }

    private function findWebsiteByShop(string $shop): ?Website
    {
        $storeUrl = "https://{$shop}";

        return Website::query()
            ->where('platform_type', Website::PLATFORM_SHOPIFY)
            ->where(function ($q) use ($storeUrl, $shop): void {
                $q->whereRaw('LOWER(url) = ?', [strtolower($storeUrl)])
                    ->orWhere('platform_config->shop_domain', $shop);
            })
            ->first();
    }
}
