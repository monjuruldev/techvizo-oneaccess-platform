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

    /**
     * @return array<string, string>
     */
    public function availableRoles(): array
    {
        return config('oneaccess.wp_roles', [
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
            'wp_password_rotation_interval_minutes' => max(15, min(10080, SystemSetting::getInt('wp_password_rotation_interval_minutes', self::DEFAULT_ROTATION_INTERVAL_MINUTES))),
            'wp_session_destroy_after_login' => SystemSetting::getBool('wp_session_destroy_after_login', false),
            'wp_session_ttl_minutes' => max(5, min(1440, SystemSetting::getInt('wp_session_ttl_minutes', self::DEFAULT_SESSION_TTL_MINUTES))),
        ];
    }

    /**
     * Save global WordPress password rotation & session destroyer settings.
     *
     * @param  array<string, mixed>  $data
     */
    public function saveGlobalPolicy(array $data, ?int $actorId = null): void
    {
        $rotationEnabled = (bool) ($data['wp_password_rotation_enabled'] ?? false);
        $roles = $this->sanitizeRoles($data['wp_password_rotation_roles'] ?? [], false);
        $interval = max(15, min(10080, (int) ($data['wp_password_rotation_interval_minutes'] ?? self::DEFAULT_ROTATION_INTERVAL_MINUTES)));
        $sessionDestroy = (bool) ($data['wp_session_destroy_after_login'] ?? false);
        $sessionTtl = max(5, min(1440, (int) ($data['wp_session_ttl_minutes'] ?? self::DEFAULT_SESSION_TTL_MINUTES)));

        SystemSetting::setValue('wp_password_rotation_enabled', $rotationEnabled ? '1' : '0', 'security', false, $actorId);
        SystemSetting::setValue('wp_password_rotation_roles', json_encode($roles, JSON_THROW_ON_ERROR), 'security', false, $actorId);
        SystemSetting::setValue('wp_password_rotation_interval_minutes', (string) $interval, 'security', false, $actorId);
        SystemSetting::setValue('wp_session_destroy_after_login', $sessionDestroy ? '1' : '0', 'security', false, $actorId);
        SystemSetting::setValue('wp_session_ttl_minutes', (string) $sessionTtl, 'security', false, $actorId);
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
            'wp_password_rotation_interval_minutes' => max(15, min(10080, (int) ($company->wp_password_rotation_interval_minutes ?: $global['wp_password_rotation_interval_minutes']))),
            'wp_session_destroy_after_login' => (bool) $company->wp_session_destroy_after_login,
            'wp_session_ttl_minutes' => max(5, min(1440, (int) ($company->wp_session_ttl_minutes ?: $global['wp_session_ttl_minutes']))),
        ];
    }

    /**
     * Resolve the effective WordPress security policy for a company (Company Override > Global Settings).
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
            'wp_password_rotation_interval_minutes' => max(15, min(10080, (int) ($company->wp_password_rotation_interval_minutes ?: self::DEFAULT_ROTATION_INTERVAL_MINUTES))),
            'wp_session_destroy_after_login' => (bool) $company->wp_session_destroy_after_login,
            'wp_session_ttl_minutes' => max(5, min(1440, (int) ($company->wp_session_ttl_minutes ?: self::DEFAULT_SESSION_TTL_MINUTES))),
        ];
    }

    /**
     * Resolve the effective WordPress security policy for a given client website.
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
        ];
    }
}
