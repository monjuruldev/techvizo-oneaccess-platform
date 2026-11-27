<?php

namespace App\Http\Controllers;

use App\Models\PluginRelease;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Website;
use App\Services\AuditLogger;
use App\Services\ShopifyConnectorService;
use App\Services\SuperAdminAuthorizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

class IntegrationSettingsController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SuperAdminAuthorizer $superAdminAuth,
        private readonly ShopifyConnectorService $shopify,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('integrations.manage'), 403);

        $activeRelease = PluginRelease::syncBundledReleaseIfNewer($actor->id);
        $defaultPluginPath = config('shieldpass.plugin_zip_path');

        $releases = PluginRelease::query()
            ->with('uploader:id,name,email')
            ->orderByDesc('is_active')
            ->orderByDesc('published_at')
            ->paginate(10, ['*'], 'releases_page')
            ->withQueryString()
            ->through(fn (PluginRelease $r) => [
                'id' => $r->id,
                'version' => $r->version,
                'size_kb' => round($r->file_size / 1024, 1),
                'sha256' => $r->sha256,
                'changelog' => $r->changelog,
                'requires_wp' => $r->requires_wp,
                'tested_up_to' => $r->tested_up_to,
                'requires_php' => $r->requires_php,
                'is_active' => $r->is_active,
                'download_count' => $r->download_count,
                'file_exists' => is_file($r->absoluteFilePath()),
                'uploaded_by' => $r->uploader?->name ?? 'System',
                'published_at' => $r->published_at?->toIso8601String(),
                'download_url' => route('integrations.releases.download', $r),
            ]);

        $activeVersion = $activeRelease?->version ?? config('shieldpass.plugin_version', '1.3.0');
        $connectedSites = Website::query()->where('connection_status', Website::STATUS_CONNECTED)->get(['id', 'name', 'url', 'platform_type', 'plugin_version']);
        $outdatedSites = $connectedSites->filter(
            fn (Website $w) => $w->isWordPressFamily() && ! empty($w->plugin_version) && version_compare($w->plugin_version, $activeVersion, '<')
        )->values()->map(fn (Website $w) => [
            'id' => $w->id,
            'name' => $w->name,
            'url' => $w->url,
            'plugin_version' => $w->plugin_version,
        ]);

        $activePath = $activeRelease ? $activeRelease->absoluteFilePath() : $defaultPluginPath;
        $pluginAvailable = is_file($activePath);

        $registrationKey = (string) SystemSetting::getValue('site_registration_key', '');
        if ($registrationKey === '') {
            $registrationKey = 'sp_reg_'.bin2hex(random_bytes(24));
            SystemSetting::setValue('site_registration_key', $registrationKey, 'integration', true, $actor->id);
        }

        $platformBaseUrl = rtrim((string) config('app.url'), '/');
        $connectionApiKey = 'sp_api_'.rtrim(strtr(base64_encode(json_encode([
            'url' => $platformBaseUrl,
            'key' => $registrationKey,
        ], JSON_UNESCAPED_SLASHES)), '+/', '-_'), '=');

        return Inertia::render('Integrations/Index', [
            'settings' => [
                'require_https' => SystemSetting::getBool('require_https', (bool) config('shieldpass.security.require_https', true)),
                'token_ttl_seconds' => SystemSetting::getInt('token_ttl_seconds', (int) config('shieldpass.security.token_ttl_seconds', 60)),
                'clock_skew_seconds' => SystemSetting::getInt('clock_skew_seconds', (int) config('shieldpass.security.clock_skew_seconds', 30)),
                'http_timeout_seconds' => SystemSetting::getInt('http_timeout_seconds', (int) config('shieldpass.security.http_timeout_seconds', 15)),
                'rate_limit_login_per_min' => SystemSetting::getInt('rate_limit_login_per_min', (int) config('shieldpass.security.rate_limit_login_per_min', 10)),
                'health_check_interval_mins' => SystemSetting::getInt('health_check_interval_mins', 15),
                'wp_block_user_management' => SystemSetting::getBool('wp_block_user_management', true),
            ],
            'registrationKey' => $connectionApiKey,
            'plugin' => [
                'name' => 'ShieldPass Connect',
                'slug' => 'shieldpass-connect',
                'version' => $activeVersion,
                'available' => $pluginAvailable,
                'size_kb' => $pluginAvailable ? round(filesize($activePath) / 1024, 1) : 0,
                'sha256' => $pluginAvailable ? hash_file('sha256', $activePath) : null,
                'download_url' => route('integrations.plugin.download'),
                'update_endpoint' => rtrim((string) config('app.url'), '/').'/api/v1/plugin/update/check',
            ],
            'releases' => $releases,
            'connectors' => WpPluginController::platformConnectorsCatalog(),
            'shopifyApp' => $this->shopify->safeAppMetadata(),
            'outdatedSites' => $outdatedSites,
            'platformUrl' => rtrim((string) config('app.url'), '/'),
            'connectedCount' => $connectedSites->count(),
            'totalCount' => Website::query()->count(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('integrations.manage'), 403);

        $validated = $request->validate([
            'require_https' => ['required', 'boolean'],
            'token_ttl_seconds' => ['required', 'integer', 'min:15', 'max:300'],
            'clock_skew_seconds' => ['required', 'integer', 'min:10', 'max:120'],
            'http_timeout_seconds' => ['required', 'integer', 'min:5', 'max:60'],
            'rate_limit_login_per_min' => ['required', 'integer', 'min:3', 'max:60'],
            'health_check_interval_mins' => ['required', 'integer', 'min:5', 'max:1440'],
            'wp_block_user_management' => ['sometimes', 'boolean'],
        ]);

        foreach ($validated as $key => $val) {
            if ($key === 'wp_block_user_management') {
                SystemSetting::setValue('wp_block_user_management', (bool) $val ? '1' : '0', 'security', false, $actor->id);
                continue;
            }
            SystemSetting::setValue($key, $val, 'integration', false, $actor->id);
        }

        $this->audit->log('system', 'integration.settings_updated', 'Updated global WordPress integration & security parameters.', [
            'actor_id' => $actor->id,
            'metadata' => $validated,
        ], 'warning', 'success', $request);

        return back()->with('success', 'Integration security settings saved.');
    }

    /**
     * Save ShieldPass Shopify Partners App OAuth credentials (client_secret encrypted at rest).
     */
    public function updateShopifyApp(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('integrations.manage'), 403);

        $validated = $request->validate([
            'shopify_app_client_id' => ['nullable', 'string', 'max:190'],
            'shopify_app_client_secret' => ['nullable', 'string', 'max:255'],
            'clear_shopify_app_client_secret' => ['sometimes', 'boolean'],
            'shopify_app_scopes' => ['nullable', 'string', 'max:500'],
            'shopify_app_api_version' => ['nullable', 'string', 'max:32'],
        ]);

        SystemSetting::setValue('shopify_app_client_id', trim((string) ($validated['shopify_app_client_id'] ?? '')), 'shopify', false, $actor->id);

        if (! empty($validated['clear_shopify_app_client_secret'])) {
            SystemSetting::setValue('shopify_app_client_secret', '', 'shopify', true, $actor->id);
        } elseif (! empty($validated['shopify_app_client_secret'])) {
            SystemSetting::setValue('shopify_app_client_secret', trim((string) $validated['shopify_app_client_secret']), 'shopify', true, $actor->id);
        }

        $scopes = trim((string) ($validated['shopify_app_scopes'] ?? '')) ?: 'read_themes,read_content';
        $apiVersion = trim((string) ($validated['shopify_app_api_version'] ?? '')) ?: '2025-01';
        SystemSetting::setValue('shopify_app_scopes', $scopes, 'shopify', false, $actor->id);
        SystemSetting::setValue('shopify_app_api_version', $apiVersion, 'shopify', false, $actor->id);

        $this->audit->log('system', 'integrations.shopify_app_updated', 'Updated ShieldPass Shopify Partners App OAuth configuration.', [
            'actor_id' => $actor->id,
            'source' => 'shopify',
            'metadata' => ['scopes' => $scopes, 'api_version' => $apiVersion],
        ], 'warning', 'success', $request);

        return back()->with('success', 'Shopify App credentials saved. Merchants can now install ShieldPass Connect with 1-click OAuth.');
    }

    /**
     * Upload and publish a new ShieldPass Connect WordPress plugin update release (.zip).
     */
    public function storeRelease(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('integrations.manage'), 403);

        $validated = $request->validate([
            'version' => ['required', 'string', 'max:32', 'regex:/^[0-9]+\.[0-9]+(\.[0-9]+)?(-[A-Za-z0-9.]+)?$/', 'unique:plugin_releases,version'],
            'plugin_zip' => ['required', 'file', 'mimes:zip', 'max:20480'],
            'changelog' => ['required', 'string', 'max:5000'],
            'requires_wp' => ['required', 'string', 'max:16'],
            'tested_up_to' => ['required', 'string', 'max:16'],
            'requires_php' => ['required', 'string', 'max:16'],
            'activate_now' => ['boolean'],
        ]);

        $uploadedFile = $request->file('plugin_zip');
        $tempPath = $uploadedFile->getRealPath();

        // Validate ZIP integrity and confirm it contains the expected plugin entrypoint
        $zip = new ZipArchive();
        if ($zip->open($tempPath) !== true) {
            return back()->withErrors(['plugin_zip' => 'Uploaded file is not a valid ZIP archive.']);
        }

        $hasMainPluginFile = false;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = (string) $zip->getNameIndex($i);
            if ($entry === 'shieldpass-connect/shieldpass-connect.php') {
                $hasMainPluginFile = true;
                break;
            }
        }
        $zip->close();

        if (! $hasMainPluginFile) {
            return back()->withErrors([
                'plugin_zip' => 'ZIP archive must contain shieldpass-connect/shieldpass-connect.php as its top-level plugin folder.',
            ]);
        }

        $safeVersion = preg_replace('/[^0-9A-Za-z._-]/', '', $validated['version']);
        $relativePath = "plugins/releases/shieldpass-connect-{$safeVersion}.zip";
        $targetPath = storage_path('app/'.$relativePath);

        File::ensureDirectoryExists(dirname($targetPath));
        File::copy($tempPath, $targetPath);

        $activateNow = (bool) ($validated['activate_now'] ?? true);
        if ($activateNow) {
            PluginRelease::query()->where('is_active', true)->update(['is_active' => false]);
            File::copy($targetPath, config('shieldpass.plugin_zip_path'));
        }

        $release = PluginRelease::query()->create([
            'version' => $validated['version'],
            'file_path' => $relativePath,
            'file_size' => filesize($targetPath) ?: 0,
            'sha256' => hash_file('sha256', $targetPath),
            'changelog' => $validated['changelog'],
            'requires_wp' => $validated['requires_wp'],
            'tested_up_to' => $validated['tested_up_to'],
            'requires_php' => $validated['requires_php'],
            'is_active' => $activateNow,
            'uploaded_by' => $actor->id,
            'published_at' => now(),
        ]);

        $this->audit->log('system', 'plugin.release_published', "Published WordPress connector release v{$release->version}".($activateNow ? ' (active)' : ' (staged)').'.', [
            'actor_id' => $actor->id,
            'metadata' => [
                'version' => $release->version,
                'sha256' => $release->sha256,
                'is_active' => $activateNow,
            ],
        ], 'info', 'success', $request);

        return back()->with('success', "Plugin release v{$release->version} uploaded".($activateNow ? ' and set as the live update release for all connected WordPress sites.' : ' as a staged release.'));
    }

    public function activateRelease(Request $request, PluginRelease $release): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('integrations.manage'), 403);

        $sourcePath = $release->absoluteFilePath();
        if (! is_file($sourcePath)) {
            return back()->with('error', "Archive file for release v{$release->version} is missing on disk.");
        }

        PluginRelease::query()->where('is_active', true)->update(['is_active' => false]);
        $release->forceFill(['is_active' => true])->save();

        File::ensureDirectoryExists(dirname(config('shieldpass.plugin_zip_path')));
        File::copy($sourcePath, config('shieldpass.plugin_zip_path'));

        $this->audit->log('system', 'plugin.release_activated', "Activated WordPress connector release v{$release->version} as the current live release.", [
            'actor_id' => $actor->id,
            'metadata' => ['version' => $release->version],
        ], 'warning', 'success', $request);

        return back()->with('success', "Release v{$release->version} is now the active live release served to all connected WordPress websites.");
    }

    public function destroyRelease(Request $request, PluginRelease $release): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('integrations.manage'), 403);

        if ($release->is_active) {
            return back()->with('error', 'Cannot delete the currently active plugin release. Activate another release first.');
        }

        $version = $release->version;
        $path = $release->absoluteFilePath();
        if (is_file($path)) {
            File::delete($path);
        }

        $release->delete();

        $this->audit->log('system', 'plugin.release_deleted', "Deleted archived plugin release v{$version}.", [
            'actor_id' => $actor->id,
            'metadata' => ['version' => $version],
        ], 'warning', 'success', $request);

        return back()->with('warning', "Deleted plugin release v{$version}.");
    }

    public function downloadRelease(Request $request, PluginRelease $release): BinaryFileResponse|RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('integrations.manage'), 403);

        $path = $release->absoluteFilePath();
        if (! is_file($path)) {
            return back()->with('error', 'Plugin release archive not found on disk.');
        }

        $release->increment('download_count');

        return response()->download($path, "shieldpass-connect-{$release->version}.zip", [
            'Content-Type' => 'application/zip',
        ]);
    }

    public function downloadPlugin(Request $request): BinaryFileResponse|RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('integrations.manage'), 403);

        $active = PluginRelease::syncBundledReleaseIfNewer($actor->id);
        $bundledPath = (string) config('shieldpass.bundled_plugin_zip_path', resource_path('plugins/shieldpass-connect.zip'));
        $pluginPath = $active && is_file($active->absoluteFilePath())
            ? $active->absoluteFilePath()
            : (is_file($bundledPath) ? $bundledPath : config('shieldpass.plugin_zip_path'));

        if (! is_file($pluginPath)) {
            return back()->with('error', 'WordPress connector plugin archive has not been packaged yet. Run scripts/build-wp-plugin.sh.');
        }

        if ($active) {
            $active->increment('download_count');
        }

        $version = $active?->version ?? (string) config('shieldpass.plugin_version', '1.3.0');

        $this->audit->log('system', 'integration.plugin_downloaded', 'Downloaded ShieldPass Connect WordPress plugin archive.', [
            'actor_id' => $actor->id,
            'metadata' => ['version' => $version],
        ], 'info', 'success', $request);

        $downloadName = $version !== '' ? "shieldpass-connect-{$version}.zip" : 'shieldpass-connect.zip';

        return response()->download($pluginPath, $downloadName, [
            'Content-Type' => 'application/zip',
        ]);
    }

    public function rotateRegistrationKey(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('integrations.manage'), 403);

        $authorizer = $this->superAdminAuth->authorize($actor, $request, 'integration.registration_key_rotated');

        $newKey = 'sp_reg_'.bin2hex(random_bytes(24));
        SystemSetting::setValue('site_registration_key', $newKey, 'integration', true, $actor->id);

        $this->audit->log('security', 'integration.registration_key_rotated', 'Rotated Agency Site Registration Key for WordPress auto-connect.', [
            'actor_id' => $actor->id,
            'metadata' => ['authorized_by_id' => $authorizer->id],
        ], 'warning', 'success', $request);

        return back()->with('success', 'Agency Connection API Key rotated safely. Existing connected WordPress sites remain connected.');
    }

    private function registerBundledZip(string $sourceZip, ?int $userId): PluginRelease
    {
        $version = (string) config('shieldpass.plugin_version', '1.1.1');
        $zip = new ZipArchive();
        if ($zip->open($sourceZip) === true) {
            $mainFile = $zip->getFromName('shieldpass-connect/shieldpass-connect.php');
            if (is_string($mainFile) && preg_match('/^\s*\*\s*Version:\s*([0-9]+\.[0-9]+(?:\.[0-9]+)?)/m', $mainFile, $m)) {
                $version = $m[1];
            }
            $zip->close();
        }
        $relativePath = "plugins/releases/shieldpass-connect-{$version}.zip";
        $targetPath = storage_path('app/'.$relativePath);

        File::ensureDirectoryExists(dirname($targetPath));
        File::copy($sourceZip, $targetPath);

        return PluginRelease::query()->create([
            'version' => $version,
            'file_path' => $relativePath,
            'file_size' => filesize($targetPath) ?: 0,
            'sha256' => hash_file('sha256', $targetPath),
            'changelog' => "Initial production release of ShieldPass Connect:\n- Single-use signed one-click SSO authentication\n- Atomic DB-backed replay protection\n- Remote session revocation & offboarding\n- Built-in self-hosted plugin updater and full Connection & Activity settings dashboard",
            'requires_wp' => '6.0',
            'tested_up_to' => '6.7',
            'requires_php' => '7.4',
            'is_active' => true,
            'uploaded_by' => $userId,
            'published_at' => now(),
        ]);
    }
}
