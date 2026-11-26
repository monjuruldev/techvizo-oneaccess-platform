<?php

namespace App\Http\Controllers;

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
        abort_unless($user->isAdmin() || $user->isProjectManager(), 403);

        $websiteId = (string) $request->query('website_id', '');
        $userId = (string) $request->query('user_id', '');
        $wpRole = (string) $request->query('wp_role', '');
        $status = (string) $request->query('status', 'active');

        $manageableSiteIds = $user->isAdmin()
            ? null
            : Website::query()->whereIn('project_id', $user->managedProjects()->pluck('projects.id'))->pluck('id');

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
                'is_active' => $p->is_active,
                'expires_at' => $p->expires_at?->toIso8601String(),
                'revoked_at' => $p->revoked_at?->toIso8601String(),
                'granted_by' => $p->granter?->name,
                'notes' => $p->notes,
                'updated_at' => $p->updated_at?->toIso8601String(),
            ]);

        $websites = Website::query()
            ->when($manageableSiteIds !== null, fn ($q) => $q->whereIn('id', $manageableSiteIds))
            ->orderBy('name')
            ->get(['id', 'name', 'url', 'project_id', 'connection_status']);

        $projects = Project::query()
            ->when(! $user->isAdmin(), fn ($q) => $q->whereIn('id', $user->managedProjects()->pluck('projects.id')))
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'client_name']);

        $employees = User::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role']);

        return Inertia::render('Permissions/Index', [
            'permissions' => $permissions,
            'websites' => $websites,
            'projects' => $projects,
            'employees' => $employees,
            'wpRoles' => config('oneaccess.wp_roles'),
            'filters' => [
                'website_id' => $websiteId,
                'user_id' => $userId,
                'wp_role' => $wpRole,
                'status' => $status,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isAdmin() || $actor->isProjectManager(), 403);

        $validated = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'website_ids' => ['required_without:project_id', 'array'],
            'website_ids.*' => ['integer', 'exists:websites,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'wp_role' => ['required', Rule::in(array_keys(config('oneaccess.wp_roles')))],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $employee = User::query()->findOrFail($validated['user_id']);
        if (! $employee->is_active) {
            return back()->with('error', 'Cannot assign website access to a deactivated employee.');
        }

        $targetWebsiteIds = collect($validated['website_ids'] ?? []);
        if (! empty($validated['project_id'])) {
            $project = Project::query()->findOrFail($validated['project_id']);
            if (! $actor->isAdmin() && ! $actor->managedProjects()->where('projects.id', $project->id)->exists()) {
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
        }

        $assignedCount = 0;
        foreach ($websites as $website) {
            $existing = WebsitePermission::query()
                ->where('website_id', $website->id)
                ->where('user_id', $employee->id)
                ->first();

            $wasRevoked = $existing && ! $existing->is_active;

            WebsitePermission::query()->updateOrCreate(
                [
                    'website_id' => $website->id,
                    'user_id' => $employee->id,
                ],
                [
                    'wp_role' => $validated['wp_role'],
                    'is_active' => true,
                    'expires_at' => $validated['expires_at'] ?? null,
                    'granted_by' => $actor->id,
                    'revoked_at' => null,
                    'revoked_by' => null,
                    'notes' => $validated['notes'] ?? null,
                ]
            );

            if ($wasRevoked && $website->connection_status === Website::STATUS_CONNECTED) {
                $this->connector->restoreEmployeeOnWebsite($employee, $website, $validated['wp_role'], $actor);
            }

            $this->audit->log('permission', 'permission.granted', "Granted {$employee->email} ({$validated['wp_role']}) access to {$website->name}.", [
                'actor_id' => $actor->id,
                'target_user_id' => $employee->id,
                'website_id' => $website->id,
                'project_id' => $website->project_id,
                'metadata' => ['wp_role' => $validated['wp_role'], 'expires_at' => $validated['expires_at'] ?? null],
            ], 'info', 'success', $request);

            $assignedCount++;
        }

        return back()->with('success', "Granted {$employee->name} ({$validated['wp_role']}) access to {$assignedCount} website(s).");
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
