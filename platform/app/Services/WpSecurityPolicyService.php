<?php

namespace App\Services;

use App\Models\Company;
use App\Models\SystemSetting;
use App\Models\Website;

class WpSecurityPolicyService
{
    /**
     * Default WordPress roles selected when password rotation is first enabled.
     *
     * @var array<int, string>
     */
    public const DEFAULT_ROTATION_ROLES = [
        'administrator',
        'editor',
        'author',
        'contributor',
    ];

    public const DEFAULT_ROTATION_INTERVAL_MINUTES = 60;
    public const DEFAULT_SESSION_TTL_MINUTES = 60;
    public const MAX_INTERVAL_MINUTES = 525600; // Up to 365 days (covers 6 months = 259,200 mins + custom)
    public const DEFAULT_BLOCK_LOGIN_TITLE = 'Direct WordPress Login Disabled';
    public const DEFAULT_BLOCK_LOGIN_MESSAGE = 'Direct WordPress login is disabled by ShieldPass security policy. Please sign in through the ShieldPass platform portal to access this website.';

    /**
     * @return array<string, string>
     */
    public function availableRoles(): array
    {
        return config('shieldpass.wp_roles', [
            'administrator' => 'Administrator',
            'shop_manager' => 'Shop Manager (WooCommerce)',
            'editor' => 'Editor',
            'author' => 'Author',
            'contributor' => 'Contributor',
            'subscriber' => 'Subscriber',
        ]);
    }

    /**
     * Sanitize an incoming list of WordPress role slugs against allowed roles.
     *
     * @param  array<int, mixed>|null  $roles
     * @return array<int, string>
     */
    public function sanitizeRoles(?array $roles, bool $fallbackToDefault = false): array
    {
        $validSlugs = array_keys($this->availableRoles());
        $clean = array_values(array_unique(array_filter(
            array_map(fn ($r) => strtolower(trim((string) $r)), is_array($roles) ? $roles : []),
            fn (string $slug) => in_array($slug, $validSlugs, true)
        )));

        if ($clean === [] && $fallbackToDefault) {
            return self::DEFAULT_ROTATION_ROLES;
        }

        return $clean;
    }

    /**
     * Read server-wide global WordPress password rotation & session destroyer settings.
     *
     * @return array{
     *   source: string,
     *   wp_password_rotation_enabled: bool,
     *   wp_password_rotation_roles: array<int, string>,
     *   wp_password_rotation_interval_minutes: int,
     *   wp_session_destroy_after_login: bool,
     *   wp_session_ttl_minutes: int
     * }
     */
    public function globalPolicy(): array
    {
        $rawRoles = SystemSetting::getValue('wp_password_rotation_roles');
        $decoded = is_string($rawRoles) && $rawRoles !== '' ? json_decode($rawRoles, true) : null;
        $roles = is_array($decoded)
            ? $this->sanitizeRoles($decoded, false)
            : self::DEFAULT_ROTATION_ROLES;

        return [
            'source' => 'global',
            'wp_password_rotation_enabled' => SystemSetting::getBool('wp_password_rotation_enabled', false),
            'wp_password_rotation_roles' => $roles,
            'wp_password_rotation_interval_minutes' => max(15, min(self::MAX_INTERVAL_MINUTES, SystemSetting::getInt('wp_password_rotation_interval_minutes', self::DEFAULT_ROTATION_INTERVAL_MINUTES))),
            'wp_session_destroy_after_login' => SystemSetting::getBool('wp_session_destroy_after_login', false),
            'wp_session_ttl_minutes' => max(5, min(self::MAX_INTERVAL_MINUTES, SystemSetting::getInt('wp_session_ttl_minutes', self::DEFAULT_SESSION_TTL_MINUTES))),
            'wp_block_login_page' => SystemSetting::getBool('wp_block_login_page', false),
            'wp_block_login_title' => trim((string) SystemSetting::getValue('wp_block_login_title', self::DEFAULT_BLOCK_LOGIN_TITLE)) ?: self::DEFAULT_BLOCK_LOGIN_TITLE,
            'wp_block_login_message' => trim((string) SystemSetting::getValue('wp_block_login_message', self::DEFAULT_BLOCK_LOGIN_MESSAGE)) ?: self::DEFAULT_BLOCK_LOGIN_MESSAGE,
            'wp_block_login_platform_url' => trim((string) SystemSetting::getValue('wp_block_login_platform_url', rtrim((string) config('app.url'), '/'))) ?: rtrim((string) config('app.url'), '/'),
            'wp_block_user_management' => SystemSetting::getBool('wp_block_user_management', true),
        ];
    }

    /**
     * Save global WordPress password rotation, session destroyer, wp-login.php block, and WP user management lock settings.
     *
     * @param  array<string, mixed>  $data
     */
    public function saveGlobalPolicy(array $data, ?int $actorId = null): void
    {
        $rotationEnabled = (bool) ($data['wp_password_rotation_enabled'] ?? false);
        $roles = $this->sanitizeRoles($data['wp_password_rotation_roles'] ?? [], false);
        $interval = max(15, min(self::MAX_INTERVAL_MINUTES, (int) ($data['wp_password_rotation_interval_minutes'] ?? self::DEFAULT_ROTATION_INTERVAL_MINUTES)));
        $sessionDestroy = (bool) ($data['wp_session_destroy_after_login'] ?? false);
        $sessionTtl = max(5, min(self::MAX_INTERVAL_MINUTES, (int) ($data['wp_session_ttl_minutes'] ?? self::DEFAULT_SESSION_TTL_MINUTES)));
        $blockLogin = (bool) ($data['wp_block_login_page'] ?? false);
        $blockTitle = trim((string) ($data['wp_block_login_title'] ?? ''));
        $blockMessage = trim((string) ($data['wp_block_login_message'] ?? ''));
        $blockPlatformUrl = trim((string) ($data['wp_block_login_platform_url'] ?? ''));
        $blockWpUserMgmt = array_key_exists('wp_block_user_management', $data)
            ? (bool) $data['wp_block_user_management']
            : SystemSetting::getBool('wp_block_user_management', true);

        SystemSetting::setValue('wp_password_rotation_enabled', $rotationEnabled ? '1' : '0', 'security', false, $actorId);
        SystemSetting::setValue('wp_password_rotation_roles', json_encode($roles, JSON_THROW_ON_ERROR), 'security', false, $actorId);
        SystemSetting::setValue('wp_password_rotation_interval_minutes', (string) $interval, 'security', false, $actorId);
        SystemSetting::setValue('wp_session_destroy_after_login', $sessionDestroy ? '1' : '0', 'security', false, $actorId);
        SystemSetting::setValue('wp_session_ttl_minutes', (string) $sessionTtl, 'security', false, $actorId);
        SystemSetting::setValue('wp_block_login_page', $blockLogin ? '1' : '0', 'security', false, $actorId);
        SystemSetting::setValue('wp_block_login_title', $blockTitle !== '' ? mb_substr($blockTitle, 0, 160) : self::DEFAULT_BLOCK_LOGIN_TITLE, 'security', false, $actorId);
        SystemSetting::setValue('wp_block_login_message', $blockMessage !== '' ? mb_substr($blockMessage, 0, 500) : self::DEFAULT_BLOCK_LOGIN_MESSAGE, 'security', false, $actorId);
        SystemSetting::setValue('wp_block_login_platform_url', $blockPlatformUrl !== '' ? mb_substr($blockPlatformUrl, 0, 255) : rtrim((string) config('app.url'), '/'), 'security', false, $actorId);
        SystemSetting::setValue('wp_block_user_management', $blockWpUserMgmt ? '1' : '0', 'security', false, $actorId);
    }

    /**
     * Return a company's stored override configuration (falling back to global defaults for initial UI values).
     *
     * @return array<string, mixed>
     */
    public function companySettingsForUi(Company $company): array
    {
        $global = $this->globalPolicy();
        $roles = is_array($company->wp_password_rotation_roles)
            ? $this->sanitizeRoles($company->wp_password_rotation_roles, false)
            : $global['wp_password_rotation_roles'];

        return [
            'wp_policy_override' => (bool) $company->wp_policy_override,
            'wp_password_rotation_enabled' => (bool) $company->wp_password_rotation_enabled,
            'wp_password_rotation_roles' => $roles,
            'wp_password_rotation_interval_minutes' => max(15, min(self::MAX_INTERVAL_MINUTES, (int) ($company->wp_password_rotation_interval_minutes ?: $global['wp_password_rotation_interval_minutes']))),
            'wp_session_destroy_after_login' => (bool) $company->wp_session_destroy_after_login,
            'wp_session_ttl_minutes' => max(5, min(self::MAX_INTERVAL_MINUTES, (int) ($company->wp_session_ttl_minutes ?: $global['wp_session_ttl_minutes']))),
            'wp_block_login_page' => (bool) $company->wp_block_login_page,
            'wp_block_login_title' => trim((string) ($company->wp_block_login_title ?: $global['wp_block_login_title'])),
            'wp_block_login_message' => trim((string) ($company->wp_block_login_message ?: $global['wp_block_login_message'])),
            'wp_block_login_platform_url' => trim((string) ($company->wp_block_login_platform_url ?: $global['wp_block_login_platform_url'])),
            'wp_block_user_management' => $company->wp_block_user_management !== null
                ? (bool) $company->wp_block_user_management
                : (bool) $global['wp_block_user_management'],
        ];
    }

    /**
     * Resolve the effective WordPress security policy for a company (Company Override > Global Settings).
     *
     * @return array<string, mixed>
     */
    public function effectivePolicyForCompany(?Company $company): array
    {
        $global = $this->globalPolicy();

        if (! $company || ! $company->wp_policy_override) {
            return $global;
        }

        $roles = is_array($company->wp_password_rotation_roles)
            ? $this->sanitizeRoles($company->wp_password_rotation_roles, false)
            : [];

        return [
            'source' => 'company',
            'wp_password_rotation_enabled' => (bool) $company->wp_password_rotation_enabled,
            'wp_password_rotation_roles' => $roles,
            'wp_password_rotation_interval_minutes' => max(15, min(self::MAX_INTERVAL_MINUTES, (int) ($company->wp_password_rotation_interval_minutes ?: self::DEFAULT_ROTATION_INTERVAL_MINUTES))),
            'wp_session_destroy_after_login' => (bool) $company->wp_session_destroy_after_login,
            'wp_session_ttl_minutes' => max(5, min(self::MAX_INTERVAL_MINUTES, (int) ($company->wp_session_ttl_minutes ?: self::DEFAULT_SESSION_TTL_MINUTES))),
            'wp_block_login_page' => (bool) $company->wp_block_login_page,
            'wp_block_login_title' => trim((string) ($company->wp_block_login_title ?: self::DEFAULT_BLOCK_LOGIN_TITLE)),
            'wp_block_login_message' => trim((string) ($company->wp_block_login_message ?: self::DEFAULT_BLOCK_LOGIN_MESSAGE)),
            'wp_block_login_platform_url' => trim((string) ($company->wp_block_login_platform_url ?: rtrim((string) config('app.url'), '/'))),
            'wp_block_user_management' => $company->wp_block_user_management !== null
                ? (bool) $company->wp_block_user_management
                : (bool) $global['wp_block_user_management'],
        ];
    }

    /**
     * Resolve the effective WordPress security policy for a given client website.
     *
     * @return array<string, mixed>
     */
    public function effectivePolicyForWebsite(Website $website): array
    {
        $company = $website->relationLoaded('company')
            ? $website->company
            : ($website->company_id ? Company::query()->find($website->company_id) : null);

        return $this->effectivePolicyForCompany($company);
    }

    /**
     * Format the policy payload synced to the WordPress connector plugin.
     *
     * @return array<string, mixed>
     */
    public function toPluginPayload(Website $website): array
    {
        $policy = $this->effectivePolicyForWebsite($website);

        return [
            'source' => $policy['source'],
            'password_rotation_enabled' => $policy['wp_password_rotation_enabled'],
            'password_rotation_roles' => $policy['wp_password_rotation_roles'],
            'password_rotation_interval_minutes' => $policy['wp_password_rotation_interval_minutes'],
            'session_destroy_after_login' => $policy['wp_session_destroy_after_login'],
            'session_ttl_minutes' => $policy['wp_session_ttl_minutes'],
            'block_wp_login_page' => (bool) ($policy['wp_block_login_page'] ?? false),
            'block_wp_login_title' => (string) ($policy['wp_block_login_title'] ?: self::DEFAULT_BLOCK_LOGIN_TITLE),
            'block_wp_login_message' => (string) ($policy['wp_block_login_message'] ?: self::DEFAULT_BLOCK_LOGIN_MESSAGE),
            'block_wp_login_platform_url' => (string) ($policy['wp_block_login_platform_url'] ?: rtrim((string) config('app.url'), '/')),
            'block_wp_user_management' => (bool) ($policy['wp_block_user_management'] ?? true),
        ];
    }
}
