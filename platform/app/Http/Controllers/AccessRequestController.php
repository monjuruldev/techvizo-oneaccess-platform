<?php

namespace App\Http\Controllers;

use App\Models\AccessRequest;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsitePermission;
use App\Services\AuditLogger;
use App\Services\WordPressConnectorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AccessRequestController extends Controller
{
    public function __construct(
        private readonly WordPressConnectorService $connector,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $canReview = $user->hasPermission('access_requests.review');
        $canRequest = ! $user->hasPermission('websites.direct_login');
        $companyId = $user->hasGlobalCompanyScope() ? (string) $request->query('company_id', '') : '';
        $branchId = $user->hasGlobalBranchScope() ? (string) $request->query('branch_id', '') : '';

        $statusFilter = (string) $request->query('status', 'pending');
        if (! in_array($statusFilter, ['pending', 'approved', 'rejected', 'cancelled', 'all'], true)) {
            $statusFilter = 'pending';
        }
        $search = trim((string) $request->query('search', ''));

        // Incoming approval queue for reviewers (scoped by company, branch & managed projects)
        $incomingRequests = null;
        $pendingIncomingCount = 0;

        if ($canReview) {
            $scopedSitesQuery = $user->scopeBranchQuery(Website::query());
            if ($companyId === 'hq') {
                $scopedSitesQuery->whereNull('company_id');
            } elseif ($companyId !== '') {
                $scopedSitesQuery->where('company_id', (int) $companyId);
            }
            if ($branchId === 'hq') {
                $scopedSitesQuery->whereNull('branch_id');
            } elseif ($branchId !== '') {
                $scopedSitesQuery->where('branch_id', (int) $branchId);
            }

            if ($user->hasPermission('websites.manage')) {
                $manageableSiteIds = (! $user->isServerScoped() || $companyId !== '' || $branchId !== '')
                    ? (clone $scopedSitesQuery)->pluck('id')
                    : null;
            } else {
                $manageableSiteIds = (clone $scopedSitesQuery)
                    ->whereIn('project_id', $user->managedProjects()->pluck('projects.id'))
                    ->pluck('id');
            }

            $pendingQuery = AccessRequest::query()->where('status', AccessRequest::STATUS_PENDING);
            if ($manageableSiteIds !== null) {
                $pendingQuery->whereIn('website_id', $manageableSiteIds);
            }
            $pendingIncomingCount = $pendingQuery->count();

            $queue = AccessRequest::query()
                ->with([
                    'user:id,name,email,role,job_title,is_active',
                    'website:id,name,url,platform_type,environment,connection_status,project_id,wp_users,default_wp_user_id,default_wp_user_login,default_wp_role',
                    'website.project:id,name,client_name',
                    'reviewer:id,name',
                ]);

            if ($manageableSiteIds !== null) {
                $queue->whereIn('website_id', $manageableSiteIds);
            }

            if ($statusFilter !== 'all') {
                $queue->where('status', $statusFilter);
            }

            if ($search !== '') {
                $queue->where(function ($q) use ($search): void {
                    $q->where('reason', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                        ->orWhereHas('website', fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('url', 'like', "%{$search}%"));
                });
            }

            $incomingRequests = $queue
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
                ->orderByDesc('created_at')
                ->paginate(20)
                ->withQueryString()
                ->through(fn (AccessRequest $r) => $this->serializeRequest($r));
        }

        // Requestable websites directory for non-admin users (only safe metadata; no secrets/keys/logs)
        $requestableWebsites = collect();
        $myRequests = null;

        if ($canRequest) {
            $activePermittedSiteIds = $user->activeWebsitePermissions()->pluck('website_id');
            $pendingBySite = AccessRequest::query()
                ->where('user_id', $user->id)
                ->where('status', AccessRequest::STATUS_PENDING)
                ->pluck('id', 'website_id');

            $requestableWebsites = $user->scopeBranchQuery(Website::query())
                ->where('is_active', true)
                ->whereNotIn('id', $activePermittedSiteIds)
                ->with(['project:id,name,client_name,tier_priority'])
                ->orderBy('name')
                ->get(['id', 'name', 'url', 'platform_type', 'environment', 'tier_priority', 'connection_status', 'project_id', 'branch_id', 'wp_users', 'default_wp_user_id', 'default_wp_user_login', 'default_wp_role'])
                ->map(fn (Website $site) => [
                    'id' => $site->id,
                    'name' => $site->name,
                    'url' => $site->url,
                    'platform_type' => $site->platform_type,
                    'environment' => $site->environment,
                    'tier_priority' => $site->tier_priority ?: ($site->project?->tier_priority ?: Website::TIER_3),
                    'connection_status' => $site->connection_status,
                    'project' => $site->project?->only(['id', 'name', 'client_name']),
                    'wp_users' => $site->wp_users ?? [],
                    'default_wp_user_id' => $site->default_wp_user_id,
                    'default_wp_user_login' => $site->default_wp_user_login,
                    'default_wp_role' => $site->default_wp_role,
                    'has_pending_request' => $pendingBySite->has($site->id),
                    'pending_request_id' => $pendingBySite->get($site->id),
                ]);

            $myRequests = AccessRequest::query()
                ->where('user_id', $user->id)
                ->with([
                    'website:id,name,url,platform_type,environment,connection_status,project_id,wp_users,default_wp_user_id,default_wp_user_login,default_wp_role',
                    'website.project:id,name,client_name',
                    'reviewer:id,name',
                ])
                ->orderByDesc('created_at')
                ->paginate(10, ['*'], 'my_page')
                ->withQueryString()
                ->through(fn (AccessRequest $r) => $this->serializeRequest($r));
        }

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

        return Inertia::render('AccessRequests/Index', [
            'canReview' => $canReview,
            'canRequest' => $canRequest,
            'incomingRequests' => $incomingRequests,
            'pendingIncomingCount' => $pendingIncomingCount,
            'requestableWebsites' => $requestableWebsites,
            'myRequests' => $myRequests,
            'companies' => $companies,
            'branches' => $branches,
            'wpRoles' => config('shieldpass.wp_roles'),
            'platforms' => config('shieldpass.platforms'),
            'projectTiers' => config('shieldpass.project_tiers'),
            'filters' => [
                'status' => $statusFilter,
                'search' => $search,
                'company_id' => $companyId,
                'branch_id' => $branchId,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if ($actor->hasPermission('websites.direct_login')) {
            return back()->with('warning', 'Your role already has direct login access to websites in your scope.');
        }

        $validated = $request->validate([
            'website_id' => ['required', 'integer', 'exists:websites,id'],
            'requested_wp_role' => ['required', Rule::in(array_keys(config('shieldpass.wp_roles')))],
            'requested_wp_user_id' => ['nullable', 'integer', 'min:1'],
            'auto_create_wp_user' => ['sometimes', 'boolean'],
            'requested_expires_at' => ['nullable', 'date', 'after:now'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $website = Website::query()->where('id', $validated['website_id'])->where('is_active', true)->first();
        if (! $website) {
            return back()->with('error', 'The selected website is not active or available for access requests.');
        }

        if (! $actor->canAccessCompany($website->company_id) || ! $actor->canAccessBranch($website->branch_id, $website->company_id)) {
            abort(403, 'You can only request access to websites within your own company and branch.');
        }

        // Prevent requesting access to a site the user already has active permission for
        $alreadyHasAccess = $actor->activeWebsitePermissions()->where('website_id', $website->id)->exists();
        if ($alreadyHasAccess) {
            return back()->with('warning', "You already have active access to {$website->name}.");
        }

        // Prevent duplicate pending requests
        $duplicate = AccessRequest::query()
            ->where('user_id', $actor->id)
            ->where('website_id', $website->id)
            ->where('status', AccessRequest::STATUS_PENDING)
            ->exists();

        if ($duplicate) {
            return back()->with('warning', "You already have a pending access request for {$website->name}.");
        }

        $reqWpUserId = null;
        $reqWpUserLogin = null;
        $reqWpUserEmail = null;
        $reqRole = $validated['requested_wp_role'];
        $reqAutoCreate = (bool) ($validated['auto_create_wp_user'] ?? false);

        if (! $reqAutoCreate && ! empty($validated['requested_wp_user_id'])) {
            $synced = $website->findSyncedWpUser((int) $validated['requested_wp_user_id']);
            if ($synced !== null) {
                $reqWpUserId = (int) $synced['id'];
                $reqWpUserLogin = (string) ($synced['user_login'] ?? '');
                $reqWpUserEmail = (string) ($synced['user_email'] ?? '');
                if (! empty($synced['wp_role']) && in_array($synced['wp_role'], array_keys(config('shieldpass.wp_roles')), true)) {
                    $reqRole = (string) $synced['wp_role'];
                }
            }
        }

        $accessRequest = AccessRequest::query()->create([
            'user_id' => $actor->id,
            'website_id' => $website->id,
            'requested_wp_role' => $reqRole,
            'requested_wp_user_id' => $reqWpUserId,
            'requested_wp_user_login' => $reqWpUserLogin,
            'requested_wp_user_email' => $reqWpUserEmail,
            'auto_create_wp_user' => $reqAutoCreate,
            'requested_expires_at' => $validated['requested_expires_at'] ?? null,
            'reason' => trim($validated['reason']),
            'status' => AccessRequest::STATUS_PENDING,
        ]);

        $this->audit->log('permission', 'access_request.created', "{$actor->email} requested {$reqRole}".($reqWpUserLogin ? " ({$reqWpUserLogin})" : ($reqAutoCreate ? ' [create WP role]' : ''))." access to {$website->name}.", [
            'actor_id' => $actor->id,
            'target_user_id' => $actor->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'metadata' => [
                'access_request_id' => $accessRequest->id,
                'requested_wp_role' => $reqRole,
                'requested_wp_user_id' => $reqWpUserId,
                'requested_wp_user_login' => $reqWpUserLogin,
                'auto_create_wp_user' => $reqAutoCreate,
                'requested_expires_at' => $validated['requested_expires_at'] ?? null,
            ],
        ], 'info', 'success', $request);

        $this->notifyReviewersOfRequest($accessRequest, $actor, $website);

        return back()->with('success', "Access request for '{$website->name}' submitted for Administrator / Project Manager approval.");
    }

    public function approve(Request $request, AccessRequest $accessRequest): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $accessRequest->load(['user', 'website']);

        abort_unless($accessRequest->website && $actor->canManageWebsite($accessRequest->website), 403);

        if ($accessRequest->status !== AccessRequest::STATUS_PENDING) {
            return back()->with('warning', 'This access request has already been processed.');
        }

        if (! $accessRequest->user || ! $accessRequest->user->is_active) {
            return back()->with('error', 'Cannot approve access request for a deactivated or deleted employee.');
        }

        $validated = $request->validate([
            'approved_wp_role' => ['required', Rule::in(array_keys(config('shieldpass.wp_roles')))],
            'approved_wp_user_id' => ['nullable', 'integer', 'min:1'],
            'use_default_wp_user' => ['sometimes', 'boolean'],
            'auto_create_wp_user' => ['sometimes', 'boolean'],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'review_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $website = $accessRequest->website;
        $employee = $accessRequest->user;
        $wpRole = $validated['approved_wp_role'];
        $autoCreateWpUser = (bool) ($validated['auto_create_wp_user'] ?? false);
        $appWpUserId = null;
        $appWpUserLogin = null;
        $appWpUserEmail = null;
        $provisionedRemotely = false;

        if ($autoCreateWpUser) {
            if ($website->connection_status === Website::STATUS_CONNECTED) {
                $prov = $this->connector->provisionWpUserOnWebsite($employee, $website, $wpRole, $actor);
                if ($prov['ok']) {
                    $appWpUserId = $prov['wp_user_id'] ?? null;
                    $appWpUserLogin = $prov['wp_user_login'] ?? null;
                    $appWpUserEmail = $prov['wp_user_email'] ?? null;
                    $provisionedRemotely = true;
                }
            }
        } elseif (! empty($validated['approved_wp_user_id'])) {
            $synced = $website->findSyncedWpUser((int) $validated['approved_wp_user_id']);
            if ($synced !== null) {
                $appWpUserId = (int) $synced['id'];
                $appWpUserLogin = (string) ($synced['user_login'] ?? '');
                $appWpUserEmail = (string) ($synced['user_email'] ?? '');
                if (! empty($synced['wp_role']) && in_array($synced['wp_role'], array_keys(config('shieldpass.wp_roles')), true)) {
                    $wpRole = (string) $synced['wp_role'];
                }
            }
        } elseif (! empty($validated['use_default_wp_user']) && $website->default_wp_user_id) {
            $appWpUserId = (int) $website->default_wp_user_id;
            $appWpUserLogin = $website->default_wp_user_login;
            $appWpUserEmail = $website->default_wp_user_email;
            if ($website->default_wp_role && in_array($website->default_wp_role, array_keys(config('shieldpass.wp_roles')), true)) {
                $wpRole = (string) $website->default_wp_role;
            }
        }

        $expiresAt = array_key_exists('expires_at', $validated) && $validated['expires_at'] !== null && $validated['expires_at'] !== ''
            ? $validated['expires_at']
            : null;

        $existing = WebsitePermission::query()
            ->where('website_id', $website->id)
            ->where('user_id', $employee->id)
            ->first();

        $wasRevoked = $existing && ! $existing->is_active;

        WebsitePermission::query()->updateOrCreate(
            [
                'website_id' => $website->id,
                'user_id' => $employee->id,
            ],
            [
                'wp_role' => $wpRole,
                'wp_user_id' => $appWpUserId,
                'wp_user_login' => $appWpUserLogin,
                'wp_user_email' => $appWpUserEmail,
                'auto_create_wp_user' => $autoCreateWpUser,
                'is_active' => true,
                'expires_at' => $expiresAt,
                'granted_by' => $actor->id,
                'revoked_at' => null,
                'revoked_by' => null,
                'notes' => ! empty($validated['review_notes']) ? $validated['review_notes'] : ("Approved request #{$accessRequest->id}: {$accessRequest->reason}"),
            ]
        );

        if ($wasRevoked && ! $autoCreateWpUser && $website->connection_status === Website::STATUS_CONNECTED) {
            $this->connector->restoreEmployeeOnWebsite($employee, $website, $wpRole, $actor);
        }

        $accessRequest->forceFill([
            'status' => AccessRequest::STATUS_APPROVED,
            'approved_wp_role' => $wpRole,
            'approved_wp_user_id' => $appWpUserId,
            'approved_wp_user_login' => $appWpUserLogin,
            'approved_wp_user_email' => $appWpUserEmail,
            'auto_create_wp_user' => $autoCreateWpUser,
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
            'review_notes' => $validated['review_notes'] ?? null,
        ])->save();

        $this->audit->log('permission', 'access_request.approved', "Approved {$employee->email}'s access request for {$website->name} ({$wpRole}".($appWpUserLogin ? " -> {$appWpUserLogin}" : ($autoCreateWpUser ? ' [auto-create]' : '')).').', [
            'actor_id' => $actor->id,
            'target_user_id' => $employee->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'metadata' => [
                'access_request_id' => $accessRequest->id,
                'approved_wp_role' => $wpRole,
                'approved_wp_user_id' => $appWpUserId,
                'approved_wp_user_login' => $appWpUserLogin,
                'auto_create_wp_user' => $autoCreateWpUser,
                'expires_at' => $expiresAt,
            ],
        ], 'info', 'success', $request);

        $this->notifyRequesterOfDecision($employee, $website, 'Approved', $wpRole, $actor, (string) ($validated['review_notes'] ?? ''));

        $msg = "Approved! {$employee->name} now has {$wpRole} access to {$website->name}.";
        if ($autoCreateWpUser) {
            $msg .= $provisionedRemotely && $appWpUserLogin
                ? " WordPress {$wpRole} user @{$appWpUserLogin} was created/synced on the site."
                : " A managed WordPress {$wpRole} user will be created automatically on first login.";
        }

        return back()->with('success', $msg);
    }

    public function reject(Request $request, AccessRequest $accessRequest): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $accessRequest->load(['user', 'website']);

        abort_unless($accessRequest->website && $actor->canManageWebsite($accessRequest->website), 403);

        if ($accessRequest->status !== AccessRequest::STATUS_PENDING) {
            return back()->with('warning', 'This access request has already been processed.');
        }

        $validated = $request->validate([
            'review_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $accessRequest->forceFill([
            'status' => AccessRequest::STATUS_REJECTED,
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
            'review_notes' => $validated['review_notes'] ?? null,
        ])->save();

        $this->audit->log('permission', 'access_request.rejected', "Rejected {$accessRequest->user?->email}'s access request for {$accessRequest->website->name}.", [
            'actor_id' => $actor->id,
            'target_user_id' => $accessRequest->user_id,
            'website_id' => $accessRequest->website_id,
            'project_id' => $accessRequest->website->project_id,
            'metadata' => [
                'access_request_id' => $accessRequest->id,
                'review_notes' => $validated['review_notes'] ?? null,
            ],
        ], 'warning', 'success', $request);

        if ($accessRequest->user && $accessRequest->website) {
            $this->notifyRequesterOfDecision(
                $accessRequest->user,
                $accessRequest->website,
                'Rejected',
                (string) $accessRequest->requested_wp_role,
                $actor,
                (string) ($validated['review_notes'] ?? '')
            );
        }

        return back()->with('warning', "Rejected access request from {$accessRequest->user?->name} for {$accessRequest->website->name}.");
    }

    public function cancel(Request $request, AccessRequest $accessRequest): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($accessRequest->user_id === $actor->id, 403);

        if ($accessRequest->status !== AccessRequest::STATUS_PENDING) {
            return back()->with('warning', 'Only pending access requests can be cancelled.');
        }

        $accessRequest->load('website');
        $accessRequest->forceFill([
            'status' => AccessRequest::STATUS_CANCELLED,
        ])->save();

        $this->audit->log('permission', 'access_request.cancelled', "{$actor->email} cancelled access request for {$accessRequest->website?->name}.", [
            'actor_id' => $actor->id,
            'target_user_id' => $actor->id,
            'website_id' => $accessRequest->website_id,
            'project_id' => $accessRequest->website?->project_id,
            'metadata' => ['access_request_id' => $accessRequest->id],
        ], 'info', 'success', $request);

        return back()->with('warning', 'Access request cancelled.');
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeRequest(AccessRequest $r): array
    {
        return [
            'id' => $r->id,
            'status' => $r->status,
            'requested_wp_role' => $r->requested_wp_role,
            'requested_wp_user_id' => $r->requested_wp_user_id,
            'requested_wp_user_login' => $r->requested_wp_user_login,
            'requested_wp_user_email' => $r->requested_wp_user_email,
            'approved_wp_role' => $r->approved_wp_role,
            'approved_wp_user_id' => $r->approved_wp_user_id,
            'approved_wp_user_login' => $r->approved_wp_user_login,
            'approved_wp_user_email' => $r->approved_wp_user_email,
            'auto_create_wp_user' => (bool) $r->auto_create_wp_user,
            'requested_expires_at' => $r->requested_expires_at?->toIso8601String(),
            'reason' => $r->reason,
            'review_notes' => $r->review_notes,
            'reviewed_at' => $r->reviewed_at?->toIso8601String(),
            'created_at' => $r->created_at?->toIso8601String(),
            'user' => $r->user?->only(['id', 'name', 'email', 'role', 'job_title', 'is_active']),
            'reviewer' => $r->reviewer?->only(['id', 'name']),
            'website' => $r->website ? [
                'id' => $r->website->id,
                'name' => $r->website->name,
                'url' => $r->website->url,
                'platform_type' => $r->website->platform_type,
                'environment' => $r->website->environment,
                'connection_status' => $r->website->connection_status,
                'project_name' => $r->website->project?->name,
                'wp_users' => $r->website->wp_users ?? [],
                'default_wp_user_id' => $r->website->default_wp_user_id,
                'default_wp_user_login' => $r->website->default_wp_user_login,
                'default_wp_role' => $r->website->default_wp_role,
            ] : null,
        ];
    }

    private function notifyReviewersOfRequest(AccessRequest $accessRequest, User $requester, Website $website): void
    {
        try {
            $mailer = app(\App\Services\EmailTemplateService::class);
            $actionUrl = rtrim((string) config('app.url'), '/').'/access-requests';

            // Find active reviewers in scope (Company Master Admins, Branch Admins / Team Leads for this site's company/branch, or Server Admins if none)
            $candidateQuery = User::query()
                ->where('is_active', true)
                ->where('id', '!=', $requester->id)
                ->whereIn('role', [
                    User::ROLE_SUPER_ADMIN,
                    User::ROLE_ADMIN,
                    User::ROLE_MASTER_ADMIN,
                    User::ROLE_BRANCH_ADMIN,
                    User::ROLE_TEAM_LEAD,
                    User::ROLE_PROJECT_MANAGER,
                ]);

            if ($website->company_id !== null) {
                $candidateQuery->where(function ($q) use ($website): void {
                    $q->where('company_id', $website->company_id)
                        ->orWhereIn('role', [User::ROLE_SUPER_ADMIN, User::ROLE_ADMIN]);
                });
            }

            $reviewers = [];
            foreach ($candidateQuery->limit(40)->get() as $candidate) {
                if (! $candidate->canManageWebsite($website)) {
                    continue;
                }
                $key = strtolower(trim($candidate->email));
                if ($key !== '' && ! isset($reviewers[$key])) {
                    $reviewers[$key] = $candidate->name;
                }
                if (count($reviewers) >= 10) {
                    break;
                }
            }

            foreach ($reviewers as $email => $reviewerName) {
                $mailer->send('access_request_submitted', $email, [
                    'reviewer_name' => $reviewerName,
                    'requester_name' => $requester->name,
                    'requester_email' => $requester->email,
                    'website_name' => $website->name,
                    'website_url' => $website->url,
                    'wp_role' => (string) $accessRequest->requested_wp_role,
                    'reason' => (string) $accessRequest->reason,
                    'action_url' => $actionUrl,
                ]);
            }
        } catch (\Throwable) {
            // Non-blocking notification
        }
    }

    private function notifyRequesterOfDecision(
        User $requester,
        Website $website,
        string $decision,
        string $wpRole,
        User $reviewer,
        string $reviewNotes
    ): void {
        try {
            app(\App\Services\EmailTemplateService::class)->send('access_request_decision', $requester->email, [
                'user_name' => $requester->name,
                'website_name' => $website->name,
                'website_url' => $website->url,
                'decision' => $decision,
                'wp_role' => $wpRole,
                'reviewer_name' => $reviewer->name,
                'review_notes' => trim($reviewNotes) !== '' ? trim($reviewNotes) : 'No additional notes.',
                'action_url' => rtrim((string) config('app.url'), '/').'/websites',
            ]);
        } catch (\Throwable) {
            // Non-blocking notification
        }
    }
}
