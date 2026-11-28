<?php

namespace App\Models;

use App\Services\WordPressPluginArchive;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\File;
use ZipArchive;

class PluginRelease extends Model
{
    protected $fillable = [
        'version',
        'file_path',
        'file_size',
        'sha256',
        'changelog',
        'requires_wp',
        'tested_up_to',
        'requires_php',
        'is_active',
        'download_count',
        'uploaded_by',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'is_active' => 'boolean',
            'download_count' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function absoluteFilePath(): string
    {
        if (str_starts_with($this->file_path, '/')) {
            return $this->file_path;
        }

        return storage_path('app/'.ltrim($this->file_path, '/'));
    }

    public static function currentActive(): ?self
    {
        return static::query()->where('is_active', true)->latest('published_at')->first();
    }

    /**
     * Curated release notes for bundled platform releases of ShieldPax Connect.
     */
    public static function bundledChangelogFor(string $version): string
    {
        $catalog = [
            '1.3.5' => "Bundled platform release v1.3.5 of ShieldPax Connect:\n- Move manual website sync to the ShieldPax Client Websites page.",
            '1.3.4' => "Bundled platform release v1.3.4 of ShieldPax Connect:\n- Add a native WordPress recovery sign-in for manually enrolled local accounts.\n- Keep their vault passwords valid through connector outages.",
            '1.3.3' => "Bundled platform release v1.3.3 of ShieldPax Connect:\n- Install under the ShieldPax folder.\n- Run connection diagnostics and full sync with progress.\n- Style the WordPress login and recovery screens.",
            '1.3.2' => "Bundled platform release v1.3.2 of ShieldPax Connect:\n- Update the product name, logo and download filename to ShieldPax.\n- Keep the registered WordPress plugin path for in-place upgrades.",
            '1.3.0' => implode("\n", [
                'Production release v1.3.0 of ShieldPax Connect (full ShieldPax rebrand):',
                '- Rebranded plugin folder, main file (shieldpass-connect/shieldpass-connect.php), classes, REST namespace (/wp-json/shieldpass/v1/), HMAC headers (X-ShieldPass-*), and API keys (sp_api_*)',
                '- Full ShieldPax visual brand identity across WordPress Plugins, Settings → ShieldPax Connect, Direct wp-login.php Shield, and native WP Auto-Update details',
                '- Enforced WordPress User Creation, Editing & Customization Lock across WP Admin & REST API with ShieldPax-authorized provisioning bypass',
                '- Extended Password Rotation & Ephemeral Session timers (1 hr up to 6 months & custom intervals)',
                '- Encrypted WordPress password vault sync & single-use HMAC-SHA256 one-click SSO authentication',
            ]),
            '1.2.6' => implode("\n", [
                'Production release v1.2.6 of ShieldPax Connect:',
                '- Full ShieldPax visual brand identity: interlocking S-Shield icon across WordPress Plugins, Settings → ShieldPax Connect, and native WP Auto-Update details',
                '- Branded Direct wp-login.php Shield page featuring the crisp ShieldPax vector mark, custom title, custom message, and portal return button',
                '- Enforced WordPress User Creation, Editing & Customization Lock across WP Admin & REST API with ShieldPax-authorized provisioning bypass',
                '- Extended Password Rotation & Ephemeral Session timers (1 hr up to 6 months & custom intervals)',
            ]),
            '1.2.5' => implode("\n", [
                "Bundled platform release v1.2.5 of ShieldPax Connect:",
                "- Enforced WordPress User Creation, Editing & Customization Lock (blocks creating, editing, promoting, deleting WP users in WP Admin & REST API when enabled globally or per company)",
                "- Expanded Password Rotation and Ephemeral Session timers up to 6 months & custom intervals (up to 365 days)",
                "- Customizable Blocked Page Title, Message & ShieldPax Portal Link on Direct wp-login.php Login Shield",
                "- Remote WordPress Role Account Provisioning (/wp-json/shieldpass/v1/provision-user) with automatic bypass of local WP user lock for ShieldPax-authorized operations",
                "- Encrypted WordPress password vault sync & single-use HMAC-SHA256 one-click SSO authentication",
            ]),
            '1.2.4' => implode("\n", [
                "Bundled platform release v1.2.4 of ShieldPax Connect:",
                "- Added customizable Blocked Page Title support for the Direct wp-login.php Login Shield (synced from Global System Settings and Company Overrides)",
                "- Direct wp-login.php Login Shield with custom title, custom message, and clickable ShieldPax portal link",
                "- Remote WordPress Role Account Provisioning (/wp-json/shieldpass/v1/provision-user) + automatic on-login managed user creation when a requested role does not yet exist on the site",
                "- Scheduled WordPress password rotation & ephemeral single-use login session destroyer",
                "- Encrypted WordPress password vault sync & on-demand password rotation for authorized administrators",
                "- Single-use HMAC-SHA256 one-click SSO authentication with instant remote session revocation",
            ]),
            '1.2.3' => implode("\n", [
                "Bundled platform release v1.2.3 of ShieldPax Connect:",
                "- Direct wp-login.php Login Shield with customizable message and clickable ShieldPax portal link (Global & Company override)",
                "- Remote WordPress Role Account Provisioning (/wp-json/shieldpass/v1/provision-user) + automatic on-login managed user creation when a requested role does not yet exist on the site",
                "- Scheduled WordPress password rotation & ephemeral single-use login session destroyer",
                "- Encrypted WordPress password vault sync & on-demand password rotation for authorized administrators",
                "- Single-use HMAC-SHA256 one-click SSO authentication with instant remote session revocation",
            ]),
        ];

        return $catalog[$version] ?? implode("\n", [
            "Bundled platform release v{$version} of ShieldPax Connect:",
            "- Single-use signed one-click SSO authentication",
            "- Direct wp-login.php Login Shield with custom portal redirect",
            "- Remote WordPress role user provisioning & instant revocation",
            "- Scheduled WordPress password rotation & ephemeral session destroyer",
        ]);
    }

    /**
     * Resolve the newest bundled WordPress plugin ZIP inside Laravel (resources/plugins or storage/app/plugins).
     *
     * @return array{path: string, version: string, sha256: string}|null
     */
    public static function resolveBundledArchive(): ?array
    {
        if (! class_exists(ZipArchive::class)) {
            return null;
        }

        $defaultStoragePath = storage_path('app/plugins/shieldpax-connect.zip');
        $configuredStoragePath = (string) config('shieldpax.plugin_zip_path', $defaultStoragePath);
        $bundledResourcePath = (string) config('shieldpax.bundled_plugin_zip_path', resource_path('plugins/shieldpax-connect.zip'));

        // If an admin or test explicitly overrides plugin_zip_path to a non-default location, respect only that path.
        $candidates = $configuredStoragePath !== '' && $configuredStoragePath !== $defaultStoragePath
            ? [$configuredStoragePath]
            : array_values(array_unique(array_filter([$bundledResourcePath, $configuredStoragePath])));

        $best = null;
        foreach ($candidates as $path) {
            if (! is_file($path)) {
                continue;
            }
            $version = WordPressPluginArchive::version($path);
            if (! $version) {
                continue;
            }

            if ($best === null || version_compare($version, $best['version'], '>')) {
                $best = [
                    'path' => $path,
                    'version' => $version,
                    'sha256' => (string) hash_file('sha256', $path),
                ];
            }
        }

        return $best;
    }

    /**
     * Automatically register and activate the bundled WordPress plugin archive shipped inside Laravel
     * (resources/plugins/shieldpax-connect.zip or storage/app/plugins/shieldpax-connect.zip)
     * whenever it contains a newer version OR an updated bundled build of the current version — zero manual upload required.
     */
    public static function syncBundledReleaseIfNewer(?int $actorId = null): ?self
    {
        $bundled = self::resolveBundledArchive();
        if ($bundled === null) {
            return static::currentActive();
        }

        $sourceZip = $bundled['path'];
        $bundledVersion = $bundled['version'];
        $bundledHash = $bundled['sha256'];

        // Keep storage/app/plugins/shieldpax-connect.zip mirrored with the bundled resources ZIP
        $storageMirror = (string) config('shieldpax.plugin_zip_path');
        if ($storageMirror !== '' && realpath($sourceZip) !== realpath($storageMirror)) {
            if (! is_file($storageMirror) || hash_file('sha256', $storageMirror) !== $bundledHash) {
                File::ensureDirectoryExists(dirname($storageMirror));
                File::copy($sourceZip, $storageMirror);
            }
        }

        $relativePath = "plugins/releases/shieldpax-connect-{$bundledVersion}.zip";
        $targetPath = storage_path('app/'.$relativePath);

        $existingSame = static::query()->where('version', $bundledVersion)->first();
        if ($existingSame !== null) {
            // If the bundled ZIP file itself was refreshed or missing on disk, silently sync the file & metadata
            $fileMissing = ! is_file($existingSame->absoluteFilePath());
            $hashChanged = $existingSame->sha256 !== $bundledHash && str_starts_with((string) $existingSame->changelog, 'Bundled platform release');
            if ($fileMissing || $hashChanged) {
                File::ensureDirectoryExists(dirname($targetPath));
                File::copy($sourceZip, $targetPath);
                $existingSame->forceFill([
                    'file_path' => $relativePath,
                    'file_size' => filesize($targetPath) ?: 0,
                    'sha256' => $bundledHash,
                    'changelog' => self::bundledChangelogFor($bundledVersion),
                ])->save();
            }

            $active = static::currentActive();
            if ($active === null) {
                $existingSame->forceFill(['is_active' => true])->save();

                return $existingSame->fresh();
            }

            return $active;
        }

        $active = static::currentActive();
        if ($active && version_compare($bundledVersion, $active->version, '<=')) {
            return $active;
        }

        File::ensureDirectoryExists(dirname($targetPath));
        File::copy($sourceZip, $targetPath);

        static::query()->where('is_active', true)->update(['is_active' => false]);

        return static::query()->create([
            'version' => $bundledVersion,
            'file_path' => $relativePath,
            'file_size' => filesize($targetPath) ?: 0,
            'sha256' => $bundledHash,
            'changelog' => self::bundledChangelogFor($bundledVersion),
            'requires_wp' => '6.0',
            'tested_up_to' => '6.7',
            'requires_php' => '7.4',
            'is_active' => true,
            'uploaded_by' => $actorId,
            'published_at' => now(),
        ]);
    }
}
