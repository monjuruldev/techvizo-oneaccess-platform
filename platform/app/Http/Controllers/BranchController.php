<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Project;
use App\Models\User;
use App\Models\Website;
use App\Services\AuditLogger;
use App\Services\CodeUniquenessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BranchController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CodeUniquenessService $codes,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->hasPermission('branches.view') && $user->hasGlobalBranchScope(), 403);

        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $companyId = $user->hasGlobalCompanyScope() ? (string) $request->query('company_id', '') : '';

        $query = $user->scopeCompanyQuery(Branch::query(), 'branches.company_id')
            ->with(['company:id,name,code,status'])
            ->withCount(['users', 'projects', 'websites']);

        if ($companyId === 'hq') {
            $query->whereNull('branches.company_id');
        } elseif ($companyId !== '') {
            $query->where('branches.company_id', (int) $companyId);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%");
            });
        }

        if ($status !== '') {
            $query->where('status', $status);
        }

        $canManage = $user->hasPermission('branches.manage');

        $branches = $query->orderBy('name')->paginate(20)->withQueryString()
            ->through(fn (Branch $b) => [
                'id' => $b->id,
                'company_id' => $b->company_id,
                'company' => $b->company?->only(['id', 'name', 'code', 'status']),
                'name' => $b->name,
                'code' => $b->code,
                'status' => $b->status,
                'location' => $b->location,
                'country' => $b->country,
                'region' => $b->region,
                'contact_email' => $b->contact_email,
                'notes' => $b->notes,
                'users_count' => $b->users_count,
                'projects_count' => $b->projects_count,
                'websites_count' => $b->websites_count,
                'api_key' => $canManage ? $b->encodedApiKey() : null,
                'created_at' => $b->created_at?->toIso8601String(),
            ]);

        $companies = $user->hasGlobalCompanyScope()
            ? Company::query()->orderBy('name')->get(['id', 'name', 'code', 'status'])
            : collect();

        return Inertia::render('Branches/Index', [
            'branches' => $branches,
            'companies' => $companies,
            'canManageBranches' => $canManage,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'company_id' => $companyId,
            ],
        ]);
    }

    public function show(Request $request, Branch $branch): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless(
            ($actor->hasPermission('branches.view') || $actor->hasPermission('branches.manage'))
            && $actor->canAccessCompany($branch->company_id)
            && $actor->canAccessBranch($branch->id, $branch->company_id),
            403
        );

        $branch->load(['company:id,name,code,status', 'creator:id,name,email']);

        $canManage = $actor->hasPermission('branches.manage')
            && $actor->hasGlobalBranchScope()
            && $actor->canAccessCompany($branch->company_id);

        $employees = $branch->users()
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role,
                'role_label' => $u->roleLabel(),
                'job_title' => $u->job_title,
                'department' => $u->department,
                'is_active' => $u->is_active,
                'two_factor_enabled' => $u->hasTwoFactorEnabled(),
                'last_login_at' => $u->last_login_at?->toIso8601String(),
            ]);

        $projects = $branch->projects()
            ->withCount(['websites', 'users'])
            ->orderBy('tier_priority')
            ->orderBy('name')
            ->get()
            ->map(fn (Project $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'code' => $p->code,
                'client_name' => $p->client_name,
                'tier_priority' => $p->tier_priority ?: Project::TIER_3,
                'status' => $p->status,
                'websites_count' => $p->websites_count,
                'users_count' => $p->users_count,
                'created_at' => $p->created_at?->toIso8601String(),
            ]);

        $websites = $branch->websites()
            ->with(['project:id,name,code,tier_priority'])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Website $w) => [
                'id' => $w->id,
                'name' => $w->name,
                'url' => $w->url,
                'platform_type' => $w->platform_type,
                'environment' => $w->environment,
                'connection_status' => $w->connection_status,
                'wp_version' => $w->wp_version,
                'total_updates_count' => $w->totalUpdatesCount(),
                'project' => $w->project?->only(['id', 'name', 'code', 'tier_priority']),
                'can_login' => $actor->permittedWpRoleFor($w) !== null,
                'wp_role' => $actor->permittedWpRoleFor($w),
                'can_cpanel_login' => $actor->canLoginCpanelFor($w),
                'cpanel_enabled' => (bool) $w->cpanel_enabled,
                'cpanel_auth_type' => $w->cpanel_auth_type ?: Website::CPANEL_AUTH_CREDENTIALS,
                'cpanel_host_label' => $w->cpanelHostLabel(),
                'can_manage' => $actor->canManageWebsite($w),
                'last_connected_at' => $w->last_connected_at?->toIso8601String(),
            ]);

        $recentLogs = $branch->activityLogs()
            ->with(['actor:id,name,email', 'website:id,name,url'])
            ->latest('created_at')
            ->limit(30)
            ->get()
            ->map(fn (ActivityLog $l) => [
                'id' => $l->id,
                'source' => $l->source,
                'category' => $l->category,
                'event' => $l->event,
                'severity' => $l->severity,
                'status' => $l->status,
                'message' => $l->message,
                'ip_address' => $l->ip_address,
                'metadata' => $l->metadata,
                'actor' => $l->actor?->only(['id', 'name', 'email']),
                'website' => $l->website?->only(['id', 'name', 'url']),
                'created_at' => $l->created_at?->toIso8601String(),
            ]);

        $companies = $actor->hasGlobalCompanyScope()
            ? Company::query()->orderBy('name')->get(['id', 'name', 'code', 'status'])
            : collect();

        return Inertia::render('Branches/Show', [
            'branch' => [
                'id' => $branch->id,
                'company_id' => $branch->company_id,
                'company' => $branch->company?->only(['id', 'name', 'code', 'status']),
                'name' => $branch->name,
                'code' => $branch->code,
                'status' => $branch->status,
                'location' => $branch->location,
                'country' => $branch->country,
                'region' => $branch->region,
                'contact_email' => $branch->contact_email,
                'notes' => $branch->notes,
                'api_key' => $canManage ? $branch->encodedApiKey() : null,
                'creator' => $branch->creator?->only(['id', 'name', 'email']),
                'created_at' => $branch->created_at?->toIso8601String(),
                'updated_at' => $branch->updated_at?->toIso8601String(),
                'users_count' => $employees->count(),
                'active_users_count' => $employees->where('is_active', true)->count(),
                'projects_count' => $projects->count(),
                'websites_count' => $websites->count(),
                'connected_websites_count' => $websites->where('connection_status', Website::STATUS_CONNECTED)->count(),
            ],
            'companies' => $companies,
            'employees' => $employees,
            'projects' => $projects,
            'websites' => $websites,
            'recentLogs' => $recentLogs,
            'canManageBranches' => $canManage,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('branches.manage') && $actor->hasGlobalBranchScope(), 403);

        $validated = $request->validate([
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50'],
            'status' => ['required', Rule::in([Branch::STATUS_ACTIVE, Branch::STATUS_INACTIVE])],
            'location' => ['nullable', 'string', 'max:150'],
            'country' => ['nullable', 'string', 'max:120'],
            'region' => ['nullable', 'string', 'max:120'],
            'contact_email' => ['nullable', 'email', 'max:190'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $companyId = $actor->hasGlobalCompanyScope()
            ? (! empty($validated['company_id']) ? (int) $validated['company_id'] : null)
            : $actor->company_id;

        if ($companyId !== null) {
            $company = Company::query()->findOrFail($companyId);
            if (! $company->canAddBranch()) {
                return back()->withErrors([
                    'name' => "Company '{$company->name}' has reached its maximum branch limit ({$company->max_branches}).",
                ]);
            }
        }

        if (! empty($validated['code'])) {
            $check = $this->codes->check(CodeUniquenessService::ENTITY_BRANCH, (string) $validated['code']);
            if (! $check['valid'] || ! $check['available']) {
                return back()->withErrors(['code' => $check['message']])->withInput();
            }
            $code = $check['normalized_code'];
        } else {
            $base = $this->codes->normalize((string) $validated['name']) ?: 'BR';
            $code = mb_substr($base, 0, 34).'-'.random_int(10, 99);
            while ($this->codes->existsAnywhere($code)) {
                $code = mb_substr($base, 0, 32).'-'.random_int(100, 999);
            }
        }

        $branch = Branch::query()->create([
            'company_id' => $companyId,
            'name' => trim($validated['name']),
            'code' => $code,
            'status' => $validated['status'],
            'registration_key' => 'oa_breg_'.bin2hex(random_bytes(24)),
            'location' => $validated['location'] ?? null,
            'country' => ($validated['country'] ?? '') !== '' ? trim((string) $validated['country']) : null,
            'region' => ($validated['region'] ?? '') !== '' ? trim((string) $validated['region']) : null,
            'contact_email' => $validated['contact_email'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'created_by' => $actor->id,
        ]);

        $this->audit->log('branch', 'branch.created', "Created branch {$branch->name} ({$branch->code}).", [
            'actor_id' => $actor->id,
            'company_id' => $branch->company_id,
            'branch_id' => $branch->id,
        ], 'info', 'success', $request);

        return back()->with('success', "Branch '{$branch->name}' ({$branch->code}) created with a dedicated WordPress Auto-Connect API key.");
    }

    public function update(Request $request, Branch $branch): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless(
            $actor->hasPermission('branches.manage')
            && $actor->hasGlobalBranchScope()
            && $actor->canAccessCompany($branch->company_id),
            403
        );

        $validated = $request->validate([
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'name' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:50'],
            'status' => ['required', Rule::in([Branch::STATUS_ACTIVE, Branch::STATUS_INACTIVE])],
            'location' => ['nullable', 'string', 'max:150'],
            'country' => ['nullable', 'string', 'max:120'],
            'region' => ['nullable', 'string', 'max:120'],
            'contact_email' => ['nullable', 'email', 'max:190'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $check = $this->codes->check(CodeUniquenessService::ENTITY_BRANCH, (string) $validated['code'], $branch->id);
        if (! $check['valid'] || ! $check['available']) {
            return back()->withErrors(['code' => $check['message']])->withInput();
        }

        $companyId = $actor->hasGlobalCompanyScope()
            ? (array_key_exists('company_id', $validated)
                ? (! empty($validated['company_id']) ? (int) $validated['company_id'] : null)
                : $branch->company_id)
            : $branch->company_id;

        $branch->update([
            'company_id' => $companyId,
            'name' => trim($validated['name']),
            'code' => $check['normalized_code'],
            'status' => $validated['status'],
            'location' => $validated['location'] ?? null,
            'country' => ($validated['country'] ?? '') !== '' ? trim((string) $validated['country']) : null,
            'region' => ($validated['region'] ?? '') !== '' ? trim((string) $validated['region']) : null,
            'contact_email' => $validated['contact_email'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        $this->audit->log('branch', 'branch.updated', "Updated branch {$branch->name} ({$branch->code}).", [
            'actor_id' => $actor->id,
            'company_id' => $branch->company_id,
            'branch_id' => $branch->id,
        ], 'info', 'success', $request);

        return back()->with('success', "Branch '{$branch->name}' updated.");
    }

    public function rotateApiKey(Request $request, Branch $branch): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless(
            $actor->hasPermission('branches.manage')
            && $actor->hasGlobalBranchScope()
            && $actor->canAccessCompany($branch->company_id),
            403
        );

        $branch->forceFill([
            'registration_key' => 'oa_breg_'.bin2hex(random_bytes(24)),
        ])->save();

        $this->audit->log('security', 'branch.api_key_rotated', "Rotated WordPress Auto-Connect API key for branch {$branch->name}.", [
            'actor_id' => $actor->id,
            'company_id' => $branch->company_id,
            'branch_id' => $branch->id,
        ], 'warning', 'success', $request);

        return back()->with('success', "Rotated Branch API key for '{$branch->name}'. Already-connected websites remain online.");
    }

    public function destroy(Request $request, Branch $branch): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless(
            $actor->hasPermission('branches.manage')
            && $actor->hasGlobalBranchScope()
            && $actor->canAccessCompany($branch->company_id),
            403
        );

        $usersCount = $branch->users()->count();
        $projectsCount = $branch->projects()->count();
        $websitesCount = $branch->websites()->count();

        if ($usersCount > 0 || $projectsCount > 0 || $websitesCount > 0) {
            return back()->with(
                'error',
                "Cannot delete branch '{$branch->name}' while it still has {$usersCount} employee(s), {$projectsCount} project(s), and {$websitesCount} website(s). Reassign them first."
            );
        }

        $name = $branch->name;
        $companyId = $branch->company_id;
        $branch->delete();

        $this->audit->log('branch', 'branch.deleted', "Deleted empty branch {$name}.", [
            'actor_id' => $actor->id,
            'company_id' => $companyId,
        ], 'warning', 'success', $request);

        if ($actor->hasGlobalCompanyScope() && $companyId !== null) {
            return redirect()->route('companies.show', $companyId)->with('success', "Branch '{$name}' deleted.");
        }

        return redirect()->route('branches.index')->with('success', "Branch '{$name}' deleted.");
    }
}
