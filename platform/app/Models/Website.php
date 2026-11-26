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

    public const PLATFORM_WORDPRESS = 'wordpress';
    public const PLATFORM_WOOCOMMERCE = 'woocommerce';

    protected $fillable = [
        'project_id',
        'name',
        'url',
        'admin_path',
        'platform_type',
        'environment',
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
        'notes',
        'created_by',
    ];

    protected $hidden = [
        'site_secret',
        'previous_site_secret',
        'pairing_token_hash',
    ];

    protected function casts(): array
    {
        return [
            'site_secret' => 'encrypted',
            'previous_site_secret' => 'encrypted',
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

    public function restEndpoint(string $path): string
    {
        return rtrim($this->url, '/').'/wp-json/oneaccess/v1/'.ltrim($path, '/');
    }

    public function ssoCallbackUrl(): string
    {
        return rtrim($this->url, '/').'/?oneaccess_sso=callback';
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
        $coreUpdate = (! empty($this->wp_new_version) && ! empty($this->wp_version) && version_compare($this->wp_version, $this->wp_new_version, '<')) ? 1 : 0;

        return (int) $this->plugins_updates_count + (int) $this->themes_updates_count + $coreUpdate;
    }
}
