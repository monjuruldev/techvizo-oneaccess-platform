<?php

namespace App\Services;

use App\Models\SystemSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BrandingService
{
    public const SLOT_ICON = 'icon';

    public const SLOT_LOGO_LIGHT = 'logo_light';

    public const SLOT_LOGO_DARK = 'logo_dark';

    public const SLOTS = [
        self::SLOT_ICON,
        self::SLOT_LOGO_LIGHT,
        self::SLOT_LOGO_DARK,
    ];

    /**
     * Setting keys mapping each slot to its relative storage path + version hash.
     *
     * @return array<string, array{path_key: string, ver_key: string, default_url: string}>
     */
    public function slotMap(): array
    {
        return [
            self::SLOT_ICON => [
                'path_key' => 'brand_icon_path',
                'ver_key' => 'brand_icon_ver',
                'default_url' => '/brand/shieldpax-icon.svg',
            ],
            self::SLOT_LOGO_LIGHT => [
                'path_key' => 'brand_logo_light_path',
                'ver_key' => 'brand_logo_light_ver',
                'default_url' => '/brand/shieldpax-logo-light.svg',
            ],
            self::SLOT_LOGO_DARK => [
                'path_key' => 'brand_logo_dark_path',
                'ver_key' => 'brand_logo_dark_ver',
                'default_url' => '/brand/shieldpax-logo-dark.svg',
            ],
        ];
    }

    public function platformName(): string
    {
        $fallback = (string) config('shieldpax.platform_name', 'ShieldPax') ?: 'ShieldPax';
        try {
            if (! Schema::hasTable('system_settings')) {
                return $fallback;
            }

            $val = trim((string) SystemSetting::getValue('platform_name', $fallback));

            return $val !== '' ? $val : $fallback;
        } catch (\Throwable) {
            return $fallback;
        }
    }

    public function organisationName(): string
    {
        $fallback = $this->platformName();
        try {
            if (! Schema::hasTable('system_settings')) {
                return $fallback;
            }

            $val = trim((string) SystemSetting::getValue('organisation_name', $fallback));

            return $val !== '' ? $val : $fallback;
        } catch (\Throwable) {
            return $fallback;
        }
    }

    public function tagline(): string
    {
        $fallback = 'Zero-Password SSO Control Plane';
        try {
            if (! Schema::hasTable('system_settings')) {
                return $fallback;
            }

            $val = trim((string) SystemSetting::getValue('brand_tagline', $fallback));

            return $val !== '' ? $val : $fallback;
        } catch (\Throwable) {
            return $fallback;
        }
    }

    public function useTextLogo(): bool
    {
        try {
            if (! Schema::hasTable('system_settings')) {
                return false;
            }

            return SystemSetting::getBool('use_text_logo', false);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Split a multi-word or CamelCase brand name into primary + sky-accented tail segments
     * so text-only lockups mirror the dual-tone vector logo (e.g. "Shield" + "Pax").
     *
     * @return array{primary: string, accent: string}
     */
    public static function splitWordmark(string $name): array
    {
        $clean = trim($name) !== '' ? trim($name) : 'ShieldPax';

        if (str_contains($clean, ' ')) {
            $pos = strrpos($clean, ' ');
            if ($pos !== false && $pos > 0) {
                return [
                    'primary' => substr($clean, 0, $pos + 1),
                    'accent' => substr($clean, $pos + 1),
                ];
            }
        }

        if (preg_match('/^(.+?)([A-Z][a-z0-9]+)$/u', $clean, $matches)) {
            return [
                'primary' => $matches[1],
                'accent' => $matches[2],
            ];
        }

        return [
            'primary' => $clean,
            'accent' => '',
        ];
    }

    /**
     * Resolve full branding payload for Inertia shared props and Blade views.
     *
     * @return array<string, mixed>
     */
    public function resolve(): array
    {
        $platformName = $this->platformName();
        $organisationName = $this->organisationName();
        $tagline = $this->tagline();
        $useTextLogo = $this->useTextLogo();
        $split = self::splitWordmark($platformName);

        $customIcon = $this->activeCustomAssetUrl(self::SLOT_ICON);
        $customLogoLight = $this->activeCustomAssetUrl(self::SLOT_LOGO_LIGHT);
        $customLogoDark = $this->activeCustomAssetUrl(self::SLOT_LOGO_DARK);

        $isShieldPax = strtolower(trim($platformName)) === 'shieldpax';
        $defaultIconUrl = $this->baseUrl('/brand/shieldpax-icon.svg');
        $defaultFaviconUrl = $isShieldPax ? $defaultIconUrl : $this->baseUrl('/favicon.svg');
        $defaultLogoLightUrl = $this->baseUrl('/brand/shieldpax-logo-light.svg');
        $defaultLogoDarkUrl = $this->baseUrl('/brand/shieldpax-logo-dark.svg');
        $iconMime = $this->assetMimeType(self::SLOT_ICON, 'image/svg+xml');
        $emailIconUrl = ($customIcon !== null && $iconMime !== 'image/svg+xml')
            ? url($customIcon)
            : $this->versionedPublicAssetUrl('/brand/shieldpax-icon-email.png');

        return [
            'platform_name' => $platformName,
            'organisation_name' => $organisationName,
            'tagline' => $tagline,
            'use_text_logo' => $useTextLogo,
            'wordmark_primary' => $split['primary'],
            'wordmark_accent' => $split['accent'],
            'has_custom_icon' => $customIcon !== null,
            'has_custom_logo_light' => $customLogoLight !== null,
            'has_custom_logo_dark' => $customLogoDark !== null,
            'has_builtin_lockup' => ! $useTextLogo && $isShieldPax,
            'icon_url' => $customIcon ?? $defaultIconUrl,
            'favicon_url' => $customIcon ?? $defaultFaviconUrl,
            'favicon_mime' => $iconMime,
            'apple_touch_url' => $customIcon ?? ($isShieldPax ? $this->baseUrl('/brand/shieldpax-icon-256.png') : $this->baseUrl('/apple-touch-icon.png')),
            'logo_light_url' => $customLogoLight ?? $defaultLogoLightUrl,
            'logo_dark_url' => $customLogoDark ?? $customLogoLight ?? $defaultLogoDarkUrl,
            'raw_logo_dark_url' => $customLogoDark ?? $defaultLogoDarkUrl,
            'email_logo_light_url' => url($customLogoLight ?? $customLogoDark ?? '/brand/shieldpax-logo-light.png'),
            'email_logo_dark_url' => url($customLogoDark ?? $customLogoLight ?? '/brand/shieldpax-logo-dark.png'),
            'email_icon_url' => $emailIconUrl,
        ];
    }

    private function versionedPublicAssetUrl(string $relativePath): string
    {
        $clean = '/'.ltrim($relativePath, '/');
        $fullPath = public_path(ltrim($relativePath, '/'));
        $hash = is_file($fullPath) ? substr((string) @md5_file($fullPath), 0, 8) : '1';

        return url($clean.'?v='.$hash);
    }

    /**
     * Dynamic branding payload sent to connected WordPress / Laravel / Magento plugins & connectors.
     *
     * @return array<string, string>
     */
    public function connectorBranding(): array
    {
        $b = $this->resolve();
        $useTextLogo = ! empty($b['use_text_logo']);
        $useBuiltinAsset = ! $useTextLogo && strtolower(trim((string) $b['platform_name'])) === 'shieldpax';

        return [
            'platform_name' => $b['platform_name'],
            'organisation_name' => $b['organisation_name'],
            'brand_tagline' => $b['tagline'],
            'use_text_logo' => $useTextLogo ? '1' : '0',
            'platform_logo_url' => (! $useTextLogo && ($b['has_custom_logo_light'] || $b['has_custom_logo_dark'] || $useBuiltinAsset))
                ? url($b['has_custom_logo_light'] || ! $b['has_custom_logo_dark'] ? $b['logo_light_url'] : $b['logo_dark_url'])
                : '',
            'platform_logo_dark_url' => (! $useTextLogo && ($b['has_custom_logo_dark'] || $b['has_custom_logo_light'] || $useBuiltinAsset))
                ? url($b['logo_dark_url'])
                : '',
            'platform_icon_url' => ($useTextLogo || $b['has_custom_icon'] || $useBuiltinAsset) ? url($b['icon_url']) : '',
        ];
    }

    /**
     * Store an uploaded custom logo or icon inside storage/app/brand/ (cPanel-safe without public/storage symlinks).
     *
     * @return array{url: string, version: string}
     */
    public function storeAsset(string $slot, UploadedFile $file, ?int $actorId = null): array
    {
        $slots = $this->slotMap();
        if (! isset($slots[$slot])) {
            throw new \InvalidArgumentException("Unsupported branding asset slot [{$slot}].");
        }

        $mime = strtolower((string) ($file->getMimeType() ?: $file->getClientMimeType()));
        $origExt = strtolower((string) $file->getClientOriginalExtension());
        $guessedExt = strtolower((string) $file->extension());
        $rawExt = $origExt !== '' ? $origExt : $guessedExt;
        $isSvg = $rawExt === 'svg' || str_contains($mime, 'svg');

        if ($isSvg) {
            $contents = (string) file_get_contents($file->getRealPath());
            if (! str_contains(strtolower($contents), '<svg') || preg_match('/<\s*script\b|on[a-z]+\s*=|javascript:/i', $contents)) {
                throw new \InvalidArgumentException('Uploaded SVG contains disallowed script or event attributes.');
            }
            $ext = 'svg';
        } elseif (in_array($rawExt, ['png', 'jpg', 'jpeg', 'webp', 'ico'], true)) {
            $ext = $rawExt === 'jpeg' ? 'jpg' : $rawExt;
        } elseif (in_array($guessedExt, ['png', 'jpg', 'jpeg', 'webp', 'ico'], true)) {
            $ext = $guessedExt === 'jpeg' ? 'jpg' : $guessedExt;
        } else {
            throw new \InvalidArgumentException('Unsupported image format. Upload PNG, JPG, WebP, SVG, or ICO.');
        }

        $dir = storage_path('app/brand');
        File::ensureDirectoryExists($dir);

        $filename = $slot.'_'.Str::lower(Str::random(12)).'.'.$ext;
        $relativePath = 'brand/'.$filename;
        $file->move($dir, $filename);

        $meta = $slots[$slot];
        $oldPath = (string) SystemSetting::getValue($meta['path_key'], '');
        $version = substr(sha1($filename.'|'.microtime(true)), 0, 10);

        SystemSetting::setValue($meta['path_key'], $relativePath, 'system', false, $actorId);
        SystemSetting::setValue($meta['ver_key'], $version, 'system', false, $actorId);

        $this->deleteStoredFile($oldPath);

        return [
            'url' => $this->baseUrl("/brand/asset/{$slot}?v={$version}"),
            'version' => $version,
        ];
    }

    public function deleteAsset(string $slot, ?int $actorId = null): bool
    {
        $slots = $this->slotMap();
        if (! isset($slots[$slot])) {
            return false;
        }

        $meta = $slots[$slot];
        $oldPath = (string) SystemSetting::getValue($meta['path_key'], '');
        $this->deleteStoredFile($oldPath);

        SystemSetting::setValue($meta['path_key'], '', 'system', false, $actorId);
        SystemSetting::setValue($meta['ver_key'], '', 'system', false, $actorId);

        return true;
    }

    /**
     * Serve a custom branding asset directly from storage/app/brand/ with strict path-traversal & SVG CSP protection.
     */
    public function serveAsset(string $slot): BinaryFileResponse
    {
        $slots = $this->slotMap();
        if (! isset($slots[$slot])) {
            abort(404);
        }

        $relativePath = '';
        try {
            if (Schema::hasTable('system_settings')) {
                $relativePath = (string) SystemSetting::getValue($slots[$slot]['path_key'], '');
            }
        } catch (\Throwable) {
            $relativePath = '';
        }

        $brandRoot = realpath(storage_path('app/brand'));
        $target = $relativePath !== '' ? realpath(storage_path('app/'.ltrim($relativePath, '/'))) : false;

        if (! $brandRoot || ! $target || ! str_starts_with($target, $brandRoot.DIRECTORY_SEPARATOR) || ! is_file($target)) {
            abort(404);
        }

        $headers = [
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if (strtolower(pathinfo($target, PATHINFO_EXTENSION)) === 'svg') {
            $headers['Content-Type'] = 'image/svg+xml; charset=utf-8';
            $headers['Content-Security-Policy'] = "default-src 'none'; img-src data:; style-src 'unsafe-inline'; sandbox";
        }

        return response()->file($target, $headers);
    }

    private function activeCustomAssetUrl(string $slot): ?string
    {
        try {
            if (! Schema::hasTable('system_settings')) {
                return null;
            }

            $slots = $this->slotMap();
            if (! isset($slots[$slot])) {
                return null;
            }

            $relativePath = (string) SystemSetting::getValue($slots[$slot]['path_key'], '');
            if ($relativePath === '') {
                return null;
            }

            $brandRoot = realpath(storage_path('app/brand'));
            $target = realpath(storage_path('app/'.ltrim($relativePath, '/')));
            if (! $brandRoot || ! $target || ! str_starts_with($target, $brandRoot.DIRECTORY_SEPARATOR) || ! is_file($target)) {
                return null;
            }

            $ver = (string) SystemSetting::getValue($slots[$slot]['ver_key'], substr(md5($relativePath), 0, 8));

            return $this->baseUrl("/brand/asset/{$slot}?v=".rawurlencode($ver));
        } catch (\Throwable) {
            return null;
        }
    }

    private function assetMimeType(string $slot, string $default): string
    {
        try {
            $slots = $this->slotMap();
            if (! isset($slots[$slot]) || ! Schema::hasTable('system_settings')) {
                return $default;
            }

            $relativePath = (string) SystemSetting::getValue($slots[$slot]['path_key'], '');
            if ($relativePath === '') {
                return $default;
            }

            return match (strtolower(pathinfo($relativePath, PATHINFO_EXTENSION))) {
                'png' => 'image/png',
                'jpg', 'jpeg' => 'image/jpeg',
                'webp' => 'image/webp',
                'ico' => 'image/x-icon',
                'svg' => 'image/svg+xml',
                default => $default,
            };
        } catch (\Throwable) {
            return $default;
        }
    }

    private function baseUrl(string $path): string
    {
        $base = '';
        try {
            if (app()->bound('request')) {
                $base = rtrim((string) request()->getBasePath(), '/');
            }
        } catch (\Throwable) {
            $base = '';
        }

        return $base.'/'.ltrim($path, '/');
    }

    private function deleteStoredFile(?string $relativePath): void
    {
        if (! $relativePath) {
            return;
        }

        $brandRoot = realpath(storage_path('app/brand'));
        $target = realpath(storage_path('app/'.ltrim($relativePath, '/')));
        if ($brandRoot && $target && str_starts_with($target, $brandRoot.DIRECTORY_SEPARATOR) && is_file($target)) {
            @unlink($target);
        }
    }
}
