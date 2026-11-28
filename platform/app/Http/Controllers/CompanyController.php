<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Company;
use App\Models\CompanyRegistration;
use App\Models\Project;
use App\Models\SiteUnlockTombstone;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\UserWorkspaceMembership;
use App\Models\Website;
use App\Models\WorkspaceInvitation;
use App\Services\AuditLogger;
use App\Services\CodeUniquenessService;
use App\Services\WpSecurityPolicyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class CompanyController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly WpSecurityPolicyService $wpSecurity,
        private readonly CodeUniquenessService $codes,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('companies.view') && $actor->hasGlobalCompanyScope(), 403);

        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');

        $query = Company::query()->withCount(['branches', 'users', 'projects', 'websites']);

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%")
                    ->orWhere('contact_email', 'like', "%{$search}%");
            });
        }

        if ($status !== '' && in_array($status, Company::STATUSES, true)) {
            $query->where('status', $status);
        }

        $canManage = $actor->hasPermission('companies.manage');

        $companies = $query->orderBy('name')->paginate(20)->withQueryString()
            ->through(fn (Company $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'code' => $c->code,
                'status' => $c->status,
                'contact_email' => $c->contact_email,
                'website_url' => $c->website_url,
                'location' => $c->location,
                'country' => $c->country,
                'region' => $c->region,
                'max_branches' => $c->max_branches,
                'max_websites' => $c->max_websites,
                'max_users' => $c->max_users,
                'notes' => $c->notes,
                'branches_count' => $c->branches_count,
                'users_count' => $c->users_count,
                'projects_count' => $c->projects_count,
                'websites_count' => $c->websites_count,
                'api_key' => $canManage ? $c->encodedApiKey() : null,
                'suspended_at' => $c->suspended_at?->toIso8601String(),
                'created_at' => $c->created_at?->toIso8601String(),
            ]);

        $canReviewRegistrations = $actor->isServerAdmin() || $canManage;
        $registrations = [];
        $pendingRegistrationsCount = 0;

        if ($canReviewRegistrations && Schema::hasTable('company_registrations')) {
            $pendingRegistrationsCount = CompanyRegistration::query()
                ->where('status', CompanyRegistration::STATUS_PENDING)
                ->count();

            $registrations = CompanyRegistration::query()
                ->with(['reviewer:id,name,email', 'approvedCompany:id,name,code'])
                ->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END")
                ->latest('created_at')
                ->limit(100)
                ->get()
                ->map(fn (CompanyRegistration $r) => [
                    'id' => $r->id,
                    'company_name' => $r->company_name,
                    'company_code' => $r->company_code,
                    'contact_email' => $r->contact_email,
                    'website_url' => $r->website_url,
                    'location' => $r->location,
                    'country' => $r->country,
                    'region' => $r->region,
                    'admin_name' => $r->admin_name,
                    'admin_email' => $r->admin_email,
                    'notes' => $r->notes,
                    'status' => $r->status,
                    'ip_address' => $r->ip_address,
                    'review_note' => $r->review_note,
                    'reviewed_at' => $r->reviewed_at?->toIso8601String(),
                    'reviewer' => $r->reviewer?->only(['id', 'name', 'email']),
                    'approved_company' => $r->approvedCompany?->only(['id', 'name', 'code']),
                    'created_at' => $r->created_at?->toIso8601String(),
                ])
                ->all();
        }

        $requestedTab = (string) $request->query('tab', '');
        $initialTab = ($requestedTab === 'registrations' && $canReviewRegistrations) ? 'registrations' : 'companies';

        return Inertia::render('Companies/Index', [
            'companies' => $companies,
            'canManageCompanies' => $canManage,
            'canReviewRegistrations' => $canReviewRegistrations,
            'registrations' => $registrations,
            'pendingRegistrationsCount' => $pendingRegistrationsCount,
            'initialTab' => $initialTab,
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
        ]);
    }

    public function show(Request $request, Company $company): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless(
            ($actor->hasPermission('companies.view') || $actor->hasPermission('companies.manage'))
            && $actor->hasGlobalCompanyScope(),
            403
        );

        $company->load(['creator:id,name,email']);

        $canManage = $actor->hasPermission('companies.manage');
        $canManageBranches = $actor->hasPermission('branches.manage');

        $branches = $company->branches()
            ->withCount(['users', 'projects', 'websites'])
            ->orderBy('name')
            ->get()
            ->map(fn (Branch $b) => [
                'id' => $b->id,
                'name' => $b->name,
                'code' => $b->code,
                'status' => $b->status,
                'location' => $b->location,
                'country' => $b->country,
                'region' => $b->region,
                'contact_email' => $b->contact_email,
                'notes' => $b->notes,
                'api_key' => $canManageBranches ? $b->encodedApiKey() : null,
                'users_count' => $b->users_count,
                'projects_count' => $b->projects_count,
                'websites_count' => $b->websites_count,
                'created_at' => $b->created_at?->toIso8601String(),
            ]);

        $employees = $company->users()
            ->with(['branch:id,name,code'])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role,
                'role_label' => $u->roleLabel(),
                'branch' => $u->branch?->only(['id', 'name', 'code']),
                'job_title' => $u->job_title,
                'department' => $u->department,
                'is_active' => $u->is_active,
                'two_factor_enabled' => $u->hasTwoFactorEnabled(),
                'last_login_at' => $u->last_login_at?->toIso8601String(),
            ]);

        $projects = $company->projects()
            ->with(['branch:id,name,code'])
            ->withCount(['websites', 'users'])
            ->orderBy('tier_priority')
            ->orderBy('name')
            ->get()
            ->map(fn (Project $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'code' => $p->code,
                'client_name' => $p->client_name,
                'tier_priority' => $p->tier_priority ?: Project::TIER_3,
                'status' => $p->status,
                'branch' => $p->branch?->only(['id', 'name', 'code']),
                'websites_count' => $p->websites_count,
                'users_count' => $p->users_count,
                'created_at' => $p->created_at?->toIso8601String(),
            ]);

        $websites = $company->websites()
            ->with(['branch:id,name,code', 'project:id,name,code,tier_priority'])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Website $w) => [
                'id' => $w->id,
                'name' => $w->name,
                'url' => $w->url,
                'platform_type' => $w->platform_type,
                'environment' => $w->environment,
                'connection_status' => $w->connection_status,
                'wp_version' => $w->wp_version,
                'total_updates_count' => $w->totalUpdatesCount(),
                'branch' => $w->branch?->only(['id', 'name', 'code']),
                'project' => $w->project?->only(['id', 'name', 'code', 'tier_priority']),
                'can_login' => $actor->permittedWpRoleFor($w) !== null,
                'wp_role' => $actor->permittedWpRoleFor($w),
                'can_cpanel_login' => $actor->canLoginCpanelFor($w),
                'cpanel_enabled' => (bool) $w->cpanel_enabled,
                'cpanel_auth_type' => $w->cpanel_auth_type ?: Website::CPANEL_AUTH_CREDENTIALS,
                'cpanel_host_label' => $w->cpanelHostLabel(),
                'can_manage' => $actor->canManageWebsite($w),
                'last_connected_at' => $w->last_connected_at?->toIso8601String(),
            ]);

        $recentLogs = $company->activityLogs()
            ->with(['actor:id,name,email', 'website:id,name,url', 'branch:id,name,code'])
            ->latest('created_at')
            ->limit(30)
            ->get()
            ->map(fn (ActivityLog $l) => [
                'id' => $l->id,
                'source' => $l->source,
                'category' => $l->category,
                'event' => $l->event,
                'severity' => $l->severity,
                'status' => $l->status,
                'message' => $l->message,
                'ip_address' => $l->ip_address,
                'metadata' => $l->metadata,
                'actor' => $l->actor?->only(['id', 'name', 'email']),
                'website' => $l->website?->only(['id', 'name', 'url']),
                'branch' => $l->branch?->only(['id', 'name', 'code']),
                'created_at' => $l->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Companies/Show', [
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'code' => $company->code,
                'status' => $company->status,
                'contact_email' => $company->contact_email,
                'website_url' => $company->website_url,
                'location' => $company->location,
                'country' => $company->country,
                'region' => $company->region,
                'max_branches' => $company->max_branches,
                'max_websites' => $company->max_websites,
                'max_users' => $company->max_users,
                'notes' => $company->notes,
                'api_key' => $canManage ? $company->encodedApiKey() : null,
                'creator' => $company->creator?->only(['id', 'name', 'email']),
                'suspended_at' => $company->suspended_at?->toIso8601String(),
                'created_at' => $company->created_at?->toIso8601String(),
                'updated_at' => $company->updated_at?->toIso8601String(),
                'branches_count' => $branches->count(),
                'users_count' => $employees->count(),
                'active_users_count' => $employees->where('is_active', true)->count(),
                'projects_count' => $projects->count(),
                'websites_count' => $websites->count(),
                'connected_websites_count' => $websites->where('connection_status', Website::STATUS_CONNECTED)->count(),
            ],
            'branches' => $branches,
            'employees' => $employees,
            'projects' => $projects,
            'websites' => $websites,
            'recentLogs' => $recentLogs,
            'wpSecurityPolicy' => $this->wpSecurity->companySettingsForUi($company),
            'globalWpSecurityPolicy' => $this->wpSecurity->globalPolicy(),
            'effectiveWpSecurityPolicy' => $this->wpSecurity->effectivePolicyForCompany($company),
            'wpRoles' => $this->wpSecurity->availableRoles(),
            'canManageCompanies' => $canManage,
            'canManageBranches' => $actor->hasPermission('branches.manage'),
        ]);
    }

    public function updateWpSecurity(Request $request, Company $company): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('companies.manage') && $actor->hasGlobalCompanyScope(), 403);

        return $this->persistCompanyWpSecurity($request, $company, $actor);
    }

    public function companySettings(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        $companyId = $actor->effectiveCompanyId() ?? $actor->company_id;
        abort_unless($actor->isCompanyScoped() && $companyId !== null, 403);

        $company = Company::query()->findOrFail($companyId);

        return Inertia::render('Companies/Settings', [
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'code' => $company->code,
                'status' => $company->status,
            ],
            'wpSecurityPolicy' => $this->wpSecurity->companySettingsForUi($company),
            'globalWpSecurityPolicy' => $this->wpSecurity->globalPolicy(),
            'effectiveWpSecurityPolicy' => $this->wpSecurity->effectivePolicyForCompany($company),
            'wpRoles' => $this->wpSecurity->availableRoles(),
        ]);
    }

    public function updateOwnWpSecurity(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $companyId = $actor->effectiveCompanyId() ?? $actor->company_id;
        abort_unless($actor->isCompanyScoped() && $companyId !== null, 403);

        $company = Company::query()->findOrFail($companyId);

        return $this->persistCompanyWpSecurity($request, $company, $actor);
    }

    private function persistCompanyWpSecurity(Request $request, Company $company, User $actor): RedirectResponse
    {
        $validWpRoles = array_keys($this->wpSecurity->availableRoles());

        $validated = $request->validate([
            'wp_policy_override' => ['required', 'boolean'],
            'wp_password_rotation_enabled' => ['required', 'boolean'],
            'wp_password_rotation_roles' => ['present', 'array'],
            'wp_password_rotation_roles.*' => ['string', Rule::in($validWpRoles)],
            'wp_password_rotation_interval_minutes' => ['required', 'integer', 'min:15', 'max:525600'],
            'wp_session_destroy_after_login' => ['required', 'boolean'],
            'wp_session_ttl_minutes' => ['required', 'integer', 'min:5', 'max:525600'],
            'wp_block_login_page' => ['sometimes', 'boolean'],
            'wp_block_login_title' => ['nullable', 'string', 'max:160'],
            'wp_block_login_message' => ['nullable', 'string', 'max:500'],
            'wp_block_login_platform_url' => ['nullable', 'url', 'max:255'],
            'wp_block_user_management' => ['sometimes', 'boolean'],
        ]);

        $override = (bool) $validated['wp_policy_override'];
        $rotationOn = (bool) $validated['wp_password_rotation_enabled'];
        $roles = $this->wpSecurity->sanitizeRoles($validated['wp_password_rotation_roles'] ?? [], false);

        if ($override && $rotationOn && $roles === []) {
            return back()->withErrors([
                'wp_password_rotation_roles' => 'Select at least one WordPress role when Password Rotation is enabled.',
            ]);
        }

        $blockLogin = array_key_exists('wp_block_login_page', $validated)
            ? (bool) $validated['wp_block_login_page']
            : (bool) $company->wp_block_login_page;
        $blockTitle = array_key_exists('wp_block_login_title', $validated)
            ? trim((string) ($validated['wp_block_login_title'] ?? ''))
            : trim((string) ($company->wp_block_login_title ?? ''));
        $blockMsg = array_key_exists('wp_block_login_message', $validated)
            ? trim((string) ($validated['wp_block_login_message'] ?? ''))
            : trim((string) ($company->wp_block_login_message ?? ''));
        $blockUrl = array_key_exists('wp_block_login_platform_url', $validated)
            ? trim((string) ($validated['wp_block_login_platform_url'] ?? ''))
            : trim((string) ($company->wp_block_login_platform_url ?? ''));
        $blockWpUserMgmt = array_key_exists('wp_block_user_management', $validated)
            ? (bool) $validated['wp_block_user_management']
            : ($company->wp_block_user_management !== null ? (bool) $company->wp_block_user_management : true);

        $company->forceFill([
            'wp_policy_override' => $override,
            'wp_password_rotation_enabled' => $rotationOn,
            'wp_password_rotation_roles' => $roles,
            'wp_password_rotation_interval_minutes' => (int) $validated['wp_password_rotation_interval_minutes'],
            'wp_session_destroy_after_login' => (bool) $validated['wp_session_destroy_after_login'],
            'wp_session_ttl_minutes' => (int) $validated['wp_session_ttl_minutes'],
            'wp_block_login_page' => $blockLogin,
            'wp_block_login_title' => $blockTitle !== '' ? $blockTitle : null,
            'wp_block_login_message' => $blockMsg !== '' ? $blockMsg : null,
            'wp_block_login_platform_url' => $blockUrl !== '' ? $blockUrl : null,
            'wp_block_user_management' => $blockWpUserMgmt,
        ])->save();

        $this->audit->log(
            'security',
            'company.wp_security_updated',
            $override
                ? "Updated custom WordPress password rotation & session security override for {$company->name}."
                : "Switched {$company->name} back to inheriting Global WordPress security settings.",
            [
                'actor_id' => $actor->id,
                'company_id' => $company->id,
                'metadata' => [
                    'wp_policy_override' => $override,
                    'wp_password_rotation_enabled' => $rotationOn,
                    'wp_password_rotation_roles' => $roles,
                    'wp_password_rotation_interval_minutes' => (int) $validated['wp_password_rotation_interval_minutes'],
                    'wp_session_destroy_after_login' => (bool) $validated['wp_session_destroy_after_login'],
                    'wp_session_ttl_minutes' => (int) $validated['wp_session_ttl_minutes'],
                ],
            ],
            'warning',
            'success',
            $request
        );

        return back()->with(
            'success',
            $override
                ? "Saved custom WordPress security policy override for '{$company->name}'."
                : "'{$company->name}' now inherits Global WordPress security settings."
        );
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('companies.manage') && $actor->hasGlobalCompanyScope(), 403);

        $createMasterAdmin = $request->boolean('create_master_admin', false);

        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50'],
            'status' => ['required', Rule::in(Company::STATUSES)],
            'contact_email' => ['nullable', 'email', 'max:190'],
            'website_url' => ['nullable', 'url', 'max:255'],
            'location' => ['nullable', 'string', 'max:150'],
            'country' => ['nullable', 'string', 'max:120'],
            'region' => ['nullable', 'string', 'max:120'],
            'max_branches' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'max_websites' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'max_users' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'create_master_admin' => ['sometimes', 'boolean'],
        ];

        if ($createMasterAdmin) {
            $rules['master_admin_name'] = ['required', 'string', 'max:150'];
            $rules['master_admin_email'] = ['required', 'string', 'email', 'max:190', 'unique:users,email'];
            $rules['master_admin_password'] = ['required', 'confirmed', Password::min(10)->letters()->mixedCase()->numbers()];
        }

        $validated = $request->validate($rules);

        if (! empty($validated['code'])) {
            $check = $this->codes->check(CodeUniquenessService::ENTITY_COMPANY, (string) $validated['code']);
            if (! $check['valid'] || ! $check['available']) {
                return back()->withErrors(['code' => $check['message']])->withInput();
            }
            $code = $check['normalized_code'];
        } else {
            $base = $this->codes->normalize((string) $validated['name']) ?: 'COMP';
            $code = mb_substr($base, 0, 34).'-'.random_int(10, 99);
            while ($this->codes->existsAnywhere($code)) {
                $code = mb_substr($base, 0, 32).'-'.random_int(100, 999);
            }
        }

        $masterAdmin = null;
        $company = DB::transaction(function () use ($validated, $code, $actor, $createMasterAdmin, &$masterAdmin): Company {
            $company = Company::query()->create([
                'name' => trim($validated['name']),
                'code' => $code,
                'status' => $validated['status'],
                'registration_key' => 'sp_creg_'.bin2hex(random_bytes(24)),
                'contact_email' => $validated['contact_email'] ?? null,
                'website_url' => $validated['website_url'] ?? null,
                'location' => $validated['location'] ?? null,
                'country' => ($validated['country'] ?? '') !== '' ? trim((string) $validated['country']) : null,
                'region' => ($validated['region'] ?? '') !== '' ? trim((string) $validated['region']) : null,
                'max_branches' => isset($validated['max_branches']) && $validated['max_branches'] !== '' ? (int) $validated['max_branches'] : null,
                'max_websites' => isset($validated['max_websites']) && $validated['max_websites'] !== '' ? (int) $validated['max_websites'] : null,
                'max_users' => isset($validated['max_users']) && $validated['max_users'] !== '' ? (int) $validated['max_users'] : null,
                'notes' => $validated['notes'] ?? null,
                'suspended_at' => $validated['status'] === Company::STATUS_SUSPENDED ? now() : null,
                'created_by' => $actor->id,
            ]);

            if ($createMasterAdmin) {
                $masterAdmin = User::query()->create([
                    'name' => trim($validated['master_admin_name']),
                    'email' => strtolower(trim($validated['master_admin_email'])),
                    'password' => $validated['master_admin_password'],
                    'role' => User::ROLE_MASTER_ADMIN,
                    'company_id' => $company->id,
                    'branch_id' => null,
                    'is_active' => true,
                ]);
                $masterAdmin->ensurePrimaryWorkspaceSynced($actor->id);
            }

            return $company;
        });

        $this->audit->log('company', 'company.created', "Created company {$company->name} ({$company->code}).", [
            'actor_id' => $actor->id,
            'company_id' => $company->id,
            'metadata' => ['master_admin_provisioned' => $createMasterAdmin],
        ], 'info', 'success', $request);

        $msg = "Company '{$company->name}' ({$company->code}) created with its own isolated workspace & WordPress Auto-Connect API key.";
        if ($createMasterAdmin && $masterAdmin) {
            $mailResult = app(\App\Services\EmailTemplateService::class)->sendWelcomeEmail($masterAdmin);
            $msg .= ' Initial Master Admin account was also provisioned';
            if ($mailResult['ok'] && empty($mailResult['skipped'])) {
                $msg .= " and welcome email sent to {$masterAdmin->email}.";
            } elseif (! empty($mailResult['skipped'])) {
                $msg .= ' (welcome email skipped — notifications or Welcome template disabled in Email & Templates).';
            } else {
                $msg .= ' (welcome email failed: '.$mailResult['message'].').';
            }
        }

        return back()->with('success', $msg);
    }

    public function update(Request $request, Company $company): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('companies.manage') && $actor->hasGlobalCompanyScope(), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:50'],
            'status' => ['required', Rule::in(Company::STATUSES)],
            'contact_email' => ['nullable', 'email', 'max:190'],
            'website_url' => ['nullable', 'url', 'max:255'],
            'location' => ['nullable', 'string', 'max:150'],
            'country' => ['nullable', 'string', 'max:120'],
            'region' => ['nullable', 'string', 'max:120'],
            'max_branches' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'max_websites' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'max_users' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $check = $this->codes->check(CodeUniquenessService::ENTITY_COMPANY, (string) $validated['code'], $company->id);
        if (! $check['valid'] || ! $check['available']) {
            return back()->withErrors(['code' => $check['message']])->withInput();
        }

        $wasActive = $company->isActive();
        $nextStatus = $validated['status'];

        $company->update([
            'name' => trim($validated['name']),
            'code' => $check['normalized_code'],
            'status' => $nextStatus,
            'contact_email' => $validated['contact_email'] ?? null,
            'website_url' => $validated['website_url'] ?? null,
            'location' => $validated['location'] ?? null,
            'country' => ($validated['country'] ?? '') !== '' ? trim((string) $validated['country']) : null,
            'region' => ($validated['region'] ?? '') !== '' ? trim((string) $validated['region']) : null,
            'max_branches' => isset($validated['max_branches']) && $validated['max_branches'] !== '' ? (int) $validated['max_branches'] : null,
            'max_websites' => isset($validated['max_websites']) && $validated['max_websites'] !== '' ? (int) $validated['max_websites'] : null,
            'max_users' => isset($validated['max_users']) && $validated['max_users'] !== '' ? (int) $validated['max_users'] : null,
            'notes' => $validated['notes'] ?? null,
            'suspended_at' => $nextStatus === Company::STATUS_SUSPENDED
                ? ($company->suspended_at ?? now())
                : null,
        ]);

        if ($wasActive && ! $company->isActive()) {
            $this->terminateCompanySessions($company);
        }

        $this->audit->log('company', 'company.updated', "Updated company {$company->name} ({$company->code}).", [
            'actor_id' => $actor->id,
            'company_id' => $company->id,
        ], 'info', 'success', $request);

        return back()->with('success', "Company '{$company->name}' updated.");
    }

    public function suspend(Request $request, Company $company): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('companies.manage') && $actor->hasGlobalCompanyScope(), 403);

        $company->forceFill([
            'status' => Company::STATUS_SUSPENDED,
            'suspended_at' => now(),
        ])->save();

        $sessionsKilled = $this->terminateCompanySessions($company);

        $this->audit->log('security', 'company.suspended', "Suspended company {$company->name} ({$company->code}); terminated {$sessionsKilled} active session(s).", [
            'actor_id' => $actor->id,
            'company_id' => $company->id,
            'metadata' => ['sessions_terminated' => $sessionsKilled],
        ], 'warning', 'success', $request);

        return back()->with('warning', "Company '{$company->name}' suspended. All company users are now blocked from signing in.");
    }

    public function activate(Request $request, Company $company): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('companies.manage') && $actor->hasGlobalCompanyScope(), 403);

        $company->forceFill([
            'status' => Company::STATUS_ACTIVE,
            'suspended_at' => null,
        ])->save();

        $this->audit->log('company', 'company.activated', "Activated company {$company->name} ({$company->code}).", [
            'actor_id' => $actor->id,
            'company_id' => $company->id,
        ], 'info', 'success', $request);

        return back()->with('success', "Company '{$company->name}' is now active.");
    }

    public function rotateApiKey(Request $request, Company $company): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('companies.manage') && $actor->hasGlobalCompanyScope(), 403);

        $company->forceFill([
            'registration_key' => 'sp_creg_'.bin2hex(random_bytes(24)),
        ])->save();

        $this->audit->log('security', 'company.api_key_rotated', "Rotated WordPress Auto-Connect API key for company {$company->name}.", [
            'actor_id' => $actor->id,
            'company_id' => $company->id,
        ], 'warning', 'success', $request);

        return back()->with('success', "Rotated Company API key for '{$company->name}'. Already-connected websites remain online.");
    }

    public function destroy(Request $request, Company $company): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('companies.manage') && $actor->hasGlobalCompanyScope(), 403);

        $force = $request->boolean('force');
        $result = $this->deleteCompanyWithRelations($company, $actor, $force);

        if (! $result['deleted']) {
            return back()->with('error', $result['error'] ?? "Could not delete company '{$company->name}'.");
        }

        $summary = $result['summary'];
        $this->audit->log(
            'company',
            'company.deleted',
            "Deleted company {$summary['name']} ({$summary['code']}).",
            [
                'actor_id' => $actor->id,
                'metadata' => $summary,
            ],
            'warning',
            'success',
            $request
        );

        return redirect()->route('companies.index')->with('success', "Company '{$summary['name']}' deleted.");
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('companies.manage') && $actor->hasGlobalCompanyScope(), 403);

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:companies,id'],
            'force' => ['sometimes', 'boolean'],
        ]);

        $force = array_key_exists('force', $validated) ? (bool) $validated['force'] : true;
        $companies = Company::query()->whereIn('id', array_unique($validated['ids']))->get();

        $deletedCount = 0;
        $deletedNames = [];
        $blockedErrors = [];

        foreach ($companies as $company) {
            $result = $this->deleteCompanyWithRelations($company, $actor, $force);
            if ($result['deleted']) {
                $deletedCount++;
                $deletedNames[] = $result['summary']['name'];
            } elseif (! empty($result['error'])) {
                $blockedErrors[] = $result['error'];
            }
        }

        if ($deletedCount > 0) {
            $this->audit->log(
                'company',
                'company.bulk_deleted',
                "Deleted {$deletedCount} company workspace(s): ".implode(', ', array_slice($deletedNames, 0, 10)).'.',
                [
                    'actor_id' => $actor->id,
                    'metadata' => [
                        'deleted_count' => $deletedCount,
                        'deleted_names' => $deletedNames,
                    ],
                ],
                'warning',
                'success',
                $request
            );
        }

        if ($deletedCount === 0 && $blockedErrors !== []) {
            return back()->with('error', $blockedErrors[0]);
        }

        $message = "Deleted {$deletedCount} company workspace(s).";
        if ($blockedErrors !== []) {
            $message .= ' '.implode(' ', $blockedErrors);
        }

        return redirect()->route('companies.index')->with($blockedErrors === [] ? 'success' : 'warning', $message);
    }

    /**
     * Delete a company safely; when $force is true, atomically removes its exclusive branches,
     * tenant-only users, projects, websites, invitations, and memberships while preserving shared/server accounts.
     *
     * @return array{deleted: bool, error: ?string, summary: array<string, int|string>}
     */
    private function deleteCompanyWithRelations(Company $company, User $actor, bool $force): array
    {
        $branchesCount = $company->branches()->count();
        $usersCount = $company->users()->count();
        $projectsCount = $company->projects()->count();
        $websitesCount = $company->websites()->count();

        if (! $force && ($branchesCount > 0 || $usersCount > 0 || $projectsCount > 0 || $websitesCount > 0)) {
            return [
                'deleted' => false,
                'error' => "Cannot delete company '{$company->name}' while it still has {$branchesCount} branch(es), {$usersCount} user(s), {$projectsCount} project(s), and {$websitesCount} website(s). Reassign or remove them first.",
                'summary' => [],
            ];
        }

        $name = $company->name;
        $code = $company->code;

        DB::transaction(function () use ($company, $actor): void {
            $companyId = $company->id;

            // 1. Terminate active DB sessions for users exclusively tied to this company
            if (config('session.driver') === 'database') {
                $companyUserIds = User::query()
                    ->where('company_id', $companyId)
                    ->where('id', '!=', $actor->id)
                    ->pluck('id');
                if ($companyUserIds->isNotEmpty()) {
                    DB::table(config('session.table', 'sessions'))
                        ->whereIn('user_id', $companyUserIds)
                        ->delete();
                }
            }

            // 2. Preserve WP unlock tombstones and remove websites scoped to this company
            $websites = Website::query()->where('company_id', $companyId)->get();
            foreach ($websites as $website) {
                try {
                    $secret = $website->site_secret;
                    if (is_string($website->site_key) && $website->site_key !== '' && is_string($secret) && $secret !== '') {
                        SiteUnlockTombstone::query()->updateOrCreate(
                            ['site_key' => $website->site_key],
                            ['site_secret' => $secret, 'expires_at' => now()->addDays(90)]
                        );
                    }
                } catch (\Throwable) {
                    // Best-effort tombstone persistence
                }
                $website->delete();
            }

            // 3. Remove workspace invitations & memberships tied to this company
            if (Schema::hasTable('workspace_invitations')) {
                WorkspaceInvitation::query()->where('company_id', $companyId)->delete();
            }
            if (Schema::hasTable('user_workspace_memberships')) {
                UserWorkspaceMembership::query()->where('company_id', $companyId)->delete();
            }

            // 4. Clean up or re-home users whose primary company_id points here
            $primaryUsers = User::query()->where('company_id', $companyId)->get();
            foreach ($primaryUsers as $user) {
                if ($user->id === $actor->id || $user->isServerScoped()) {
                    $user->forceFill(['company_id' => null, 'branch_id' => null])->save();

                    continue;
                }

                $alternateMembership = Schema::hasTable('user_workspace_memberships')
                    ? UserWorkspaceMembership::query()
                        ->where('user_id', $user->id)
                        ->where('is_active', true)
                        ->where('company_id', '!=', $companyId)
                        ->orderBy('id')
                        ->first()
                    : null;

                if ($alternateMembership) {
                    $user->forceFill([
                        'company_id' => $alternateMembership->company_id,
                        'branch_id' => $alternateMembership->branch_id,
                        'role' => $alternateMembership->role ?: $user->role,
                    ])->save();
                } else {
                    $user->delete();
                }
            }

            // Also detach any user whose branch_id belongs to a branch of this company
            $branchIds = Branch::query()->where('company_id', $companyId)->pluck('id');
            if ($branchIds->isNotEmpty()) {
                User::query()->whereIn('branch_id', $branchIds)->update(['branch_id' => null]);
            }

            // 5. Preserve audit logs & support tickets while detaching deleted tenant references
            ActivityLog::query()->where('company_id', $companyId)->update([
                'company_id' => null,
                'branch_id' => null,
                'project_id' => null,
            ]);
            if (Schema::hasTable('support_tickets')) {
                SupportTicket::query()->where('company_id', $companyId)->update(['company_id' => null]);
            }

            // 6. Remove projects, branches, and the company record
            Project::query()->where('company_id', $companyId)->delete();
            Branch::query()->where('company_id', $companyId)->delete();
            $company->delete();
        });

        return [
            'deleted' => true,
            'error' => null,
            'summary' => [
                'name' => $name,
                'code' => $code,
                'branches_removed' => $branchesCount,
                'users_affected' => $usersCount,
                'projects_removed' => $projectsCount,
                'websites_removed' => $websitesCount,
            ],
        ];
    }

    private function terminateCompanySessions(Company $company): int
    {
        if (config('session.driver') !== 'database') {
            return 0;
        }

        $userIds = $company->users()->pluck('id');
        if ($userIds->isEmpty()) {
            return 0;
        }

        return DB::table(config('session.table', 'sessions'))
            ->whereIn('user_id', $userIds)
            ->delete();
    }
}
