<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Website extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_CONNECTED = 'connected';
    public const STATUS_DISCONNECTED = 'disconnected';
    public const STATUS_ERROR = 'error';
    public const SYNCABLE_STATUSES = [self::STATUS_CONNECTED, self::STATUS_ERROR];

    public const PLATFORM_WORDPRESS = 'wordpress';
    public const PLATFORM_WOOCOMMERCE = 'woocommerce';
    public const PLATFORM_SHOPIFY = 'shopify';
    public const PLATFORM_LARAVEL = 'laravel';
    public const PLATFORM_MAGENTO = 'magento';

    public const PLATFORMS_ALL = [
        self::PLATFORM_WORDPRESS,
        self::PLATFORM_WOOCOMMERCE,
        self::PLATFORM_SHOPIFY,
        self::PLATFORM_LARAVEL,
        self::PLATFORM_MAGENTO,
    ];

    public const SHOPIFY_AUTH_ADMIN_API = 'admin_api';
    public const SHOPIFY_AUTH_MULTIPASS = 'multipass';
    public const SHOPIFY_AUTH_PORTAL_ONLY = 'portal_only';

    public const CONNECTOR_MODE_SIGNED = 'connector';
    public const CONNECTOR_MODE_REST_API = 'rest_api';
    public const CONNECTOR_MODE_PORTAL_ONLY = 'portal_only';

    public const CPANEL_AUTH_CREDENTIALS = 'credentials';
    public const CPANEL_AUTH_WHM_TOKEN = 'whm_token';
    public const CPANEL_AUTH_URL_ONLY = 'url_only';

    public const CPANEL_AUTH_TYPES = [
        self::CPANEL_AUTH_CREDENTIALS,
        self::CPANEL_AUTH_WHM_TOKEN,
        self::CPANEL_AUTH_URL_ONLY,
    ];

    public const TIER_1 = Project::TIER_1;
    public const TIER_2 = Project::TIER_2;
    public const TIER_3 = Project::TIER_3;
    public const TIER_4 = Project::TIER_4;

    public const TIERS = [
        self::TIER_1,
        self::TIER_2,
        self::TIER_3,
        self::TIER_4,
    ];

    protected $fillable = [
        'project_id',
        'company_id',
        'branch_id',
        'name',
        'url',
        'admin_path',
        'cpanel_enabled',
        'cpanel_url',
        'cpanel_auth_type',
        'cpanel_username',
        'cpanel_password',
        'cpanel_whm_url',
        'cpanel_whm_username',
        'cpanel_whm_api_token',
        'cpanel_allow_employees',
        'platform_type',
        'platform_config',
        'platform_credentials',
        'environment',
        'tier_priority',
        'site_key',
        'site_secret',
        'previous_site_secret',
        'pairing_token_hash',
        'pairing_token_expires_at',
        'connection_status',
        'is_active',
        'last_connected_at',
        'last_health_check_at',
        'last_health_latency_ms',
        'last_error',
        'wp_version',
        'wp_new_version',
        'plugin_version',
        'php_version',
        'is_https',
        'allowed_wp_roles',
        'installed_plugins',
        'installed_themes',
        'plugins_updates_count',
        'themes_updates_count',
        'inventory_synced_at',
        'wp_users',
        'default_wp_user_id',
        'default_wp_user_login',
        'default_wp_user_email',
        'default_wp_role',
        'users_synced_at',
        'notes',
        'created_by',
    ];

    protected $hidden = [
        'site_secret',
        'previous_site_secret',
        'pairing_token_hash',
        'cpanel_password',
        'cpanel_whm_api_token',
        'platform_credentials',
    ];

    protected function casts(): array
    {
        return [
            'site_secret' => 'encrypted',
            'previous_site_secret' => 'encrypted',
            'platform_config' => 'array',
            'platform_credentials' => 'encrypted:array',
            'cpanel_enabled' => 'boolean',
            'cpanel_password' => 'encrypted',
            'cpanel_whm_api_token' => 'encrypted',
            'cpanel_allow_employees' => 'boolean',
            'pairing_token_expires_at' => 'datetime',
            'is_active' => 'boolean',
            'last_connected_at' => 'datetime',
            'last_health_check_at' => 'datetime',
            'last_health_latency_ms' => 'integer',
            'is_https' => 'boolean',
            'allowed_wp_roles' => 'array',
            'installed_plugins' => 'array',
            'installed_themes' => 'array',
            'plugins_updates_count' => 'integer',
            'themes_updates_count' => 'integer',
            'inventory_synced_at' => 'datetime',
            'wp_users' => 'array',
            'default_wp_user_id' => 'integer',
            'users_synced_at' => 'datetime',
        ];
    }

    protected function url(): Attribute
    {
        return Attribute::make(
            set: fn (string $value) => rtrim(trim($value), '/'),
        );
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(WebsitePermission::class);
    }

    public function activePermissions(): HasMany
    {
        return $this->hasMany(WebsitePermission::class)
            ->where('is_active', true)
            ->where(function ($q): void {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'website_permissions')
            ->withPivot(['wp_role', 'is_active', 'expires_at', 'granted_by', 'revoked_at', 'notes'])
            ->withTimestamps();
    }

    public function loginTokens(): HasMany
    {
        return $this->hasMany(LoginToken::class);
    }

    public function accessRequests(): HasMany
    {
        return $this->hasMany(AccessRequest::class);
    }

    public function revocationTasks(): HasMany
    {
        return $this->hasMany(RevocationTask::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function wpCredentials(): HasMany
    {
        return $this->hasMany(WebsiteWpCredential::class);
    }

    public function isWordPressFamily(): bool
    {
        return in_array($this->platform_type, [self::PLATFORM_WORDPRESS, self::PLATFORM_WOOCOMMERCE], true);
    }

    public function isShopify(): bool
    {
        return $this->platform_type === self::PLATFORM_SHOPIFY;
    }

    public function isLaravel(): bool
    {
        return $this->platform_type === self::PLATFORM_LARAVEL;
    }

    public function isMagento(): bool
    {
        return $this->platform_type === self::PLATFORM_MAGENTO;
    }

    public function platformLabel(): string
    {
        return (string) config("shieldpax.platforms.{$this->platform_type}", ucfirst((string) $this->platform_type));
    }

    public function adminLabel(): string
    {
        return (string) config("shieldpax.platform_meta.{$this->platform_type}.admin_label", 'Admin Panel');
    }

    public function logSource(): string
    {
        return match ($this->platform_type) {
            self::PLATFORM_SHOPIFY => 'shopify',
            self::PLATFORM_LARAVEL => 'laravel',
            self::PLATFORM_MAGENTO => 'magento',
            default => 'wordpress',
        };
    }

    public function defaultAdminPath(): string
    {
        return (string) config("shieldpax.platform_meta.{$this->platform_type}.default_admin_path", '/wp-admin/');
    }

    public function platformConfigValue(string $key, mixed $default = null): mixed
    {
        $cfg = is_array($this->platform_config) ? $this->platform_config : [];

        return $cfg[$key] ?? $default;
    }

    public function platformCredentialValue(string $key, mixed $default = null): mixed
    {
        try {
            $creds = is_array($this->platform_credentials) ? $this->platform_credentials : [];
        } catch (\Throwable) {
            return $default;
        }

        return $creds[$key] ?? $default;
    }

    public function connectorMode(): string
    {
        if ($this->isShopify()) {
            return (string) $this->platformConfigValue('auth_mode', self::SHOPIFY_AUTH_ADMIN_API);
        }

        if ($this->isLaravel() || $this->isMagento()) {
            return (string) $this->platformConfigValue('connector_mode', self::CONNECTOR_MODE_SIGNED);
        }

        return self::CONNECTOR_MODE_SIGNED;
    }

    public function usesSignedConnector(): bool
    {
        if ($this->isWordPressFamily()) {
            return true;
        }

        if ($this->isLaravel() || $this->isMagento()) {
            return $this->connectorMode() === self::CONNECTOR_MODE_SIGNED;
        }

        return false;
    }

    public function isMagentoRestMode(): bool
    {
        return $this->isMagento() && $this->connectorMode() === self::CONNECTOR_MODE_REST_API;
    }

    public function isPortalOnlyMode(): bool
    {
        if ($this->isShopify()) {
            return $this->connectorMode() === self::SHOPIFY_AUTH_PORTAL_ONLY;
        }

        if ($this->isLaravel() || $this->isMagento()) {
            return $this->connectorMode() === self::CONNECTOR_MODE_PORTAL_ONLY;
        }

        return false;
    }

    public function canRunConnectorSync(): bool
    {
        return $this->is_active
            && in_array($this->connection_status, self::SYNCABLE_STATUSES, true)
            && ! $this->isPortalOnlyMode();
    }

    public function hasShopifyApiToken(): bool
    {
        return trim((string) $this->platformCredentialValue('admin_api_token', '')) !== '';
    }

    public function hasShopifyMultipassSecret(): bool
    {
        return trim((string) $this->platformCredentialValue('multipass_secret', '')) !== '';
    }

    public function hasMagentoRestToken(): bool
    {
        return trim((string) $this->platformCredentialValue('rest_api_token', '')) !== '';
    }

    public function shopifyStoreDomain(): string
    {
        $configured = trim((string) $this->platformConfigValue('shop_domain', ''));
        if ($configured !== '') {
            $host = parse_url(str_contains($configured, '://') ? $configured : 'https://'.$configured, PHP_URL_HOST);

            return strtolower((string) ($host ?: $configured));
        }

        $host = parse_url((string) $this->url, PHP_URL_HOST);

        return strtolower((string) ($host ?: ''));
    }

    public function shopifyStoreHandle(): string
    {
        $explicit = trim((string) $this->platformConfigValue('store_handle', ''));
        if ($explicit !== '') {
            return strtolower(preg_replace('/[^a-z0-9-]/i', '', $explicit) ?: '');
        }

        $domain = $this->shopifyStoreDomain();
        if (str_ends_with($domain, '.myshopify.com')) {
            return substr($domain, 0, -strlen('.myshopify.com'));
        }

        $firstLabel = explode('.', $domain)[0] ?? '';

        return strtolower(preg_replace('/[^a-z0-9-]/i', '', $firstLabel) ?: '');
    }

    public function resolvedAdminUrl(): string
    {
        if ($this->isShopify()) {
            $handle = $this->shopifyStoreHandle();
            if ($handle !== '') {
                return "https://admin.shopify.com/store/{$handle}";
            }
            $domain = $this->shopifyStoreDomain();
            if ($domain !== '') {
                return "https://{$domain}/admin";
            }
        }

        $adminPath = trim((string) ($this->admin_path ?: $this->defaultAdminPath()));
        if ($this->isMagento()) {
            $frontname = trim((string) $this->platformConfigValue('admin_frontname', ''), '/');
            if ($frontname !== '') {
                $adminPath = '/'.$frontname;
            }
        }

        if (str_starts_with(strtolower($adminPath), 'https://') || str_starts_with(strtolower($adminPath), 'http://')) {
            return $adminPath;
        }

        return rtrim($this->url, '/').'/'.ltrim($adminPath, '/');
    }

    public function restEndpointPath(string $slug): string
    {
        $clean = ltrim($slug, '/');

        return match ($this->platform_type) {
            self::PLATFORM_LARAVEL => '/shieldpass/v1/'.$clean,
            self::PLATFORM_MAGENTO => '/rest/V1/shieldpass/'.$clean,
            default => '/wp-json/shieldpass/v1/'.$clean,
        };
    }

    public function restEndpoint(string $path): string
    {
        return rtrim($this->url, '/').$this->restEndpointPath($path);
    }

    public function ssoCallbackUrl(): string
    {
        return match ($this->platform_type) {
            self::PLATFORM_LARAVEL, self::PLATFORM_MAGENTO => rtrim($this->url, '/').'/shieldpass/sso/callback',
            self::PLATFORM_SHOPIFY => $this->resolvedAdminUrl(),
            default => rtrim($this->url, '/').'/?shieldpass_sso=callback',
        };
    }

    /**
     * Safe public summary of platform configuration (never exposes raw secrets).
     *
     * @return array<string, mixed>
     */
    public function safePlatformSummary(): array
    {
        $cfg = is_array($this->platform_config) ? $this->platform_config : [];

        return [
            'platform_type' => $this->platform_type,
            'platform_label' => $this->platformLabel(),
            'admin_label' => $this->adminLabel(),
            'connector_mode' => $this->connectorMode(),
            'uses_signed_connector' => $this->usesSignedConnector(),
            'resolved_admin_url' => $this->resolvedAdminUrl(),
            'shop_domain' => $this->isShopify() ? $this->shopifyStoreDomain() : null,
            'store_handle' => $this->isShopify() ? $this->shopifyStoreHandle() : null,
            'api_version' => (string) ($cfg['api_version'] ?? '2025-01'),
            'plan_name' => $cfg['plan_name'] ?? null,
            'currency' => $cfg['currency'] ?? null,
            'collaborator_code' => $cfg['collaborator_code'] ?? null,
            'auth_mode' => $cfg['auth_mode'] ?? ($this->isShopify() ? self::SHOPIFY_AUTH_ADMIN_API : null),
            'has_shopify_api_token' => $this->hasShopifyApiToken(),
            'has_shopify_multipass' => $this->hasShopifyMultipassSecret(),
            'auth_guard' => (string) ($cfg['auth_guard'] ?? 'web'),
            'user_model' => (string) ($cfg['user_model'] ?? 'App\\Models\\User'),
            'app_env' => $cfg['app_env'] ?? null,
            'admin_frontname' => (string) ($cfg['admin_frontname'] ?? 'admin'),
            'edition' => $cfg['edition'] ?? null,
            'has_magento_rest_token' => $this->hasMagentoRestToken(),
        ];
    }

    public function hasConfiguredCpanelLogin(): bool
    {
        if (! $this->cpanel_enabled) {
            return false;
        }

        $mode = (string) ($this->cpanel_auth_type ?: self::CPANEL_AUTH_CREDENTIALS);

        try {
            return match ($mode) {
                self::CPANEL_AUTH_WHM_TOKEN => ! empty($this->cpanel_whm_url)
                    && ! empty($this->cpanel_whm_username)
                    && ! empty($this->cpanel_whm_api_token)
                    && ! empty($this->cpanel_username),
                self::CPANEL_AUTH_URL_ONLY => ! empty($this->cpanel_url),
                default => ! empty($this->cpanel_url)
                    && ! empty($this->cpanel_username)
                    && ! empty($this->cpanel_password),
            };
        } catch (\Throwable) {
            return false;
        }
    }

    public function cpanelHostLabel(): ?string
    {
        $source = $this->cpanel_auth_type === self::CPANEL_AUTH_WHM_TOKEN
            ? ($this->cpanel_url ?: $this->cpanel_whm_url)
            : $this->cpanel_url;

        if (! is_string($source) || trim($source) === '') {
            return null;
        }

        $parsed = parse_url($source);
        if (! is_array($parsed) || empty($parsed['host'])) {
            return trim($source);
        }

        $host = (string) $parsed['host'];
        $port = isset($parsed['port']) ? ':'.$parsed['port'] : '';

        return $host.$port;
    }

    public function resolvedCpanelLoginPostUrl(): ?string
    {
        $raw = trim((string) ($this->cpanel_url ?? ''));
        if ($raw === '' || (! str_starts_with(strtolower($raw), 'https://') && ! str_starts_with(strtolower($raw), 'http://'))) {
            return null;
        }

        $parsed = parse_url($raw);
        if (! is_array($parsed) || empty($parsed['scheme']) || empty($parsed['host'])) {
            return null;
        }

        $path = trim((string) ($parsed['path'] ?? ''), '/');
        if ($path === '' || strtolower($path) === 'cpanel') {
            return rtrim($raw, '/').'/login/?login_only=0';
        }

        if (str_ends_with(strtolower($path), 'login')) {
            return rtrim($raw, '/').'/';
        }

        return $raw;
    }

    /**
     * Normalize and apply installed plugins, themes, and WP core update inventory reported by the WP connector.
     *
     * @param  array<string, mixed>  $data
     */
    public function applyInventoryPayload(array $data): void
    {
        $hasInventory = array_key_exists('installed_plugins', $data)
            || array_key_exists('installed_themes', $data)
            || array_key_exists('wp_new_version', $data);

        if (! $hasInventory) {
            return;
        }

        if (isset($data['installed_plugins']) && is_array($data['installed_plugins'])) {
            $plugins = collect($data['installed_plugins'])
                ->filter(fn ($p) => is_array($p) && ! empty($p['name']))
                ->map(fn (array $p) => [
                    'slug' => (string) ($p['slug'] ?? ''),
                    'name' => mb_substr((string) $p['name'], 0, 150),
                    'version' => mb_substr((string) ($p['version'] ?? ''), 0, 32),
                    'new_version' => ! empty($p['new_version']) ? mb_substr((string) $p['new_version'], 0, 32) : null,
                    'update_available' => (bool) ($p['update_available'] ?? false),
                    'is_active' => (bool) ($p['is_active'] ?? false),
                    'author' => mb_substr((string) ($p['author'] ?? ''), 0, 120),
                ])
                ->values()
                ->all();

            $this->installed_plugins = $plugins;
            $this->plugins_updates_count = collect($plugins)->where('update_available', true)->count();
        }

        if (isset($data['installed_themes']) && is_array($data['installed_themes'])) {
            $themes = collect($data['installed_themes'])
                ->filter(fn ($t) => is_array($t) && ! empty($t['name']))
                ->map(fn (array $t) => [
                    'slug' => (string) ($t['slug'] ?? ''),
                    'name' => mb_substr((string) $t['name'], 0, 150),
                    'version' => mb_substr((string) ($t['version'] ?? ''), 0, 32),
                    'new_version' => ! empty($t['new_version']) ? mb_substr((string) $t['new_version'], 0, 32) : null,
                    'update_available' => (bool) ($t['update_available'] ?? false),
                    'is_active' => (bool) ($t['is_active'] ?? false),
                    'author' => mb_substr((string) ($t['author'] ?? ''), 0, 120),
                ])
                ->values()
                ->all();

            $this->installed_themes = $themes;
            $this->themes_updates_count = collect($themes)->where('update_available', true)->count();
        }

        if (array_key_exists('wp_new_version', $data)) {
            $this->wp_new_version = ! empty($data['wp_new_version']) ? mb_substr((string) $data['wp_new_version'], 0, 32) : null;
        }

        $this->inventory_synced_at = now();
    }

    public function totalUpdatesCount(): int
    {
        $wpVer = is_scalar($this->wp_version) ? trim((string) $this->wp_version) : '';
        $wpNew = is_scalar($this->wp_new_version) ? trim((string) $this->wp_new_version) : '';
        $coreUpdate = ($wpNew !== '' && $wpVer !== '' && version_compare($wpVer, $wpNew, '<')) ? 1 : 0;

        return (int) $this->plugins_updates_count + (int) $this->themes_updates_count + $coreUpdate;
    }

    /**
     * Find a synced WordPress user entry by its WordPress ID.
     *
     * @return array<string, mixed>|null
     */
    public function findSyncedWpUser(?int $wpUserId): ?array
    {
        if (! $wpUserId || ! is_array($this->wp_users)) {
            return null;
        }

        foreach ($this->wp_users as $wpUser) {
            if (is_array($wpUser) && (int) ($wpUser['id'] ?? 0) === $wpUserId) {
                return $wpUser;
            }
        }

        return null;
    }

    /**
     * Normalize and store the WordPress users directory and default connected login user.
     *
     * @param  array<string, mixed>  $data
     */
    public function applyWpUsersPayload(array $data): void
    {
        $hasUsers = array_key_exists('wp_users', $data) && is_array($data['wp_users']);
        $hasDefault = array_key_exists('default_wp_user', $data) && is_array($data['default_wp_user']);

        if (! $hasUsers && ! $hasDefault) {
            return;
        }

        if ($hasUsers) {
            $normalized = collect($data['wp_users'])
                ->filter(fn ($u) => is_array($u) && (int) ($u['id'] ?? 0) > 0 && ! empty($u['user_login']))
                ->map(function (array $u): array {
                    $roles = is_array($u['roles'] ?? null) ? array_values(array_map('strval', $u['roles'])) : [];
                    $primaryRole = (string) ($u['wp_role'] ?? ($roles[0] ?? 'subscriber'));

                    return [
                        'id' => (int) $u['id'],
                        'user_login' => mb_substr((string) $u['user_login'], 0, 120),
                        'user_email' => mb_substr((string) ($u['user_email'] ?? ''), 0, 190),
                        'display_name' => mb_substr((string) ($u['display_name'] ?? $u['user_login']), 0, 150),
                        'wp_role' => mb_substr($primaryRole, 0, 64),
                        'role_label' => mb_substr((string) ($u['role_label'] ?? ucfirst(str_replace('_', ' ', $primaryRole))), 0, 80),
                        'roles' => $roles,
                        'is_shieldpass_managed' => (bool) ($u['is_shieldpass_managed'] ?? false),
                    ];
                })
                ->values()
                ->all();

            $this->wp_users = $normalized;
            $this->users_synced_at = now();
        }

        // Preserve manually selected default WP user if it still exists in the synced list;
        // otherwise default to the connecting WP user or first Administrator user.
        $currentDefaultStillValid = $this->default_wp_user_id && $this->findSyncedWpUser((int) $this->default_wp_user_id) !== null;
        $candidate = null;

        if ($hasDefault && (int) ($data['default_wp_user']['id'] ?? 0) > 0 && ! $currentDefaultStillValid) {
            $d = $data['default_wp_user'];
            $candidate = [
                'id' => (int) $d['id'],
                'user_login' => mb_substr((string) ($d['user_login'] ?? ''), 0, 120),
                'user_email' => mb_substr((string) ($d['user_email'] ?? ''), 0, 190),
                'wp_role' => mb_substr((string) ($d['wp_role'] ?? 'administrator'), 0, 64),
            ];
        } elseif (! $this->default_wp_user_id || ($hasUsers && ! $currentDefaultStillValid)) {
            $users = is_array($this->wp_users) ? $this->wp_users : [];
            $candidate = collect($users)->firstWhere('wp_role', 'administrator') ?? ($users[0] ?? null);
        } elseif ($currentDefaultStillValid) {
            $candidate = $this->findSyncedWpUser((int) $this->default_wp_user_id);
        }

        if (is_array($candidate) && ! empty($candidate['id'])) {
            $this->default_wp_user_id = (int) $candidate['id'];
            $this->default_wp_user_login = (string) ($candidate['user_login'] ?? '');
            $this->default_wp_user_email = (string) ($candidate['user_email'] ?? '');
            $this->default_wp_role = (string) ($candidate['wp_role'] ?? 'administrator');
        }
    }
}
