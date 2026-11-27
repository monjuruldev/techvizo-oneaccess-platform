<?php

namespace App\Http\Middleware;

use App\Models\AccessRequest;
use App\Models\RevocationTask;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Website;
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

        $companySummary = null;
        if ($user && $user->company_id) {
            try {
                $company = $user->company;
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
        if ($user && $user->branch_id) {
            try {
                $branch = $user->branch;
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

        return [
            ...parent::share($request),
            'appName' => SystemSetting::getValue('platform_name', config('oneaccess.platform_name', 'Techvizo/RMB OneAccess')),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'role_label' => $user->roleLabel(),
                    'role_scope' => $user->roleScope(),
                    'has_global_company_scope' => $user->hasGlobalCompanyScope(),
                    'has_global_branch_scope' => $user->hasGlobalBranchScope(),
                    'company_id' => $user->company_id,
                    'company' => $companySummary,
                    'branch_id' => $user->branch_id,
                    'branch' => $branchSummary,
                    'job_title' => $user->job_title,
                    'department' => $user->department,
                    'is_active' => $user->is_active,
                    'two_factor_enabled' => $user->hasTwoFactorEnabled(),
                    'permissions' => $user->resolvedPermissions(),
                    'can_view_companies' => $user->hasPermission('companies.view') && $user->hasGlobalCompanyScope(),
                    'can_manage_companies' => $user->hasPermission('companies.manage') && $user->hasGlobalCompanyScope(),
                    'can_manage_company_settings' => $user->isCompanyScoped() && $user->company_id !== null,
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
                    'can_manage_settings' => $user->isSuperAdmin(),
                    'can_manage_roles' => $user->isSuperAdmin(),
                    'is_super_admin' => $user->isSuperAdmin(),
                ] : null,
            ],
            'alerts' => [
                'pending_revocations' => $pendingRevocations,
                'pending_access_requests' => $pendingAccessRequests,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
                'credentials' => fn () => $request->session()->get('credentials'),
                'recovery_codes' => fn () => $request->session()->get('recovery_codes'),
                'temp_password' => fn () => $request->session()->get('temp_password'),
            ],
        ];
    }
}
