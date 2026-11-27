<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Project;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->hasPermission('projects.view') || $user->hasPermission('projects.manage'), 403);

        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $tierPriority = (string) $request->query('tier_priority', '');
        $companyId = $user->hasGlobalCompanyScope() ? (string) $request->query('company_id', '') : '';
        $branchId = $user->hasGlobalBranchScope() ? (string) $request->query('branch_id', '') : '';

        $query = $user->scopeBranchQuery(Project::query(), 'projects.branch_id')
            ->with(['company:id,name,code', 'branch:id,name,code'])
            ->when(! $user->hasPermission('projects.manage'), fn ($q) => $q->whereIn('projects.id', $user->projects()->pluck('projects.id')))
            ->withCount(['websites', 'users']);

        if ($companyId === 'hq') {
            $query->whereNull('projects.company_id');
        } elseif ($companyId !== '') {
            $query->where('projects.company_id', (int) $companyId);
        }

        if ($branchId === 'hq') {
            $query->whereNull('projects.branch_id');
        } elseif ($branchId !== '') {
            $query->where('projects.branch_id', (int) $branchId);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('client_name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($tierPriority !== '' && in_array($tierPriority, Project::TIERS, true)) {
            $query->where('tier_priority', $tierPriority);
        }

        $projects = $query->orderBy('tier_priority')->orderByDesc('created_at')->paginate(20)->withQueryString()
            ->through(fn (Project $p) => [
                'id' => $p->id,
                'company_id' => $p->company_id,
                'company' => $p->company?->only(['id', 'name', 'code']),
                'branch_id' => $p->branch_id,
                'branch' => $p->branch?->only(['id', 'name', 'code']),
                'name' => $p->name,
                'code' => $p->code,
                'client_name' => $p->client_name,
                'description' => $p->description,
                'status' => $p->status,
                'tier_priority' => $p->tier_priority ?: Project::TIER_3,
                'tier_label' => $p->tierLabel(),
                'websites_count' => $p->websites_count,
                'users_count' => $p->users_count,
                'created_at' => $p->created_at?->toIso8601String(),
            ]);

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

        return Inertia::render('Projects/Index', [
            'projects' => $projects,
            'companies' => $companies,
            'branches' => $branches,
            'allBranches' => $allBranches,
            'projectTiers' => config('shieldpass.project_tiers'),
            'filters' => [
                'search' => $search,
                'status' => $status,
                'tier_priority' => $tierPriority,
                'company_id' => $companyId,
                'branch_id' => $branchId,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('projects.manage'), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50', 'unique:projects,code'],
            'client_name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::in([Project::STATUS_ACTIVE, Project::STATUS_ON_HOLD, Project::STATUS_ARCHIVED])],
            'tier_priority' => ['sometimes', 'nullable', Rule::in(Project::TIERS)],
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ]);

        $selectedBranch = ! empty($validated['branch_id']) ? Branch::query()->find((int) $validated['branch_id']) : null;
        if ($selectedBranch && ! $actor->canAccessBranch($selectedBranch->id, $selectedBranch->company_id)) {
            abort(403, 'Cannot assign a project to a branch outside your company or branch scope.');
        }

        $branchId = $actor->isBranchScoped()
            ? $actor->branch_id
            : $selectedBranch?->id;

        $companyId = $actor->hasGlobalCompanyScope()
            ? ($selectedBranch?->company_id ?? (! empty($validated['company_id']) ? (int) $validated['company_id'] : null))
            : $actor->company_id;

        $code = ! empty($validated['code'])
            ? Str::upper(Str::slug($validated['code'], '-'))
            : Str::upper(Str::slug($validated['name'], '-')).'-'.random_int(100, 999);

        while (Project::query()->where('code', $code)->exists()) {
            $code = Str::upper(Str::slug($validated['name'], '-')).'-'.random_int(1000, 9999);
        }

        $project = Project::query()->create([
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'name' => $validated['name'],
            'code' => $code,
            'client_name' => $validated['client_name'],
            'description' => $validated['description'] ?? null,
            'status' => $validated['status'],
            'tier_priority' => ! empty($validated['tier_priority']) ? $validated['tier_priority'] : Project::TIER_3,
            'created_by' => $actor->id,
        ]);

        $this->audit->log('project', 'project.created', "Created client project {$project->name} ({$project->code}, {$project->tierLabel()}).", [
            'actor_id' => $actor->id,
            'project_id' => $project->id,
            'company_id' => $project->company_id,
            'branch_id' => $project->branch_id,
            'metadata' => ['tier_priority' => $project->tier_priority],
        ], 'info', 'success', $request);

        return redirect()->route('projects.show', $project)->with('success', "Project '{$project->name}' created.");
    }

    public function show(Request $request, Project $project): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canAccessCompany($project->company_id) && $user->canAccessBranch($project->branch_id, $project->company_id), 403);
        abort_unless(
            $user->hasPermission('projects.manage')
            || (($user->hasPermission('projects.view') || $user->isTeamLead()) && $user->projects()->where('projects.id', $project->id)->exists()),
            403
        );

        $project->load([
            'company:id,name,code',
            'branch:id,name,code',
            'websites',
            'users:id,name,email,role,company_id,branch_id,job_title,is_active',
        ]);

        $allEmployees = $user->scopeUsersInActorScope(User::query())
            ->where('is_active', true)
            ->with(['activeWorkspaceMemberships.company:id,status'])
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role', 'company_id', 'branch_id', 'job_title'])
            ->filter(function (User $emp) use ($user, $project): bool {
                if (! $emp->isAccessibleToActor($user)) {
                    return false;
                }
                if ($project->company_id !== null && ! $emp->isServerScoped() && ! $emp->canAccessCompany($project->company_id)) {
                    return false;
                }
                if ($project->branch_id !== null && $emp->isBranchScoped() && ! $emp->canAccessBranch($project->branch_id, $project->company_id)) {
                    return false;
                }

                return true;
            })
            ->map(fn (User $emp) => $emp->only(['id', 'name', 'email', 'role', 'job_title']))
            ->values();

        $companies = $user->hasGlobalCompanyScope()
            ? Company::query()->orderBy('name')->get(['id', 'name', 'code', 'status'])
            : collect();

        $branches = $user->hasGlobalBranchScope()
            ? $user->scopeCompanyQuery(Branch::query())->orderBy('name')->get(['id', 'company_id', 'name', 'code', 'status'])
            : collect();

        return Inertia::render('Projects/Show', [
            'project' => [
                'id' => $project->id,
                'company_id' => $project->company_id,
                'company' => $project->company?->only(['id', 'name', 'code']),
                'branch_id' => $project->branch_id,
                'branch' => $project->branch?->only(['id', 'name', 'code']),
                'name' => $project->name,
                'code' => $project->code,
                'client_name' => $project->client_name,
                'description' => $project->description,
                'status' => $project->status,
                'tier_priority' => $project->tier_priority ?: Project::TIER_3,
                'tier_label' => $project->tierLabel(),
                'created_at' => $project->created_at?->toIso8601String(),
                'websites' => $project->websites->map(fn (\App\Models\Website $w) => [
                    'id' => $w->id,
                    'name' => $w->name,
                    'url' => $w->url,
                    'platform_type' => $w->platform_type,
                    'environment' => $w->environment,
                    'connection_status' => $w->connection_status,
                    'is_active' => $w->is_active,
                    'last_connected_at' => $w->last_connected_at?->toIso8601String(),
                    'can_login' => $user->permittedWpRoleFor($w) !== null,
                    'wp_role' => $user->permittedWpRoleFor($w),
                    'can_cpanel_login' => $user->canLoginCpanelFor($w),
                    'cpanel_enabled' => (bool) $w->cpanel_enabled,
                    'cpanel_auth_type' => $w->cpanel_auth_type ?: \App\Models\Website::CPANEL_AUTH_CREDENTIALS,
                    'cpanel_host_label' => $w->cpanelHostLabel(),
                    'can_manage' => $user->canManageWebsite($w),
                ])->values(),
                'members' => $project->users->map(fn (User $u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'role' => $u->role,
                    'job_title' => $u->job_title,
                    'is_active' => $u->is_active,
                    'project_role' => $u->pivot->role,
                ]),
            ],
            'employees' => $allEmployees,
            'companies' => $companies,
            'branches' => $branches,
            'wpRoles' => config('shieldpass.wp_roles'),
            'projectTiers' => config('shieldpass.project_tiers'),
            'canEditProject' => $user->hasPermission('projects.manage'),
        ]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless(
            $actor->hasPermission('projects.manage')
            && $actor->canAccessCompany($project->company_id)
            && $actor->canAccessBranch($project->branch_id, $project->company_id),
            403
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:50', Rule::unique('projects', 'code')->ignore($project->id)],
            'client_name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::in([Project::STATUS_ACTIVE, Project::STATUS_ON_HOLD, Project::STATUS_ARCHIVED])],
            'tier_priority' => ['sometimes', 'nullable', Rule::in(Project::TIERS)],
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ]);

        $selectedBranch = array_key_exists('branch_id', $validated) && ! empty($validated['branch_id'])
            ? Branch::query()->find((int) $validated['branch_id'])
            : null;
        if ($selectedBranch && ! $actor->canAccessBranch($selectedBranch->id, $selectedBranch->company_id)) {
            abort(403, 'Cannot assign a project to a branch outside your company or branch scope.');
        }

        $branchId = $actor->isBranchScoped()
            ? $project->branch_id
            : (array_key_exists('branch_id', $validated) ? $selectedBranch?->id : $project->branch_id);

        $companyId = $actor->hasGlobalCompanyScope()
            ? ($selectedBranch?->company_id ?? (array_key_exists('company_id', $validated)
                ? (! empty($validated['company_id']) ? (int) $validated['company_id'] : null)
                : $project->company_id))
            : $project->company_id;

        $project->update([
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'name' => $validated['name'],
            'code' => Str::upper(Str::slug($validated['code'], '-')),
            'client_name' => $validated['client_name'],
            'description' => $validated['description'] ?? null,
            'status' => $validated['status'],
            'tier_priority' => ! empty($validated['tier_priority']) ? $validated['tier_priority'] : ($project->tier_priority ?: Project::TIER_3),
        ]);

        $this->audit->log('project', 'project.updated', "Updated project {$project->name} ({$project->tierLabel()}).", [
            'actor_id' => $actor->id,
            'project_id' => $project->id,
            'company_id' => $project->company_id,
            'branch_id' => $project->branch_id,
            'metadata' => ['tier_priority' => $project->tier_priority],
        ], 'info', 'success', $request);

        return back()->with('success', 'Project details updated.');
    }

    public function syncMember(Request $request, Project $project): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->canAccessCompany($project->company_id) && $actor->canAccessBranch($project->branch_id, $project->company_id), 403);
        abort_unless(
            $actor->hasPermission('projects.manage')
            || (($actor->hasPermission('permissions.manage') || $actor->isTeamLead()) && $actor->managedProjects()->where('projects.id', $project->id)->exists()),
            403
        );

        $validated = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'project_role' => ['required', Rule::in(['manager', 'member'])],
        ]);

        if ($validated['project_role'] === 'manager' && ! $actor->hasPermission('projects.manage')) {
            abort(403, 'Only administrators can assign project managers / team leads.');
        }

        $member = User::query()->findOrFail($validated['user_id']);
        if (! $member->isAccessibleToActor($actor)) {
            abort(403, 'Cannot assign an employee from another company or branch.');
        }
        if ($project->company_id !== null && ! $member->isServerScoped() && ! $member->canAccessCompany($project->company_id)) {
            abort(403, 'Selected employee belongs to a different company than this project.');
        }
        if ($project->branch_id !== null && $member->isBranchScoped() && ! $member->canAccessBranch($project->branch_id, $project->company_id)) {
            abort(403, 'Selected employee belongs to a different branch than this project.');
        }

        $project->users()->syncWithoutDetaching([
            $validated['user_id'] => [
                'role' => $validated['project_role'],
                'assigned_by' => $actor->id,
            ],
        ]);

        $this->audit->log('project', 'project.member_assigned', "Assigned {$member->email} as {$validated['project_role']} on {$project->name}.", [
            'actor_id' => $actor->id,
            'target_user_id' => $member->id,
            'project_id' => $project->id,
            'branch_id' => $project->branch_id,
        ], 'info', 'success', $request);

        return back()->with('success', 'Employee assigned to project.');
    }

    public function removeMember(Request $request, Project $project, User $employee): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->canAccessCompany($project->company_id) && $actor->canAccessBranch($project->branch_id, $project->company_id), 403);
        abort_unless(
            $actor->hasPermission('projects.manage')
            || (($actor->hasPermission('permissions.manage') || $actor->isTeamLead()) && $actor->managedProjects()->where('projects.id', $project->id)->exists()),
            403
        );

        $project->users()->detach($employee->id);

        $this->audit->log('project', 'project.member_removed', "Removed {$employee->email} from project {$project->name}.", [
            'actor_id' => $actor->id,
            'target_user_id' => $employee->id,
            'project_id' => $project->id,
            'company_id' => $project->company_id,
            'branch_id' => $project->branch_id,
        ], 'info', 'success', $request);

        return back()->with('success', "Removed {$employee->name} from project.");
    }

    public function destroy(Request $request, Project $project): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('projects.manage') && $actor->canAccessCompany($project->company_id) && $actor->canAccessBranch($project->branch_id, $project->company_id), 403);

        $name = $project->name;
        $companyId = $project->company_id;
        $branchId = $project->branch_id;
        $project->delete();

        $this->audit->log('project', 'project.deleted', "Deleted project {$name}.", [
            'actor_id' => $actor->id,
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'metadata' => ['name' => $name],
        ], 'warning', 'success', $request);

        return redirect()->route('projects.index')->with('success', "Project '{$name}' deleted.");
    }
}
