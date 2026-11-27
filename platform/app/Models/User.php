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
use Illuminate\Support\Collection;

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
        'avatar_path',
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

    public function avatarUrl(): ?string
    {
        if (! $this->avatar_path) {
            return null;
        }

        $abs = storage_path('app/'.ltrim((string) $this->avatar_path, '/'));
        if (! is_file($abs)) {
            return null;
        }

        $version = $this->updated_at?->timestamp ?: 1;

        try {
            return route('media.avatar', [
                'user' => $this->id,
                'v' => $version,
            ]);
        } catch (\Throwable) {
            return url("/media/avatar/{$this->id}?v={$version}");
        }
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
        return $this->effectiveRole() === self::ROLE_MASTER_ADMIN;
    }

    public function isBranchAdmin(): bool
    {
        return $this->effectiveRole() === self::ROLE_BRANCH_ADMIN;
    }

    public function isTeamLead(): bool
    {
        return in_array($this->effectiveRole(), [self::ROLE_TEAM_LEAD, self::ROLE_PROJECT_MANAGER], true);
    }

    public function isProjectManager(): bool
    {
        return $this->isTeamLead();
    }

    public function isEmployee(): bool
    {
        return in_array($this->effectiveRole(), [self::ROLE_EMPLOYEE, self::ROLE_DEVELOPER], true);
    }

    public function isDeveloper(): bool
    {
        return $this->isEmployee();
    }

    public function activeSessionWorkspaceMembership(): ?UserWorkspaceMembership
    {
        if ($this->isServerAdmin()) {
            return null;
        }

        if (! app()->bound('request') || ! request()->hasSession()) {
            return null;
        }

        if (! auth()->check() || (int) auth()->id() !== (int) $this->id) {
            return null;
        }

        $selected = request()->session()->get('shieldpass_active_workspace_id');
        if (! is_numeric($selected)) {
            return null;
        }

        try {
            $membership = $this->activeWorkspaceMemberships()
                ->with(['company:id,name,code,status', 'branch:id,company_id,name,code,status'])
                ->whereKey((int) $selected)
                ->first();
        } catch (\Throwable) {
            return null;
        }

        if (! $membership || ($membership->company && ! $membership->company->isActive())) {
            request()->session()->forget('shieldpass_active_workspace_id');

            return null;
        }

        return $membership;
    }

    public function effectiveRole(): string
    {
        if ($this->isServerAdmin()) {
            return (string) $this->role;
        }

        $active = $this->activeSessionWorkspaceMembership();
        if ($active && $active->role !== '' && ! in_array($active->role, [self::ROLE_SUPER_ADMIN, self::ROLE_ADMIN], true)) {
            return (string) $active->role;
        }

        return (string) $this->role;
    }

    public function effectiveCompanyId(): ?int
    {
        if ($this->isServerAdmin()) {
            return null;
        }

        $active = $this->activeSessionWorkspaceMembership();
        if ($active) {
            return $active->company_id;
        }

        return $this->company_id;
    }

    public function effectiveBranchId(): ?int
    {
        if ($this->isServerAdmin()) {
            return null;
        }

        $active = $this->activeSessionWorkspaceMembership();
        if ($active) {
            return $active->branch_id;
        }

        return $this->branch_id;
    }

    public function roleModel(): ?Role
    {
        return Role::findBySlug($this->effectiveRole());
    }

    public function roleScope(): string
    {
        $roleModel = $this->roleModel();
        if ($roleModel !== null) {
            return $roleModel->scope;
        }

        return match ($this->effectiveRole()) {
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

        return match (Role::canonicalSlug($this->effectiveRole())) {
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
        if ($this->isSuperAdmin()) {
            return true;
        }

        $primaryModel = Role::findBySlug((string) $this->role);
        $primaryScope = $primaryModel?->scope ?? match ($this->role) {
            self::ROLE_SUPER_ADMIN, self::ROLE_ADMIN => Role::SCOPE_SERVER,
            self::ROLE_MASTER_ADMIN => Role::SCOPE_ALL_BRANCHES,
            default => Role::SCOPE_BRANCH,
        };

        return $primaryScope === Role::SCOPE_SERVER;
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
     * All active workspace tuples assigned to this user (secondary memberships + primary assignment).
     *
     * @return Collection<int, array{id: ?int, company_id: ?int, branch_id: ?int, role: string, scope: string, is_primary: bool}>
     */
    public function allActiveWorkspaces(): Collection
    {
        if ($this->isServerScoped()) {
            return collect();
        }

        $items = collect();

        try {
            $memberships = $this->activeWorkspaceMemberships()
                ->with(['company:id,name,code,status', 'branch:id,company_id,name,code,status'])
                ->orderByDesc('is_primary')
                ->orderBy('id')
                ->get();

            foreach ($memberships as $m) {
                if ($m->company && ! $m->company->isActive()) {
                    continue;
                }
                $roleSlug = ! in_array($m->role, [self::ROLE_SUPER_ADMIN, self::ROLE_ADMIN], true)
                    ? (string) $m->role
                    : self::ROLE_EMPLOYEE;
                $items->push([
                    'id' => $m->id,
                    'company_id' => $m->company_id,
                    'branch_id' => $m->branch_id,
                    'role' => $roleSlug,
                    'scope' => $m->resolvedScope(),
                    'is_primary' => (bool) $m->is_primary,
                ]);
            }
        } catch (\Throwable) {
            // Table may not exist yet during fresh installation
        }

        $primaryCo = $this->company_id;
        $primaryBr = $this->branch_id;
        $alreadyPresent = $items->contains(fn (array $w) => $w['company_id'] === $primaryCo && $w['branch_id'] === $primaryBr);

        if (! $alreadyPresent) {
            $primaryModel = Role::findBySlug((string) $this->role);
            $primaryScope = $primaryModel?->scope ?? match ($this->role) {
                self::ROLE_MASTER_ADMIN => Role::SCOPE_ALL_BRANCHES,
                default => Role::SCOPE_BRANCH,
            };

            $items->prepend([
                'id' => null,
                'company_id' => $primaryCo,
                'branch_id' => $primaryScope === Role::SCOPE_ALL_BRANCHES ? null : $primaryBr,
                'role' => (string) $this->role,
                'scope' => $primaryScope,
                'is_primary' => true,
            ]);
        }

        return $items->values();
    }

    /**
     * Workspace scopes currently active for queries (single switched workspace, or all active workspaces).
     *
     * @return Collection<int, array{id: ?int, company_id: ?int, branch_id: ?int, role: string, scope: string, is_primary: bool}>
     */
    public function accessibleWorkspaceScopes(): Collection
    {
        if ($this->isServerScoped()) {
            return collect();
        }

        $active = $this->activeSessionWorkspaceMembership();
        if ($active !== null) {
            $roleSlug = ! in_array($active->role, [self::ROLE_SUPER_ADMIN, self::ROLE_ADMIN], true)
                ? (string) $active->role
                : self::ROLE_EMPLOYEE;

            return collect([[
                'id' => $active->id,
                'company_id' => $active->company_id,
                'branch_id' => $active->branch_id,
                'role' => $roleSlug,
                'scope' => $active->resolvedScope(),
                'is_primary' => (bool) $active->is_primary,
            ]]);
        }

        return $this->allActiveWorkspaces();
    }

    public function hasMultipleWorkspaces(): bool
    {
        return ! $this->isServerScoped() && $this->allActiveWorkspaces()->count() > 1;
    }

    /**
     * @return array<int, int>
     */
    public function distinctCompanyIds(): array
    {
        return $this->allActiveWorkspaces()
            ->pluck('company_id')
            ->filter(fn ($id) => $id !== null)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    public function isSharedAcrossCompanies(): bool
    {
        return count($this->distinctCompanyIds()) > 1;
    }

    public function belongsToOtherCompanyThan(?int $companyId): bool
    {
        return $this->allActiveWorkspaces()->contains(function (array $w) use ($companyId): bool {
            if ($companyId === null) {
                return $w['company_id'] !== null;
            }

            return $w['company_id'] !== null && (int) $w['company_id'] !== (int) $companyId;
        });
    }

    public function isAccessibleToActor(self $actor): bool
    {
        if ($actor->isServerScoped()) {
            return true;
        }

        foreach ($this->allActiveWorkspaces() as $w) {
            if ($actor->canAccessCompany($w['company_id']) && $actor->canAccessBranch($w['branch_id'], $w['company_id'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Scope a User query to all users whose primary assignment OR any active workspace membership
     * falls within the actor's currently active company/branch scope.
     */
    public function scopeUsersInActorScope(Builder $query): Builder
    {
        if ($this->isServerScoped()) {
            return $query;
        }

        $scopes = $this->accessibleWorkspaceScopes();
        if ($scopes->isEmpty()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $outer) use ($scopes): void {
            $outer->where(function (Builder $primary) use ($scopes): void {
                foreach ($scopes as $scope) {
                    $primary->orWhere(function (Builder $sub) use ($scope): void {
                        if ($scope['company_id'] === null) {
                            $sub->whereNull('users.company_id');
                        } else {
                            $sub->where('users.company_id', (int) $scope['company_id']);
                        }

                        if ($scope['scope'] !== Role::SCOPE_ALL_BRANCHES) {
                            if ($scope['branch_id'] === null) {
                                $sub->whereNull('users.branch_id');
                            } else {
                                $sub->where('users.branch_id', (int) $scope['branch_id']);
                            }
                        }
                    });
                }
            })->orWhereHas('activeWorkspaceMemberships', function (Builder $mq) use ($scopes): void {
                $mq->where(function (Builder $inner) use ($scopes): void {
                    foreach ($scopes as $scope) {
                        $inner->orWhere(function (Builder $sub) use ($scope): void {
                            if ($scope['company_id'] === null) {
                                $sub->whereNull('company_id');
                            } else {
                                $sub->where('company_id', (int) $scope['company_id']);
                            }

                            if ($scope['scope'] !== Role::SCOPE_ALL_BRANCHES) {
                                if ($scope['branch_id'] === null) {
                                    $sub->whereNull('branch_id');
                                } else {
                                    $sub->where('branch_id', (int) $scope['branch_id']);
                                }
                            }
                        });
                    }
                });
            });
        });
    }

    /**
     * Synchronize the user's primary (company_id, branch_id, role) row inside user_workspace_memberships.
     */
    public function ensurePrimaryWorkspaceSynced(?int $actorId = null): void
    {
        if ($this->isServerScoped()) {
            return;
        }

        if ($this->company_id === null && $this->branch_id === null) {
            return;
        }

        $roleModel = Role::findBySlug((string) $this->role);
        $scope = $roleModel?->scope ?? Role::SCOPE_BRANCH;
        $targetBranchId = $scope === Role::SCOPE_ALL_BRANCHES ? null : $this->branch_id;

        $this->workspaceMemberships()
            ->where('is_primary', true)
            ->where(function (Builder $q) use ($targetBranchId): void {
                if ($this->company_id === null) {
                    $q->whereNotNull('company_id');
                } else {
                    $q->where('company_id', '!=', $this->company_id)->orWhereNull('company_id');
                }

                if ($targetBranchId === null) {
                    $q->orWhereNotNull('branch_id');
                } else {
                    $q->orWhere('branch_id', '!=', $targetBranchId)->orWhereNull('branch_id');
                }
            })
            ->update(['is_primary' => false]);

        $existing = $this->workspaceMemberships()
            ->where(fn (Builder $q) => $this->company_id === null ? $q->whereNull('company_id') : $q->where('company_id', $this->company_id))
            ->where(fn (Builder $q) => $targetBranchId === null ? $q->whereNull('branch_id') : $q->where('branch_id', $targetBranchId))
            ->first();

        if ($existing) {
            $existing->forceFill([
                'role' => (string) $this->role,
                'is_primary' => true,
                'is_active' => true,
            ])->save();
        } else {
            $this->workspaceMemberships()->create([
                'company_id' => $this->company_id,
                'branch_id' => $targetBranchId,
                'role' => (string) $this->role,
                'is_primary' => true,
                'is_active' => true,
                'granted_by' => $actorId,
            ]);
        }
    }

    /**
     * @return array<int, string>
     */
    public function resolvedPermissions(): array
    {
        if ($this->isSuperAdmin()) {
            return array_keys(config('shieldpass.permissions_catalog', []));
        }

        $roleModel = $this->roleModel();
        if ($roleModel !== null) {
            if (! $roleModel->is_active) {
                return [];
            }

            return is_array($roleModel->permissions) ? array_values($roleModel->permissions) : [];
        }

        $defaults = Role::defaultSystemPermissions();

        return $defaults[Role::canonicalSlug($this->effectiveRole())] ?? [];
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

        foreach ($this->accessibleWorkspaceScopes() as $scope) {
            if ($scope['company_id'] === null && $companyId === null) {
                return true;
            }
            if ($scope['company_id'] !== null && $companyId !== null && (int) $scope['company_id'] === (int) $companyId) {
                return true;
            }
        }

        return false;
    }

    public function canAccessBranch(?int $branchId, ?int $companyId = null): bool
    {
        if ($this->isServerScoped()) {
            return true;
        }

        $resolvedCompanyId = $companyId;
        if ($resolvedCompanyId === null && $branchId !== null) {
            $resolvedCompanyId = Branch::query()->whereKey($branchId)->value('company_id');
            $resolvedCompanyId = $resolvedCompanyId !== null ? (int) $resolvedCompanyId : null;
        }

        foreach ($this->accessibleWorkspaceScopes() as $scope) {
            $coMatch = ($scope['company_id'] === null && $resolvedCompanyId === null)
                || ($scope['company_id'] !== null && $resolvedCompanyId !== null && (int) $scope['company_id'] === (int) $resolvedCompanyId);

            if (! $coMatch) {
                continue;
            }

            if ($scope['scope'] === Role::SCOPE_ALL_BRANCHES) {
                return true;
            }

            if ($scope['branch_id'] === null && $branchId === null) {
                return true;
            }

            if ($scope['branch_id'] !== null && $branchId !== null && (int) $scope['branch_id'] === (int) $branchId) {
                return true;
            }
        }

        return false;
    }

    public function scopeCompanyQuery(Builder $query, string $companyColumn = 'company_id'): Builder
    {
        if ($this->isServerScoped()) {
            return $query;
        }

        $scopes = $this->accessibleWorkspaceScopes();
        if ($scopes->isEmpty()) {
            return $query->whereRaw('1 = 0');
        }

        $ids = $scopes->pluck('company_id')->filter(fn ($v) => $v !== null)->map(fn ($v) => (int) $v)->unique()->values()->all();
        $hasNull = $scopes->contains(fn (array $s) => $s['company_id'] === null);

        if (count($ids) === 1 && ! $hasNull) {
            return $query->where($companyColumn, $ids[0]);
        }

        if ($ids === [] && $hasNull) {
            return $query->whereNull($companyColumn);
        }

        return $query->where(function (Builder $q) use ($companyColumn, $ids, $hasNull): void {
            if ($ids !== []) {
                $q->whereIn($companyColumn, $ids);
            }
            if ($hasNull) {
                $ids !== [] ? $q->orWhereNull($companyColumn) : $q->whereNull($companyColumn);
            }
        });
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

        $scopes = $this->accessibleWorkspaceScopes();
        if ($scopes->isEmpty()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $outer) use ($scopes, $column, $companyColumn): void {
            foreach ($scopes as $scope) {
                $outer->orWhere(function (Builder $sub) use ($scope, $column, $companyColumn): void {
                    if ($scope['company_id'] === null) {
                        $sub->whereNull($companyColumn);
                    } else {
                        $sub->where($companyColumn, (int) $scope['company_id']);
                    }

                    if ($scope['scope'] !== Role::SCOPE_ALL_BRANCHES) {
                        if ($scope['branch_id'] === null) {
                            $sub->whereNull($column);
                        } else {
                            $sub->where($column, (int) $scope['branch_id']);
                        }
                    }
                });
            }
        });
    }

    public function workspaceMemberships(): HasMany
    {
        return $this->hasMany(UserWorkspaceMembership::class);
    }

    public function activeWorkspaceMemberships(): HasMany
    {
        return $this->hasMany(UserWorkspaceMembership::class)->where('is_active', true);
    }

    public function workspaceInvitations(): HasMany
    {
        return $this->hasMany(WorkspaceInvitation::class, 'invited_user_id');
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
        try {
            $secret = $this->two_factor_secret;
        } catch (\Throwable) {
            return false;
        }

        return ! empty($secret)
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

        $hasRecovery = false;
        if ($appEnabled) {
            try {
                $codes = $this->two_factor_recovery_codes;
                $hasRecovery = is_array($codes) && count($codes) > 0;
            } catch (\Throwable) {
                $hasRecovery = false;
            }
        }

        return [
            'app' => $appEnabled,
            'email' => $emailEnabled,
            'recovery' => $hasRecovery,
        ];
    }

    public function hasTwoFactorEnabled(): bool
    {
        $methods = $this->allowedTwoFactorMethods();

        return $methods['app'] || $methods['email'];
    }

    public function roleLabel(): string
    {
        $role = $this->effectiveRole();
        $model = Role::findBySlug($role);
        if ($model !== null && $model->name !== '') {
            return $model->name;
        }

        return config("shieldpass.roles.{$role}", ucfirst(str_replace('_', ' ', $role)));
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

        if ($website->company_id === null) {
            return false;
        }

        foreach ($this->accessibleWorkspaceScopes() as $scope) {
            if ($scope['role'] === self::ROLE_MASTER_ADMIN && $scope['company_id'] !== null && (int) $scope['company_id'] === (int) $website->company_id) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine the WordPress login target (role + optional synced existing WP user) for the given website.
     *
     * @return array{wp_role: string, wp_user_id: int|null, wp_user_login: string|null, wp_user_email: string|null, auto_create_wp_user: bool}|null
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
                'auto_create_wp_user' => (bool) $permission->auto_create_wp_user,
            ];
        }

        // Direct one-click login for roles granted websites.direct_login within their branch scope.
        if ($this->hasPermission('websites.direct_login')) {
            return [
                'wp_role' => $website->default_wp_role ?: 'administrator',
                'wp_user_id' => $website->default_wp_user_id ? (int) $website->default_wp_user_id : null,
                'wp_user_login' => $website->default_wp_user_login,
                'wp_user_email' => $website->default_wp_user_email,
                'auto_create_wp_user' => false,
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

    /**
     * Determine whether this user is authorized to launch cPanel hosting login for the given website.
     */
    public function canLoginCpanelFor(Website $website): bool
    {
        if (! $this->is_active || ! $website->is_active || ! $website->hasConfiguredCpanelLogin()) {
            return false;
        }

        if (! $this->canAccessCompany($website->company_id) || ! $this->canAccessBranch($website->branch_id, $website->company_id)) {
            return false;
        }

        if ($this->hasPermission('websites.direct_login') || $this->canManageWebsite($website)) {
            return true;
        }

        if (! $website->cpanel_allow_employees) {
            return false;
        }

        return $this->activeWebsitePermissions()
            ->where('website_id', $website->id)
            ->exists();
    }
}
