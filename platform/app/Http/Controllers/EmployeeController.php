<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Project;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserWorkspaceMembership;
use App\Models\Website;
use App\Models\WorkspaceInvitation;
use App\Services\AuditLogger;
use App\Services\OffboardingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeController extends Controller
{
    public function __construct(
        private readonly OffboardingService $offboarding,
        private readonly AuditLogger $audit,
    ) {}

    private function userManagementBlockedMessage(User $actor): ?string
    {
        // ShieldPax Employee/User management is governed by Role Permissions (employees.manage),
        // NOT by the WordPress User Lock setting (which locks user creation/editing inside WordPress Admin).
        return null;
    }

    /**
     * @return array{blocked: bool, block_admin: bool, block_super_admin: bool, message: string|null}
     */
    private function userManagementPolicyFor(User $actor): array
    {
        return [
            'blocked' => false,
            'block_admin' => false,
            'block_super_admin' => false,
            'message' => null,
        ];
    }

    private function assertCanMutateEmployee(User $actor, User $employee): void
    {
        abort_unless($actor->hasPermission('employees.manage'), 403);
        abort_unless($employee->isAccessibleToActor($actor), 403, 'You can only manage users inside your own company or branch.');

        if (! $actor->isServerScoped() && $employee->belongsToOtherCompanyThan($actor->effectiveCompanyId())) {
            abort(403, 'This user also belongs to another company. Global account settings, password, 2FA, suspension, and deletion are restricted to Server Admins. You can manage or remove their workspace access inside your company.');
        }

        if ($employee->isSuperAdmin() && ! $actor->isSuperAdmin()) {
            abort(403, 'Only Server Super Administrators can modify a Server Super Administrator account.');
        }

        if (! $actor->isSuperAdmin() && $employee->id !== $actor->id && $employee->roleHierarchyLevel() > $actor->roleHierarchyLevel()) {
            abort(403, 'You cannot modify an account with a higher role hierarchy than your own.');
        }
    }

    public function index(Request $request): Response
    {
        return $this->renderDirectory($request, 'employees');
    }

    public function usersIndex(Request $request): Response
    {
        return $this->renderDirectory($request, 'users');
    }

    private function renderDirectory(Request $request, string $mode): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('employees.view') || $actor->hasPermission('employees.manage'), 403);

        $isEmployeesOnly = $mode === 'employees';
        $search = trim((string) $request->query('search', ''));
        $role = $isEmployeesOnly ? '' : (string) $request->query('role', '');
        $status = (string) $request->query('status', '');
        $companyId = $actor->hasGlobalCompanyScope() ? (string) $request->query('company_id', '') : '';
        $branchId = $actor->hasGlobalBranchScope() ? (string) $request->query('branch_id', '') : '';

        $query = $actor->scopeUsersInActorScope(User::query())
            ->with([
                'company:id,name,code',
                'branch:id,name,code',
                'activeWorkspaceMemberships.company:id,name,code',
                'activeWorkspaceMemberships.branch:id,name,code',
            ])
            ->withCount(['activeWebsitePermissions as websites_count', 'projects as projects_count']);

        if ($isEmployeesOnly) {
            $query->where(function ($eq): void {
                $eq->whereIn('users.role', [User::ROLE_EMPLOYEE, User::ROLE_DEVELOPER])
                    ->orWhereHas('activeWorkspaceMemberships', fn ($mq) => $mq->whereIn('role', [User::ROLE_EMPLOYEE, User::ROLE_DEVELOPER]));
            });
        }

        if ($companyId === 'hq') {
            $query->whereNull('users.company_id');
        } elseif ($companyId !== '') {
            $coInt = (int) $companyId;
            $query->where(function ($cq) use ($coInt): void {
                $cq->where('users.company_id', $coInt)
                    ->orWhereHas('activeWorkspaceMemberships', fn ($mq) => $mq->where('company_id', $coInt));
            });
        }

        if ($branchId === 'hq') {
            $query->whereNull('users.branch_id');
        } elseif ($branchId !== '') {
            $brInt = (int) $branchId;
            $query->where(function ($bq) use ($brInt): void {
                $bq->where('users.branch_id', $brInt)
                    ->orWhereHas('activeWorkspaceMemberships', fn ($mq) => $mq->where('branch_id', $brInt));
            });
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('department', 'like', "%{$search}%")
                    ->orWhere('job_title', 'like', "%{$search}%");
            });
        }

        if ($role !== '') {
            if ($role === User::ROLE_TEAM_LEAD) {
                $query->whereIn('role', [User::ROLE_TEAM_LEAD, User::ROLE_PROJECT_MANAGER]);
            } elseif ($role === User::ROLE_EMPLOYEE) {
                $query->whereIn('role', [User::ROLE_EMPLOYEE, User::ROLE_DEVELOPER]);
            } else {
                $query->where('role', $role);
            }
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $employees = $query->orderByDesc('is_active')->orderBy('name')->paginate(20)->withQueryString()
            ->through(function (User $u) use ($actor): array {
                $isSharedCrossCompany = ! $actor->isServerScoped() && $u->belongsToOtherCompanyThan($actor->effectiveCompanyId());
                $visibleMemberships = $u->activeWorkspaceMemberships
                    ->filter(fn (UserWorkspaceMembership $m) => $actor->isServerScoped() || ($actor->canAccessCompany($m->company_id) && $actor->canAccessBranch($m->branch_id, $m->company_id)))
                    ->values();

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'avatar_url' => $u->avatarUrl(),
                    'role' => $u->role,
                    'role_label' => $u->roleLabel(),
                    'company_id' => $u->company_id,
                    'company' => $u->company && ($actor->isServerScoped() || $actor->canAccessCompany($u->company_id))
                        ? $u->company->only(['id', 'name', 'code'])
                        : ($visibleMemberships->first()?->company?->only(['id', 'name', 'code']) ?? null),
                    'branch_id' => $u->branch_id,
                    'branch' => $u->branch && ($actor->isServerScoped() || $actor->canAccessBranch($u->branch_id, $u->company_id))
                        ? $u->branch->only(['id', 'name', 'code'])
                        : ($visibleMemberships->first()?->branch?->only(['id', 'name', 'code']) ?? null),
                    'workspaces_count' => $visibleMemberships->count(),
                    'is_shared_multi_company' => $isSharedCrossCompany,
                    'job_title' => $u->job_title,
                    'department' => $u->department,
                    'phone' => $u->phone,
                    'is_active' => $u->is_active,
                    'two_factor_enabled' => $u->hasTwoFactorEnabled(),
                    'two_factor_app_enabled' => $u->hasAppTwoFactorEnabled(),
                    'two_factor_email_enabled' => $u->hasEmailTwoFactorEnabled(),
                    'websites_count' => $u->websites_count,
                    'projects_count' => $u->projects_count,
                    'last_login_at' => $u->last_login_at?->toIso8601String(),
                    'deactivated_at' => $u->deactivated_at?->toIso8601String(),
                    'created_at' => $u->created_at?->toIso8601String(),
                    'can_manage' => $actor->hasPermission('employees.manage')
                        && ! $isSharedCrossCompany
                        && $u->id !== $actor->id
                        && (! $u->isSuperAdmin() || $actor->isSuperAdmin())
                        && ($actor->isSuperAdmin() || $u->roleHierarchyLevel() <= $actor->roleHierarchyLevel()),
                ];
            });

        $pendingInvitations = $actor->hasPermission('employees.manage')
            ? $actor->scopeCompanyQuery(WorkspaceInvitation::query())
                ->where('status', WorkspaceInvitation::STATUS_PENDING)
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->when($actor->isBranchScoped(), fn ($q) => $q->where('branch_id', $actor->effectiveBranchId()))
                ->with(['company:id,name,code', 'branch:id,name,code', 'inviter:id,name'])
                ->latest('created_at')
                ->limit(25)
                ->get()
                ->map(fn (WorkspaceInvitation $inv) => [
                    'id' => $inv->id,
                    'email' => $inv->email,
                    'company' => $inv->company?->only(['id', 'name', 'code']),
                    'branch' => $inv->branch?->only(['id', 'name', 'code']),
                    'role' => $inv->role,
                    'role_label' => $inv->roleLabel(),
                    'note' => $inv->note,
                    'inviter_name' => $inv->inviter?->name ?? 'Administrator',
                    'expires_at' => $inv->expires_at?->toIso8601String(),
                    'created_at' => $inv->created_at?->toIso8601String(),
                ])
                ->values()
            : collect();

        $assignableRoles = Role::assignableMapFor($actor);
        if ($isEmployeesOnly) {
            $assignableRoles = array_key_exists(User::ROLE_EMPLOYEE, $assignableRoles)
                ? [User::ROLE_EMPLOYEE => $assignableRoles[User::ROLE_EMPLOYEE]]
                : [User::ROLE_EMPLOYEE => 'Employee'];
        }
        $roleScopesBySlug = Role::allCached()->mapWithKeys(fn (Role $r) => [$r->slug => $r->scope])->all();

        $companies = $actor->hasGlobalCompanyScope()
            ? Company::query()->orderBy('name')->get(['id', 'name', 'code', 'status'])
            : collect();

        $allBranches = $actor->hasGlobalBranchScope()
            ? $actor->scopeCompanyQuery(Branch::query())
                ->orderBy('name')
                ->get(['id', 'company_id', 'name', 'code', 'status'])
            : collect();

        $branches = $allBranches
            ->when($companyId === 'hq', fn ($c) => $c->whereNull('company_id'))
            ->when($companyId !== '' && $companyId !== 'hq', fn ($c) => $c->where('company_id', (int) $companyId))
            ->values();

        return Inertia::render('Employees/Index', [
            'directoryMode' => $mode,
            'basePath' => $isEmployeesOnly ? '/employees' : '/users',
            'employees' => $employees,
            'roles' => $assignableRoles,
            'allRoles' => Role::allLabelsMap(),
            'roleScopesBySlug' => $roleScopesBySlug,
            'companies' => $companies,
            'branches' => $branches,
            'allBranches' => $allBranches,
            'canManageEmployees' => $actor->hasPermission('employees.manage'),
            'pendingInvitations' => $pendingInvitations,
            'inviteRoles' => collect(Role::assignableMapFor($actor))
                ->filter(fn ($label, $slug) => (Role::findBySlug($slug)?->scope ?? Role::SCOPE_BRANCH) !== Role::SCOPE_SERVER)
                ->all(),
            'userManagementPolicy' => $this->userManagementPolicyFor($actor),
            'filters' => [
                'search' => $search,
                'role' => $role,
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
        abort_unless($actor->hasPermission('employees.manage'), 403);

        if ($blockMessage = $this->userManagementBlockedMessage($actor)) {
            abort(403, $blockMessage);
        }

        $assignableSlugs = array_keys(Role::assignableMapFor($actor));
        // Allow legacy aliases when submitted programmatically if their canonical role is assignable
        if (in_array(User::ROLE_TEAM_LEAD, $assignableSlugs, true)) {
            $assignableSlugs[] = User::ROLE_PROJECT_MANAGER;
        }
        if (in_array(User::ROLE_EMPLOYEE, $assignableSlugs, true)) {
            $assignableSlugs[] = User::ROLE_DEVELOPER;
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:190', 'unique:users,email'],
            'role' => ['required', Rule::in(array_unique($assignableSlugs))],
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'department' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->mixedCase()->numbers()],
        ]);

        $targetRoleModel = Role::findBySlug($validated['role']);
        $targetScope = $targetRoleModel?->scope ?? Role::SCOPE_BRANCH;

        if ($targetScope === Role::SCOPE_SERVER) {
            $companyId = null;
            $branchId = null;
        } elseif ($actor->isBranchScoped()) {
            $companyId = $actor->company_id;
            $branchId = $actor->branch_id;
        } elseif ($targetScope === Role::SCOPE_ALL_BRANCHES) {
            $branchId = null;
            $companyId = $actor->hasGlobalCompanyScope()
                ? (! empty($validated['company_id']) ? (int) $validated['company_id'] : null)
                : $actor->company_id;
        } else {
            $selectedBranch = ! empty($validated['branch_id']) ? Branch::query()->find((int) $validated['branch_id']) : null;
            if ($selectedBranch && ! $actor->canAccessBranch($selectedBranch->id, $selectedBranch->company_id)) {
                abort(403, 'Cannot assign user to a branch outside your company.');
            }
            $branchId = $selectedBranch?->id;
            if ($validated['role'] === User::ROLE_BRANCH_ADMIN && $branchId === null) {
                return back()->withErrors([
                    'branch_id' => 'Please select a branch for a Branch Admin account.',
                ]);
            }
            $companyId = $actor->hasGlobalCompanyScope()
                ? ($selectedBranch?->company_id ?? (! empty($validated['company_id']) ? (int) $validated['company_id'] : null))
                : $actor->company_id;
        }

        if ($companyId !== null) {
            $company = Company::query()->findOrFail($companyId);
            if (! $company->canAddUser()) {
                return back()->withErrors([
                    'email' => "Company '{$company->name}' has reached its maximum user limit ({$company->max_users}).",
                ]);
            }
        }

        $employee = User::query()->create([
            'name' => $validated['name'],
            'email' => strtolower(trim($validated['email'])),
            'role' => $validated['role'],
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'job_title' => $validated['job_title'] ?? null,
            'department' => $validated['department'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'password' => $validated['password'],
            'is_active' => true,
        ]);

        $employee->ensurePrimaryWorkspaceSynced($actor->id);

        $this->audit->log('employee', 'employee.created', "Created employee account {$employee->email} ({$employee->roleLabel()}).", [
            'actor_id' => $actor->id,
            'target_user_id' => $employee->id,
            'company_id' => $employee->company_id,
            'branch_id' => $employee->branch_id,
        ], 'info', 'success', $request);

        $mailResult = app(\App\Services\EmailTemplateService::class)->sendWelcomeEmail($employee);
        $msg = "Employee '{$employee->name}' created. You can now assign client websites and projects below.";
        if ($mailResult['ok'] && empty($mailResult['skipped'])) {
            $msg .= " Welcome email sent to {$employee->email}.";
        } elseif (! empty($mailResult['skipped'])) {
            $msg .= ' (Welcome email skipped — notifications or Welcome template are disabled in Email & Templates.)';
        } elseif (! $mailResult['ok']) {
            $msg .= ' (Welcome email failed: '.$mailResult['message'].')';
        }

        return redirect()->route('employees.show', $employee)
            ->with('success', $msg);
    }

    public function show(Request $request, User $employee): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless(
            ($actor->hasPermission('employees.view') || $actor->hasPermission('employees.manage'))
            && $employee->isAccessibleToActor($actor),
            403
        );

        $employee->ensurePrimaryWorkspaceSynced();
        $employee->load(['company:id,name,code', 'branch:id,name,code']);

        $isSharedMultiCompany = ! $actor->isServerScoped() && $employee->belongsToOtherCompanyThan($actor->effectiveCompanyId());
        $scopedSiteIds = $actor->isServerScoped()
            ? null
            : $actor->scopeBranchQuery(Website::query())->pluck('id');

        $permissions = $employee->websitePermissions()
            ->when($scopedSiteIds !== null, fn ($q) => $q->whereIn('website_id', $scopedSiteIds))
            ->with(['website:id,name,url,platform_type,connection_status,project_id', 'website.project:id,name', 'granter:id,name'])
            ->orderByDesc('is_active')
            ->orderByDesc('created_at')
            ->paginate(10, ['*'], 'perm_page')
            ->withQueryString()
            ->through(fn ($p) => [
                'id' => $p->id,
                'website_id' => $p->website_id,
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
                'is_active' => $p->is_active,
                'expires_at' => $p->expires_at?->toIso8601String(),
                'revoked_at' => $p->revoked_at?->toIso8601String(),
                'granted_by' => $p->granter?->name,
                'notes' => $p->notes,
            ]);

        $projects = $actor->scopeBranchQuery($employee->projects()->getQuery(), 'projects.branch_id', 'projects.company_id')
            ->get(['projects.id', 'projects.name', 'projects.code', 'projects.client_name', 'projects.status']);

        $revocations = $employee->revocationTasks()
            ->when($scopedSiteIds !== null, fn ($q) => $q->whereIn('website_id', $scopedSiteIds))
            ->with(['website:id,name,url', 'triggeredBy:id,name'])
            ->latest('created_at')
            ->paginate(10, ['*'], 'rev_page')
            ->withQueryString()
            ->through(fn ($t) => [
                'id' => $t->id,
                'website' => $t->website?->only(['id', 'name', 'url']),
                'reason' => $t->reason,
                'status' => $t->status,
                'attempts' => $t->attempts,
                'last_error' => $t->last_error,
                'completed_at' => $t->completed_at?->toIso8601String(),
                'created_at' => $t->created_at?->toIso8601String(),
            ]);

        $logs = ActivityLog::query()
            ->where(function ($q) use ($employee): void {
                $q->where('actor_id', $employee->id)->orWhere('target_user_id', $employee->id);
            })
            ->when(! $actor->isServerScoped(), fn ($q) => $actor->scopeBranchQuery($q, 'activity_logs.branch_id', 'activity_logs.company_id'))
            ->with(['actor:id,name,email', 'website:id,name,url'])
            ->latest('created_at')
            ->paginate(10, ['*'], 'logs_page')
            ->withQueryString()
            ->through(fn (ActivityLog $l) => [
                'id' => $l->id,
                'category' => $l->category,
                'event' => $l->event,
                'status' => $l->status,
                'message' => $l->message,
                'website' => $l->website?->only(['id', 'name']),
                'ip_address' => $l->ip_address,
                'created_at' => $l->created_at?->toIso8601String(),
            ]);

        $assignableRoles = Role::assignableMapFor($actor);
        if (! array_key_exists($employee->role, $assignableRoles)) {
            $assignableRoles[$employee->role] = $employee->roleLabel();
        }
        $roleScopesBySlug = Role::allCached()->mapWithKeys(fn (Role $r) => [$r->slug => $r->scope])->all();

        $availableSitesQuery = $actor->scopeBranchQuery(Website::query())->where('is_active', true);
        $availableProjectsQuery = $actor->scopeBranchQuery(Project::query())->where('status', Project::STATUS_ACTIVE);
        if (! $employee->isServerScoped()) {
            $employee->scopeBranchQuery($availableSitesQuery, 'websites.branch_id', 'websites.company_id');
            $employee->scopeBranchQuery($availableProjectsQuery, 'projects.branch_id', 'projects.company_id');
        }

        $companies = $actor->hasGlobalCompanyScope()
            ? Company::query()->orderBy('name')->get(['id', 'name', 'code', 'status'])
            : collect();

        $branches = $actor->hasGlobalBranchScope()
            ? $actor->scopeCompanyQuery(Branch::query())->orderBy('name')->get(['id', 'company_id', 'name', 'code', 'status'])
            : collect();

        $canMutate = $actor->hasPermission('employees.manage')
            && ! $isSharedMultiCompany
            && ($actor->isSuperAdmin() || (! $employee->isSuperAdmin() && $employee->roleHierarchyLevel() <= $actor->roleHierarchyLevel()));

        $canAssignWorkspaces = $actor->hasPermission('employees.manage')
            && ! $employee->isServerScoped()
            && ($actor->hasGlobalCompanyScope() || $actor->isCompanyScoped());

        $employeeWorkspaces = $employee->activeWorkspaceMemberships()
            ->with(['company:id,name,code,status', 'branch:id,name,code', 'granter:id,name'])
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->get()
            ->filter(fn (UserWorkspaceMembership $m) => $actor->isServerScoped() || ($actor->canAccessCompany($m->company_id) && $actor->canAccessBranch($m->branch_id, $m->company_id)))
            ->values()
            ->map(fn (UserWorkspaceMembership $m) => [
                'id' => $m->id,
                'company_id' => $m->company_id,
                'company' => $m->company?->only(['id', 'name', 'code', 'status']),
                'branch_id' => $m->branch_id,
                'branch' => $m->branch?->only(['id', 'name', 'code']),
                'role' => $m->role,
                'role_label' => $m->roleLabel(),
                'is_primary' => (bool) $m->is_primary,
                'granted_by' => $m->granter?->name,
                'created_at' => $m->created_at?->toIso8601String(),
                'can_remove' => $actor->hasPermission('employees.manage')
                    && $employee->activeWorkspaceMemberships()->count() > 1
                    && ($actor->hasGlobalCompanyScope() || ($actor->canAccessCompany($m->company_id) && $actor->canAccessBranch($m->branch_id, $m->company_id))),
            ]);

        $nonServerRoles = collect(Role::assignableMapFor($actor))
            ->filter(fn ($label, $slug) => (Role::findBySlug($slug)?->scope ?? Role::SCOPE_BRANCH) !== Role::SCOPE_SERVER)
            ->all();

        return Inertia::render('Employees/Show', [
            'employee' => [
                'id' => $employee->id,
                'name' => $employee->name,
                'email' => $employee->email,
                'avatar_url' => $employee->avatarUrl(),
                'role' => $employee->role,
                'role_label' => $employee->roleLabel(),
                'company_id' => $employee->company_id,
                'company' => ($actor->isServerScoped() || $actor->canAccessCompany($employee->company_id)) ? $employee->company?->only(['id', 'name', 'code']) : null,
                'branch_id' => $employee->branch_id,
                'branch' => ($actor->isServerScoped() || $actor->canAccessBranch($employee->branch_id, $employee->company_id)) ? $employee->branch?->only(['id', 'name', 'code']) : null,
                'job_title' => $employee->job_title,
                'department' => $employee->department,
                'phone' => $employee->phone,
                'is_active' => $employee->is_active,
                'two_factor_enabled' => $employee->hasTwoFactorEnabled(),
                'two_factor_app_enabled' => $employee->hasAppTwoFactorEnabled(),
                'two_factor_email_enabled' => $employee->hasEmailTwoFactorEnabled(),
                'last_login_at' => $employee->last_login_at?->toIso8601String(),
                'last_login_ip' => $employee->last_login_ip,
                'deactivated_at' => $employee->deactivated_at?->toIso8601String(),
                'created_at' => $employee->created_at?->toIso8601String(),
            ],
            'workspaces' => $employeeWorkspaces,
            'isSharedMultiCompany' => $isSharedMultiCompany,
            'canAssignWorkspaces' => $canAssignWorkspaces,
            'workspaceRoles' => $nonServerRoles,
            'permissions' => $permissions,
            'projects' => $projects,
            'revocations' => $revocations,
            'logs' => $logs,
            'availableWebsites' => $availableSitesQuery->orderBy('name')->get(['id', 'name', 'url', 'platform_type', 'connection_status', 'wp_users', 'default_wp_user_id', 'default_wp_user_login', 'default_wp_role']),
            'availableProjects' => $availableProjectsQuery->orderBy('name')->get(['id', 'name', 'code', 'client_name']),
            'roles' => $assignableRoles,
            'roleScopesBySlug' => $roleScopesBySlug,
            'companies' => $companies,
            'branches' => $branches,
            'wpRoles' => config('shieldpax.wp_roles'),
            'canManageEmployee' => $canMutate,
            'userManagementPolicy' => $this->userManagementPolicyFor($actor),
        ]);
    }

    public function update(Request $request, User $employee): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->assertCanMutateEmployee($actor, $employee);

        if ($blockMessage = $this->userManagementBlockedMessage($actor)) {
            abort(403, $blockMessage);
        }

        $assignableSlugs = array_keys(Role::assignableMapFor($actor));
        $assignableSlugs[] = $employee->role;
        if (in_array(User::ROLE_TEAM_LEAD, $assignableSlugs, true)) {
            $assignableSlugs[] = User::ROLE_PROJECT_MANAGER;
        }
        if (in_array(User::ROLE_EMPLOYEE, $assignableSlugs, true)) {
            $assignableSlugs[] = User::ROLE_DEVELOPER;
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:190', Rule::unique('users', 'email')->ignore($employee->id)],
            'role' => ['required', Rule::in(array_unique($assignableSlugs))],
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'department' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'password' => ['nullable', 'confirmed', Password::min(10)->letters()->mixedCase()->numbers()],
        ]);

        // Prevent demoting the sole remaining active Server Super Administrator
        if ($employee->isSuperAdmin() && $validated['role'] !== User::ROLE_SUPER_ADMIN) {
            $otherSuperAdmins = User::query()
                ->where('role', User::ROLE_SUPER_ADMIN)
                ->where('is_active', true)
                ->where('id', '!=', $employee->id)
                ->count();

            if ($otherSuperAdmins === 0) {
                return back()->with('error', 'Cannot change role: at least one active Server Super Administrator is required.');
            }
        }

        $targetRoleModel = Role::findBySlug($validated['role']);
        $targetScope = $targetRoleModel?->scope ?? Role::SCOPE_BRANCH;

        if ($targetScope === Role::SCOPE_SERVER) {
            $companyId = null;
            $branchId = null;
        } elseif ($actor->isBranchScoped()) {
            $companyId = $employee->company_id;
            $branchId = $employee->branch_id;
        } elseif ($targetScope === Role::SCOPE_ALL_BRANCHES) {
            $branchId = null;
            $companyId = $actor->hasGlobalCompanyScope()
                ? (array_key_exists('company_id', $validated)
                    ? (! empty($validated['company_id']) ? (int) $validated['company_id'] : null)
                    : $employee->company_id)
                : $employee->company_id;
        } else {
            $selectedBranch = array_key_exists('branch_id', $validated)
                ? (! empty($validated['branch_id']) ? Branch::query()->find((int) $validated['branch_id']) : null)
                : $employee->branch;
            if ($selectedBranch && ! $actor->canAccessBranch($selectedBranch->id, $selectedBranch->company_id)) {
                abort(403, 'Cannot assign user to a branch outside your company.');
            }
            $branchId = $selectedBranch?->id;
            if ($validated['role'] === User::ROLE_BRANCH_ADMIN && $branchId === null) {
                return back()->withErrors([
                    'branch_id' => 'Please select a branch for a Branch Admin account.',
                ]);
            }
            $companyId = $actor->hasGlobalCompanyScope()
                ? ($selectedBranch?->company_id ?? (array_key_exists('company_id', $validated)
                    ? (! empty($validated['company_id']) ? (int) $validated['company_id'] : null)
                    : $employee->company_id))
                : $employee->company_id;
        }

        $updateData = [
            'name' => $validated['name'],
            'email' => strtolower(trim($validated['email'])),
            'role' => $validated['role'],
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'job_title' => $validated['job_title'] ?? null,
            'department' => $validated['department'] ?? null,
            'phone' => $validated['phone'] ?? null,
        ];

        if (! empty($validated['password'])) {
            $updateData['password'] = $validated['password'];
        }

        $employee->update($updateData);
        $employee->ensurePrimaryWorkspaceSynced($actor->id);

        $this->audit->log('employee', 'employee.updated', "Updated employee {$employee->email} ({$employee->roleLabel()}).", [
            'actor_id' => $actor->id,
            'target_user_id' => $employee->id,
            'company_id' => $employee->company_id,
            'branch_id' => $employee->branch_id,
            'metadata' => ['password_changed' => ! empty($validated['password'])],
        ], 'info', 'success', $request);

        return back()->with('success', 'Employee account updated.');
    }

    public function deactivate(Request $request, User $employee): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->assertCanMutateEmployee($actor, $employee);

        if ($employee->id === $actor->id) {
            return back()->with('error', 'You cannot deactivate your own active account.');
        }

        if ($employee->isSuperAdmin()) {
            $otherSuperAdmins = User::query()
                ->where('role', User::ROLE_SUPER_ADMIN)
                ->where('is_active', true)
                ->where('id', '!=', $employee->id)
                ->count();

            if ($otherSuperAdmins === 0) {
                return back()->with('error', 'Cannot deactivate the only active Server Super Administrator.');
            }
        }

        $reason = (string) $request->input('reason', 'employee_offboarded');
        $summary = $this->offboarding->offboardEmployee($employee, $actor, $reason);

        $revokedSites = count($summary['site_revocations']);
        $completedSites = collect($summary['site_revocations'])->where('status', 'completed')->count();

        $this->notifySecurityAlert(
            'Employee Offboarded & Revoked',
            "{$employee->name} ({$employee->email}) was deactivated & offboarded ({$reason}). {$summary['permissions_revoked']} website permission(s) revoked, {$summary['tokens_invalidated']} pending token(s) invalidated, and {$completedSites}/{$revokedSites} site session(s) terminated.",
            $actor,
            $request
        );

        return back()->with(
            'warning',
            "Employee {$employee->name} deactivated & offboarded: {$summary['permissions_revoked']} website permission(s) revoked, {$summary['tokens_invalidated']} pending token(s) invalidated, and {$completedSites}/{$revokedSites} connected WordPress site session(s) revoked immediately."
        );
    }

    public function suspend(Request $request, User $employee): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->assertCanMutateEmployee($actor, $employee);

        if ($employee->id === $actor->id) {
            return back()->with('error', 'You cannot suspend your own active account.');
        }

        if ($employee->isSuperAdmin()) {
            $otherSuperAdmins = User::query()
                ->where('role', User::ROLE_SUPER_ADMIN)
                ->where('is_active', true)
                ->where('id', '!=', $employee->id)
                ->count();

            if ($otherSuperAdmins === 0) {
                return back()->with('error', 'Cannot suspend the only active Server Super Administrator.');
            }
        }

        $reason = (string) $request->input('reason', 'user_suspended');
        $summary = $this->offboarding->suspendEmployee($employee, $actor, $reason);

        $revokedSites = count($summary['site_revocations']);
        $completedSites = collect($summary['site_revocations'])->where('status', 'completed')->count();

        $this->notifySecurityAlert(
            'Employee Account Suspended',
            "{$employee->name} ({$employee->email}) was suspended ({$reason}). Central login blocked and {$completedSites}/{$revokedSites} connected site session(s) terminated.",
            $actor,
            $request
        );

        return back()->with(
            'warning',
            "User {$employee->name} suspended: central login blocked, {$summary['tokens_invalidated']} pending token(s) invalidated, and {$completedSites}/{$revokedSites} connected WordPress session(s) terminated. Assigned website permissions are preserved for reactivation."
        );
    }

    public function destroy(Request $request, User $employee): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->assertCanMutateEmployee($actor, $employee);

        if ($employee->id === $actor->id) {
            return back()->with('error', 'You cannot delete your own active account.');
        }

        if ($employee->isSuperAdmin()) {
            $otherSuperAdmins = User::query()
                ->where('role', User::ROLE_SUPER_ADMIN)
                ->where('is_active', true)
                ->where('id', '!=', $employee->id)
                ->count();

            if ($otherSuperAdmins === 0) {
                return back()->with('error', 'Cannot delete the only active Server Super Administrator.');
            }
        }

        $deletedEmail = $employee->email;
        $deletedName = $employee->name;
        $deletedRoleSlug = $employee->role;
        $deletedRole = $employee->roleLabel();
        $deletedBranchId = $employee->branch_id;
        $deletedAvatarPath = $employee->avatar_path;

        // Cleanly kill central & WordPress sessions and revoke permissions before deleting
        $this->offboarding->offboardEmployee($employee, $actor, 'user_deleted');

        $employee->delete();

        if ($deletedAvatarPath) {
            try {
                $abs = storage_path('app/'.ltrim((string) $deletedAvatarPath, '/'));
                if (is_file($abs)) {
                    @unlink($abs);
                }
            } catch (\Throwable) {
                // Non-fatal avatar file cleanup
            }
        }

        $this->audit->log('employee', 'employee.deleted', "Permanently deleted user account {$deletedName} ({$deletedEmail}, {$deletedRole}).", [
            'actor_id' => $actor->id,
            'branch_id' => $deletedBranchId,
            'metadata' => [
                'deleted_email' => $deletedEmail,
                'deleted_name' => $deletedName,
                'deleted_role' => $deletedRole,
            ],
        ], 'critical', 'success', $request);

        $isEmployeeRole = in_array($deletedRoleSlug, [User::ROLE_EMPLOYEE, User::ROLE_DEVELOPER], true);
        $referer = (string) $request->headers->get('referer', '');
        $targetRoute = (! $isEmployeeRole || str_contains($referer, '/users')) ? 'users.index' : 'employees.index';

        return redirect()->route($targetRoute)
            ->with('warning', "User '{$deletedName}' ({$deletedEmail}) has been permanently deleted and revoked from all connected WordPress sites.");
    }

    public function activate(Request $request, User $employee): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->assertCanMutateEmployee($actor, $employee);

        $employee->forceFill([
            'is_active' => true,
            'deactivated_at' => null,
            'deactivated_by' => null,
        ])->save();

        $this->audit->log('employee', 'employee.activated', "Reactivated employee account {$employee->email}.", [
            'actor_id' => $actor->id,
            'target_user_id' => $employee->id,
            'branch_id' => $employee->branch_id,
        ], 'info', 'success', $request);

        return back()->with('success', "Employee '{$employee->name}' reactivated. Re-assign website permissions explicitly if needed.");
    }

    public function resetTwoFactor(Request $request, User $employee): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->assertCanMutateEmployee($actor, $employee);

        $employee->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
            'two_factor_app_enabled' => false,
            'two_factor_email_enabled' => false,
            'two_factor_email_code_hash' => null,
            'two_factor_email_expires_at' => null,
            'two_factor_email_sent_at' => null,
        ])->save();

        $this->audit->log('security', 'employee.2fa_reset', "Reset 2FA configuration for {$employee->email}.", [
            'actor_id' => $actor->id,
            'target_user_id' => $employee->id,
            'branch_id' => $employee->branch_id,
        ], 'warning', 'success', $request);

        return back()->with('warning', "Two-factor authentication has been reset for {$employee->name}.");
    }

    private function notifySecurityAlert(string $eventTitle, string $eventSummary, User $actor, Request $request): void
    {
        try {
            $mailer = app(\App\Services\EmailTemplateService::class);
            $recipients = [];
            $supportEmail = trim((string) \App\Models\SystemSetting::getValue('support_email', ''));
            if ($supportEmail !== '' && filter_var($supportEmail, FILTER_VALIDATE_EMAIL)) {
                $recipients[strtolower($supportEmail)] = 'Security Team';
            }

            if ($recipients === []) {
                User::query()
                    ->where('role', User::ROLE_SUPER_ADMIN)
                    ->where('is_active', true)
                    ->limit(5)
                    ->get(['name', 'email'])
                    ->each(function (User $admin) use (&$recipients): void {
                        $key = strtolower(trim($admin->email));
                        if ($key !== '') {
                            $recipients[$key] = $admin->name;
                        }
                    });
            }

            $auditUrl = rtrim((string) config('app.url'), '/').'/security-audit';
            foreach ($recipients as $email => $recipientName) {
                $mailer->send('security_alert', $email, [
                    'recipient_name' => $recipientName,
                    'event_title' => $eventTitle,
                    'event_summary' => $eventSummary,
                    'actor_name' => "{$actor->name} ({$actor->email})",
                    'ip_address' => (string) $request->ip(),
                    'occurred_at' => now()->toDayDateTimeString(),
                    'action_url' => $auditUrl,
                ]);
            }
        } catch (\Throwable) {
            // Non-blocking security email alert
        }
    }
}
