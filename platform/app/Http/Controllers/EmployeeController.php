<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Website;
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
        if ($actor->isSuperAdmin() && SystemSetting::getBool('block_user_mgmt_super_admin', true)) {
            return 'User creation & editing is blocked for Super Administrators by Server Security Policy. Toggle it in System Settings to unlock.';
        }

        if (! $actor->isSuperAdmin() && $actor->isAdmin() && SystemSetting::getBool('block_user_mgmt_admin', true)) {
            return 'User creation & editing is blocked for Administrators by Server Security Policy.';
        }

        return null;
    }

    /**
     * @return array{blocked: bool, block_admin: bool, block_super_admin: bool, message: string|null}
     */
    private function userManagementPolicyFor(User $actor): array
    {
        $blockAdmin = SystemSetting::getBool('block_user_mgmt_admin', true);
        $blockSuperAdmin = SystemSetting::getBool('block_user_mgmt_super_admin', true);
        $message = $this->userManagementBlockedMessage($actor);

        return [
            'blocked' => $message !== null,
            'block_admin' => $blockAdmin,
            'block_super_admin' => $blockSuperAdmin,
            'message' => $message,
        ];
    }

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isAdmin(), 403);

        $search = trim((string) $request->query('search', ''));
        $role = (string) $request->query('role', '');
        $status = (string) $request->query('status', '');

        $query = User::query()
            ->withCount(['activeWebsitePermissions as websites_count', 'projects as projects_count']);

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('department', 'like', "%{$search}%")
                    ->orWhere('job_title', 'like', "%{$search}%");
            });
        }

        if ($role !== '') {
            $query->where('role', $role);
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $employees = $query->orderByDesc('is_active')->orderBy('name')->paginate(20)->withQueryString()
            ->through(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role,
                'role_label' => $u->roleLabel(),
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
            ]);

        $assignableRoles = $actor->isSuperAdmin()
            ? config('oneaccess.roles')
            : collect(config('oneaccess.roles'))->except(User::ROLE_SUPER_ADMIN)->all();

        return Inertia::render('Employees/Index', [
            'employees' => $employees,
            'roles' => $assignableRoles,
            'allRoles' => config('oneaccess.roles'),
            'userManagementPolicy' => $this->userManagementPolicyFor($actor),
            'filters' => [
                'search' => $search,
                'role' => $role,
                'status' => $status,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isAdmin(), 403);

        if ($blockMessage = $this->userManagementBlockedMessage($actor)) {
            abort(403, $blockMessage);
        }

        $allowedRoles = $actor->isSuperAdmin()
            ? User::ROLES
            : [User::ROLE_ADMIN, User::ROLE_PROJECT_MANAGER, User::ROLE_DEVELOPER];

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:190', 'unique:users,email'],
            'role' => ['required', Rule::in($allowedRoles)],
            'job_title' => ['nullable', 'string', 'max:120'],
            'department' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->mixedCase()->numbers()],
        ]);

        $employee = User::query()->create([
            'name' => $validated['name'],
            'email' => strtolower(trim($validated['email'])),
            'role' => $validated['role'],
            'job_title' => $validated['job_title'] ?? null,
            'department' => $validated['department'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'password' => $validated['password'],
            'is_active' => true,
        ]);

        $this->audit->log('employee', 'employee.created', "Created employee account {$employee->email} ({$employee->roleLabel()}).", [
            'actor_id' => $actor->id,
            'target_user_id' => $employee->id,
        ], 'info', 'success', $request);

        return redirect()->route('employees.show', $employee)
            ->with('success', "Employee '{$employee->name}' created. You can now assign client websites and projects below.");
    }

    public function show(Request $request, User $employee): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isAdmin(), 403);

        $permissions = $employee->websitePermissions()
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
                'is_active' => $p->is_active,
                'expires_at' => $p->expires_at?->toIso8601String(),
                'revoked_at' => $p->revoked_at?->toIso8601String(),
                'granted_by' => $p->granter?->name,
                'notes' => $p->notes,
            ]);

        $projects = $employee->projects()->get(['projects.id', 'projects.name', 'projects.code', 'projects.client_name', 'projects.status']);

        $revocations = $employee->revocationTasks()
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
            ->with(['actor:id,name,email', 'website:id,name,url'])
            ->latest('created_at')
            ->paginate(10, ['*'], 'logs_page')
            ->withQueryString()
            ->through(fn (ActivityLog $l) => [
                'id' => $l->id,
                'source' => $l->source ?? 'platform',
                'category' => $l->category,
                'event' => $l->event,
                'severity' => $l->severity,
                'status' => $l->status,
                'message' => $l->message,
                'actor' => $l->actor?->only(['id', 'name', 'email']),
                'website' => $l->website?->only(['id', 'name', 'url']),
                'ip_address' => $l->ip_address,
                'created_at' => $l->created_at?->toIso8601String(),
            ]);

        $assignableRoles = $actor->isSuperAdmin()
            ? config('oneaccess.roles')
            : collect(config('oneaccess.roles'))->except(User::ROLE_SUPER_ADMIN)->all();

        return Inertia::render('Employees/Show', [
            'employee' => [
                'id' => $employee->id,
                'name' => $employee->name,
                'email' => $employee->email,
                'role' => $employee->role,
                'role_label' => $employee->roleLabel(),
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
            'permissions' => $permissions,
            'projects' => $projects,
            'revocations' => $revocations,
            'logs' => $logs,
            'availableWebsites' => Website::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'url', 'platform_type', 'connection_status', 'wp_users', 'default_wp_user_id', 'default_wp_user_login', 'default_wp_role']),
            'availableProjects' => Project::query()->where('status', Project::STATUS_ACTIVE)->orderBy('name')->get(['id', 'name', 'code', 'client_name']),
            'roles' => $assignableRoles,
            'wpRoles' => config('oneaccess.wp_roles'),
            'userManagementPolicy' => $this->userManagementPolicyFor($actor),
        ]);
    }

    public function update(Request $request, User $employee): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isAdmin(), 403);

        if ($blockMessage = $this->userManagementBlockedMessage($actor)) {
            abort(403, $blockMessage);
        }

        // Regular Admins cannot edit Super Administrators
        if ($employee->isSuperAdmin() && ! $actor->isSuperAdmin()) {
            abort(403, 'Only Super Administrators can modify a Super Administrator account.');
        }

        $allowedRoles = $actor->isSuperAdmin()
            ? User::ROLES
            : [User::ROLE_ADMIN, User::ROLE_PROJECT_MANAGER, User::ROLE_DEVELOPER];

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:190', Rule::unique('users', 'email')->ignore($employee->id)],
            'role' => ['required', Rule::in($allowedRoles)],
            'job_title' => ['nullable', 'string', 'max:120'],
            'department' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'password' => ['nullable', 'confirmed', Password::min(10)->letters()->mixedCase()->numbers()],
        ]);

        // Prevent demoting the sole remaining active Super Administrator
        if ($employee->isSuperAdmin() && $validated['role'] !== User::ROLE_SUPER_ADMIN) {
            $otherSuperAdmins = User::query()
                ->where('role', User::ROLE_SUPER_ADMIN)
                ->where('is_active', true)
                ->where('id', '!=', $employee->id)
                ->count();

            if ($otherSuperAdmins === 0) {
                return back()->with('error', 'Cannot change role: at least one active Super Administrator is required.');
            }
        }

        $updateData = [
            'name' => $validated['name'],
            'email' => strtolower(trim($validated['email'])),
            'role' => $validated['role'],
            'job_title' => $validated['job_title'] ?? null,
            'department' => $validated['department'] ?? null,
            'phone' => $validated['phone'] ?? null,
        ];

        if (! empty($validated['password'])) {
            $updateData['password'] = $validated['password'];
        }

        $employee->update($updateData);

        $this->audit->log('employee', 'employee.updated', "Updated employee {$employee->email} ({$employee->roleLabel()}).", [
            'actor_id' => $actor->id,
            'target_user_id' => $employee->id,
            'metadata' => ['password_changed' => ! empty($validated['password'])],
        ], 'info', 'success', $request);

        return back()->with('success', 'Employee account updated.');
    }

    public function deactivate(Request $request, User $employee): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isAdmin(), 403);

        if ($employee->id === $actor->id) {
            return back()->with('error', 'You cannot deactivate your own active account.');
        }

        if ($employee->isSuperAdmin() && ! $actor->isSuperAdmin()) {
            abort(403, 'Only a Super Administrator can deactivate another Super Administrator.');
        }

        if ($employee->isSuperAdmin()) {
            $otherSuperAdmins = User::query()
                ->where('role', User::ROLE_SUPER_ADMIN)
                ->where('is_active', true)
                ->where('id', '!=', $employee->id)
                ->count();

            if ($otherSuperAdmins === 0) {
                return back()->with('error', 'Cannot deactivate the only active Super Administrator.');
            }
        }

        $reason = (string) $request->input('reason', 'employee_offboarded');
        $summary = $this->offboarding->offboardEmployee($employee, $actor, $reason);

        $revokedSites = count($summary['site_revocations']);
        $completedSites = collect($summary['site_revocations'])->where('status', 'completed')->count();

        return back()->with(
            'warning',
            "Employee {$employee->name} deactivated & offboarded: {$summary['permissions_revoked']} website permission(s) revoked, {$summary['tokens_invalidated']} pending token(s) invalidated, and {$completedSites}/{$revokedSites} connected WordPress site session(s) revoked immediately."
        );
    }

    public function activate(Request $request, User $employee): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isAdmin(), 403);

        if ($employee->isSuperAdmin() && ! $actor->isSuperAdmin()) {
            abort(403);
        }

        $employee->forceFill([
            'is_active' => true,
            'deactivated_at' => null,
            'deactivated_by' => null,
        ])->save();

        $this->audit->log('employee', 'employee.activated', "Reactivated employee account {$employee->email}.", [
            'actor_id' => $actor->id,
            'target_user_id' => $employee->id,
        ], 'info', 'success', $request);

        return back()->with('success', "Employee '{$employee->name}' reactivated. Re-assign website permissions explicitly if needed.");
    }

    public function resetTwoFactor(Request $request, User $employee): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isAdmin(), 403);

        if ($employee->isSuperAdmin() && ! $actor->isSuperAdmin()) {
            abort(403);
        }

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
        ], 'warning', 'success', $request);

        return back()->with('warning', "Two-factor authentication has been reset for {$employee->name}.");
    }
}
