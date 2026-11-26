<?php

namespace App\Http\Controllers;

use App\Models\AccessRequest;
use App\Models\ActivityLog;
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

        $baseSitesQuery = $user->viewableWebsitesQuery();

        $totalWebsites = (clone $baseSitesQuery)->count();
        $connectedWebsites = (clone $baseSitesQuery)->where('connection_status', Website::STATUS_CONNECTED)->where('is_active', true)->count();
        $inactiveWebsites = $totalWebsites - $connectedWebsites;

        $websitesQuery = (clone $baseSitesQuery)
            ->with(['project:id,name,code,client_name'])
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
                    'connection_status' => $site->connection_status,
                    'is_active' => $site->is_active,
                    'is_https' => $site->is_https,
                    'wp_version' => $site->wp_version,
                    'plugin_version' => $site->plugin_version,
                    'total_updates_count' => $site->totalUpdatesCount(),
                    'last_connected_at' => $site->last_connected_at?->toIso8601String(),
                    'last_health_latency_ms' => $site->last_health_latency_ms,
                    'project' => $site->project ? [
                        'id' => $site->project->id,
                        'name' => $site->project->name,
                        'client_name' => $site->project->client_name,
                    ] : null,
                    'assigned_employees_count' => $site->assigned_employees_count,
                    'wp_role' => $perm?->wp_role ?? ($user->isAdmin() ? 'administrator' : null),
                    'can_login' => $permittedRole !== null,
                ];
            });

        // Recent login & platform activities scoped by role
        $activityQuery = ActivityLog::query()
            ->with(['actor:id,name,email', 'website:id,name,url'])
            ->latest('created_at');

        if ($user->isDeveloper()) {
            $activityQuery->where(function ($q) use ($user): void {
                $q->where('actor_id', $user->id)->orWhere('target_user_id', $user->id);
            });
        } elseif ($user->isProjectManager()) {
            $siteIds = $user->viewableWebsitesQuery()->pluck('id');
            $activityQuery->where(function ($q) use ($user, $siteIds): void {
                $q->where('actor_id', $user->id)->orWhereIn('website_id', $siteIds);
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
            'metadata' => $log->metadata,
            'ip_address' => $log->ip_address,
            'created_at' => $log->created_at?->toIso8601String(),
        ]);

        $pendingAccessRequests = 0;
        if ($user->isAdmin()) {
            $pendingAccessRequests = AccessRequest::query()->where('status', AccessRequest::STATUS_PENDING)->count();
        } elseif ($user->isProjectManager()) {
            $managedSiteIds = Website::query()->whereIn('project_id', $user->managedProjects()->pluck('projects.id'))->pluck('id');
            $pendingAccessRequests = AccessRequest::query()
                ->where('status', AccessRequest::STATUS_PENDING)
                ->whereIn('website_id', $managedSiteIds)
                ->count();
        }

        $stats = [
            'total_websites' => $totalWebsites,
            'connected_websites' => $connectedWebsites,
            'inactive_websites' => $inactiveWebsites,
            'total_employees' => $user->isAdmin() ? User::query()->count() : null,
            'active_employees' => $user->isAdmin() ? User::query()->where('is_active', true)->count() : null,
            'total_projects' => $user->isAdmin()
                ? Project::query()->where('status', Project::STATUS_ACTIVE)->count()
                : $user->projects()->where('status', Project::STATUS_ACTIVE)->count(),
            'logins_24h' => LoginToken::query()
                ->when(! $user->isAdmin(), fn ($q) => $q->where('user_id', $user->id))
                ->where('created_at', '>=', now()->subDay())
                ->count(),
            'security_events_24h' => $user->isAdmin()
                ? ActivityLog::query()
                    ->where('created_at', '>=', now()->subDay())
                    ->where(function ($q): void {
                        $q->where('status', 'failure')->orWhereIn('severity', ['warning', 'critical']);
                    })->count()
                : 0,
            'pending_revocations' => $user->isAdmin()
                ? RevocationTask::query()->whereIn('status', [RevocationTask::STATUS_PENDING, RevocationTask::STATUS_FAILED])->count()
                : 0,
            'pending_access_requests' => $pendingAccessRequests,
        ];

        return Inertia::render('Dashboard/Index', [
            'stats' => $stats,
            'websites' => $websites,
            'recentActivities' => $recentActivities,
            'filters' => [
                'search' => $search,
                'platform' => $platform,
                'status' => $status,
            ],
        ]);
    }
}
