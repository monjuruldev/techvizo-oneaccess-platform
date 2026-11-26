<?php

namespace App\Http\Middleware;

use App\Models\AccessRequest;
use App\Models\RevocationTask;
use App\Models\SystemSetting;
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

        $user = $request->user();
        $pendingRevocations = 0;
        $pendingAccessRequests = 0;

        if ($user && $user->isAdmin()) {
            try {
                if (Schema::hasTable('revocation_tasks')) {
                    $pendingRevocations = RevocationTask::query()
                        ->whereIn('status', [RevocationTask::STATUS_PENDING, RevocationTask::STATUS_FAILED])
                        ->count();
                }
            } catch (\Throwable) {
                $pendingRevocations = 0;
            }
        }

        if ($user && ($user->isAdmin() || $user->isProjectManager())) {
            try {
                if (Schema::hasTable('access_requests')) {
                    $reqQuery = AccessRequest::query()->where('status', AccessRequest::STATUS_PENDING);
                    if (! $user->isAdmin()) {
                        $managedSiteIds = Website::query()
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
                    'job_title' => $user->job_title,
                    'department' => $user->department,
                    'is_active' => $user->is_active,
                    'two_factor_enabled' => $user->hasTwoFactorEnabled(),
                    'can_manage_employees' => $user->isAdmin(),
                    'can_manage_websites' => $user->isAdmin(),
                    'can_manage_projects' => $user->isAdmin() || $user->isProjectManager(),
                    'can_manage_permissions' => $user->isAdmin() || $user->isProjectManager(),
                    'can_view_audit' => $user->isAdmin() || $user->isProjectManager(),
                    'can_manage_security' => $user->isAdmin(),
                    'can_manage_integrations' => $user->isAdmin(),
                    'can_manage_settings' => $user->isSuperAdmin(),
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
