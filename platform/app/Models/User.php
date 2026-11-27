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
    public const ROLE_MASTER_ADMIN = 'master_admin';
    public const ROLE_BRANCH_ADMIN = 'branch_admin';
    public const ROLE_TEAM_LEAD = 'team_lead';
    public const ROLE_EMPLOYEE = 'employee';

    // Backward-compatible legacy role aliases
    public const ROLE_PROJECT_MANAGER = 'project_manager';
    public const ROLE_DEVELOPER = 'developer';

    public const ROLES = [
        self::ROLE_SUPER_ADMIN,
        self::ROLE_ADMIN,
        self::ROLE_MASTER_ADMIN,
        self::ROLE_BRANCH_ADMIN,
        self::ROLE_TEAM_LEAD,
        self::ROLE_EMPLOYEE,
        self::ROLE_PROJECT_MANAGER,
        self::ROLE_DEVELOPER,
    ];

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'company_id',
        'branch_id',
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
            'company_id' => 'integer',
            'branch_id' => 'integer',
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

    public function isServerAdmin(): bool
    {
        return in_array($this->role, [self::ROLE_SUPER_ADMIN, self::ROLE_ADMIN], true);
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, [self::ROLE_SUPER_ADMIN, self::ROLE_ADMIN], true);
    }

    public function isMasterAdmin(): bool
    {
        return $this->role === self::ROLE_MASTER_ADMIN;
    }

    public function isBranchAdmin(): bool
    {
        return $this->role === self::ROLE_BRANCH_ADMIN;
    }

    public function isTeamLead(): bool
    {
        return in_array($this->role, [self::ROLE_TEAM_LEAD, self::ROLE_PROJECT_MANAGER], true);
    }

    public function isProjectManager(): bool
    {
        return $this->isTeamLead();
    }

    public function isEmployee(): bool
    {
        return in_array($this->role, [self::ROLE_EMPLOYEE, self::ROLE_DEVELOPER], true);
    }

    public function isDeveloper(): bool
    {
        return $this->isEmployee();
    }

    public function roleModel(): ?Role
    {
        return Role::findBySlug((string) $this->role);
    }

    public function roleScope(): string
    {
        $roleModel = $this->roleModel();
        if ($roleModel !== null) {
            return $roleModel->scope;
        }

        return match ($this->role) {
            self::ROLE_SUPER_ADMIN, self::ROLE_ADMIN => Role::SCOPE_SERVER,
            self::ROLE_MASTER_ADMIN => Role::SCOPE_ALL_BRANCHES,
            default => Role::SCOPE_BRANCH,
        };
    }

    public function roleHierarchyLevel(): int
    {
        $roleModel = $this->roleModel();
        if ($roleModel !== null) {
            return (int) $roleModel->hierarchy_level;
        }

        return match (Role::canonicalSlug((string) $this->role)) {
            self::ROLE_SUPER_ADMIN => 100,
            self::ROLE_ADMIN => 90,
            self::ROLE_MASTER_ADMIN => 80,
            self::ROLE_BRANCH_ADMIN => 60,
            self::ROLE_TEAM_LEAD => 40,
            default => 20,
        };
    }

    public function isServerScoped(): bool
    {
        return $this->isSuperAdmin() || $this->roleScope() === Role::SCOPE_SERVER;
    }

    public function hasGlobalCompanyScope(): bool
    {
        return $this->isServerScoped();
    }

    public function isCompanyScoped(): bool
    {
        return ! $this->isServerScoped() && $this->roleScope() === Role::SCOPE_ALL_BRANCHES;
    }

    public function hasGlobalBranchScope(): bool
    {
        return $this->isServerScoped() || $this->isCompanyScoped();
    }

    public function isBranchScoped(): bool
    {
        return ! $this->hasGlobalBranchScope();
    }

    /**
     * @return array<int, string>
     */
    public function resolvedPermissions(): array
    {
        if ($this->isSuperAdmin()) {
            return array_keys(config('oneaccess.permissions_catalog', []));
        }

        $roleModel = $this->roleModel();
        if ($roleModel !== null) {
            if (! $roleModel->is_active) {
                return [];
            }

            return is_array($roleModel->permissions) ? array_values($roleModel->permissions) : [];
        }

        $defaults = Role::defaultSystemPermissions();

        return $defaults[Role::canonicalSlug((string) $this->role)] ?? [];
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return in_array($permission, $this->resolvedPermissions(), true);
    }

    public function canAccessCompany(?int $companyId): bool
    {
        if ($this->isServerScoped()) {
            return true;
        }

        if ($this->company_id === null) {
            return $companyId === null;
        }

        return $companyId !== null && (int) $this->company_id === (int) $companyId;
    }

    public function canAccessBranch(?int $branchId, ?int $companyId = null): bool
    {
        if ($this->isServerScoped()) {
            return true;
        }

        if ($companyId !== null && ! $this->canAccessCompany($companyId)) {
            return false;
        }

        if ($companyId === null && $branchId !== null && $this->company_id !== null) {
            $branchCompanyId = Branch::query()->whereKey($branchId)->value('company_id');
            if ($branchCompanyId !== null && (int) $branchCompanyId !== (int) $this->company_id) {
                return false;
            }
            if ($branchCompanyId === null) {
                return false;
            }
        }

        if ($this->isCompanyScoped()) {
            return true;
        }

        if ($this->branch_id === null) {
            return $branchId === null;
        }

        return $branchId !== null && (int) $this->branch_id === (int) $branchId;
    }

    public function scopeCompanyQuery(Builder $query, string $companyColumn = 'company_id'): Builder
    {
        if ($this->isServerScoped()) {
            return $query;
        }

        if ($this->company_id === null) {
            return $query->whereNull($companyColumn);
        }

        return $query->where($companyColumn, (int) $this->company_id);
    }

    public function scopeBranchQuery(Builder $query, string $column = 'branch_id', ?string $companyColumn = null): Builder
    {
        if ($this->isServerScoped()) {
            return $query;
        }

        if ($companyColumn === null) {
            $companyColumn = str_contains($column, '.')
                ? explode('.', $column, 2)[0].'.company_id'
                : 'company_id';
        }

        $this->scopeCompanyQuery($query, $companyColumn);

        if ($this->isCompanyScoped()) {
            return $query;
        }

        if ($this->branch_id === null) {
            return $query->whereNull($column);
        }

        return $query->where($column, (int) $this->branch_id);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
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
        $model = $this->roleModel();
        if ($model !== null && $model->name !== '') {
            return $model->name;
        }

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
        $query = $this->scopeBranchQuery(Website::query(), 'websites.branch_id');

        if ($this->hasPermission('websites.view_all')) {
            return $query;
        }

        if ($this->hasPermission('permissions.manage') || $this->isTeamLead()) {
            $projectIds = $this->managedProjects()->pluck('projects.id');
            $permittedIds = $this->activeWebsitePermissions()->pluck('website_id');

            return $query->where(function (Builder $q) use ($projectIds, $permittedIds): void {
                $q->whereIn('project_id', $projectIds)
                    ->orWhereIn('id', $permittedIds);
            });
        }

        // Branch employee / developer: strictly assigned active websites inside branch scope.
        return $query->whereIn('id', $this->activeWebsitePermissions()->pluck('website_id'));
    }

    /**
     * Determine whether this user can manage permissions for the given website.
     */
    public function canManageWebsite(Website $website): bool
    {
        if (! $this->canAccessCompany($website->company_id) || ! $this->canAccessBranch($website->branch_id, $website->company_id)) {
            return false;
        }

        if ($this->hasPermission('websites.manage')) {
            return true;
        }

        if (($this->hasPermission('permissions.manage') || $this->isTeamLead()) && $website->project_id) {
            return $this->managedProjects()->where('projects.id', $website->project_id)->exists();
        }

        return false;
    }

    /**
     * Only Server Super Admin, Server Admin, and the owning Company Admin (Master Admin)
     * may reveal or manually rotate stored WordPress account passwords for a website.
     */
    public function canRevealWpPasswordsFor(Website $website): bool
    {
        if ($this->isServerAdmin()) {
            return true;
        }

        if ($this->isMasterAdmin() && $this->company_id !== null && $website->company_id === $this->company_id) {
            return true;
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

        if (! $this->canAccessCompany($website->company_id) || ! $this->canAccessBranch($website->branch_id, $website->company_id)) {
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

        // Direct one-click login for roles granted websites.direct_login within their branch scope.
        if ($this->hasPermission('websites.direct_login')) {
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
