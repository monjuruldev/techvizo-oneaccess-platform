<?php

namespace App\Http\Controllers;

use App\Models\AccessRequest;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Company;
use App\Models\LoginToken;
use App\Models\Project;
use App\Models\RevocationTask;
use App\Models\User;
use App\Models\Website;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $search = trim((string) $request->query('search', ''));
        $platform = (string) $request->query('platform', '');
        $status = (string) $request->query('status', '');
        $tierPriority = (string) $request->query('tier_priority', '');
        $companyId = $user->hasGlobalCompanyScope() ? (string) $request->query('company_id', '') : '';
        $branchId = $user->hasGlobalBranchScope() ? (string) $request->query('branch_id', '') : '';

        $baseSitesQuery = $user->viewableWebsitesQuery();
        if ($companyId === 'hq') {
            $baseSitesQuery->whereNull('websites.company_id');
        } elseif ($companyId !== '') {
            $baseSitesQuery->where('websites.company_id', (int) $companyId);
        }
        if ($branchId === 'hq') {
            $baseSitesQuery->whereNull('websites.branch_id');
        } elseif ($branchId !== '') {
            $baseSitesQuery->where('websites.branch_id', (int) $branchId);
        }

        $totalWebsites = (clone $baseSitesQuery)->count();
        $connectedWebsites = (clone $baseSitesQuery)->where('connection_status', Website::STATUS_CONNECTED)->where('is_active', true)->count();
        $inactiveWebsites = $totalWebsites - $connectedWebsites;

        $websitesQuery = (clone $baseSitesQuery)
            ->with(['project:id,name,code,client_name,tier_priority', 'company:id,name,code', 'branch:id,name,code'])
            ->withCount(['activePermissions as assigned_employees_count']);

        if ($search !== '') {
            $websitesQuery->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('url', 'like', "%{$search}%")
                    ->orWhereHas('project', fn ($p) => $p->where('name', 'like', "%{$search}%")->orWhere('client_name', 'like', "%{$search}%"));
            });
        }

        if ($platform !== '') {
            $websitesQuery->where('platform_type', $platform);
        }

        if ($status !== '') {
            $websitesQuery->where('connection_status', $status);
        }

        if ($tierPriority !== '' && in_array($tierPriority, Website::TIERS, true)) {
            $websitesQuery->where(function ($tq) use ($tierPriority): void {
                $tq->where('websites.tier_priority', $tierPriority)
                    ->orWhere(function ($pq) use ($tierPriority): void {
                        $pq->whereNull('websites.tier_priority')
                            ->whereHas('project', fn ($p) => $p->where('tier_priority', $tierPriority));
                    });

                if ($tierPriority === Website::TIER_3) {
                    $tq->orWhere(function ($dq): void {
                        $dq->whereNull('websites.tier_priority')
                            ->whereDoesntHave('project');
                    });
                }
            });
        }

        $permissionsByWebsite = $user->activeWebsitePermissions()
            ->get()
            ->keyBy('website_id');

        $websites = $websitesQuery
            ->orderByRaw("CASE WHEN connection_status = 'connected' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->paginate(10, ['*'], 'sites_page')
            ->withQueryString()
            ->through(function (Website $site) use ($user, $permissionsByWebsite): array {
                $perm = $permissionsByWebsite->get($site->id);
                $permittedRole = $user->permittedWpRoleFor($site);

                return [
                    'id' => $site->id,
                    'name' => $site->name,
                    'url' => $site->url,
                    'platform_type' => $site->platform_type,
                    'environment' => $site->environment,
                    'tier_priority' => $site->tier_priority ?: ($site->project?->tier_priority ?: Website::TIER_3),
                    'connection_status' => $site->connection_status,
                    'is_active' => $site->is_active,
                    'is_https' => $site->is_https,
                    'wp_version' => $site->wp_version,
                    'plugin_version' => $site->plugin_version,
                    'total_updates_count' => $site->totalUpdatesCount(),
                    'last_connected_at' => $site->last_connected_at?->toIso8601String(),
                    'last_health_latency_ms' => $site->last_health_latency_ms,
                    'company' => $site->company?->only(['id', 'name', 'code']),
                    'branch' => $site->branch?->only(['id', 'name', 'code']),
                    'project' => $site->project ? [
                        'id' => $site->project->id,
                        'name' => $site->project->name,
                        'client_name' => $site->project->client_name,
                        'tier_priority' => $site->project->tier_priority,
                    ] : null,
                    'assigned_employees_count' => $site->assigned_employees_count,
                    'wp_role' => $perm?->wp_role ?? ($user->hasPermission('websites.direct_login') ? ($site->default_wp_role ?: 'administrator') : null),
                    'can_login' => $permittedRole !== null,
                    'can_cpanel_login' => $user->canLoginCpanelFor($site),
                    'cpanel_enabled' => (bool) ($site->cpanel_enabled ?? false),
                    'cpanel_auth_type' => $site->cpanel_auth_type ?: 'credentials',
                    'cpanel_host_label' => $site->cpanelHostLabel(),
                    'can_manage' => $user->canManageWebsite($site),
                ];
            });

        // Recent login & platform activities scoped by company, branch & role
        $activityQuery = ActivityLog::query()
            ->with(['actor:id,name,email', 'website:id,name,url', 'company:id,name,code', 'branch:id,name,code'])
            ->latest('created_at');

        if ($user->hasPermission('activity_logs.view_all')) {
            $user->scopeBranchQuery($activityQuery, 'activity_logs.branch_id');
            if ($companyId === 'hq') {
                $activityQuery->whereNull('activity_logs.company_id');
            } elseif ($companyId !== '') {
                $activityQuery->where('activity_logs.company_id', (int) $companyId);
            }
            if ($branchId === 'hq') {
                $activityQuery->whereNull('activity_logs.branch_id');
            } elseif ($branchId !== '') {
                $activityQuery->where('activity_logs.branch_id', (int) $branchId);
            }
        } elseif ($user->hasPermission('permissions.manage') || $user->isTeamLead()) {
            $siteIds = $user->viewableWebsitesQuery()->pluck('websites.id');
            $activityQuery->where(function ($q) use ($user, $siteIds): void {
                $q->where('actor_id', $user->id)->orWhereIn('website_id', $siteIds);
            });
        } else {
            $activityQuery->where(function ($q) use ($user): void {
                $q->where('actor_id', $user->id)->orWhere('target_user_id', $user->id);
            });
        }

        $recentActivities = $activityQuery
            ->paginate(10, ['*'], 'logs_page')
            ->withQueryString()
            ->through(fn (ActivityLog $log) => [
                'id' => $log->id,
                'source' => $log->source ?? 'platform',
                'category' => $log->category,
                'event' => $log->event,
                'severity' => $log->severity,
                'status' => $log->status,
                'message' => $log->message,
                'actor' => $log->actor?->only(['id', 'name', 'email']),
                'website' => $log->website?->only(['id', 'name', 'url']),
                'branch' => $log->branch?->only(['id', 'name', 'code']),
                'metadata' => $log->metadata,
                'ip_address' => $log->ip_address,
                'created_at' => $log->created_at?->toIso8601String(),
            ]);

        $pendingAccessRequests = 0;
        if ($user->hasPermission('access_requests.review')) {
            $reqQuery = AccessRequest::query()->where('status', AccessRequest::STATUS_PENDING);
            if ($user->hasPermission('websites.manage')) {
                $scopedSiteIds = (clone $baseSitesQuery)->pluck('websites.id');
                if (! $user->isServerScoped() || $companyId !== '' || $branchId !== '') {
                    $reqQuery->whereIn('website_id', $scopedSiteIds);
                }
            } else {
                $managedSiteIds = $user->scopeBranchQuery(Website::query())
                    ->whereIn('project_id', $user->managedProjects()->pluck('projects.id'))
                    ->pluck('websites.id');
                $reqQuery->whereIn('website_id', $managedSiteIds);
            }
            $pendingAccessRequests = $reqQuery->count();
        }

        $canViewEmployees = $user->hasPermission('employees.view') || $user->hasPermission('employees.manage');
        $empQuery = $user->scopeBranchQuery(User::query());
        if ($companyId === 'hq') {
            $empQuery->whereNull('company_id');
        } elseif ($companyId !== '') {
            $empQuery->where('company_id', (int) $companyId);
        }
        if ($branchId === 'hq') {
            $empQuery->whereNull('branch_id');
        } elseif ($branchId !== '') {
            $empQuery->where('branch_id', (int) $branchId);
        }

        $projQuery = $user->hasPermission('projects.manage')
            ? $user->scopeBranchQuery(Project::query())->where('projects.status', Project::STATUS_ACTIVE)
            : $user->projects()->where('projects.status', Project::STATUS_ACTIVE);
        if ($user->hasPermission('projects.manage')) {
            if ($companyId === 'hq') {
                $projQuery->whereNull('projects.company_id');
            } elseif ($companyId !== '') {
                $projQuery->where('projects.company_id', (int) $companyId);
            }
            if ($branchId === 'hq') {
                $projQuery->whereNull('projects.branch_id');
            } elseif ($branchId !== '') {
                $projQuery->where('projects.branch_id', (int) $branchId);
            }
        }

        $scopedSiteIdsForStats = (! $user->isServerScoped() || $companyId !== '' || $branchId !== '') ? (clone $baseSitesQuery)->pluck('websites.id') : null;

        $securityEventsQuery = ActivityLog::query()
            ->where('created_at', '>=', now()->subDay())
            ->where(function ($q): void {
                $q->where('status', 'failure')->orWhereIn('severity', ['warning', 'critical']);
            });
        $user->scopeBranchQuery($securityEventsQuery, 'activity_logs.branch_id');
        if ($companyId === 'hq') {
            $securityEventsQuery->whereNull('activity_logs.company_id');
        } elseif ($companyId !== '') {
            $securityEventsQuery->where('activity_logs.company_id', (int) $companyId);
        }
        if ($branchId === 'hq') {
            $securityEventsQuery->whereNull('activity_logs.branch_id');
        } elseif ($branchId !== '') {
            $securityEventsQuery->where('activity_logs.branch_id', (int) $branchId);
        }

        $revQuery = RevocationTask::query()->whereIn('status', [RevocationTask::STATUS_PENDING, RevocationTask::STATUS_FAILED]);
        if ($scopedSiteIdsForStats !== null) {
            $revQuery->whereIn('website_id', $scopedSiteIdsForStats);
        }

        $stats = [
            'total_websites' => $totalWebsites,
            'connected_websites' => $connectedWebsites,
            'inactive_websites' => $inactiveWebsites,
            'total_employees' => $canViewEmployees ? (clone $empQuery)->count() : null,
            'active_employees' => $canViewEmployees ? (clone $empQuery)->where('is_active', true)->count() : null,
            'total_projects' => $projQuery->count(),
            'logins_24h' => LoginToken::query()
                ->when(! $user->hasPermission('activity_logs.view_all'), fn ($q) => $q->where('user_id', $user->id))
                ->when($user->hasPermission('activity_logs.view_all') && $scopedSiteIdsForStats !== null, fn ($q) => $q->whereIn('website_id', $scopedSiteIdsForStats))
                ->where('created_at', '>=', now()->subDay())
                ->count(),
            'security_events_24h' => $user->hasPermission('security_audit.view') ? $securityEventsQuery->count() : 0,
            'pending_revocations' => $user->hasPermission('security_audit.view') ? $revQuery->count() : 0,
            'pending_access_requests' => $pendingAccessRequests,
        ];

        $companies = $user->hasGlobalCompanyScope()
            ? Company::query()->orderBy('name')->get(['id', 'name', 'code', 'status'])
            : collect();

        $branches = $user->hasGlobalBranchScope()
            ? $user->scopeCompanyQuery(Branch::query())
                ->when($companyId === 'hq', fn ($q) => $q->whereNull('company_id'))
                ->when($companyId !== '' && $companyId !== 'hq', fn ($q) => $q->where('company_id', (int) $companyId))
                ->orderBy('name')
                ->get(['id', 'company_id', 'name', 'code', 'status'])
            : collect();

        return Inertia::render('Dashboard/Index', [
            'stats' => $stats,
            'websites' => $websites,
            'recentActivities' => $recentActivities,
            'companies' => $companies,
            'branches' => $branches,
            'filters' => [
                'search' => $search,
                'platform' => $platform,
                'status' => $status,
                'tier_priority' => $tierPriority,
                'company_id' => $companyId,
                'branch_id' => $branchId,
            ],
            'platforms' => config('shieldpass.platforms'),
            'projectTiers' => config('shieldpass.project_tiers'),
        ]);
    }
}
