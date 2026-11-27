<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Project;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsitePermission;
use App\Services\AuditLogger;
use App\Services\OffboardingService;
use App\Services\WordPressConnectorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PermissionController extends Controller
{
    public function __construct(
        private readonly OffboardingService $offboarding,
        private readonly WordPressConnectorService $connector,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->hasPermission('permissions.manage'), 403);

        $search = trim((string) $request->query('search', ''));
        $websiteId = (string) $request->query('website_id', '');
        $userId = (string) $request->query('user_id', '');
        $wpRole = (string) $request->query('wp_role', '');
        $status = (string) $request->query('status', 'active');
        $companyId = $user->hasGlobalCompanyScope() ? (string) $request->query('company_id', '') : '';
        $branchId = $user->hasGlobalBranchScope() ? (string) $request->query('branch_id', '') : '';

        $scopedWebsitesQuery = $user->scopeBranchQuery(Website::query());
        if ($companyId === 'hq') {
            $scopedWebsitesQuery->whereNull('company_id');
        } elseif ($companyId !== '') {
            $scopedWebsitesQuery->where('company_id', (int) $companyId);
        }
        if ($branchId === 'hq') {
            $scopedWebsitesQuery->whereNull('branch_id');
        } elseif ($branchId !== '') {
            $scopedWebsitesQuery->where('branch_id', (int) $branchId);
        }

        if ($user->hasPermission('websites.manage')) {
            $manageableSiteIds = (! $user->isServerScoped() || $companyId !== '' || $branchId !== '')
                ? (clone $scopedWebsitesQuery)->pluck('id')
                : null;
        } else {
            $manageableSiteIds = (clone $scopedWebsitesQuery)
                ->whereIn('project_id', $user->managedProjects()->pluck('projects.id'))
                ->pluck('id');
        }

        $query = WebsitePermission::query()
            ->with([
                'user:id,name,email,role,is_active',
                'website:id,name,url,platform_type,connection_status,project_id',
                'website.project:id,name,code',
                'granter:id,name',
            ]);

        if ($manageableSiteIds !== null) {
            $query->whereIn('website_id', $manageableSiteIds);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('wp_role', 'like', "%{$search}%")
                    ->orWhere('wp_user_login', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                    ->orWhereHas('website', fn ($wq) => $wq->where('name', 'like', "%{$search}%")->orWhere('url', 'like', "%{$search}%"));
            });
        }

        if ($websiteId !== '') {
            $query->where('website_id', (int) $websiteId);
        }

        if ($userId !== '') {
            $query->where('user_id', (int) $userId);
        }

        if ($wpRole !== '') {
            $query->where('wp_role', $wpRole);
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'revoked') {
            $query->where('is_active', false);
        }

        $permissions = $query->orderByDesc('is_active')->orderByDesc('updated_at')->paginate(25)->withQueryString()
            ->through(fn (WebsitePermission $p) => [
                'id' => $p->id,
                'user' => $p->user?->only(['id', 'name', 'email', 'role', 'is_active']),
                'website' => $p->website ? [
                    'id' => $p->website->id,
                    'name' => $p->website->name,
                    'url' => $p->website->url,
                    'platform_type' => $p->website->platform_type,
                    'connection_status' => $p->website->connection_status,
                    'project_name' => $p->website->project?->name,
                ] : null,
                'wp_role' => $p->wp_role,
                'wp_user_id' => $p->wp_user_id,
                'wp_user_login' => $p->wp_user_login,
                'wp_user_email' => $p->wp_user_email,
                'auto_create_wp_user' => (bool) $p->auto_create_wp_user,
                'is_active' => $p->is_active,
                'expires_at' => $p->expires_at?->toIso8601String(),
                'revoked_at' => $p->revoked_at?->toIso8601String(),
                'granted_by' => $p->granter?->name,
                'notes' => $p->notes,
                'updated_at' => $p->updated_at?->toIso8601String(),
            ]);

        $baseAllWebsitesQuery = $user->scopeBranchQuery(Website::query());
        if (! $user->hasPermission('websites.manage')) {
            $baseAllWebsitesQuery->whereIn('project_id', $user->managedProjects()->pluck('projects.id'));
        }
        $allWebsites = $baseAllWebsitesQuery
            ->orderBy('name')
            ->get(['id', 'name', 'url', 'company_id', 'branch_id', 'project_id', 'connection_status', 'wp_users', 'default_wp_user_id', 'default_wp_user_login', 'default_wp_role']);

        $websites = $allWebsites
            ->when($companyId === 'hq', fn ($c) => $c->whereNull('company_id'))
            ->when($companyId !== '' && $companyId !== 'hq', fn ($c) => $c->where('company_id', (int) $companyId))
            ->when($branchId === 'hq', fn ($c) => $c->whereNull('branch_id'))
            ->when($branchId !== '' && $branchId !== 'hq', fn ($c) => $c->where('branch_id', (int) $branchId))
            ->values();

        $allProjects = $user->scopeBranchQuery(Project::query())
            ->when(! $user->hasPermission('projects.manage'), fn ($q) => $q->whereIn('id', $user->managedProjects()->pluck('projects.id')))
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'client_name', 'company_id', 'branch_id']);

        $projects = $allProjects
            ->when($companyId === 'hq', fn ($c) => $c->whereNull('company_id'))
            ->when($companyId !== '' && $companyId !== 'hq', fn ($c) => $c->where('company_id', (int) $companyId))
            ->when($branchId === 'hq', fn ($c) => $c->whereNull('branch_id'))
            ->when($branchId !== '' && $branchId !== 'hq', fn ($c) => $c->where('branch_id', (int) $branchId))
            ->values();

        $allEmployees = $user->scopeUsersInActorScope(User::query())
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role', 'company_id', 'branch_id']);

        $employees = $allEmployees
            ->when($companyId === 'hq', fn ($c) => $c->whereNull('company_id'))
            ->when($companyId !== '' && $companyId !== 'hq', fn ($c) => $c->where('company_id', (int) $companyId))
            ->when($branchId === 'hq', fn ($c) => $c->whereNull('branch_id'))
            ->when($branchId !== '' && $branchId !== 'hq', fn ($c) => $c->where('branch_id', (int) $branchId))
            ->values();

        $companies = $user->hasGlobalCompanyScope()
            ? Company::query()->orderBy('name')->get(['id', 'name', 'code', 'status'])
            : collect();

        $allBranches = $user->hasGlobalBranchScope()
            ? $user->scopeCompanyQuery(Branch::query())
                ->orderBy('name')
                ->get(['id', 'company_id', 'name', 'code', 'status'])
            : collect();

        $branches = $allBranches
            ->when($companyId === 'hq', fn ($c) => $c->whereNull('company_id'))
            ->when($companyId !== '' && $companyId !== 'hq', fn ($c) => $c->where('company_id', (int) $companyId))
            ->values();

        return Inertia::render('Permissions/Index', [
            'permissions' => $permissions,
            'websites' => $websites,
            'allWebsites' => $allWebsites,
            'projects' => $projects,
            'allProjects' => $allProjects,
            'employees' => $employees,
            'allEmployees' => $allEmployees,
            'companies' => $companies,
            'branches' => $branches,
            'allBranches' => $allBranches,
            'wpRoles' => config('shieldpass.wp_roles'),
            'filters' => [
                'search' => $search,
                'website_id' => $websiteId,
                'user_id' => $userId,
                'wp_role' => $wpRole,
                'status' => $status,
                'company_id' => $companyId,
                'branch_id' => $branchId,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('permissions.manage'), 403);

        $validated = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'website_ids' => ['required_without:project_id', 'array'],
            'website_ids.*' => ['integer', 'exists:websites,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'wp_role' => ['required', Rule::in(array_keys(config('shieldpass.wp_roles')))],
            'wp_user_id' => ['nullable', 'integer', 'min:1'],
            'use_default_wp_user' => ['sometimes', 'boolean'],
            'auto_create_wp_user' => ['sometimes', 'boolean'],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $employee = User::query()->findOrFail($validated['user_id']);
        if (! $employee->isAccessibleToActor($actor)) {
            abort(403, 'You cannot manage website permissions for employees outside your company or branch.');
        }
        if (! $employee->is_active) {
            return back()->with('error', 'Cannot assign website access to a deactivated employee.');
        }

        $targetWebsiteIds = collect($validated['website_ids'] ?? []);
        if (! empty($validated['project_id'])) {
            $project = Project::query()->findOrFail($validated['project_id']);
            if (! $actor->canAccessCompany($project->company_id) || ! $actor->canAccessBranch($project->branch_id, $project->company_id)) {
                abort(403, 'You can only assign projects inside your company or branch.');
            }
            if (! $actor->hasPermission('websites.manage') && ! $actor->managedProjects()->where('projects.id', $project->id)->exists()) {
                abort(403, 'You can only assign websites in projects you manage.');
            }
            $targetWebsiteIds = $targetWebsiteIds->merge($project->websites()->pluck('id'));
        }

        $websites = Website::query()->whereIn('id', $targetWebsiteIds->unique()->values())->get();
        if ($websites->isEmpty()) {
            return back()->with('error', 'Please select at least one website (or a project containing websites).');
        }

        foreach ($websites as $website) {
            if (! $actor->canManageWebsite($website)) {
                abort(403, "You are not authorized to manage access for {$website->name}.");
            }
            if (! $employee->isServerScoped() && ! $employee->canAccessCompany($website->company_id)) {
                abort(403, "Employee {$employee->name} belongs to a different company than {$website->name}.");
            }
            if ($employee->isBranchScoped() && ! $employee->canAccessBranch($website->branch_id, $website->company_id)) {
                abort(403, "Employee {$employee->name} does not belong to the same branch as {$website->name}.");
            }
        }

        $allowedWpRoleKeys = array_keys(config('shieldpass.wp_roles'));
        $autoCreateWpUser = (bool) ($validated['auto_create_wp_user'] ?? false);
        $assignedCount = 0;
        $provisionedCount = 0;
        foreach ($websites as $website) {
            $existing = WebsitePermission::query()
                ->where('website_id', $website->id)
                ->where('user_id', $employee->id)
                ->first();

            $wasRevoked = $existing && ! $existing->is_active;

            $targetWpUserId = null;
            $targetWpUserLogin = null;
            $targetWpUserEmail = null;
            $effectiveRole = $validated['wp_role'];

            if ($autoCreateWpUser) {
                if ($website->connection_status === Website::STATUS_CONNECTED) {
                    $prov = $this->connector->provisionWpUserOnWebsite($employee, $website, $effectiveRole, $actor);
                    if ($prov['ok']) {
                        $targetWpUserId = $prov['wp_user_id'] ?? null;
                        $targetWpUserLogin = $prov['wp_user_login'] ?? null;
                        $targetWpUserEmail = $prov['wp_user_email'] ?? null;
                        $provisionedCount++;
                    }
                }
            } elseif (! empty($validated['wp_user_id'])) {
                $synced = $website->findSyncedWpUser((int) $validated['wp_user_id']);
                if ($synced !== null) {
                    $targetWpUserId = (int) $synced['id'];
                    $targetWpUserLogin = (string) ($synced['user_login'] ?? '');
                    $targetWpUserEmail = (string) ($synced['user_email'] ?? '');
                    if (! empty($synced['wp_role']) && in_array($synced['wp_role'], $allowedWpRoleKeys, true)) {
                        $effectiveRole = (string) $synced['wp_role'];
                    }
                }
            } elseif (! empty($validated['use_default_wp_user']) && $website->default_wp_user_id) {
                $targetWpUserId = (int) $website->default_wp_user_id;
                $targetWpUserLogin = $website->default_wp_user_login;
                $targetWpUserEmail = $website->default_wp_user_email;
                if ($website->default_wp_role && in_array($website->default_wp_role, $allowedWpRoleKeys, true)) {
                    $effectiveRole = (string) $website->default_wp_role;
                }
            }

            WebsitePermission::query()->updateOrCreate(
                [
                    'website_id' => $website->id,
                    'user_id' => $employee->id,
                ],
                [
                    'wp_role' => $effectiveRole,
                    'wp_user_id' => $targetWpUserId,
                    'wp_user_login' => $targetWpUserLogin,
                    'wp_user_email' => $targetWpUserEmail,
                    'auto_create_wp_user' => $autoCreateWpUser,
                    'is_active' => true,
                    'expires_at' => $validated['expires_at'] ?? null,
                    'granted_by' => $actor->id,
                    'revoked_at' => null,
                    'revoked_by' => null,
                    'notes' => $validated['notes'] ?? null,
                ]
            );

            if ($wasRevoked && ! $autoCreateWpUser && $website->connection_status === Website::STATUS_CONNECTED) {
                $this->connector->restoreEmployeeOnWebsite($employee, $website, $effectiveRole, $actor);
            }

            $this->audit->log('permission', 'permission.granted', "Granted {$employee->email} ({$effectiveRole}".($targetWpUserLogin ? " -> {$targetWpUserLogin}" : ($autoCreateWpUser ? ' [auto-create]' : '')).") access to {$website->name}.", [
                'actor_id' => $actor->id,
                'target_user_id' => $employee->id,
                'website_id' => $website->id,
                'project_id' => $website->project_id,
                'metadata' => [
                    'wp_role' => $effectiveRole,
                    'wp_user_id' => $targetWpUserId,
                    'wp_user_login' => $targetWpUserLogin,
                    'auto_create_wp_user' => $autoCreateWpUser,
                    'expires_at' => $validated['expires_at'] ?? null,
                ],
            ], 'info', 'success', $request);

            $assignedCount++;
        }

        $msg = "Granted {$employee->name} ({$validated['wp_role']}) access to {$assignedCount} website(s).";
        if ($autoCreateWpUser) {
            $msg .= $provisionedCount > 0
                ? " Provisioned {$provisionedCount} WordPress {$validated['wp_role']} account(s) immediately."
                : " WordPress {$validated['wp_role']} account(s) will be auto-created on first one-click login.";
        }

        return back()->with('success', $msg);
    }

    public function revoke(Request $request, WebsitePermission $permission): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $permission->load(['website', 'user']);

        abort_unless($actor->canManageWebsite($permission->website), 403);

        $task = $this->offboarding->revokeSingleWebsiteAccess($permission, $actor, 'permission_revoked');

        $message = "Revoked {$permission->user->name}'s access to {$permission->website->name}.";
        if ($task) {
            $message .= $task->status === 'completed'
                ? ' Active WordPress sessions were destroyed immediately.'
                : ' Remote WordPress session revocation queued for automatic retry.';
        }

        return back()->with('warning', $message);
    }
}
