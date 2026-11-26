<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_SUPER_ADMIN = 'super_admin';
    public const ROLE_ADMIN = 'admin';
    public const ROLE_PROJECT_MANAGER = 'project_manager';
    public const ROLE_DEVELOPER = 'developer';

    public const ROLES = [
        self::ROLE_SUPER_ADMIN,
        self::ROLE_ADMIN,
        self::ROLE_PROJECT_MANAGER,
        self::ROLE_DEVELOPER,
    ];

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'job_title',
        'department',
        'phone',
        'is_active',
        'deactivated_at',
        'deactivated_by',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
        'two_factor_last_step',
        'two_factor_app_enabled',
        'two_factor_email_enabled',
        'two_factor_email_code_hash',
        'two_factor_email_expires_at',
        'two_factor_email_sent_at',
        'last_login_at',
        'last_login_ip',
        'must_change_password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_email_code_hash',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'deactivated_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_step' => 'integer',
            'two_factor_app_enabled' => 'boolean',
            'two_factor_email_enabled' => 'boolean',
            'two_factor_email_expires_at' => 'datetime',
            'two_factor_email_sent_at' => 'datetime',
            'last_login_at' => 'datetime',
            'must_change_password' => 'boolean',
        ];
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPER_ADMIN;
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, [self::ROLE_SUPER_ADMIN, self::ROLE_ADMIN], true);
    }

    public function isProjectManager(): bool
    {
        return $this->role === self::ROLE_PROJECT_MANAGER;
    }

    public function isDeveloper(): bool
    {
        return $this->role === self::ROLE_DEVELOPER;
    }

    public function hasAppTwoFactorEnabled(): bool
    {
        return ! empty($this->two_factor_secret)
            && $this->two_factor_confirmed_at !== null
            && ($this->two_factor_app_enabled || $this->two_factor_confirmed_at !== null);
    }

    public function hasEmailTwoFactorEnabled(): bool
    {
        return (bool) $this->two_factor_email_enabled;
    }

    /**
     * Active 2FA methods enabled on this account that are also permitted by the server policy.
     *
     * @return array{app: bool, email: bool, recovery: bool}
     */
    public function allowedTwoFactorMethods(): array
    {
        if (! SystemSetting::getBool('two_factor_server_enabled', true)) {
            return ['app' => false, 'email' => false, 'recovery' => false];
        }

        $appEnabled = SystemSetting::getBool('allow_2fa_app', true) && $this->hasAppTwoFactorEnabled();
        $emailEnabled = SystemSetting::getBool('allow_2fa_email', true) && $this->hasEmailTwoFactorEnabled();

        return [
            'app' => $appEnabled,
            'email' => $emailEnabled,
            'recovery' => $appEnabled && is_array($this->two_factor_recovery_codes) && count($this->two_factor_recovery_codes) > 0,
        ];
    }

    public function hasTwoFactorEnabled(): bool
    {
        $methods = $this->allowedTwoFactorMethods();

        return $methods['app'] || $methods['email'];
    }

    public function roleLabel(): string
    {
        return config("oneaccess.roles.{$this->role}", ucfirst(str_replace('_', ' ', (string) $this->role)));
    }

    public function deactivatedByUser(): BelongsTo
    {
        return $this->belongsTo(self::class, 'deactivated_by');
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_user')
            ->withPivot(['role', 'assigned_by'])
            ->withTimestamps();
    }

    public function managedProjects(): BelongsToMany
    {
        return $this->projects()->wherePivot('role', 'manager');
    }

    public function websitePermissions(): HasMany
    {
        return $this->hasMany(WebsitePermission::class);
    }

    public function activeWebsitePermissions(): HasMany
    {
        return $this->hasMany(WebsitePermission::class)
            ->where('is_active', true)
            ->where(function (Builder $q): void {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });
    }

    public function websites(): BelongsToMany
    {
        return $this->belongsToMany(Website::class, 'website_permissions')
            ->withPivot(['wp_role', 'is_active', 'expires_at', 'granted_by', 'revoked_at', 'notes'])
            ->withTimestamps();
    }

    public function loginTokens(): HasMany
    {
        return $this->hasMany(LoginToken::class);
    }

    public function revocationTasks(): HasMany
    {
        return $this->hasMany(RevocationTask::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class, 'actor_id');
    }

    public function accessRequests(): HasMany
    {
        return $this->hasMany(AccessRequest::class);
    }

    /**
     * Scope query to websites this user is allowed to view in the dashboard/lists.
     */
    public function viewableWebsitesQuery(): Builder
    {
        if ($this->isAdmin()) {
            return Website::query();
        }

        if ($this->isProjectManager()) {
            $projectIds = $this->managedProjects()->pluck('projects.id');
            $permittedIds = $this->activeWebsitePermissions()->pluck('website_id');

            return Website::query()->where(function (Builder $q) use ($projectIds, $permittedIds): void {
                $q->whereIn('project_id', $projectIds)
                    ->orWhereIn('id', $permittedIds);
            });
        }

        // Developer / Support Executive: STRICTLY assigned active websites only.
        return Website::query()->whereIn('id', $this->activeWebsitePermissions()->pluck('website_id'));
    }

    /**
     * Determine whether this user can manage permissions for the given website.
     */
    public function canManageWebsite(Website $website): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        if ($this->isProjectManager() && $website->project_id) {
            return $this->managedProjects()->where('projects.id', $website->project_id)->exists();
        }

        return false;
    }

    /**
     * Determine the WordPress login target (role + optional synced existing WP user) for the given website.
     *
     * @return array{wp_role: string, wp_user_id: int|null, wp_user_login: string|null, wp_user_email: string|null}|null
     */
    public function permittedWpLoginTargetFor(Website $website): ?array
    {
        if (! $this->is_active || ! $website->is_active || $website->connection_status !== Website::STATUS_CONNECTED) {
            return null;
        }

        $permission = $this->activeWebsitePermissions()
            ->where('website_id', $website->id)
            ->first();

        if ($permission !== null) {
            return [
                'wp_role' => $permission->wp_role,
                'wp_user_id' => $permission->wp_user_id ? (int) $permission->wp_user_id : null,
                'wp_user_login' => $permission->wp_user_login,
                'wp_user_email' => $permission->wp_user_email,
            ];
        }

        // Super Admin and Admin log in using the connected website's default WP account (or administrator fallback).
        if ($this->isAdmin()) {
            return [
                'wp_role' => $website->default_wp_role ?: 'administrator',
                'wp_user_id' => $website->default_wp_user_id ? (int) $website->default_wp_user_id : null,
                'wp_user_login' => $website->default_wp_user_login,
                'wp_user_email' => $website->default_wp_user_email,
            ];
        }

        return null;
    }

    /**
     * Determine the WordPress role this user may log in as on the given website, or null if unauthorized.
     */
    public function permittedWpRoleFor(Website $website): ?string
    {
        return $this->permittedWpLoginTargetFor($website)['wp_role'] ?? null;
    }
}
