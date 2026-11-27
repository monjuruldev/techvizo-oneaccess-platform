<?php

namespace App\Http\Controllers;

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
        abort_unless($user->isAdmin() || $user->isProjectManager(), 403);

        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $tierPriority = (string) $request->query('tier_priority', '');

        $query = Project::query()
            ->when(! $user->isAdmin(), fn ($q) => $q->whereIn('id', $user->projects()->pluck('projects.id')))
            ->withCount(['websites', 'users']);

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

        return Inertia::render('Projects/Index', [
            'projects' => $projects,
            'projectTiers' => config('oneaccess.project_tiers'),
            'filters' => [
                'search' => $search,
                'status' => $status,
                'tier_priority' => $tierPriority,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isAdmin(), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50', 'unique:projects,code'],
            'client_name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::in([Project::STATUS_ACTIVE, Project::STATUS_ON_HOLD, Project::STATUS_ARCHIVED])],
            'tier_priority' => ['sometimes', 'nullable', Rule::in(Project::TIERS)],
        ]);

        $code = ! empty($validated['code'])
            ? Str::upper(Str::slug($validated['code'], '-'))
            : Str::upper(Str::slug($validated['name'], '-')).'-'.random_int(100, 999);

        while (Project::query()->where('code', $code)->exists()) {
            $code = Str::upper(Str::slug($validated['name'], '-')).'-'.random_int(1000, 9999);
        }

        $project = Project::query()->create([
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
            'metadata' => ['tier_priority' => $project->tier_priority],
        ], 'info', 'success', $request);

        return redirect()->route('projects.show', $project)->with('success', "Project '{$project->name}' created.");
    }

    public function show(Request $request, Project $project): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(
            $user->isAdmin() || ($user->isProjectManager() && $user->projects()->where('projects.id', $project->id)->exists()),
            403
        );

        $project->load([
            'websites:id,project_id,name,url,platform_type,environment,connection_status,is_active,last_connected_at',
            'users:id,name,email,role,job_title,is_active',
        ]);

        $allEmployees = User::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role', 'job_title']);

        return Inertia::render('Projects/Show', [
            'project' => [
                'id' => $project->id,
                'name' => $project->name,
                'code' => $project->code,
                'client_name' => $project->client_name,
                'description' => $project->description,
                'status' => $project->status,
                'tier_priority' => $project->tier_priority ?: Project::TIER_3,
                'tier_label' => $project->tierLabel(),
                'created_at' => $project->created_at?->toIso8601String(),
                'websites' => $project->websites,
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
            'wpRoles' => config('oneaccess.wp_roles'),
            'projectTiers' => config('oneaccess.project_tiers'),
            'canEditProject' => $user->isAdmin(),
        ]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isAdmin(), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:50', Rule::unique('projects', 'code')->ignore($project->id)],
            'client_name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::in([Project::STATUS_ACTIVE, Project::STATUS_ON_HOLD, Project::STATUS_ARCHIVED])],
            'tier_priority' => ['sometimes', 'nullable', Rule::in(Project::TIERS)],
        ]);

        $project->update([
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
            'metadata' => ['tier_priority' => $project->tier_priority],
        ], 'info', 'success', $request);

        return back()->with('success', 'Project details updated.');
    }

    public function syncMember(Request $request, Project $project): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless(
            $actor->isAdmin() || ($actor->isProjectManager() && $actor->managedProjects()->where('projects.id', $project->id)->exists()),
            403
        );

        $validated = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'project_role' => ['required', Rule::in(['manager', 'member'])],
        ]);

        if ($validated['project_role'] === 'manager' && ! $actor->isAdmin()) {
            abort(403, 'Only administrators can assign project managers.');
        }

        $project->users()->syncWithoutDetaching([
            $validated['user_id'] => [
                'role' => $validated['project_role'],
                'assigned_by' => $actor->id,
            ],
        ]);

        $member = User::query()->find($validated['user_id']);
        $this->audit->log('project', 'project.member_assigned', "Assigned {$member?->email} as {$validated['project_role']} on {$project->name}.", [
            'actor_id' => $actor->id,
            'target_user_id' => (int) $validated['user_id'],
            'project_id' => $project->id,
        ], 'info', 'success', $request);

        return back()->with('success', 'Employee assigned to project.');
    }

    public function removeMember(Request $request, Project $project, User $employee): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless(
            $actor->isAdmin() || ($actor->isProjectManager() && $actor->managedProjects()->where('projects.id', $project->id)->exists()),
            403
        );

        $project->users()->detach($employee->id);

        $this->audit->log('project', 'project.member_removed', "Removed {$employee->email} from project {$project->name}.", [
            'actor_id' => $actor->id,
            'target_user_id' => $employee->id,
            'project_id' => $project->id,
        ], 'info', 'success', $request);

        return back()->with('success', "Removed {$employee->name} from project.");
    }

    public function destroy(Request $request, Project $project): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isAdmin(), 403);

        $name = $project->name;
        $project->delete();

        $this->audit->log('project', 'project.deleted', "Deleted project {$name}.", [
            'actor_id' => $actor->id,
            'metadata' => ['name' => $name],
        ], 'warning', 'success', $request);

        return redirect()->route('projects.index')->with('success', "Project '{$name}' deleted.");
    }
}
