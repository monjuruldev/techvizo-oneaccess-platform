<?php

namespace App\Http\Middleware;

use App\Models\AccessRequest;
use App\Models\Branch;
use App\Models\Company;
use App\Models\CompanyRegistration;
use App\Models\RevocationTask;
use App\Models\SupportTicket;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Website;
use App\Models\WorkspaceInvitation;
use App\Services\BrandingService;
use App\Services\MaintenanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        if ($request->is('install') || $request->is('install/*')) {
            return parent::share($request);
        }

        /** @var User|null $user */
        $user = $request->user();
        $pendingRevocations = 0;
        $pendingAccessRequests = 0;
        $openSupportTickets = 0;
        $pendingCompanyRegistrations = 0;

        if ($user && ($user->isServerAdmin() || ($user->hasPermission('companies.manage') && $user->hasGlobalCompanyScope()))) {
            try {
                if (Schema::hasTable('company_registrations')) {
                    $pendingCompanyRegistrations = CompanyRegistration::query()
                        ->where('status', CompanyRegistration::STATUS_PENDING)
                        ->count();
                }
            } catch (\Throwable) {
                $pendingCompanyRegistrations = 0;
            }
        }

        if ($user && $user->isServerAdmin()) {
            try {
                if (Schema::hasTable('support_tickets')) {
                    $openSupportTickets = SupportTicket::query()
                        ->whereIn('status', [SupportTicket::STATUS_OPEN, SupportTicket::STATUS_IN_PROGRESS])
                        ->count();
                }
            } catch (\Throwable) {
                $openSupportTickets = 0;
            }
        }

        if ($user && $user->hasPermission('security_audit.view')) {
            try {
                if (Schema::hasTable('revocation_tasks')) {
                    $revQuery = RevocationTask::query()
                        ->whereIn('status', [RevocationTask::STATUS_PENDING, RevocationTask::STATUS_FAILED]);

                    if (! $user->isServerScoped()) {
                        $scopedSiteIds = $user->scopeBranchQuery(Website::query())->pluck('id');
                        $revQuery->whereIn('website_id', $scopedSiteIds);
                    }

                    $pendingRevocations = $revQuery->count();
                }
            } catch (\Throwable) {
                $pendingRevocations = 0;
            }
        }

        if ($user && $user->hasPermission('access_requests.review')) {
            try {
                if (Schema::hasTable('access_requests')) {
                    $reqQuery = AccessRequest::query()->where('status', AccessRequest::STATUS_PENDING);

                    if ($user->hasPermission('websites.manage')) {
                        if (! $user->isServerScoped()) {
                            $scopedSiteIds = $user->scopeBranchQuery(Website::query())->pluck('id');
                            $reqQuery->whereIn('website_id', $scopedSiteIds);
                        }
                    } else {
                        $managedSiteIds = $user->scopeBranchQuery(Website::query())
                            ->whereIn('project_id', $user->managedProjects()->pluck('projects.id'))
                            ->pluck('id');
                        $reqQuery->whereIn('website_id', $managedSiteIds);
                    }

                    $pendingAccessRequests = $reqQuery->count();
                }
            } catch (\Throwable) {
                $pendingAccessRequests = 0;
            }
        }

        $effectiveCompanyId = $user?->effectiveCompanyId();
        $effectiveBranchId = $user?->effectiveBranchId();
        $activeWorkspaceMembership = $user?->activeSessionWorkspaceMembership();

        $companySummary = null;
        if ($user && $effectiveCompanyId) {
            try {
                $company = $activeWorkspaceMembership?->company ?? ($effectiveCompanyId === $user->company_id ? $user->company : Company::query()->find($effectiveCompanyId));
                if ($company) {
                    $companySummary = [
                        'id' => $company->id,
                        'name' => $company->name,
                        'code' => $company->code,
                        'status' => $company->status,
                        'api_key' => ($user->isCompanyScoped() && $user->hasPermission('websites.manage'))
                            ? $company->encodedApiKey()
                            : null,
                    ];
                }
            } catch (\Throwable) {
                $companySummary = null;
            }
        }

        $branchSummary = null;
        if ($user && $effectiveBranchId) {
            try {
                $branch = $activeWorkspaceMembership?->branch ?? ($effectiveBranchId === $user->branch_id ? $user->branch : Branch::query()->find($effectiveBranchId));
                if ($branch) {
                    $branchSummary = [
                        'id' => $branch->id,
                        'name' => $branch->name,
                        'code' => $branch->code,
                        'status' => $branch->status,
                        'api_key' => $user->hasPermission('websites.manage') ? $branch->encodedApiKey() : null,
                    ];
                }
            } catch (\Throwable) {
                $branchSummary = null;
            }
        }

        $workspacesList = [];
        $pendingWorkspaceInvitations = [];
        if ($user && ! $user->isServerScoped()) {
            try {
                if (Schema::hasTable('user_workspace_memberships')) {
                    $memberships = $user->activeWorkspaceMemberships()
                        ->with(['company:id,name,code,status', 'branch:id,name,code'])
                        ->orderByDesc('is_primary')
                        ->orderBy('id')
                        ->get();

                    foreach ($memberships as $m) {
                        if ($m->company && ! $m->company->isActive()) {
                            continue;
                        }
                        $workspacesList[] = [
                            'id' => $m->id,
                            'company_id' => $m->company_id,
                            'company_name' => $m->company?->name,
                            'company_code' => $m->company?->code,
                            'branch_id' => $m->branch_id,
                            'branch_name' => $m->branch?->name,
                            'branch_code' => $m->branch?->code,
                            'role' => $m->role,
                            'role_label' => $m->roleLabel(),
                            'is_primary' => (bool) $m->is_primary,
                        ];
                    }
                }
            } catch (\Throwable) {
                $workspacesList = [];
            }

            try {
                if (Schema::hasTable('workspace_invitations')) {
                    $pendingWorkspaceInvitations = WorkspaceInvitation::query()
                        ->where('status', WorkspaceInvitation::STATUS_PENDING)
                        ->where(function ($q) use ($user): void {
                            $q->where('invited_user_id', $user->id)
                                ->orWhereRaw('LOWER(email) = ?', [strtolower($user->email)]);
                        })
                        ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                        ->with(['company:id,name,code,status', 'branch:id,name,code', 'inviter:id,name,email'])
                        ->latest('created_at')
                        ->get()
                        ->filter(fn (WorkspaceInvitation $inv) => $inv->company && $inv->company->isActive())
                        ->values()
                        ->map(fn (WorkspaceInvitation $inv) => [
                            'id' => $inv->id,
                            'company_id' => $inv->company_id,
                            'company_name' => $inv->company?->name,
                            'company_code' => $inv->company?->code,
                            'branch_id' => $inv->branch_id,
                            'branch_name' => $inv->branch?->name,
                            'role' => $inv->role,
                            'role_label' => $inv->roleLabel(),
                            'note' => $inv->note,
                            'inviter_name' => $inv->inviter?->name ?? 'Administrator',
                            'expires_at' => $inv->expires_at?->toIso8601String(),
                            'created_at' => $inv->created_at?->toIso8601String(),
                        ])
                        ->all();
                }
            } catch (\Throwable) {
                $pendingWorkspaceInvitations = [];
            }
        }

        $branding = app(BrandingService::class)->resolve();
        $maintenanceSummary = app(MaintenanceService::class)->sharedSummary();

        return [
            ...parent::share($request),
            'csrf_token' => csrf_token(),
            'appName' => $branding['platform_name'],
            'organisationName' => $branding['organisation_name'],
            'branding' => $branding,
            'maintenance' => $maintenanceSummary,
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'avatar_url' => $user->avatarUrl(),
                    'role' => $user->effectiveRole(),
                    'primary_role' => $user->role,
                    'role_label' => $user->roleLabel(),
                    'role_scope' => $user->roleScope(),
                    'has_global_company_scope' => $user->hasGlobalCompanyScope(),
                    'has_global_branch_scope' => $user->hasGlobalBranchScope(),
                    'has_multiple_workspaces' => count($workspacesList) > 1,
                    'has_multi_company_access' => count(array_unique(array_filter(array_column($workspacesList, 'company_id')))) > 1,
                    'active_workspace_id' => $activeWorkspaceMembership ? $activeWorkspaceMembership->id : 'all',
                    'workspaces' => $workspacesList,
                    'pending_workspace_invitations' => $pendingWorkspaceInvitations,
                    'company_id' => $effectiveCompanyId,
                    'company' => $companySummary,
                    'branch_id' => $effectiveBranchId,
                    'branch' => $branchSummary,
                    'job_title' => $user->job_title,
                    'department' => $user->department,
                    'is_active' => $user->is_active,
                    'two_factor_enabled' => $user->hasTwoFactorEnabled(),
                    'permissions' => $user->resolvedPermissions(),
                    'can_view_companies' => $user->hasPermission('companies.view') && $user->hasGlobalCompanyScope(),
                    'can_manage_companies' => $user->hasPermission('companies.manage') && $user->hasGlobalCompanyScope(),
                    'can_manage_company_settings' => $user->isCompanyScoped() && $effectiveCompanyId !== null,
                    'can_view_branches' => $user->hasPermission('branches.view') && $user->hasGlobalBranchScope(),
                    'can_manage_branches' => $user->hasPermission('branches.manage') && $user->hasGlobalBranchScope(),
                    'can_manage_employees' => $user->hasPermission('employees.view') || $user->hasPermission('employees.manage'),
                    'can_edit_employees' => $user->hasPermission('employees.manage'),
                    'can_manage_websites' => $user->hasPermission('websites.manage'),
                    'can_manage_projects' => $user->hasPermission('projects.view') || $user->hasPermission('projects.manage'),
                    'can_create_projects' => $user->hasPermission('projects.manage'),
                    'can_manage_permissions' => $user->hasPermission('permissions.manage'),
                    'can_review_access_requests' => $user->hasPermission('access_requests.review'),
                    'can_view_audit' => $user->hasPermission('activity_logs.view_all') || $user->hasPermission('activity_logs.export'),
                    'can_manage_security' => $user->hasPermission('security_audit.view'),
                    'can_manage_integrations' => $user->hasPermission('integrations.manage'),
                    'can_manage_emails' => $user->isSuperAdmin(),
                    'can_manage_settings' => $user->isSuperAdmin(),
                    'can_manage_roles' => $user->isSuperAdmin(),
                    'is_super_admin' => $user->isSuperAdmin(),
                    'is_server_admin' => $user->isServerAdmin(),
                ] : null,
            ],
            'alerts' => [
                'pending_revocations' => $pendingRevocations,
                'pending_access_requests' => $pendingAccessRequests,
                'pending_workspace_invitations' => count($pendingWorkspaceInvitations),
                'open_support_tickets' => $openSupportTickets,
                'pending_company_registrations' => $pendingCompanyRegistrations,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
                'registration_submitted' => fn () => $request->session()->get('registration_submitted'),
                'credentials' => fn () => is_array($credentials = $request->session()->get('credentials'))
                    ? \Illuminate\Support\Arr::only($credentials, ['website_id', 'website_name', 'pairing_code', 'pairing_expires_at'])
                    : null,
                'recovery_codes' => fn () => $request->session()->get('recovery_codes'),
                'temp_password' => fn () => $request->session()->get('temp_password'),
            ],
        ];
    }
}
