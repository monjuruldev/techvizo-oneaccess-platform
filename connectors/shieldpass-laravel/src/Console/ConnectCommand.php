<?php

namespace ShieldPass\LaravelConnect\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use ShieldPass\LaravelConnect\Http\Controllers\ShieldPassConnectorController;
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

    public function handle(ShieldPassCrypto $crypto, ShieldPassConnectorController $controller): int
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

        $telemetry = $controller->buildTelemetryPayload();

        $this->info("Connecting {$siteName} ({$siteUrl}) to ShieldPass at {$platformUrl}...");

        try {
            $response = Http::timeout(20)
                ->acceptJson()
                ->post($platformUrl.'/api/v1/plugin/auto-connect', [
                    'api_key' => $apiKey,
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
        } catch (Throwable $e) {
            $this->error('Connection error: '.$e->getMessage());

            return self::FAILURE;
        }

        $data = $response->json();
        if (! $response->successful() || ! is_array($data) || empty($data['site_key']) || empty($data['site_secret'])) {
            $msg = is_array($data) ? (string) ($data['message'] ?? 'Unknown error') : "HTTP {$response->status()}";
            $this->error("ShieldPass rejected auto-connect: {$msg}");

            return self::FAILURE;
        }

        $written = $crypto->updateEnvFile([
            'SHIELDPASS_PLATFORM_URL' => $platformUrl,
            'SHIELDPASS_SITE_KEY' => (string) $data['site_key'],
            'SHIELDPASS_SITE_SECRET' => (string) $data['site_secret'],
            'SHIELDPASS_ADMIN_REDIRECT' => $adminPath,
        ]);

        if (! $written) {
            $this->warn('Connected on ShieldPass, but .env was not writable. Add these manually:');
            $this->line('SHIELDPASS_PLATFORM_URL='.$platformUrl);
            $this->line('SHIELDPASS_SITE_KEY='.$data['site_key']);
            $this->line('SHIELDPASS_SITE_SECRET='.$data['site_secret']);
        } else {
            $this->info('Saved SHIELDPASS_PLATFORM_URL, SHIELDPASS_SITE_KEY, and SHIELDPASS_SITE_SECRET to .env.');
        }

        $this->info('Connected successfully! Run `php artisan migrate` to create the shieldpass_used_tokens replay table.');

        return self::SUCCESS;
    }
}
