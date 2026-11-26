<?php

namespace App\Http\Controllers;

use App\Models\AccessRequest;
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
        $canReview = $user->isAdmin() || $user->isProjectManager();

        $statusFilter = (string) $request->query('status', 'pending');
        if (! in_array($statusFilter, ['pending', 'approved', 'rejected', 'cancelled', 'all'], true)) {
            $statusFilter = 'pending';
        }
        $search = trim((string) $request->query('search', ''));

        // Incoming approval queue for Admin / Super Admin / Project Manager
        $incomingRequests = null;
        $pendingIncomingCount = 0;

        if ($canReview) {
            $manageableSiteIds = $user->isAdmin()
                ? null
                : Website::query()->whereIn('project_id', $user->managedProjects()->pluck('projects.id'))->pluck('id');

            $pendingQuery = AccessRequest::query()->where('status', AccessRequest::STATUS_PENDING);
            if ($manageableSiteIds !== null) {
                $pendingQuery->whereIn('website_id', $manageableSiteIds);
            }
            $pendingIncomingCount = $pendingQuery->count();

            $queue = AccessRequest::query()
                ->with([
                    'user:id,name,email,role,job_title,is_active',
                    'website:id,name,url,platform_type,environment,connection_status,project_id',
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

        if (! $user->isAdmin()) {
            $activePermittedSiteIds = $user->activeWebsitePermissions()->pluck('website_id');
            $pendingBySite = AccessRequest::query()
                ->where('user_id', $user->id)
                ->where('status', AccessRequest::STATUS_PENDING)
                ->pluck('id', 'website_id');

            $requestableWebsites = Website::query()
                ->where('is_active', true)
                ->whereNotIn('id', $activePermittedSiteIds)
                ->with(['project:id,name,client_name'])
                ->orderBy('name')
                ->get(['id', 'name', 'url', 'platform_type', 'environment', 'connection_status', 'project_id'])
                ->map(fn (Website $site) => [
                    'id' => $site->id,
                    'name' => $site->name,
                    'url' => $site->url,
                    'platform_type' => $site->platform_type,
                    'environment' => $site->environment,
                    'connection_status' => $site->connection_status,
                    'project' => $site->project?->only(['id', 'name', 'client_name']),
                    'has_pending_request' => $pendingBySite->has($site->id),
                    'pending_request_id' => $pendingBySite->get($site->id),
                ]);

            $myRequests = AccessRequest::query()
                ->where('user_id', $user->id)
                ->with([
                    'website:id,name,url,platform_type,environment,connection_status,project_id',
                    'website.project:id,name,client_name',
                    'reviewer:id,name',
                ])
                ->orderByDesc('created_at')
                ->paginate(10, ['*'], 'my_page')
                ->withQueryString()
                ->through(fn (AccessRequest $r) => $this->serializeRequest($r));
        }

        return Inertia::render('AccessRequests/Index', [
            'canReview' => $canReview,
            'canRequest' => ! $user->isAdmin(),
            'incomingRequests' => $incomingRequests,
            'pendingIncomingCount' => $pendingIncomingCount,
            'requestableWebsites' => $requestableWebsites,
            'myRequests' => $myRequests,
            'wpRoles' => config('oneaccess.wp_roles'),
            'filters' => [
                'status' => $statusFilter,
                'search' => $search,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if ($actor->isAdmin()) {
            return back()->with('warning', 'Administrators already have full access to all connected websites.');
        }

        $validated = $request->validate([
            'website_id' => ['required', 'integer', 'exists:websites,id'],
            'requested_wp_role' => ['required', Rule::in(array_keys(config('oneaccess.wp_roles')))],
            'requested_expires_at' => ['nullable', 'date', 'after:now'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $website = Website::query()->where('id', $validated['website_id'])->where('is_active', true)->first();
        if (! $website) {
            return back()->with('error', 'The selected website is not active or available for access requests.');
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

        $accessRequest = AccessRequest::query()->create([
            'user_id' => $actor->id,
            'website_id' => $website->id,
            'requested_wp_role' => $validated['requested_wp_role'],
            'requested_expires_at' => $validated['requested_expires_at'] ?? null,
            'reason' => trim($validated['reason']),
            'status' => AccessRequest::STATUS_PENDING,
        ]);

        $this->audit->log('permission', 'access_request.created', "{$actor->email} requested {$validated['requested_wp_role']} access to {$website->name}.", [
            'actor_id' => $actor->id,
            'target_user_id' => $actor->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'metadata' => [
                'access_request_id' => $accessRequest->id,
                'requested_wp_role' => $validated['requested_wp_role'],
                'requested_expires_at' => $validated['requested_expires_at'] ?? null,
            ],
        ], 'info', 'success', $request);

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
            'approved_wp_role' => ['required', Rule::in(array_keys(config('oneaccess.wp_roles')))],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'review_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $website = $accessRequest->website;
        $employee = $accessRequest->user;
        $wpRole = $validated['approved_wp_role'];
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
                'is_active' => true,
                'expires_at' => $expiresAt,
                'granted_by' => $actor->id,
                'revoked_at' => null,
                'revoked_by' => null,
                'notes' => $validated['review_notes'] ?: ("Approved request #{$accessRequest->id}: {$accessRequest->reason}"),
            ]
        );

        if ($wasRevoked && $website->connection_status === Website::STATUS_CONNECTED) {
            $this->connector->restoreEmployeeOnWebsite($employee, $website, $wpRole, $actor);
        }

        $accessRequest->forceFill([
            'status' => AccessRequest::STATUS_APPROVED,
            'approved_wp_role' => $wpRole,
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
            'review_notes' => $validated['review_notes'] ?? null,
        ])->save();

        $this->audit->log('permission', 'access_request.approved', "Approved {$employee->email}'s access request for {$website->name} ({$wpRole}).", [
            'actor_id' => $actor->id,
            'target_user_id' => $employee->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'metadata' => [
                'access_request_id' => $accessRequest->id,
                'approved_wp_role' => $wpRole,
                'expires_at' => $expiresAt,
            ],
        ], 'info', 'success', $request);

        return back()->with('success', "Approved! {$employee->name} now has {$wpRole} access to {$website->name}.");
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
            'approved_wp_role' => $r->approved_wp_role,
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
            ] : null,
        ];
    }
}
