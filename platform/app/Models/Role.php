<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class Role extends Model
{
    use HasFactory;

    public const SCOPE_SERVER = 'server';
    public const SCOPE_ALL_BRANCHES = 'all_branches';
    public const SCOPE_BRANCH = 'branch';

    public const SCOPES = [
        self::SCOPE_SERVER,
        self::SCOPE_ALL_BRANCHES,
        self::SCOPE_BRANCH,
    ];

    public const CACHE_KEY = 'shieldpass.roles.catalog';

    protected $fillable = [
        'slug',
        'name',
        'description',
        'scope',
        'hierarchy_level',
        'permissions',
        'is_system',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'hierarchy_level' => 'integer',
            'permissions' => 'array',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Normalize legacy role aliases (`project_manager` -> `team_lead`, `developer` -> `employee`)
     * when resolving Role definitions so existing DB records and tests stay 100% compatible.
     */
    public static function canonicalSlug(string $slug): string
    {
        return match ($slug) {
            User::ROLE_PROJECT_MANAGER => User::ROLE_TEAM_LEAD,
            User::ROLE_DEVELOPER => User::ROLE_EMPLOYEE,
            default => $slug,
        };
    }

    public static function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return Collection<string, self>
     */
    public static function allCached(): Collection
    {
        try {
            if (! Schema::hasTable('roles')) {
                return collect();
            }

            return Cache::remember(self::CACHE_KEY, 300, fn () => static::query()
                ->orderByDesc('hierarchy_level')
                ->orderBy('name')
                ->get()
                ->keyBy('slug'));
        } catch (\Throwable) {
            return collect();
        }
    }

    public static function findBySlug(string $slug): ?self
    {
        $catalog = self::allCached();

        return $catalog->get($slug) ?? $catalog->get(self::canonicalSlug($slug));
    }

    /**
     * Build the assignable slug => label map permitted for the given acting user.
     *
     * @return array<string, string>
     */
    public static function assignableMapFor(User $actor): array
    {
        $catalog = self::allCached()->where('is_active', true);

        if ($catalog->isEmpty()) {
            return config('shieldpass.roles', []);
        }

        if ($actor->isSuperAdmin()) {
            return $catalog->mapWithKeys(fn (self $r) => [$r->slug => $r->name])->all();
        }

        $actorLevel = $actor->roleHierarchyLevel();
        $isBranchScoped = $actor->isBranchScoped();
        $isCompanyScoped = $actor->isCompanyScoped();

        return $catalog
            ->filter(function (self $r) use ($actorLevel, $isBranchScoped, $isCompanyScoped): bool {
                if ($r->slug === User::ROLE_SUPER_ADMIN) {
                    return false;
                }
                if ($isBranchScoped && $r->scope !== self::SCOPE_BRANCH) {
                    return false;
                }
                if ($isCompanyScoped && $r->scope === self::SCOPE_SERVER) {
                    return false;
                }

                // Non-super-admins can assign roles strictly below their own level
                // (or equal for Server Admin creating another Server Admin).
                if ($actorLevel >= 90) {
                    return $r->hierarchy_level <= $actorLevel;
                }

                return $r->hierarchy_level < $actorLevel;
            })
            ->mapWithKeys(fn (self $r) => [$r->slug => $r->name])
            ->all();
    }

    /**
     * All active + system role labels keyed by slug (including legacy aliases for filter/display).
     *
     * @return array<string, string>
     */
    public static function allLabelsMap(): array
    {
        $catalog = self::allCached();
        if ($catalog->isEmpty()) {
            return config('shieldpass.roles', []);
        }

        return $catalog->mapWithKeys(fn (self $r) => [$r->slug => $r->name])->all();
    }

    /**
     * Default permission arrays for resetting built-in system roles.
     *
     * @return array<string, array<int, string>>
     */
    public static function defaultSystemPermissions(): array
    {
        return [
            User::ROLE_SUPER_ADMIN => array_keys(config('shieldpass.permissions_catalog', [])),
            User::ROLE_ADMIN => [
                'companies.view',
                'companies.manage',
                'branches.view',
                'branches.manage',
                'employees.view',
                'employees.manage',
                'projects.view',
                'projects.manage',
                'websites.view_all',
                'websites.manage',
                'websites.health_check',
                'websites.direct_login',
                'permissions.manage',
                'access_requests.review',
                'activity_logs.view_all',
                'activity_logs.export',
                'activity_logs.delete',
                'security_audit.view',
                'integrations.manage',
            ],
            User::ROLE_MASTER_ADMIN => [
                'branches.view',
                'branches.manage',
                'employees.view',
                'employees.manage',
                'projects.view',
                'projects.manage',
                'websites.view_all',
                'websites.manage',
                'websites.health_check',
                'websites.direct_login',
                'permissions.manage',
                'access_requests.review',
                'activity_logs.view_all',
                'activity_logs.export',
                'security_audit.view',
            ],
            User::ROLE_BRANCH_ADMIN => [
                'employees.view',
                'employees.manage',
                'projects.view',
                'projects.manage',
                'websites.view_all',
                'websites.manage',
                'websites.health_check',
                'websites.direct_login',
                'permissions.manage',
                'access_requests.review',
                'activity_logs.view_all',
                'activity_logs.export',
                'security_audit.view',
            ],
            User::ROLE_TEAM_LEAD => [
                'projects.view',
                'websites.health_check',
                'permissions.manage',
                'access_requests.review',
                'activity_logs.export',
            ],
            User::ROLE_EMPLOYEE => [],
        ];
    }
}
