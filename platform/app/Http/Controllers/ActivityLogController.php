<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ActivityLogController extends Controller
{
    private const SORTABLE_COLUMNS = [
        'created_at',
        'source',
        'category',
        'event',
        'severity',
        'status',
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        try {
            app(\App\Services\AuditLogPrunerService::class)->maybeAutoPrune();
        } catch (\Throwable) {
            // Non-blocking auto-clear check
        }

        /** @var User $user */
        $user = $request->user();
        $filters = $this->extractFilters($request);
        $query = $this->buildFilteredQuery($user, $filters);

        $perPage = (int) $request->query('per_page', 25);
        if (! in_array($perPage, [15, 25, 50, 100], true)) {
            $perPage = 25;
        }

        $logs = $query->paginate($perPage)->withQueryString()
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
                'company' => $l->company?->only(['id', 'name', 'code']),
                'branch' => $l->branch?->only(['id', 'name', 'code']),
                'ip_address' => $l->ip_address,
                'metadata' => $l->metadata,
                'created_at' => $l->created_at?->toIso8601String(),
            ]);

        $filterCompanyId = $filters['company_id'];
        $filterBranchId = $filters['branch_id'];

        $employees = $user->hasPermission('activity_logs.view_all')
            ? $user->scopeBranchQuery(User::query())
                ->when($filterCompanyId === 'hq', fn ($q) => $q->whereNull('company_id'))
                ->when($filterCompanyId !== '' && $filterCompanyId !== 'hq', fn ($q) => $q->where('company_id', (int) $filterCompanyId))
                ->when($filterBranchId === 'hq', fn ($q) => $q->whereNull('branch_id'))
                ->when($filterBranchId !== '' && $filterBranchId !== 'hq', fn ($q) => $q->where('branch_id', (int) $filterBranchId))
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'company_id', 'branch_id'])
            : collect([$user->only(['id', 'name', 'email'])]);

        $websites = $user->viewableWebsitesQuery()
            ->when($filterCompanyId === 'hq', fn ($q) => $q->whereNull('company_id'))
            ->when($filterCompanyId !== '' && $filterCompanyId !== 'hq', fn ($q) => $q->where('company_id', (int) $filterCompanyId))
            ->when($filterBranchId === 'hq', fn ($q) => $q->whereNull('branch_id'))
            ->when($filterBranchId !== '' && $filterBranchId !== 'hq', fn ($q) => $q->where('branch_id', (int) $filterBranchId))
            ->orderBy('name')
            ->get(['id', 'name', 'url', 'company_id', 'branch_id']);
        $activeWebsite = $filters['website_id'] !== ''
            ? $websites->firstWhere('id', (int) $filters['website_id'])
            : null;

        $companies = $user->hasGlobalCompanyScope()
            ? Company::query()->orderBy('name')->get(['id', 'name', 'code', 'status'])
            : collect();

        $branches = $user->hasGlobalBranchScope()
            ? $user->scopeCompanyQuery(Branch::query())
                ->when($filters['company_id'] === 'hq', fn ($q) => $q->whereNull('company_id'))
                ->when($filters['company_id'] !== '' && $filters['company_id'] !== 'hq', fn ($q) => $q->where('company_id', (int) $filters['company_id']))
                ->orderBy('name')
                ->get(['id', 'company_id', 'name', 'code', 'status'])
            : collect();

        return Inertia::render('ActivityLogs/Index', [
            'logs' => $logs,
            'employees' => $employees,
            'websites' => $websites,
            'companies' => $companies,
            'branches' => $branches,
            'activeWebsite' => $activeWebsite,
            'filters' => array_merge($filters, ['per_page' => (string) $perPage]),
            'canBulkDelete' => $user->hasPermission('activity_logs.delete'),
        ]);
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('activity_logs.delete'), 403);

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
        ]);

        $ids = array_values(array_unique(array_map('intval', $validated['ids'])));
        $deleteQuery = $actor->scopeBranchQuery(ActivityLog::query(), 'activity_logs.branch_id');
        $deleted = $deleteQuery->whereIn('id', $ids)->delete();

        $this->audit->log('system', 'activity_logs.bulk_deleted', "Administrator deleted {$deleted} activity log record(s).", [
            'actor_id' => $actor->id,
            'metadata' => ['deleted_count' => $deleted],
        ], 'warning', 'success', $request);

        return back()->with('warning', "Deleted {$deleted} selected activity log record(s).");
    }

    public function export(Request $request): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->hasPermission('activity_logs.export'), 403);

        $filters = $this->extractFilters($request);
        $query = $this->buildFilteredQuery($user, $filters);
        $filename = 'shieldpass-activity-logs-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['ID', 'Timestamp', 'Source', 'Category', 'Event', 'Severity', 'Status', 'Actor', 'Target Employee', 'Website', 'IP Address', 'Message']);

            $query->chunk(500, function ($rows) use ($out): void {
                foreach ($rows as $row) {
                    $actorStr = $row->actor
                        ? "{$row->actor->name} <{$row->actor->email}>"
                        : ($row->metadata['wp_actor_email'] ?? 'System');
                    fputcsv($out, [
                        $row->id,
                        $row->created_at?->toIso8601String(),
                        $row->source ?? 'platform',
                        $row->category,
                        $row->event,
                        $row->severity,
                        $row->status,
                        $actorStr,
                        $row->targetUser ? "{$row->targetUser->name} <{$row->targetUser->email}>" : '',
                        $row->website?->name ?? '',
                        $row->ip_address ?? '',
                        $row->message,
                    ]);
                }
            });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function extractFilters(Request $request): array
    {
        $sort = (string) $request->query('sort', 'created_at');
        if (! in_array($sort, self::SORTABLE_COLUMNS, true)) {
            $sort = 'created_at';
        }

        $direction = strtolower((string) $request->query('direction', 'desc')) === 'asc' ? 'asc' : 'desc';

        return [
            'search' => trim((string) $request->query('search', '')),
            'source' => (string) $request->query('source', ''),
            'company_id' => (string) $request->query('company_id', ''),
            'branch_id' => (string) $request->query('branch_id', ''),
            'employee_id' => (string) $request->query('employee_id', ''),
            'website_id' => (string) $request->query('website_id', ''),
            'category' => (string) $request->query('category', ''),
            'status' => (string) $request->query('status', ''),
            'severity' => (string) $request->query('severity', ''),
            'date_from' => (string) $request->query('date_from', ''),
            'date_to' => (string) $request->query('date_to', ''),
            'sort' => $sort,
            'direction' => $direction,
        ];
    }

    /**
     * @param  array<string, string>  $filters
     */
    private function buildFilteredQuery(User $user, array $filters): Builder
    {
        $query = ActivityLog::query()
            ->with(['actor:id,name,email', 'targetUser:id,name,email', 'website:id,name,url', 'company:id,name,code', 'branch:id,name,code']);

        if ($user->hasPermission('activity_logs.view_all')) {
            $user->scopeBranchQuery($query, 'activity_logs.branch_id');
            if ($user->hasGlobalCompanyScope()) {
                if ($filters['company_id'] === 'hq') {
                    $query->whereNull('activity_logs.company_id');
                } elseif ($filters['company_id'] !== '') {
                    $query->where('activity_logs.company_id', (int) $filters['company_id']);
                }
            }
            if ($user->hasGlobalBranchScope()) {
                if ($filters['branch_id'] === 'hq') {
                    $query->whereNull('activity_logs.branch_id');
                } elseif ($filters['branch_id'] !== '') {
                    $query->where('activity_logs.branch_id', (int) $filters['branch_id']);
                }
            }
        } elseif ($user->hasPermission('permissions.manage') || $user->isTeamLead()) {
            $siteIds = $user->viewableWebsitesQuery()->pluck('id');
            $query->where(function (Builder $q) use ($user, $siteIds): void {
                $q->where('actor_id', $user->id)->orWhereIn('website_id', $siteIds);
            });
        } else {
            $query->where(function (Builder $q) use ($user): void {
                $q->where('actor_id', $user->id)->orWhere('target_user_id', $user->id);
            });
        }

        if ($filters['search'] !== '') {
            $s = $filters['search'];
            $query->where(function (Builder $q) use ($s): void {
                $q->where('message', 'like', "%{$s}%")
                    ->orWhere('event', 'like', "%{$s}%")
                    ->orWhere('ip_address', 'like', "%{$s}%");
            });
        }

        if ($filters['source'] !== '' && in_array($filters['source'], ['platform', 'wordpress', 'shopify', 'laravel', 'magento'], true)) {
            $query->where('source', $filters['source']);
        }

        if ($filters['employee_id'] !== '') {
            $empId = (int) $filters['employee_id'];
            $query->where(function (Builder $q) use ($empId): void {
                $q->where('actor_id', $empId)->orWhere('target_user_id', $empId);
            });
        }

        if ($filters['website_id'] !== '') {
            $query->where('website_id', (int) $filters['website_id']);
        }

        if ($filters['category'] !== '') {
            $query->where('category', $filters['category']);
        }

        if ($filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        if ($filters['severity'] !== '') {
            $query->where('severity', $filters['severity']);
        }

        if ($filters['date_from'] !== '') {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if ($filters['date_to'] !== '') {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        $query->orderBy($filters['sort'], $filters['direction'])->orderByDesc('id');

        return $query;
    }
}
