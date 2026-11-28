<?php

namespace ShieldPass\LaravelConnect\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use ShieldPass\LaravelConnect\Http\Controllers\ShieldPassConnectorController;
use ShieldPass\LaravelConnect\Support\ConnectionStore;
use ShieldPass\LaravelConnect\Support\ShieldPassCrypto;
use Throwable;

class ConnectCommand extends Command
{
    protected $signature = 'shieldpass:connect
        {api_key : The portable sp_api_... connection key from ShieldPass}
        {--url= : Override this application public URL (defaults to APP_URL)}
        {--name= : Override the display name in ShieldPass (defaults to APP_NAME)}
        {--admin-path=/admin : Default admin dashboard path after SSO login}';

    protected $description = 'Auto-connect this Laravel application to a ShieldPass server using an sp_api_... key.';

    public function handle(ShieldPassCrypto $crypto, ShieldPassConnectorController $controller, ConnectionStore $connections): int
    {
        $apiKey = trim((string) $this->argument('api_key'));
        if (! str_starts_with($apiKey, 'sp_api_')) {
            $this->error('Invalid API key format. Copy the full sp_api_... key from ShieldPass -> Connectors / Integration Settings.');

            return self::FAILURE;
        }

        $decodedJson = $crypto->base64UrlDecode(substr($apiKey, 7));
        $decoded = is_string($decodedJson) ? json_decode($decodedJson, true) : null;
        if (! is_array($decoded) || empty($decoded['url']) || empty($decoded['key'])) {
            $this->error('Could not decode ShieldPass API key payload.');

            return self::FAILURE;
        }

        $platformUrl = rtrim((string) $decoded['url'], '/');
        $siteUrl = rtrim((string) ($this->option('url') ?: config('app.url', '')), '/');
        $siteName = trim((string) ($this->option('name') ?: config('app.name', 'Laravel Application')));
        $adminPath = '/'.ltrim((string) $this->option('admin-path'), '/');

        if ($siteUrl === '') {
            $this->error('APP_URL is empty. Pass --url=https://your-laravel-app.com or set APP_URL in .env.');

            return self::FAILURE;
        }

        if (parse_url($platformUrl, PHP_URL_SCHEME) !== 'https' || ! parse_url($platformUrl, PHP_URL_HOST)) {
            $this->error('ShieldPass enrollment requires an HTTPS server URL.');

            return self::FAILURE;
        }

        if (! $connections->migrated() || ! config('app.key')) {
            $this->error('Configure an application key and run php artisan migrate before enrollment.');

            return self::FAILURE;
        }

        $connection = $connections->current();
        $connectionSecret = bin2hex(random_bytes(32));
        $telemetry = $controller->buildTelemetryPayload();

        $this->info("Connecting {$siteName} ({$siteUrl}) to ShieldPass at {$platformUrl}...");

        try {
            $response = Http::timeout(20)
                ->acceptJson()
                ->withoutRedirecting()
                ->post($platformUrl.'/api/v1/plugin/auto-connect', [
                    'api_key' => $apiKey,
                    'connection_secret' => $connectionSecret,
                    'site_name' => $siteName,
                    'site_url' => $siteUrl,
                    'admin_path' => $adminPath,
                    'platform_type' => 'laravel',
                    'wp_version' => $telemetry['wp_version'],
                    'plugin_version' => $telemetry['plugin_version'],
                    'php_version' => PHP_VERSION,
                    'is_https' => str_starts_with(strtolower($siteUrl), 'https://'),
                    'installed_plugins' => $telemetry['installed_plugins'],
                    'wp_users' => $telemetry['wp_users'],
                    'platform_config' => [
                        'connector_mode' => 'connector',
                        'auth_guard' => (string) config('shieldpass-connect.guard', 'web'),
                        'user_model' => (string) config('shieldpass-connect.user_model', 'App\\Models\\User'),
                        'app_env' => (string) config('app.env', 'production'),
                    ],
                ]);
        } catch (Throwable) {
            $this->error('Could not reach ShieldPass over HTTPS.');

            return self::FAILURE;
        }

        $data = $response->json();
        if (! $response->successful() || ! is_array($data) || empty($data['site_key'])) {
            $msg = is_array($data) ? str_replace($connectionSecret, '[redacted]', (string) ($data['message'] ?? 'Unknown error')) : "HTTP {$response->status()}";
            $this->error("ShieldPass rejected auto-connect: {$msg}");

            return self::FAILURE;
        }

        $saved = $connections->replace(array_replace($connection, [
            'platform_url' => $platformUrl,
            'platform_name' => trim((string) ($data['platform_name'] ?? '')) ?: ($connection['platform_name'] ?? 'ShieldPass'),
            'brand_tagline' => (string) ($data['brand_tagline'] ?? ($connection['brand_tagline'] ?? '')),
            'platform_logo_url' => (string) ($data['platform_logo_url'] ?? ($connection['platform_logo_url'] ?? '')),
            'platform_icon_url' => (string) ($data['platform_icon_url'] ?? ($connection['platform_icon_url'] ?? '')),
            'site_key' => (string) $data['site_key'],
            'site_secret' => (string) ($data['site_secret'] ?? $connectionSecret),
            'admin_redirect' => $adminPath,
        ]));
        if (! $saved) {
            $this->error('The local connection changed during enrollment. Check its status before retrying.');

            return self::FAILURE;
        }
        $brandName = trim((string) ($data['platform_name'] ?? 'ShieldPass')) ?: 'ShieldPass';
        $this->info("Connected cleanly to {$brandName}. Credentials & dynamic branding saved encrypted in the database.");

        return self::SUCCESS;
    }
}
