<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Models\UserWorkspaceMembership;
use App\Models\Website;
use App\Models\WebsitePermission;
use App\Models\WorkspaceInvitation;
use App\Services\AuditLogger;
use App\Services\EmailTemplateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WorkspaceMembershipController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Switch the authenticated user's active session workspace ('all' or a specific membership ID).
     */
    public function switchWorkspace(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if ($actor->isServerScoped()) {
            $request->session()->forget('shieldpass_active_workspace_id');

            return back();
        }

        $raw = (string) $request->input('workspace_id', 'all');
        if ($raw === '' || $raw === 'all') {
            $request->session()->forget('shieldpass_active_workspace_id');

            return back()->with('success', 'Switched to All Assigned Workspaces.');
        }

        abort_unless(ctype_digit($raw), 422, 'Invalid workspace identifier.');

        $membership = $actor->activeWorkspaceMemberships()
            ->with(['company:id,name,code,status', 'branch:id,name,code'])
            ->whereKey((int) $raw)
            ->first();

        abort_unless($membership !== null, 403, 'You do not have active access to that workspace.');

        if ($membership->company && ! $membership->company->isActive()) {
            return back()->with('error', "Company '{$membership->company->name}' is currently suspended.");
        }

        $request->session()->put('shieldpass_active_workspace_id', $membership->id);

        $label = $membership->company?->name ?? 'Workspace';
        if ($membership->branch) {
            $label .= ' — '.$membership->branch->name;
        }

        return back()->with('success', "Switched active workspace to {$label}.");
    }

    /**
     * Way A: Direct assignment of a Company/Branch workspace membership to an existing user.
     * - Server Super Admin / Server Admin: can assign ANY company + branch directly.
     * - Company Master Admin: can assign additional branches inside their OWN company directly.
     */
    public function storeMembership(Request $request, User $employee): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless(
            $actor->hasPermission('employees.manage') && ($actor->hasGlobalCompanyScope() || $actor->isCompanyScoped()),
            403,
            'Only Server Admins or Company Master Admins can directly assign additional workspaces.'
        );

        abort_unless($employee->isAccessibleToActor($actor), 403, 'You do not have access to this user.');

        if ($employee->isServerScoped()) {
            return back()->with('error', 'Server-level administrators already have global access across all companies.');
        }

        $assignableRoles = array_keys(Role::assignableMapFor($actor));
        $nonServerRoles = array_values(array_filter($assignableRoles, function (string $slug): bool {
            $roleModel = Role::findBySlug($slug);
            $scope = $roleModel?->scope ?? Role::SCOPE_BRANCH;

            return $scope !== Role::SCOPE_SERVER;
        }));

        $validated = $request->validate([
            'company_id' => [$actor->hasGlobalCompanyScope() ? 'required' : 'nullable', 'integer', 'exists:companies,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'role' => ['required', Rule::in($nonServerRoles)],
        ]);

        if (! $actor->hasGlobalCompanyScope() && ! empty($validated['company_id']) && (int) $validated['company_id'] !== (int) $actor->effectiveCompanyId()) {
            abort(403, 'Cannot assign workspaces outside your company.');
        }

        $companyId = $actor->hasGlobalCompanyScope()
            ? (int) $validated['company_id']
            : (int) $actor->effectiveCompanyId();

        abort_unless($companyId > 0 && $actor->canAccessCompany($companyId), 403, 'Cannot assign workspaces outside your company.');

        $company = Company::query()->findOrFail($companyId);
        if (! $company->isActive()) {
            return back()->withErrors(['company_id' => "Company '{$company->name}' is suspended."]);
        }

        $roleSlug = (string) $validated['role'];
        $roleModel = Role::findBySlug($roleSlug);
        $roleScope = $roleModel?->scope ?? Role::SCOPE_BRANCH;

        $branchId = null;
        if ($roleScope === Role::SCOPE_BRANCH) {
            if (empty($validated['branch_id'])) {
                return back()->withErrors(['branch_id' => 'Please select a branch for this branch-scoped role.']);
            }
            $branch = Branch::query()->findOrFail((int) $validated['branch_id']);
            if ((int) $branch->company_id !== $company->id) {
                return back()->withErrors(['branch_id' => 'Selected branch does not belong to the chosen company.']);
            }
            $branchId = $branch->id;
        }

        $alreadyInCompany = $employee->allActiveWorkspaces()->contains(fn (array $w) => (int) ($w['company_id'] ?? 0) === $company->id);
        if (! $alreadyInCompany && ! $company->canAddUser()) {
            return back()->withErrors([
                'company_id' => "Company '{$company->name}' has reached its maximum user limit ({$company->max_users}).",
            ]);
        }

        $membership = DB::transaction(function () use ($employee, $company, $branchId, $roleSlug, $actor): UserWorkspaceMembership {
            $employee->ensurePrimaryWorkspaceSynced($actor->id);

            $existing = $employee->workspaceMemberships()
                ->where('company_id', $company->id)
                ->where(fn ($q) => $branchId === null ? $q->whereNull('branch_id') : $q->where('branch_id', $branchId))
                ->first();

            if ($existing) {
                $existing->forceFill([
                    'role' => $roleSlug,
                    'is_active' => true,
                    'granted_by' => $actor->id,
                ])->save();

                return $existing;
            }

            return $employee->workspaceMemberships()->create([
                'company_id' => $company->id,
                'branch_id' => $branchId,
                'role' => $roleSlug,
                'is_primary' => false,
                'is_active' => true,
                'granted_by' => $actor->id,
            ]);
        });

        $branchName = $membership->branch?->name;
        $label = $company->name.($branchName ? " ({$branchName})" : ' (All Branches)');

        $this->audit->log(
            'employee',
            'workspace.membership_assigned',
            "Assigned workspace {$label} ({$membership->roleLabel()}) to {$employee->email}.",
            [
                'actor_id' => $actor->id,
                'target_user_id' => $employee->id,
                'company_id' => $company->id,
                'branch_id' => $branchId,
                'metadata' => ['role' => $roleSlug, 'membership_id' => $membership->id],
            ],
            'info',
            'success',
            $request
        );

        try {
            app(EmailTemplateService::class)->send('workspace_invitation', $employee->email, [
                'user_name' => $employee->name,
                'company_name' => $company->name,
                'branch_name' => $branchName ?? 'All Branches',
                'role_name' => $membership->roleLabel(),
                'inviter_name' => $actor->name,
                'note' => 'You have been directly assigned to this workspace and can switch into it immediately.',
                'action_url' => rtrim((string) config('app.url'), '/').'/dashboard',
                'expires_at' => 'Active immediately',
            ]);
        } catch (\Throwable) {
            // Non-blocking workspace assignment email
        }

        return back()->with('success', "Assigned {$employee->name} to {$label} as {$membership->roleLabel()}.");
    }

    /**
     * Remove a workspace membership (and revoke website permissions inside the removed scope only).
     */
    public function destroyMembership(Request $request, User $employee, UserWorkspaceMembership $membership): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($membership->user_id === $employee->id, 404);
        abort_unless(
            $actor->hasPermission('employees.manage')
            && ($actor->hasGlobalCompanyScope() || ($actor->canAccessCompany($membership->company_id) && $actor->canAccessBranch($membership->branch_id, $membership->company_id))),
            403,
            'You are not permitted to revoke this workspace membership.'
        );

        $employee->ensurePrimaryWorkspaceSynced($actor->id);

        $activeCount = $employee->activeWorkspaceMemberships()->count();
        if ($activeCount <= 1) {
            return back()->with('error', "Cannot remove {$employee->name}'s sole remaining workspace. Assign another workspace first, or deactivate the account.");
        }

        $removedCompanyId = $membership->company_id;
        $removedBranchId = $membership->branch_id;
        $removedLabel = ($membership->company?->name ?? 'Workspace').($membership->branch ? ' — '.$membership->branch->name : '');

        DB::transaction(function () use ($employee, $membership, $actor, $removedCompanyId, $removedBranchId): void {
            $wasPrimary = (bool) $membership->is_primary;
            $membership->delete();

            if ($wasPrimary) {
                $replacement = $employee->activeWorkspaceMemberships()->orderBy('id')->first();
                if ($replacement) {
                    $replacement->forceFill(['is_primary' => true])->save();
                    $employee->forceFill([
                        'company_id' => $replacement->company_id,
                        'branch_id' => $replacement->branch_id,
                        'role' => $replacement->role,
                    ])->save();
                }
            }

            // Revoke active website permissions that are no longer covered by any remaining workspace of this user
            $activePerms = $employee->activeWebsitePermissions()->with('website:id,company_id,branch_id')->get();
            foreach ($activePerms as $perm) {
                $site = $perm->website;
                if (! $site) {
                    continue;
                }
                if ($removedCompanyId !== null && (int) $site->company_id !== (int) $removedCompanyId) {
                    continue;
                }
                if ($removedBranchId !== null && $site->branch_id !== null && (int) $site->branch_id !== (int) $removedBranchId) {
                    continue;
                }
                if (! $employee->canAccessCompany($site->company_id) || ! $employee->canAccessBranch($site->branch_id, $site->company_id)) {
                    $perm->forceFill([
                        'is_active' => false,
                        'revoked_at' => now(),
                        'revoked_by' => $actor->id,
                        'notes' => 'Revoked after workspace membership removal',
                    ])->save();
                }
            }
        });

        $this->audit->log(
            'employee',
            'workspace.membership_removed',
            "Removed {$employee->email} from workspace {$removedLabel}.",
            [
                'actor_id' => $actor->id,
                'target_user_id' => $employee->id,
                'company_id' => $removedCompanyId,
                'branch_id' => $removedBranchId,
            ],
            'warning',
            'success',
            $request
        );

        return back()->with('warning', "Removed {$employee->name} from {$removedLabel} and revoked permissions in that scope.");
    }

    /**
     * Way B: Send a privacy-preserving workspace invitation by email.
     * Existing users in other companies see an Accept/Decline banner without exposing cross-tenant data.
     */
    public function sendInvitation(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('employees.manage'), 403);

        $assignableRoles = array_keys(Role::assignableMapFor($actor));
        $nonServerRoles = array_values(array_filter($assignableRoles, function (string $slug): bool {
            $roleModel = Role::findBySlug($slug);
            $scope = $roleModel?->scope ?? Role::SCOPE_BRANCH;

            return $scope !== Role::SCOPE_SERVER;
        }));

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:190'],
            'company_id' => [$actor->hasGlobalCompanyScope() ? 'required' : 'nullable', 'integer', 'exists:companies,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'role' => ['required', Rule::in($nonServerRoles)],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $email = strtolower(trim($validated['email']));
        if (! $actor->hasGlobalCompanyScope() && ! empty($validated['company_id']) && (int) $validated['company_id'] !== (int) $actor->effectiveCompanyId()) {
            abort(403, 'Cannot assign workspaces outside your company.');
        }

        $companyId = $actor->hasGlobalCompanyScope()
            ? (int) $validated['company_id']
            : (int) $actor->effectiveCompanyId();

        abort_unless($companyId > 0 && $actor->canAccessCompany($companyId), 403, 'You can only invite users to your own company.');

        $company = Company::query()->findOrFail($companyId);
        if (! $company->isActive()) {
            return back()->withErrors(['company_id' => "Company '{$company->name}' is suspended."]);
        }

        $roleSlug = (string) $validated['role'];
        $roleModel = Role::findBySlug($roleSlug);
        $roleScope = $roleModel?->scope ?? Role::SCOPE_BRANCH;

        $branchId = null;
        if ($roleScope === Role::SCOPE_BRANCH) {
            if ($actor->isBranchScoped()) {
                $branchId = $actor->effectiveBranchId();
            } else {
                if (empty($validated['branch_id'])) {
                    return back()->withErrors(['branch_id' => 'Please select a branch for this invitation role.']);
                }
                $branch = Branch::query()->findOrFail((int) $validated['branch_id']);
                if ((int) $branch->company_id !== $company->id) {
                    return back()->withErrors(['branch_id' => 'Selected branch does not belong to the chosen company.']);
                }
                $branchId = $branch->id;
            }
        }

        $targetUser = User::query()->where('email', $email)->first();
        if ($targetUser && $targetUser->isServerScoped()) {
            return back()->withErrors([
                'email' => 'Server-level administrators already have global access across all companies.',
            ]);
        }

        if ($targetUser) {
            $alreadyHas = $targetUser->allActiveWorkspaces()->contains(function (array $w) use ($company, $branchId): bool {
                if ((int) ($w['company_id'] ?? 0) !== $company->id) {
                    return false;
                }

                return $w['scope'] === Role::SCOPE_ALL_BRANCHES || $w['branch_id'] === $branchId;
            });

            if ($alreadyHas) {
                return back()->withErrors([
                    'email' => 'This user already has active access to the selected company/branch workspace.',
                ]);
            }
        }

        $dupInvite = WorkspaceInvitation::query()
            ->where('company_id', $company->id)
            ->where(fn ($q) => $branchId === null ? $q->whereNull('branch_id') : $q->where('branch_id', $branchId))
            ->where('email', $email)
            ->where('status', WorkspaceInvitation::STATUS_PENDING)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->first();

        if ($dupInvite) {
            return back()->withErrors([
                'email' => "A pending invitation for {$email} to this workspace already exists.",
            ]);
        }

        $invitation = WorkspaceInvitation::query()->create([
            'company_id' => $company->id,
            'branch_id' => $branchId,
            'invited_user_id' => $targetUser?->id,
            'email' => $email,
            'role' => $roleSlug,
            'status' => WorkspaceInvitation::STATUS_PENDING,
            'note' => ! empty($validated['note']) ? trim((string) $validated['note']) : null,
            'invited_by' => $actor->id,
            'expires_at' => now()->addDays(14),
        ]);

        // Send email notification if mail & EmailTemplateService are available (non-blocking)
        try {
            if (class_exists(EmailTemplateService::class)) {
                app(EmailTemplateService::class)->send('workspace_invitation', $email, [
                    'user_name' => $targetUser?->name ?: $email,
                    'company_name' => $company->name,
                    'branch_name' => $invitation->branch?->name ?? 'All Branches',
                    'role_name' => $invitation->roleLabel(),
                    'inviter_name' => $actor->name,
                    'note' => $invitation->note ?: 'No additional note provided.',
                    'action_url' => rtrim((string) config('app.url'), '/').'/dashboard',
                    'expires_at' => $invitation->expires_at?->toDayDateTimeString() ?? '14 days',
                ]);
            }
        } catch (\Throwable) {
            // Mail failures never block in-app workspace invitation creation
        }

        $this->audit->log(
            'employee',
            'workspace.invitation_sent',
            "Sent workspace invitation to {$email} for {$company->name}".($invitation->branch ? " ({$invitation->branch->name})" : '')." as {$invitation->roleLabel()}.",
            [
                'actor_id' => $actor->id,
                'target_user_id' => $targetUser?->id,
                'company_id' => $company->id,
                'branch_id' => $branchId,
                'metadata' => ['invitation_id' => $invitation->id, 'role' => $roleSlug],
            ],
            'info',
            'success',
            $request
        );

        $brandName = app(\App\Services\BrandingService::class)->platformName();

        return back()->with(
            'success',
            "Workspace invitation sent to {$email}. Once accepted, they will appear in {$company->name}".($invitation->branch ? " ({$invitation->branch->name})" : '')." using their single {$brandName} account."
        );
    }

    /**
     * Way B: Invited user accepts a pending workspace invitation.
     */
    public function acceptInvitation(Request $request, WorkspaceInvitation $invitation): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $isRecipient = ($invitation->invited_user_id !== null && (int) $invitation->invited_user_id === (int) $actor->id)
            || strcasecmp($invitation->email, $actor->email) === 0;
        abort_unless($isRecipient, 403, 'This workspace invitation is not addressed to your account.');

        if (! $invitation->isPending()) {
            return back()->with('error', 'This workspace invitation is no longer active or has expired.');
        }

        if ($actor->isServerScoped()) {
            return back()->with('error', 'Server administrators already have global access.');
        }

        $company = $invitation->company;
        if (! $company || ! $company->isActive()) {
            return back()->with('error', 'The inviting company is no longer active.');
        }

        $alreadyInCompany = $actor->allActiveWorkspaces()->contains(fn (array $w) => (int) ($w['company_id'] ?? 0) === $company->id);
        if (! $alreadyInCompany && ! $company->canAddUser()) {
            return back()->with('error', "Company '{$company->name}' has reached its maximum user limit.");
        }

        DB::transaction(function () use ($actor, $invitation, $company): void {
            $actor->ensurePrimaryWorkspaceSynced($invitation->invited_by);

            $existing = $actor->workspaceMemberships()
                ->where('company_id', $company->id)
                ->where(fn ($q) => $invitation->branch_id === null ? $q->whereNull('branch_id') : $q->where('branch_id', $invitation->branch_id))
                ->first();

            if ($existing) {
                $existing->forceFill([
                    'role' => $invitation->role,
                    'is_active' => true,
                    'granted_by' => $invitation->invited_by,
                ])->save();
            } else {
                $actor->workspaceMemberships()->create([
                    'company_id' => $company->id,
                    'branch_id' => $invitation->branch_id,
                    'role' => $invitation->role,
                    'is_primary' => false,
                    'is_active' => true,
                    'granted_by' => $invitation->invited_by,
                ]);
            }

            $invitation->forceFill([
                'invited_user_id' => $actor->id,
                'status' => WorkspaceInvitation::STATUS_ACCEPTED,
                'responded_at' => now(),
            ])->save();
        });

        $label = $company->name.($invitation->branch ? " — {$invitation->branch->name}" : '');

        $this->audit->log(
            'employee',
            'workspace.invitation_accepted',
            "{$actor->email} accepted workspace invitation for {$label} ({$invitation->roleLabel()}).",
            [
                'actor_id' => $actor->id,
                'target_user_id' => $actor->id,
                'company_id' => $company->id,
                'branch_id' => $invitation->branch_id,
                'metadata' => ['invitation_id' => $invitation->id],
            ],
            'info',
            'success',
            $request
        );

        return back()->with('success', "Invitation accepted! You now have access to {$label} via your Workspace Switcher.");
    }

    /**
     * Way B: Invited user declines a pending workspace invitation.
     */
    public function declineInvitation(Request $request, WorkspaceInvitation $invitation): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $isRecipient = ($invitation->invited_user_id !== null && (int) $invitation->invited_user_id === (int) $actor->id)
            || strcasecmp($invitation->email, $actor->email) === 0;
        abort_unless($isRecipient, 403);

        if ($invitation->status !== WorkspaceInvitation::STATUS_PENDING) {
            return back()->with('error', 'This invitation has already been responded to.');
        }

        $invitation->forceFill([
            'invited_user_id' => $actor->id,
            'status' => WorkspaceInvitation::STATUS_DECLINED,
            'responded_at' => now(),
        ])->save();

        $this->audit->log(
            'employee',
            'workspace.invitation_declined',
            "{$actor->email} declined workspace invitation for {$invitation->company?->name}.",
            [
                'actor_id' => $actor->id,
                'target_user_id' => $actor->id,
                'company_id' => $invitation->company_id,
                'branch_id' => $invitation->branch_id,
            ],
            'info',
            'success',
            $request
        );

        return back()->with('warning', 'Workspace invitation declined.');
    }

    /**
     * Way B: Company / Server Admin revokes an unaccepted pending invitation.
     */
    public function revokeInvitation(Request $request, WorkspaceInvitation $invitation): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless(
            $actor->hasPermission('employees.manage')
            && $actor->canAccessCompany($invitation->company_id)
            && ($invitation->branch_id === null || $actor->canAccessBranch($invitation->branch_id, $invitation->company_id)),
            403
        );

        if ($invitation->status !== WorkspaceInvitation::STATUS_PENDING) {
            return back()->with('error', 'Only pending invitations can be cancelled.');
        }

        $invitation->forceFill([
            'status' => WorkspaceInvitation::STATUS_REVOKED,
            'responded_at' => now(),
        ])->save();

        $this->audit->log(
            'employee',
            'workspace.invitation_revoked',
            "Cancelled pending workspace invitation for {$invitation->email} ({$invitation->company?->name}).",
            [
                'actor_id' => $actor->id,
                'company_id' => $invitation->company_id,
                'branch_id' => $invitation->branch_id,
            ],
            'info',
            'success',
            $request
        );

        return back()->with('warning', "Cancelled invitation for {$invitation->email}.");
    }
}
