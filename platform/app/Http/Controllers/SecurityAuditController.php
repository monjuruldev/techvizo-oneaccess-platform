<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Company;
use App\Models\LoginToken;
use App\Models\RevocationTask;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Website;
use App\Services\AuditLogger;
use App\Services\WordPressConnectorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SecurityAuditController extends Controller
{
    public function __construct(
        private readonly WordPressConnectorService $connector,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('security_audit.view'), 403);

        $search = trim((string) $request->query('search', ''));
        $companyId = $actor->hasGlobalCompanyScope() ? (string) $request->query('company_id', '') : '';
        $branchId = $actor->hasGlobalBranchScope() ? (string) $request->query('branch_id', '') : '';
        $severity = (string) $request->query('severity', '');
        $status = (string) $request->query('status', '');

        $scopedUsers = $actor->scopeBranchQuery(User::query());
        $scopedWebsites = $actor->scopeBranchQuery(Website::query());

        if ($companyId === 'hq') {
            $scopedUsers->whereNull('company_id');
            $scopedWebsites->whereNull('company_id');
        } elseif ($companyId !== '') {
            $scopedUsers->where('company_id', (int) $companyId);
            $scopedWebsites->where('company_id', (int) $companyId);
        }

        if ($branchId === 'hq') {
            $scopedUsers->whereNull('branch_id');
            $scopedWebsites->whereNull('branch_id');
        } elseif ($branchId !== '') {
            $scopedUsers->where('branch_id', (int) $branchId);
            $scopedWebsites->where('branch_id', (int) $branchId);
        }

        $applyTenantFilter = ! $actor->isServerScoped() || $companyId !== '' || $branchId !== '';
        $scopedSiteIds = $applyTenantFilter ? (clone $scopedWebsites)->pluck('id') : null;

        $activeUsersCount = (clone $scopedUsers)->where('is_active', true)->count();
        $server2faEnabled = SystemSetting::getBool('two_factor_server_enabled', true);
        $allowApp2fa = SystemSetting::getBool('allow_2fa_app', true);
        $allowEmail2fa = SystemSetting::getBool('allow_2fa_email', true);

        if (! $server2faEnabled || (! $allowApp2fa && ! $allowEmail2fa)) {
            $twoFactorEnabledCount = 0;
        } else {
            $twoFactorEnabledCount = (clone $scopedUsers)
                ->where('is_active', true)
                ->where(function ($q) use ($allowApp2fa, $allowEmail2fa): void {
                    if ($allowApp2fa) {
                        $q->orWhere('two_factor_app_enabled', true)
                            ->orWhereNotNull('two_factor_confirmed_at');
                    }
                    if ($allowEmail2fa) {
                        $q->orWhere('two_factor_email_enabled', true);
                    }
                })
                ->count();
        }
        $totalWebsites = (clone $scopedWebsites)->count();
        $httpsWebsites = (clone $scopedWebsites)->where('is_https', true)->count();

        $failedEventsQuery = $actor->scopeBranchQuery(ActivityLog::query(), 'activity_logs.branch_id')
            ->when($companyId === 'hq', fn ($q) => $q->whereNull('activity_logs.company_id'))
            ->when($companyId !== '' && $companyId !== 'hq', fn ($q) => $q->where('activity_logs.company_id', (int) $companyId))
            ->when($branchId === 'hq', fn ($q) => $q->whereNull('activity_logs.branch_id'))
            ->when($branchId !== '' && $branchId !== 'hq', fn ($q) => $q->where('activity_logs.branch_id', (int) $branchId));

        $failedEvents24h = (clone $failedEventsQuery)
            ->where('created_at', '>=', now()->subDay())
            ->where(function ($q): void {
                $q->where('status', 'failure')->orWhereIn('severity', ['warning', 'critical']);
            })
            ->count();

        $rejectedTokens7d = LoginToken::query()
            ->when($scopedSiteIds !== null, fn ($q) => $q->whereIn('website_id', $scopedSiteIds))
            ->where('created_at', '>=', now()->subDays(7))
            ->whereIn('status', [LoginToken::STATUS_REJECTED, LoginToken::STATUS_REVOKED])
            ->count();

        $securityEventsQuery = $actor->scopeBranchQuery(ActivityLog::query(), 'activity_logs.branch_id')
            ->when($companyId === 'hq', fn ($q) => $q->whereNull('activity_logs.company_id'))
            ->when($companyId !== '' && $companyId !== 'hq', fn ($q) => $q->where('activity_logs.company_id', (int) $companyId))
            ->when($branchId === 'hq', fn ($q) => $q->whereNull('activity_logs.branch_id'))
            ->when($branchId !== '' && $branchId !== 'hq', fn ($q) => $q->where('activity_logs.branch_id', (int) $branchId))
            ->where(function ($q): void {
                $q->whereIn('category', ['security', 'revocation', 'auth'])
                    ->orWhere('status', 'failure')
                    ->orWhereIn('severity', ['warning', 'critical']);
            });

        if ($severity !== '') {
            $securityEventsQuery->where('severity', $severity);
        }
        if ($status !== '') {
            $securityEventsQuery->where('status', $status);
        }
        if ($search !== '') {
            $securityEventsQuery->where(function ($q) use ($search): void {
                $q->where('event', 'like', "%{$search}%")
                    ->orWhere('message', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%")
                    ->orWhereHas('actor', fn ($uq) => $uq->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                    ->orWhereHas('website', fn ($wq) => $wq->where('name', 'like', "%{$search}%")->orWhere('url', 'like', "%{$search}%"));
            });
        }

        $securityEvents = $securityEventsQuery
            ->with(['actor:id,name,email', 'targetUser:id,name,email', 'website:id,name,url', 'branch:id,name,code'])
            ->latest('created_at')
            ->paginate(15, ['*'], 'events_page')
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
                'target_user' => $l->targetUser?->only(['id', 'name', 'email']),
                'website' => $l->website?->only(['id', 'name', 'url']),
                'branch' => $l->branch?->only(['id', 'name', 'code']),
                'metadata' => $l->metadata,
                'ip_address' => $l->ip_address,
                'created_at' => $l->created_at?->toIso8601String(),
            ]);

        $revocationTasks = RevocationTask::query()
            ->when($scopedSiteIds !== null, fn ($q) => $q->whereIn('website_id', $scopedSiteIds))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('reason', 'like', "%{$search}%")
                        ->orWhere('last_error', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                        ->orWhereHas('website', fn ($wq) => $wq->where('name', 'like', "%{$search}%")->orWhere('url', 'like', "%{$search}%"));
                });
            })
            ->with(['user:id,name,email,is_active', 'website:id,name,url,connection_status', 'triggeredBy:id,name'])
            ->orderByRaw("CASE WHEN status = 'failed' THEN 0 WHEN status = 'pending' THEN 1 ELSE 2 END")
            ->latest('updated_at')
            ->paginate(10, ['*'], 'revocations_page')
            ->withQueryString()
            ->through(fn (RevocationTask $t) => [
                'id' => $t->id,
                'user' => $t->user?->only(['id', 'name', 'email', 'is_active']),
                'website' => $t->website?->only(['id', 'name', 'url', 'connection_status']),
                'triggered_by' => $t->triggeredBy?->name,
                'reason' => $t->reason,
                'status' => $t->status,
                'attempts' => $t->attempts,
                'max_attempts' => $t->max_attempts,
                'last_error' => $t->last_error,
                'last_attempt_at' => $t->last_attempt_at?->toIso8601String(),
                'next_retry_at' => $t->next_retry_at?->toIso8601String(),
                'completed_at' => $t->completed_at?->toIso8601String(),
            ]);

        $activeSessions = null;
        if (config('session.driver') === 'database') {
            $scopedUserIds = $applyTenantFilter ? (clone $scopedUsers)->pluck('id') : null;
            $matchingUserIds = $search !== ''
                ? User::query()
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->pluck('id')
                : null;

            $sessionPage = DB::table(config('session.table', 'sessions'))
                ->whereNotNull('user_id')
                ->when($scopedUserIds !== null, fn ($q) => $q->whereIn('user_id', $scopedUserIds))
                ->when($search !== '', function ($q) use ($search, $matchingUserIds): void {
                    $q->where(function ($sub) use ($search, $matchingUserIds): void {
                        $sub->where('ip_address', 'like', "%{$search}%")
                            ->orWhereIn('user_id', $matchingUserIds ?? []);
                    });
                })
                ->orderByDesc('last_activity')
                ->paginate(10, ['*'], 'sessions_page')
                ->withQueryString();

            $usersById = User::query()
                ->whereIn('id', collect($sessionPage->items())->pluck('user_id')->unique())
                ->get(['id', 'name', 'email', 'role'])
                ->keyBy('id');

            $currentSessionId = $request->session()->getId();

            $activeSessions = $sessionPage->through(function ($row) use ($usersById, $currentSessionId) {
                $u = $usersById->get($row->user_id);

                return [
                    'id' => $row->id,
                    'is_current' => $row->id === $currentSessionId,
                    'user' => $u ? ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role] : null,
                    'ip_address' => $row->ip_address,
                    'user_agent' => mb_substr((string) $row->user_agent, 0, 120),
                    'last_activity' => date('c', (int) $row->last_activity),
                ];
            });
        }

        $companies = $actor->hasGlobalCompanyScope()
            ? Company::query()->orderBy('name')->get(['id', 'name', 'code', 'status'])
            : collect();

        $branches = $actor->hasGlobalBranchScope()
            ? $actor->scopeCompanyQuery(Branch::query())
                ->when($companyId === 'hq', fn ($q) => $q->whereNull('company_id'))
                ->when($companyId !== '' && $companyId !== 'hq', fn ($q) => $q->where('company_id', (int) $companyId))
                ->orderBy('name')
                ->get(['id', 'company_id', 'name', 'code', 'status'])
            : collect();

        return Inertia::render('SecurityAudit/Index', [
            'metrics' => [
                'active_users' => $activeUsersCount,
                'two_factor_enabled' => $twoFactorEnabledCount,
                'two_factor_percent' => $activeUsersCount > 0 ? (int) round(($twoFactorEnabledCount / $activeUsersCount) * 100) : 0,
                'total_websites' => $totalWebsites,
                'https_websites' => $httpsWebsites,
                'failed_events_24h' => $failedEvents24h,
                'rejected_tokens_7d' => $rejectedTokens7d,
                'pending_revocations' => RevocationTask::query()
                    ->when($scopedSiteIds !== null, fn ($q) => $q->whereIn('website_id', $scopedSiteIds))
                    ->whereIn('status', [RevocationTask::STATUS_PENDING, RevocationTask::STATUS_FAILED])
                    ->count(),
            ],
            'securityEvents' => $securityEvents,
            'revocationTasks' => $revocationTasks,
            'activeSessions' => $activeSessions,
            'companies' => $companies,
            'branches' => $branches,
            'filters' => [
                'search' => $search,
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'severity' => $severity,
                'status' => $status,
            ],
        ]);
    }

    public function retryRevocation(Request $request, RevocationTask $task): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('security_audit.view'), 403);

        $task->load(['user', 'website']);
        abort_unless($task->website && $actor->canAccessCompany($task->website->company_id) && $actor->canAccessBranch($task->website->branch_id, $task->website->company_id), 403);
        $updated = $this->connector->revokeEmployeeOnWebsite($task->user, $task->website, $task->reason, $actor, $task);

        return back()->with(
            $updated->status === RevocationTask::STATUS_COMPLETED ? 'success' : 'error',
            $updated->status === RevocationTask::STATUS_COMPLETED
                ? "Revocation completed for {$task->user->email} on {$task->website->name}."
                : "Retry failed: {$updated->last_error}"
        );
    }

    public function terminateSession(Request $request, string $sessionId): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('security_audit.view'), 403);

        if (! $actor->isServerScoped()) {
            $sessionUserId = DB::table(config('session.table', 'sessions'))->where('id', $sessionId)->value('user_id');
            $targetUser = $sessionUserId ? User::query()->find($sessionUserId) : null;
            abort_unless($targetUser && $actor->canAccessCompany($targetUser->company_id) && $actor->canAccessBranch($targetUser->branch_id, $targetUser->company_id), 403);
        }

        if ($sessionId === $request->session()->getId()) {
            return back()->with('error', 'Use Sign Out to terminate your own current session.');
        }

        if (config('session.driver') === 'database') {
            $session = DB::table(config('session.table', 'sessions'))->where('id', $sessionId)->first();
            if ($session) {
                DB::table(config('session.table', 'sessions'))->where('id', $sessionId)->delete();
                $this->audit->log('security', 'session.terminated', 'Administrator force-terminated an active central platform session.', [
                    'actor_id' => $actor->id,
                    'target_user_id' => $session->user_id,
                    'metadata' => ['session_ip' => $session->ip_address],
                ], 'warning', 'success', $request);
            }
        }

        return back()->with('warning', 'Session terminated.');
    }
}
