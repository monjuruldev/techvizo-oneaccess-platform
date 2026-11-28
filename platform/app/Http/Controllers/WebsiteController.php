<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Project;
use App\Models\SiteUnlockTombstone;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteWpCredential;
use App\Services\AuditLogger;
use App\Services\BrandingService;
use App\Services\SigningService;
use App\Services\SuperAdminAuthorizer;
use App\Services\WordPressConnectorService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class WebsiteController extends Controller
{
    public function __construct(
        private readonly SigningService $signer,
        private readonly WordPressConnectorService $connector,
        private readonly AuditLogger $audit,
        private readonly SuperAdminAuthorizer $superAdminAuth,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $platform = (string) $request->query('platform', '');
        $environment = (string) $request->query('environment', '');
        $projectId = (string) $request->query('project_id', '');
        $tierPriority = (string) $request->query('tier_priority', '');
        $companyId = $user->hasGlobalCompanyScope() ? (string) $request->query('company_id', '') : '';
        $branchId = $user->hasGlobalBranchScope() ? (string) $request->query('branch_id', '') : '';

        $baseQuery = $user->viewableWebsitesQuery();

        if ($companyId === 'hq') {
            $baseQuery->whereNull('websites.company_id');
        } elseif ($companyId !== '') {
            $baseQuery->where('websites.company_id', (int) $companyId);
        }

        if ($branchId === 'hq') {
            $baseQuery->whereNull('websites.branch_id');
        } elseif ($branchId !== '') {
            $baseQuery->where('websites.branch_id', (int) $branchId);
        }

        if ($search !== '') {
            $baseQuery->where(function ($q) use ($search): void {
                $q->where('websites.name', 'like', "%{$search}%")
                    ->orWhere('websites.url', 'like', "%{$search}%")
                    ->orWhere('websites.site_key', 'like', "%{$search}%");
            });
        }

        if ($status !== '') {
            $baseQuery->where('websites.connection_status', $status);
        }

        if ($platform !== '') {
            $baseQuery->where('websites.platform_type', $platform);
        }

        if ($projectId !== '') {
            $baseQuery->where('websites.project_id', (int) $projectId);
        }

        if ($tierPriority !== '' && in_array($tierPriority, Website::TIERS, true)) {
            $baseQuery->where(function ($tq) use ($tierPriority): void {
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

        // Compute environment counts from a clean base query (no withCount/extra SELECT columns)
        // so MySQL 8 ONLY_FULL_GROUP_BY mode executes cleanly.
        $envRawCounts = (clone $baseQuery)
            ->reorder()
            ->selectRaw('websites.environment, COUNT(*) as total')
            ->groupBy('websites.environment')
            ->pluck('total', 'environment');

        $environmentCounts = [
            'all' => (int) $envRawCounts->sum(),
            'production' => (int) ($envRawCounts['production'] ?? 0),
            'staging' => (int) ($envRawCounts['staging'] ?? 0),
            'development' => (int) ($envRawCounts['development'] ?? 0),
        ];

        $query = (clone $baseQuery)
            ->with(['project:id,name,code,client_name,tier_priority', 'company:id,name,code', 'branch:id,name,code'])
            ->withCount(['activePermissions as assigned_employees_count']);

        if ($environment !== '' && in_array($environment, ['production', 'staging', 'development'], true)) {
            $query->where('websites.environment', $environment);
        }

        $permissionsMap = $user->activeWebsitePermissions()->get()->keyBy('website_id');
        $canSyncWebsites = $user->hasPermission('websites.health_check') || $user->hasPermission('websites.manage');

        $websites = $query
            ->orderByRaw("COALESCE(websites.tier_priority, 'tier_3') ASC")
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString()
            ->through(function (Website $site) use ($user, $permissionsMap, $canSyncWebsites): array {
                $perm = $permissionsMap->get($site->id);
                $canManage = $user->canManageWebsite($site);

                return [
                    'id' => $site->id,
                    'name' => $site->name,
                    'url' => $site->url,
                    'admin_path' => $site->admin_path,
                    'platform_type' => $site->platform_type,
                    'platform_summary' => $site->safePlatformSummary(),
                    'environment' => $site->environment,
                    'tier_priority' => $site->tier_priority ?: ($site->project?->tier_priority ?: Website::TIER_3),
                    'site_key' => $site->site_key,
                    'connection_status' => $site->connection_status,
                    'is_active' => $site->is_active,
                    'is_https' => $site->is_https,
                    'wp_version' => $site->wp_version,
                    'wp_new_version' => $site->wp_new_version,
                    'plugin_version' => $site->plugin_version,
                    'php_version' => $site->php_version,
                    'plugins_count' => is_array($site->installed_plugins) ? count($site->installed_plugins) : 0,
                    'themes_count' => is_array($site->installed_themes) ? count($site->installed_themes) : 0,
                    'plugins_updates_count' => (int) $site->plugins_updates_count,
                    'themes_updates_count' => (int) $site->themes_updates_count,
                    'total_updates_count' => $site->totalUpdatesCount(),
                    'last_connected_at' => $site->last_connected_at?->toIso8601String(),
                    'last_health_check_at' => $site->last_health_check_at?->toIso8601String(),
                    'last_health_latency_ms' => $site->last_health_latency_ms,
                    'last_error' => $site->last_error,
                    'assigned_employees_count' => $site->assigned_employees_count,
                    'company_id' => $site->company_id,
                    'company' => $site->company?->only(['id', 'name', 'code']),
                    'branch_id' => $site->branch_id,
                    'branch' => $site->branch?->only(['id', 'name', 'code']),
                    'project' => $site->project?->only(['id', 'name', 'code', 'client_name', 'tier_priority']),
                    'wp_role' => $perm?->wp_role ?? ($user->hasPermission('websites.direct_login') ? ($site->default_wp_role ?: 'administrator') : null),
                    'can_login' => $user->permittedWpRoleFor($site) !== null,
                    'can_cpanel_login' => $user->canLoginCpanelFor($site),
                    'cpanel_enabled' => (bool) $site->cpanel_enabled,
                    'cpanel_auth_type' => $site->cpanel_auth_type ?: Website::CPANEL_AUTH_CREDENTIALS,
                    'cpanel_host_label' => $site->cpanelHostLabel(),
                    'can_manage' => $canManage,
                    'can_sync' => $canSyncWebsites && $canManage && $site->canRunConnectorSync(),
                ];
            });

        $allProjects = $user->scopeBranchQuery(Project::query())
            ->when(! $user->hasPermission('projects.manage'), fn ($q) => $q->whereIn('id', $user->projects()->pluck('projects.id')))
            ->orderBy('tier_priority')
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'client_name', 'tier_priority', 'company_id', 'branch_id']);

        $projects = $allProjects
            ->when($companyId === 'hq', fn ($c) => $c->whereNull('company_id'))
            ->when($companyId !== '' && $companyId !== 'hq', fn ($c) => $c->where('company_id', (int) $companyId))
            ->when($branchId === 'hq', fn ($c) => $c->whereNull('branch_id'))
            ->when($branchId !== '' && $branchId !== 'hq', fn ($c) => $c->where('branch_id', (int) $branchId))
            ->values();

        $companies = $user->hasGlobalCompanyScope()
            ? Company::query()->orderBy('name')->get(['id', 'name', 'code', 'status'])
            : collect();

        $allBranches = $user->hasGlobalBranchScope()
            ? $user->scopeCompanyQuery(Branch::query())
                ->orderBy('name')
                ->get(['id', 'company_id', 'name', 'code', 'status'])
            : collect();

        $branches = $allBranches
            ->when($companyId === 'hq', fn ($c) => $c->whereNull('company_id'))
            ->when($companyId !== '' && $companyId !== 'hq', fn ($c) => $c->where('company_id', (int) $companyId))
            ->values();

        return Inertia::render('Websites/Index', [
            'websites' => $websites,
            'canSyncWebsites' => $canSyncWebsites,
            'projects' => $projects,
            'allProjects' => $allProjects,
            'companies' => $companies,
            'branches' => $branches,
            'allBranches' => $allBranches,
            'projectTiers' => config('shieldpax.project_tiers'),
            'environmentCounts' => $environmentCounts,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'platform' => $platform,
                'environment' => $environment,
                'project_id' => $projectId,
                'tier_priority' => $tierPriority,
                'company_id' => $companyId,
                'branch_id' => $branchId,
            ],
            'platforms' => config('shieldpax.platforms'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('websites.manage'), 403);

        $requireHttps = SystemSetting::getBool('require_https', (bool) config('shieldpax.security.require_https', true));

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'url' => [
                'required',
                'url',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail) use ($requireHttps): void {
                    $normalized = rtrim(trim((string) $value), '/');
                    if ($requireHttps && ! str_starts_with(strtolower($normalized), 'https://')) {
                        $fail('HTTPS-only security policy requires the website URL to begin with https://.');
                    }
                    if (Website::query()->where('url', $normalized)->exists()) {
                        $brandName = app(BrandingService::class)->platformName();
                        $fail("This website URL is already registered in {$brandName}.");
                    }
                },
            ],
            'project_id' => ['nullable', 'exists:projects,id'],
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'platform_type' => ['required', Rule::in(array_keys(config('shieldpax.platforms')))],
            'environment' => ['required', Rule::in(['production', 'staging', 'development'])],
            'tier_priority' => ['sometimes', 'nullable', Rule::in(Website::TIERS)],
            'admin_path' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'cpanel_enabled' => ['sometimes', 'boolean'],
            'cpanel_auth_type' => ['sometimes', 'nullable', Rule::in(Website::CPANEL_AUTH_TYPES)],
            'cpanel_url' => ['nullable', 'url', 'max:255'],
            'cpanel_username' => ['nullable', 'string', 'max:120'],
            'cpanel_password' => ['nullable', 'string', 'max:255'],
            'cpanel_whm_url' => ['nullable', 'url', 'max:255'],
            'cpanel_whm_username' => ['nullable', 'string', 'max:120'],
            'cpanel_whm_api_token' => ['nullable', 'string', 'max:500'],
            'cpanel_allow_employees' => ['sometimes', 'boolean'],
            'shopify_shop_domain' => ['nullable', 'string', 'max:255'],
            'shopify_store_handle' => ['nullable', 'string', 'max:120'],
            'shopify_api_version' => ['nullable', 'string', 'max:32'],
            'shopify_auth_mode' => ['nullable', Rule::in([Website::SHOPIFY_AUTH_ADMIN_API, Website::SHOPIFY_AUTH_MULTIPASS, Website::SHOPIFY_AUTH_PORTAL_ONLY])],
            'shopify_admin_api_token' => ['nullable', 'string', 'max:500'],
            'shopify_multipass_secret' => ['nullable', 'string', 'max:500'],
            'shopify_collaborator_code' => ['nullable', 'string', 'max:32'],
            'connector_mode' => ['nullable', Rule::in([Website::CONNECTOR_MODE_SIGNED, Website::CONNECTOR_MODE_REST_API, Website::CONNECTOR_MODE_PORTAL_ONLY])],
            'laravel_auth_guard' => ['nullable', 'string', 'max:64'],
            'laravel_user_model' => ['nullable', 'string', 'max:190'],
            'magento_admin_frontname' => ['nullable', 'string', 'max:120'],
            'magento_edition' => ['nullable', 'string', 'max:64'],
            'magento_rest_api_token' => ['nullable', 'string', 'max:500'],
        ]);

        if (! empty($validated['cpanel_enabled'])) {
            $cpMode = (string) ($validated['cpanel_auth_type'] ?: Website::CPANEL_AUTH_CREDENTIALS);
            $cpErrors = $this->validateCpanelRequirements($cpMode, $validated, null);
            if ($cpErrors !== []) {
                return back()->withErrors($cpErrors)->withInput();
            }
        }

        $project = ! empty($validated['project_id']) ? Project::query()->find($validated['project_id']) : null;
        if ($project && (! $actor->canAccessCompany($project->company_id) || ! $actor->canAccessBranch($project->branch_id, $project->company_id))) {
            abort(403, 'Cannot attach a website to a project outside your company or branch.');
        }

        $selectedBranch = ! empty($validated['branch_id']) ? Branch::query()->find((int) $validated['branch_id']) : null;
        if ($selectedBranch && ! $actor->canAccessBranch($selectedBranch->id, $selectedBranch->company_id)) {
            abort(403, 'Cannot assign a website to a branch outside your company or branch.');
        }

        $branchId = $actor->isBranchScoped()
            ? $actor->branch_id
            : ($selectedBranch?->id ?? $project?->branch_id);

        $companyId = $actor->hasGlobalCompanyScope()
            ? ($selectedBranch?->company_id ?? $project?->company_id ?? (! empty($validated['company_id']) ? (int) $validated['company_id'] : null))
            : $actor->company_id;

        if ($companyId !== null) {
            $company = Company::query()->findOrFail($companyId);
            if (! $company->canAddWebsite()) {
                return back()->withErrors([
                    'name' => "Company '{$company->name}' has reached its maximum website limit ({$company->max_websites}).",
                ]);
            }
        }

        $siteKey = $this->signer->generateSiteKey();
        $siteSecret = $this->signer->generateSiteSecret();
        $pairingToken = $this->signer->generatePairingToken();
        $pairingTtl = (int) config('shieldpax.security.pairing_ttl_minutes', 30);

        $platformType = (string) $validated['platform_type'];
        $defaultAdminPath = (string) config("shieldpax.platform_meta.{$platformType}.default_admin_path", '/wp-admin/');
        $platformAttrs = $this->buildPlatformIntegrationAttributes($platformType, $validated, null);

        $website = Website::query()->create([
            'project_id' => ($validated['project_id'] ?? null) ?: null,
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'name' => $validated['name'],
            'url' => $validated['url'],
            'admin_path' => ($validated['admin_path'] ?? null) ?: $defaultAdminPath,
            'cpanel_enabled' => (bool) ($validated['cpanel_enabled'] ?? false),
            'cpanel_auth_type' => ($validated['cpanel_auth_type'] ?? null) ?: Website::CPANEL_AUTH_CREDENTIALS,
            'cpanel_url' => ! empty($validated['cpanel_url']) ? rtrim(trim((string) $validated['cpanel_url']), '/') : null,
            'cpanel_username' => ! empty($validated['cpanel_username']) ? trim((string) $validated['cpanel_username']) : null,
            'cpanel_password' => ! empty($validated['cpanel_password']) ? (string) $validated['cpanel_password'] : null,
            'cpanel_whm_url' => ! empty($validated['cpanel_whm_url']) ? rtrim(trim((string) $validated['cpanel_whm_url']), '/') : null,
            'cpanel_whm_username' => ! empty($validated['cpanel_whm_username']) ? trim((string) $validated['cpanel_whm_username']) : null,
            'cpanel_whm_api_token' => ! empty($validated['cpanel_whm_api_token']) ? trim((string) $validated['cpanel_whm_api_token']) : null,
            'cpanel_allow_employees' => array_key_exists('cpanel_allow_employees', $validated) ? (bool) $validated['cpanel_allow_employees'] : true,
            'platform_type' => $platformType,
            'platform_config' => $platformAttrs['platform_config'],
            'platform_credentials' => $platformAttrs['platform_credentials'],
            'environment' => $validated['environment'],
            'tier_priority' => ! empty($validated['tier_priority'])
                ? $validated['tier_priority']
                : ($project?->tier_priority ?: Website::TIER_3),
            'site_key' => $siteKey,
            'site_secret' => $siteSecret,
            'pairing_token_hash' => hash('sha256', $pairingToken),
            'pairing_token_expires_at' => now()->addMinutes($pairingTtl),
            'connection_status' => Website::STATUS_PENDING,
            'is_active' => true,
            'is_https' => str_starts_with(strtolower(trim($validated['url'])), 'https://'),
            'notes' => $validated['notes'] ?? null,
            'created_by' => $actor->id,
        ]);

        $this->audit->log('website', 'website.created', "Registered {$website->platformLabel()} website {$website->name} ({$website->url}).", [
            'actor_id' => $actor->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
        ], 'info', 'success', $request);

        $setupHint = match ($platformType) {
            Website::PLATFORM_SHOPIFY => "Shopify store '{$website->name}' registered. Click Verify Connection to sync live Shopify Admin telemetry and activate access.",
            Website::PLATFORM_LARAVEL => "Laravel application '{$website->name}' registered. Install shieldpass/laravel-connect and run php artisan shieldpass:connect, or click Verify Connection.",
            Website::PLATFORM_MAGENTO => "Magento / Adobe Commerce store '{$website->name}' registered. Install ShieldPass_Connect and run bin/magento shieldpass:connect, or verify via REST API.",
            default => "Client website '{$website->name}' registered. Install ShieldPax Connect on WordPress and apply the credentials below.",
        };

        return redirect()->route('websites.show', $website)
            ->with('success', $setupHint)
            ->with('credentials', $website->isWordPressFamily() ? [
                'website_id' => $website->id,
                'website_name' => $website->name,
                'pairing_code' => $this->wordpressPairingCode($siteKey, $pairingToken),
                'site_key' => $siteKey,
                'pairing_token' => $pairingToken,
                'pairing_expires_at' => $website->pairing_token_expires_at?->toIso8601String(),
            ] : null);
    }

    private function wordpressPairingCode(string $siteKey, string $token): string
    {
        return 'sp_pair_'.$this->signer->base64UrlEncode(json_encode([
            'url' => rtrim((string) config('app.url'), '/'),
            'site' => $siteKey,
            'key' => $token,
        ], JSON_THROW_ON_ERROR));
    }

    public function show(Request $request, Website $website): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->viewableWebsitesQuery()->where('id', $website->id)->exists(), 403);

        $website->load(['project:id,name,code,client_name,tier_priority', 'company:id,name,code', 'branch:id,name,code', 'creator:id,name,email']);

        $permissions = $website->permissions()
            ->with(['user:id,name,email,role,job_title,is_active', 'granter:id,name'])
            ->orderByDesc('is_active')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'user_id' => $p->user_id,
                'user' => $p->user?->only(['id', 'name', 'email', 'role', 'job_title', 'is_active']),
                'wp_role' => $p->wp_role,
                'wp_user_id' => $p->wp_user_id,
                'wp_user_login' => $p->wp_user_login,
                'wp_user_email' => $p->wp_user_email,
                'auto_create_wp_user' => (bool) $p->auto_create_wp_user,
                'is_active' => $p->is_active,
                'expires_at' => $p->expires_at?->toIso8601String(),
                'revoked_at' => $p->revoked_at?->toIso8601String(),
                'granted_by' => $p->granter?->name,
                'notes' => $p->notes,
            ]);

        $logsCount = ActivityLog::query()->where('website_id', $website->id)->count();
        $wpLogsCount = ActivityLog::query()->where('website_id', $website->id)->where('source', 'wordpress')->count();

        $employees = $user->canManageWebsite($website)
            ? $user->scopeUsersInActorScope(User::query())
                ->where('is_active', true)
                ->with(['activeWorkspaceMemberships.company:id,status'])
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'role', 'company_id', 'branch_id'])
                ->filter(function (User $emp) use ($user, $website): bool {
                    if (! $emp->isAccessibleToActor($user)) {
                        return false;
                    }
                    if (! $emp->isServerScoped() && ! $emp->canAccessCompany($website->company_id)) {
                        return false;
                    }
                    if ($emp->isBranchScoped() && ! $emp->canAccessBranch($website->branch_id, $website->company_id)) {
                        return false;
                    }

                    return true;
                })
                ->map(fn (User $emp) => $emp->only(['id', 'name', 'email', 'role']))
                ->values()
            : collect();

        $projects = $user->hasPermission('websites.manage')
            ? $user->scopeBranchQuery(Project::query())
                ->orderBy('tier_priority')
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'client_name', 'tier_priority', 'company_id', 'branch_id'])
            : collect();

        $companies = $user->hasGlobalCompanyScope()
            ? Company::query()->orderBy('name')->get(['id', 'name', 'code', 'status'])
            : collect();

        $branches = $user->hasGlobalBranchScope()
            ? $user->scopeCompanyQuery(Branch::query())->orderBy('name')->get(['id', 'company_id', 'name', 'code', 'status'])
            : collect();

        return Inertia::render('Websites/Show', [
            'website' => [
                'id' => $website->id,
                'company_id' => $website->company_id,
                'company' => $website->company?->only(['id', 'name', 'code']),
                'branch_id' => $website->branch_id,
                'branch' => $website->branch?->only(['id', 'name', 'code']),
                'project_id' => $website->project_id,
                'project' => $website->project?->only(['id', 'name', 'code', 'client_name', 'tier_priority']),
                'name' => $website->name,
                'url' => $website->url,
                'admin_path' => $website->admin_path,
                'cpanel_enabled' => (bool) $website->cpanel_enabled,
                'cpanel_auth_type' => $website->cpanel_auth_type ?: Website::CPANEL_AUTH_CREDENTIALS,
                'cpanel_url' => $website->cpanel_url,
                'cpanel_host_label' => $website->cpanelHostLabel(),
                'cpanel_allow_employees' => (bool) $website->cpanel_allow_employees,
                'cpanel_username' => $user->canManageWebsite($website) ? $website->cpanel_username : null,
                'cpanel_has_password' => $user->canManageWebsite($website) && ! empty($website->cpanel_password),
                'cpanel_whm_url' => $user->canManageWebsite($website) ? $website->cpanel_whm_url : null,
                'cpanel_whm_username' => $user->canManageWebsite($website) ? $website->cpanel_whm_username : null,
                'cpanel_has_whm_token' => $user->canManageWebsite($website) && ! empty($website->cpanel_whm_api_token),
                'platform_type' => $website->platform_type,
                'platform_summary' => $website->safePlatformSummary(),
                'environment' => $website->environment,
                'tier_priority' => $website->tier_priority ?: ($website->project?->tier_priority ?: Website::TIER_3),
                'site_key' => $website->site_key,
                'connection_status' => $website->connection_status,
                'is_active' => $website->is_active,
                'is_https' => $website->is_https,
                'wp_version' => $website->wp_version,
                'wp_new_version' => $website->wp_new_version,
                'plugin_version' => $website->plugin_version,
                'php_version' => $website->php_version,
                'installed_plugins' => $website->installed_plugins ?? [],
                'installed_themes' => $website->installed_themes ?? [],
                'wp_users' => $website->wp_users ?? [],
                'default_wp_user_id' => $website->default_wp_user_id,
                'default_wp_user_login' => $website->default_wp_user_login,
                'default_wp_user_email' => $website->default_wp_user_email,
                'default_wp_role' => $website->default_wp_role,
                'users_synced_at' => $website->users_synced_at?->toIso8601String(),
                'plugins_updates_count' => (int) $website->plugins_updates_count,
                'themes_updates_count' => (int) $website->themes_updates_count,
                'total_updates_count' => $website->totalUpdatesCount(),
                'inventory_synced_at' => $website->inventory_synced_at?->toIso8601String(),
                'last_connected_at' => $website->last_connected_at?->toIso8601String(),
                'last_health_check_at' => $website->last_health_check_at?->toIso8601String(),
                'last_health_latency_ms' => $website->last_health_latency_ms,
                'last_error' => $website->last_error,
                'notes' => $website->notes,
                'created_at' => $website->created_at?->toIso8601String(),
                'can_login' => $user->permittedWpRoleFor($website) !== null,
                'wp_role' => $user->permittedWpRoleFor($website),
                'can_cpanel_login' => $user->canLoginCpanelFor($website),
                'can_manage' => $user->canManageWebsite($website),
                'can_reveal_wp_passwords' => $user->canRevealWpPasswordsFor($website),
                'wp_credentials_count' => $user->canRevealWpPasswordsFor($website) ? $website->wpCredentials()->count() : 0,
                'logs_count' => $logsCount,
                'wp_logs_count' => $wpLogsCount,
            ],
            'permissions' => $permissions,
            'employees' => $employees,
            'projects' => $projects,
            'companies' => $companies,
            'branches' => $branches,
            'wpRoles' => config('shieldpax.wp_roles'),
            'platformRoles' => config('shieldpax.platform_roles'),
            'platforms' => config('shieldpax.platforms'),
            'platformMeta' => config('shieldpax.platform_meta'),
            'projectTiers' => config('shieldpax.project_tiers'),
            'connectorDownloads' => [
                'wordpress' => route('connectors.download', 'wordpress'),
                'woocommerce' => route('connectors.download', 'wordpress'),
                'laravel' => route('connectors.download', 'laravel'),
                'magento' => route('connectors.download', 'magento'),
                'shopify' => route('connectors.download', 'shopify'),
            ],
            'shopifyApp' => app(\App\Services\ShopifyConnectorService::class)->safeAppMetadata(),
        ]);
    }

    public function update(Request $request, Website $website): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless(
            $actor->hasPermission('websites.manage')
            && $actor->canAccessCompany($website->company_id)
            && $actor->canAccessBranch($website->branch_id, $website->company_id),
            403
        );

        $requireHttps = SystemSetting::getBool('require_https', (bool) config('shieldpax.security.require_https', true));

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'url' => [
                'required',
                'url',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail) use ($requireHttps, $website): void {
                    $normalized = rtrim(trim((string) $value), '/');
                    if ($requireHttps && ! str_starts_with(strtolower($normalized), 'https://')) {
                        $fail('HTTPS-only security policy requires the website URL to begin with https://.');
                    }
                    if (Website::query()->where('url', $normalized)->where('id', '!=', $website->id)->exists()) {
                        $fail('Another registered website already uses this URL.');
                    }
                },
            ],
            'project_id' => ['nullable', 'exists:projects,id'],
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'platform_type' => ['required', Rule::in(array_keys(config('shieldpax.platforms')))],
            'environment' => ['required', Rule::in(['production', 'staging', 'development'])],
            'tier_priority' => ['sometimes', 'nullable', Rule::in(Website::TIERS)],
            'admin_path' => ['nullable', 'string', 'max:120'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'cpanel_enabled' => ['sometimes', 'boolean'],
            'cpanel_auth_type' => ['sometimes', 'nullable', Rule::in(Website::CPANEL_AUTH_TYPES)],
            'cpanel_url' => ['nullable', 'url', 'max:255'],
            'cpanel_username' => ['nullable', 'string', 'max:120'],
            'cpanel_password' => ['nullable', 'string', 'max:255'],
            'clear_cpanel_password' => ['sometimes', 'boolean'],
            'cpanel_whm_url' => ['nullable', 'url', 'max:255'],
            'cpanel_whm_username' => ['nullable', 'string', 'max:120'],
            'cpanel_whm_api_token' => ['nullable', 'string', 'max:500'],
            'clear_cpanel_whm_api_token' => ['sometimes', 'boolean'],
            'cpanel_allow_employees' => ['sometimes', 'boolean'],
            'shopify_shop_domain' => ['nullable', 'string', 'max:255'],
            'shopify_store_handle' => ['nullable', 'string', 'max:120'],
            'shopify_api_version' => ['nullable', 'string', 'max:32'],
            'shopify_auth_mode' => ['nullable', Rule::in([Website::SHOPIFY_AUTH_ADMIN_API, Website::SHOPIFY_AUTH_MULTIPASS, Website::SHOPIFY_AUTH_PORTAL_ONLY])],
            'shopify_admin_api_token' => ['nullable', 'string', 'max:500'],
            'clear_shopify_admin_api_token' => ['sometimes', 'boolean'],
            'shopify_multipass_secret' => ['nullable', 'string', 'max:500'],
            'clear_shopify_multipass_secret' => ['sometimes', 'boolean'],
            'shopify_collaborator_code' => ['nullable', 'string', 'max:32'],
            'connector_mode' => ['nullable', Rule::in([Website::CONNECTOR_MODE_SIGNED, Website::CONNECTOR_MODE_REST_API, Website::CONNECTOR_MODE_PORTAL_ONLY])],
            'laravel_auth_guard' => ['nullable', 'string', 'max:64'],
            'laravel_user_model' => ['nullable', 'string', 'max:190'],
            'magento_admin_frontname' => ['nullable', 'string', 'max:120'],
            'magento_edition' => ['nullable', 'string', 'max:64'],
            'magento_rest_api_token' => ['nullable', 'string', 'max:500'],
            'clear_magento_rest_api_token' => ['sometimes', 'boolean'],
        ]);

        if (! empty($validated['cpanel_enabled'])) {
            $cpMode = (string) ($validated['cpanel_auth_type'] ?? $website->cpanel_auth_type ?: Website::CPANEL_AUTH_CREDENTIALS);
            $cpErrors = $this->validateCpanelRequirements($cpMode, $validated, $website);
            if ($cpErrors !== []) {
                return back()->withErrors($cpErrors)->withInput();
            }
        }

        $project = ! empty($validated['project_id']) ? Project::query()->find($validated['project_id']) : null;
        if ($project && (! $actor->canAccessCompany($project->company_id) || ! $actor->canAccessBranch($project->branch_id, $project->company_id))) {
            abort(403, 'Cannot assign website to a project outside your company or branch.');
        }

        $selectedBranch = array_key_exists('branch_id', $validated) && ! empty($validated['branch_id'])
            ? Branch::query()->find((int) $validated['branch_id'])
            : null;
        if ($selectedBranch && ! $actor->canAccessBranch($selectedBranch->id, $selectedBranch->company_id)) {
            abort(403, 'Cannot assign website to a branch outside your company or branch.');
        }

        $branchId = $actor->isBranchScoped()
            ? $website->branch_id
            : (array_key_exists('branch_id', $validated)
                ? ($selectedBranch?->id ?? $project?->branch_id)
                : ($project?->branch_id ?? $website->branch_id));

        $companyId = $actor->hasGlobalCompanyScope()
            ? ($selectedBranch?->company_id ?? $project?->company_id ?? (array_key_exists('company_id', $validated)
                ? (! empty($validated['company_id']) ? (int) $validated['company_id'] : null)
                : $website->company_id))
            : $website->company_id;

        $platformType = (string) $validated['platform_type'];
        $defaultAdminPath = (string) config("shieldpax.platform_meta.{$platformType}.default_admin_path", '/wp-admin/');

        $updateData = [
            'name' => $validated['name'],
            'url' => $validated['url'],
            'project_id' => ($validated['project_id'] ?? null) ?: null,
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'platform_type' => $platformType,
            'environment' => $validated['environment'],
            'tier_priority' => ! empty($validated['tier_priority'])
                ? $validated['tier_priority']
                : ($website->tier_priority ?: ($project?->tier_priority ?: Website::TIER_3)),
            'admin_path' => ($validated['admin_path'] ?? null) ?: $defaultAdminPath,
            'is_active' => (bool) ($validated['is_active'] ?? $website->is_active),
            'is_https' => str_starts_with(strtolower(trim($validated['url'])), 'https://'),
            'notes' => $validated['notes'] ?? null,
        ];

        $platformKeys = [
            'shopify_shop_domain', 'shopify_store_handle', 'shopify_api_version', 'shopify_auth_mode',
            'shopify_admin_api_token', 'clear_shopify_admin_api_token', 'shopify_multipass_secret',
            'clear_shopify_multipass_secret', 'shopify_collaborator_code', 'connector_mode',
            'laravel_auth_guard', 'laravel_user_model', 'magento_admin_frontname', 'magento_edition',
            'magento_rest_api_token', 'clear_magento_rest_api_token',
        ];
        if (collect($platformKeys)->contains(fn (string $k) => array_key_exists($k, $validated))) {
            $updateData = array_merge($updateData, $this->buildPlatformIntegrationAttributes($platformType, $validated, $website));
        }

        $cpanelKeys = [
            'cpanel_enabled',
            'cpanel_auth_type',
            'cpanel_url',
            'cpanel_username',
            'cpanel_password',
            'clear_cpanel_password',
            'cpanel_whm_url',
            'cpanel_whm_username',
            'cpanel_whm_api_token',
            'clear_cpanel_whm_api_token',
            'cpanel_allow_employees',
        ];
        if (collect($cpanelKeys)->contains(fn (string $k) => array_key_exists($k, $validated))) {
            $updateData = array_merge($updateData, $this->buildCpanelUpdateAttributes($validated, $website));
        }

        $website->update($updateData);

        $this->audit->log('website', 'website.updated', "Updated website {$website->name}.", [
            'actor_id' => $actor->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
        ], 'info', 'success', $request);

        return back()->with('success', 'Website configuration updated.');
    }

    public function updateCpanel(Request $request, Website $website): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless(
            $actor->hasPermission('websites.manage')
            && $actor->canAccessCompany($website->company_id)
            && $actor->canAccessBranch($website->branch_id, $website->company_id),
            403
        );

        $validated = $request->validate([
            'cpanel_enabled' => ['required', 'boolean'],
            'cpanel_auth_type' => ['required', Rule::in(Website::CPANEL_AUTH_TYPES)],
            'cpanel_url' => ['nullable', 'url', 'max:255'],
            'cpanel_username' => ['nullable', 'string', 'max:120'],
            'cpanel_password' => ['nullable', 'string', 'max:255'],
            'clear_cpanel_password' => ['sometimes', 'boolean'],
            'cpanel_whm_url' => ['nullable', 'url', 'max:255'],
            'cpanel_whm_username' => ['nullable', 'string', 'max:120'],
            'cpanel_whm_api_token' => ['nullable', 'string', 'max:500'],
            'clear_cpanel_whm_api_token' => ['sometimes', 'boolean'],
            'cpanel_allow_employees' => ['required', 'boolean'],
        ]);

        if (! empty($validated['cpanel_enabled'])) {
            $cpErrors = $this->validateCpanelRequirements((string) $validated['cpanel_auth_type'], $validated, $website);
            if ($cpErrors !== []) {
                return back()->withErrors($cpErrors)->withInput();
            }
        }

        $website->update($this->buildCpanelUpdateAttributes($validated, $website));

        $this->audit->log(
            'website',
            'website.cpanel_updated',
            $website->cpanel_enabled
                ? "Updated cPanel hosting login settings for {$website->name} (mode: {$website->cpanel_auth_type})."
                : "Disabled cPanel hosting login for {$website->name}.",
            [
                'actor_id' => $actor->id,
                'website_id' => $website->id,
                'project_id' => $website->project_id,
                'metadata' => [
                    'cpanel_enabled' => (bool) $website->cpanel_enabled,
                    'cpanel_auth_type' => $website->cpanel_auth_type,
                    'cpanel_allow_employees' => (bool) $website->cpanel_allow_employees,
                ],
            ],
            'warning',
            'success',
            $request
        );

        return back()->with(
            'success',
            $website->cpanel_enabled
                ? "cPanel hosting login saved for '{$website->name}'."
                : "cPanel hosting login disabled for '{$website->name}'."
        );
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, string>
     */
    private function validateCpanelRequirements(string $mode, array $validated, ?Website $existing): array
    {
        $errors = [];
        $cpUrl = trim((string) ($validated['cpanel_url'] ?? ($existing?->cpanel_url ?? '')));
        $cpUser = trim((string) ($validated['cpanel_username'] ?? ($existing?->cpanel_username ?? '')));
        $cpPass = (string) ($validated['cpanel_password'] ?? '');
        $hasExistingPass = $existing !== null && ! empty($existing->cpanel_password) && empty($validated['clear_cpanel_password']);

        $whmUrl = trim((string) ($validated['cpanel_whm_url'] ?? ($existing?->cpanel_whm_url ?? '')));
        $whmUser = trim((string) ($validated['cpanel_whm_username'] ?? ($existing?->cpanel_whm_username ?? '')));
        $whmToken = trim((string) ($validated['cpanel_whm_api_token'] ?? ''));
        $hasExistingToken = $existing !== null && ! empty($existing->cpanel_whm_api_token) && empty($validated['clear_cpanel_whm_api_token']);

        if ($mode === Website::CPANEL_AUTH_URL_ONLY) {
            if ($cpUrl === '') {
                $errors['cpanel_url'] = 'Enter the cPanel login URL (e.g. https://yourdomain.com:2083).';
            }
        } elseif ($mode === Website::CPANEL_AUTH_WHM_TOKEN) {
            if ($whmUrl === '') {
                $errors['cpanel_whm_url'] = 'Enter the WHM server URL (e.g. https://server.example.com:2087).';
            }
            if ($whmUser === '') {
                $errors['cpanel_whm_username'] = 'Enter the WHM username (e.g. root or reseller username).';
            }
            if ($whmToken === '' && ! $hasExistingToken) {
                $errors['cpanel_whm_api_token'] = 'Enter a WHM API token for 1-click cPanel SSO.';
            }
            if ($cpUser === '') {
                $errors['cpanel_username'] = 'Enter the target cPanel account username.';
            }
        } else {
            if ($cpUrl === '') {
                $errors['cpanel_url'] = 'Enter the cPanel URL (e.g. https://server.example.com:2083).';
            }
            if ($cpUser === '') {
                $errors['cpanel_username'] = 'Enter the cPanel account username.';
            }
            if ($cpPass === '' && ! $hasExistingPass) {
                $errors['cpanel_password'] = 'Enter the cPanel account password.';
            }
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function buildCpanelUpdateAttributes(array $validated, Website $website): array
    {
        $attrs = [
            'cpanel_enabled' => array_key_exists('cpanel_enabled', $validated)
                ? (bool) $validated['cpanel_enabled']
                : (bool) $website->cpanel_enabled,
            'cpanel_auth_type' => ! empty($validated['cpanel_auth_type'])
                ? (string) $validated['cpanel_auth_type']
                : ($website->cpanel_auth_type ?: Website::CPANEL_AUTH_CREDENTIALS),
            'cpanel_allow_employees' => array_key_exists('cpanel_allow_employees', $validated)
                ? (bool) $validated['cpanel_allow_employees']
                : (bool) $website->cpanel_allow_employees,
        ];

        if (array_key_exists('cpanel_url', $validated)) {
            $url = trim((string) ($validated['cpanel_url'] ?? ''));
            $attrs['cpanel_url'] = $url !== '' ? rtrim($url, '/') : null;
        }
        if (array_key_exists('cpanel_username', $validated)) {
            $u = trim((string) ($validated['cpanel_username'] ?? ''));
            $attrs['cpanel_username'] = $u !== '' ? $u : null;
        }
        if (! empty($validated['clear_cpanel_password'])) {
            $attrs['cpanel_password'] = null;
        } elseif (! empty($validated['cpanel_password'])) {
            $attrs['cpanel_password'] = (string) $validated['cpanel_password'];
        }

        if (array_key_exists('cpanel_whm_url', $validated)) {
            $wUrl = trim((string) ($validated['cpanel_whm_url'] ?? ''));
            $attrs['cpanel_whm_url'] = $wUrl !== '' ? rtrim($wUrl, '/') : null;
        }
        if (array_key_exists('cpanel_whm_username', $validated)) {
            $wu = trim((string) ($validated['cpanel_whm_username'] ?? ''));
            $attrs['cpanel_whm_username'] = $wu !== '' ? $wu : null;
        }
        if (! empty($validated['clear_cpanel_whm_api_token'])) {
            $attrs['cpanel_whm_api_token'] = null;
        } elseif (! empty($validated['cpanel_whm_api_token'])) {
            $attrs['cpanel_whm_api_token'] = trim((string) $validated['cpanel_whm_api_token']);
        }

        return $attrs;
    }

    public function updateDefaultWpUser(Request $request, Website $website): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('websites.manage') && $actor->canAccessCompany($website->company_id) && $actor->canAccessBranch($website->branch_id, $website->company_id), 403);

        $validated = $request->validate([
            'wp_user_id' => ['required', 'integer', 'min:1'],
        ]);

        $synced = $website->findSyncedWpUser((int) $validated['wp_user_id']);
        if (! $synced) {
            return back()->withErrors([
                'wp_user_id' => 'Selected WordPress user was not found in synced users. Run Health Check to refresh.',
            ]);
        }

        $website->forceFill([
            'default_wp_user_id' => (int) $synced['id'],
            'default_wp_user_login' => (string) ($synced['user_login'] ?? ''),
            'default_wp_user_email' => (string) ($synced['user_email'] ?? ''),
            'default_wp_role' => (string) ($synced['wp_role'] ?? 'administrator'),
        ])->save();

        $this->audit->log('website', 'website.default_wp_user_updated', "Set default login WordPress user on {$website->name} to {$website->default_wp_user_login} ({$website->default_wp_role}).", [
            'actor_id' => $actor->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'metadata' => [
                'default_wp_user_id' => $website->default_wp_user_id,
                'default_wp_user_login' => $website->default_wp_user_login,
                'default_wp_role' => $website->default_wp_role,
            ],
        ], 'info', 'success', $request);

        return back()->with('success', "Default WordPress login user updated to {$website->default_wp_user_login} ({$website->default_wp_role}).");
    }

    public function destroy(Request $request, Website $website): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('websites.manage') && $actor->canAccessCompany($website->company_id) && $actor->canAccessBranch($website->branch_id, $website->company_id), 403);

        $name = $website->name;
        $url = $website->url;

        $disconnectResult = $this->connector->disconnect($website, $actor);

        try {
            $secret = $website->site_secret;
            if (is_string($website->site_key) && $website->site_key !== '' && is_string($secret) && $secret !== '') {
                SiteUnlockTombstone::query()
                    ->where('expires_at', '<', now())
                    ->delete();

                SiteUnlockTombstone::query()->updateOrCreate(
                    ['site_key' => $website->site_key],
                    [
                        'site_secret' => $secret,
                        'expires_at' => now()->addDays(90),
                    ]
                );
            }
        } catch (\Throwable) {
            // Best-effort tombstone persistence
        }

        $website->delete();

        $this->audit->log('website', 'website.deleted', "Removed client website {$name} ({$url}).", [
            'actor_id' => $actor->id,
            'metadata' => [
                'name' => $name,
                'url' => $url,
                'remote_acknowledged' => $disconnectResult['remote_acknowledged'] ?? false,
            ],
        ], 'warning', 'success', $request);

        return redirect()->route('websites.index')->with(
            ! empty($disconnectResult['remote_acknowledged']) ? 'success' : 'warning',
            ! empty($disconnectResult['remote_acknowledged'])
                ? "Client website '{$name}' removed and unlocked cleanly in WordPress."
                : "Client website '{$name}' removed from ShieldPax (WordPress could not be reached right now and will auto-unlock on its next check)."
        );
    }

    public function verify(Request $request, Website $website): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('websites.manage') && $actor->canAccessCompany($website->company_id) && $actor->canAccessBranch($website->branch_id, $website->company_id), 403);

        $result = $this->connector->verifyConnection($website, $actor);

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function healthCheck(Request $request, Website $website): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->canManageWebsite($website), 403);

        $forceRefresh = $request->boolean('force_refresh', false);
        $result = $this->connector->checkHealth($website, $actor, $forceRefresh);

        return back()->with($result['ok'] ? 'success' : 'error', "Health & inventory sync: {$result['message']}");
    }

    public function syncTargets(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $targets = $actor->viewableWebsitesQuery()
            ->where('websites.is_active', true)
            ->whereIn('websites.connection_status', Website::SYNCABLE_STATUSES)
            ->orderBy('websites.name')
            ->get(['websites.id', 'websites.name', 'websites.company_id', 'websites.branch_id', 'websites.project_id', 'websites.is_active', 'websites.connection_status', 'websites.platform_type', 'websites.platform_config'])
            ->filter(fn (Website $site) => $site->canRunConnectorSync() && $actor->canManageWebsite($site))
            ->map(fn (Website $site) => $site->only(['id', 'name']))
            ->values();

        return response()->json(['sites' => $targets])->header('Cache-Control', 'private, no-store');
    }

    public function sync(Request $request, Website $website): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->canManageWebsite($website) && $actor->viewableWebsitesQuery()->whereKey($website->id)->exists(), 403);
        abort_unless($website->canRunConnectorSync(), 409, 'This website must be active and paired with a supported integration before it can sync.');

        $result = $this->connector->checkHealth($website, $actor);

        return response()->json([
            'ok' => $result['ok'],
            'message' => $result['ok'] ? 'Website synced.' : $result['message'],
        ], $result['ok'] ? 200 : 502);
    }

    public function disconnect(Request $request, Website $website): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('websites.manage') && $actor->canAccessCompany($website->company_id) && $actor->canAccessBranch($website->branch_id, $website->company_id), 403);

        $result = $this->connector->disconnect($website, $actor);

        return back()->with($result['remote_acknowledged'] ? 'success' : 'warning', $result['message']);
    }

    public function regenerateCredentials(Request $request, Website $website): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('websites.manage') && $actor->canAccessCompany($website->company_id) && $actor->canAccessBranch($website->branch_id, $website->company_id), 403);

        $authorizer = $this->superAdminAuth->authorize($actor, $request, 'website.credentials_rotated', [
            'website_id' => $website->id,
            'project_id' => $website->project_id,
        ]);

        $result = $this->connector->rotateSiteSecret($website, $actor, $authorizer);

        $redirect = back()->with($result['ok'] ? 'success' : 'error', $result['message']);
        if ($website->isWordPressFamily() && $result['ok'] && ! $result['remote_synced'] && ! empty($result['pairing_token'])) {
            $redirect->with('credentials', [
                'website_id' => $website->id,
                'website_name' => $website->name,
                'pairing_code' => $this->wordpressPairingCode($website->site_key, $result['pairing_token']),
                'site_key' => $website->site_key,
                'pairing_token' => $result['pairing_token'],
                'pairing_expires_at' => $website->pairing_token_expires_at?->toIso8601String(),
            ]);
        }

        return $redirect;
    }

    /**
     * Reveal current rotated WordPress passwords for a website.
     * Strictly limited to Server Super Admin, Server Admin, and the owning Company Admin (Master Admin),
     * and requires re-verification of the admin's own current ShieldPax account password.
     */
    public function revealWpPasswords(Request $request, Website $website): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($website->isWordPressFamily() && $actor->canRevealWpPasswordsFor($website), 403, 'Only Server Super Admin, Server Admin, or the owning Company Admin can view WordPress passwords.');

        $validated = $request->validate([
            'current_password' => ['required', 'string', 'max:190'],
            'sync_live' => ['sometimes', 'boolean'],
        ]);

        if (! Hash::check($validated['current_password'], $actor->password)) {
            $this->audit->log('security', 'website.wp_password_reveal_failed', "Failed current-password check while attempting to view WP passwords on {$website->name}.", [
                'actor_id' => $actor->id,
                'website_id' => $website->id,
                'project_id' => $website->project_id,
            ], 'warning', 'failure', $request);

            $brandName = app(BrandingService::class)->platformName();
            $msg = "Your current {$brandName} password is incorrect.";

            return response()->json([
                'message' => $msg,
                'errors' => [
                    'current_password' => [$msg],
                ],
            ], 422);
        }

        $liveSync = null;
        if (! empty($validated['sync_live']) && $website->connection_status !== Website::STATUS_DISCONNECTED) {
            $liveSync = (bool) $this->connector->checkHealth($website, $actor, false)['ok'];
            $website->refresh();
        }

        $credentialsPayload = $this->buildWpPasswordStatusList($website);

        $this->audit->log('security', 'website.wp_password_revealed', "Opened the WordPress recovery vault for {$website->name} ({$actor->roleLabel()}).", [
            'actor_id' => $actor->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'metadata' => [
                'actor_role' => $actor->role,
                'stored_credentials_count' => collect($credentialsPayload)->where('has_password', true)->count(),
                'revealed_count' => collect($credentialsPayload)->whereNotNull('password')->count(),
            ],
        ], 'warning', 'success', $request);

        return response()->json([
            'status' => 'ok',
            'website_id' => $website->id,
            'plugin_version' => $website->plugin_version,
            'credentials' => $credentialsPayload,
            'live_sync' => $liveSync,
            'connection_status' => $website->connection_status,
            'revealed_at' => now()->toIso8601String(),
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Rotate a WordPress user's password and return updated vault metadata.
     */
    public function rotateWpPassword(Request $request, Website $website): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($website->isWordPressFamily() && $actor->canRevealWpPasswordsFor($website), 403, 'Only Server Super Admin, Server Admin, or the owning Company Admin can rotate WordPress passwords.');

        $validated = $request->validate([
            'current_password' => ['required', 'string', 'max:190'],
            'wp_user_id' => ['required', 'integer', 'min:1'],
        ]);

        if (! Hash::check($validated['current_password'], $actor->password)) {
            $brandName = app(BrandingService::class)->platformName();
            $msg = "Your current {$brandName} password is incorrect.";

            return response()->json([
                'message' => $msg,
                'errors' => [
                    'current_password' => [$msg],
                ],
            ], 422);
        }

        $result = $this->connector->rotateRemoteWpPassword($website, (int) $validated['wp_user_id'], $actor);

        if (! $result['ok']) {
            return response()->json([
                'message' => $result['message'],
            ], 422);
        }

        /** @var WebsiteWpCredential $cred */
        $cred = $result['credential'];

        $this->audit->log('security', 'website.wp_password_rotated_manual', "Manually rotated WordPress password for @{$cred->wp_user_login} on {$website->name}.", [
            'actor_id' => $actor->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'metadata' => [
                'wp_user_id' => $cred->wp_user_id,
                'wp_user_login' => $cred->wp_user_login,
            ],
        ], 'warning', 'success', $request);

        try {
            $supportEmail = trim((string) \App\Models\SystemSetting::getValue('support_email', ''));
            $recipient = ($supportEmail !== '' && filter_var($supportEmail, FILTER_VALIDATE_EMAIL))
                ? $supportEmail
                : $actor->email;
            app(\App\Services\EmailTemplateService::class)->send('wp_password_rotated', $recipient, [
                'admin_name' => $recipient === $actor->email ? $actor->name : 'Security Team',
                'website_name' => $website->name,
                'website_url' => $website->url,
                'wp_user_login' => (string) $cred->wp_user_login,
                'wp_role' => (string) ($cred->wp_role ?: 'administrator'),
                'rotation_reason' => "manual_rotation_by_{$actor->email}",
                'rotated_at' => now()->toDayDateTimeString(),
                'action_url' => rtrim((string) config('app.url'), '/')."/websites/{$website->id}",
            ]);
        } catch (\Throwable) {
            // Non-blocking rotation notice
        }

        return response()->json([
            'status' => 'rotated',
            'message' => $result['message'],
            'plugin_version' => $website->plugin_version,
            'credentials' => $this->buildWpPasswordStatusList($website),
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Merge synced WordPress users with their locally usable, last synced passwords.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildWpPasswordStatusList(Website $website): array
    {
        $storedById = $website->wpCredentials()
            ->orderByDesc('rotated_at')
            ->get()
            ->keyBy('wp_user_id');

        $rows = [];
        $seen = [];

        foreach ((is_array($website->wp_users) ? $website->wp_users : []) as $wpUser) {
            if (! is_array($wpUser) || empty($wpUser['id'])) {
                continue;
            }
            $uid = (int) $wpUser['id'];
            $seen[$uid] = true;
            /** @var WebsiteWpCredential|null $cred */
            $cred = $storedById->get($uid);

            $rows[] = [
                'wp_user_id' => $uid,
                'wp_user_login' => (string) ($wpUser['user_login'] ?? $cred?->wp_user_login ?? ''),
                'wp_user_email' => (string) ($wpUser['user_email'] ?? $cred?->wp_user_email ?? ''),
                'display_name' => (string) ($wpUser['display_name'] ?? $wpUser['user_login'] ?? ''),
                'wp_role' => (string) ($wpUser['wp_role'] ?? $cred?->wp_role ?? 'subscriber'),
                'is_default' => $website->default_wp_user_id === $uid,
                'has_password' => $cred !== null,
                'rotation_reason' => $cred?->rotation_reason,
                'rotated_at' => $cred?->rotated_at?->toIso8601String(),
                ...$this->recoveryPassword($website, $cred, $wpUser),
            ];
        }

        // Include any stored credentials whose WP user wasn't in the latest wp_users snapshot yet
        foreach ($storedById as $uid => $cred) {
            if (isset($seen[(int) $uid])) {
                continue;
            }
            $rows[] = [
                'wp_user_id' => (int) $cred->wp_user_id,
                'wp_user_login' => $cred->wp_user_login,
                'wp_user_email' => $cred->wp_user_email ?? '',
                'display_name' => $cred->wp_user_login,
                'wp_role' => $cred->wp_role ?? '',
                'is_default' => $website->default_wp_user_id === (int) $cred->wp_user_id,
                'has_password' => true,
                'rotation_reason' => $cred->rotation_reason,
                'rotated_at' => $cred->rotated_at?->toIso8601String(),
                ...$this->recoveryPassword($website, $cred),
            ];
        }

        return $rows;
    }

    private function recoveryPassword(Website $website, ?WebsiteWpCredential $credential, array $wpUser = []): array
    {
        $unavailable = ['password' => null, 'login_url' => null, 'login_state' => 'unavailable'];
        if ($credential === null || ! empty($wpUser['is_shieldpass_managed'])
            || (isset($wpUser['user_login']) && $wpUser['user_login'] !== $credential->wp_user_login)) {
            return $unavailable;
        }

        $state = $credential->password_login_state;
        if ($state === null && $credential->rotation_reason === 'manual_rotation'
            && ($wpUser['is_shieldpass_managed'] ?? null) === false) {
            $state = 'legacy';
        }
        if (! in_array($state, ['recovery', 'legacy'], true)) {
            return $unavailable;
        }

        try {
            $password = $credential->password_encrypted;
        } catch (DecryptException) {
            return $unavailable;
        }
        if (! is_string($password) || $password === '') {
            return $unavailable;
        }

        return [
            'password' => $password,
            'login_url' => rtrim($website->url, '/').'/wp-login.php'.($state === 'recovery' ? '?shieldpax_recovery=1' : ''),
            'login_state' => $state,
        ];
    }

    /**
     * Dedicated endpoint to update Shopify / Laravel / Magento platform configuration & encrypted API tokens.
     */
    public function updatePlatformConfig(Request $request, Website $website): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless(
            $actor->hasPermission('websites.manage')
            && $actor->canAccessCompany($website->company_id)
            && $actor->canAccessBranch($website->branch_id, $website->company_id),
            403
        );

        $validated = $request->validate([
            'admin_path' => ['nullable', 'string', 'max:120'],
            'shopify_shop_domain' => ['nullable', 'string', 'max:255'],
            'shopify_store_handle' => ['nullable', 'string', 'max:120'],
            'shopify_api_version' => ['nullable', 'string', 'max:32'],
            'shopify_auth_mode' => ['nullable', Rule::in([Website::SHOPIFY_AUTH_ADMIN_API, Website::SHOPIFY_AUTH_MULTIPASS, Website::SHOPIFY_AUTH_PORTAL_ONLY])],
            'shopify_admin_api_token' => ['nullable', 'string', 'max:500'],
            'clear_shopify_admin_api_token' => ['sometimes', 'boolean'],
            'shopify_multipass_secret' => ['nullable', 'string', 'max:500'],
            'clear_shopify_multipass_secret' => ['sometimes', 'boolean'],
            'shopify_collaborator_code' => ['nullable', 'string', 'max:32'],
            'connector_mode' => ['nullable', Rule::in([Website::CONNECTOR_MODE_SIGNED, Website::CONNECTOR_MODE_REST_API, Website::CONNECTOR_MODE_PORTAL_ONLY])],
            'laravel_auth_guard' => ['nullable', 'string', 'max:64'],
            'laravel_user_model' => ['nullable', 'string', 'max:190'],
            'magento_admin_frontname' => ['nullable', 'string', 'max:120'],
            'magento_edition' => ['nullable', 'string', 'max:64'],
            'magento_rest_api_token' => ['nullable', 'string', 'max:500'],
            'clear_magento_rest_api_token' => ['sometimes', 'boolean'],
        ]);

        $attrs = $this->buildPlatformIntegrationAttributes($website->platform_type, $validated, $website);
        if (! empty($validated['admin_path'])) {
            $attrs['admin_path'] = trim((string) $validated['admin_path']);
        }
        $website->update($attrs);

        $this->audit->log('website', 'website.platform_config_updated', "Updated {$website->platformLabel()} integration configuration for {$website->name}.", [
            'actor_id' => $actor->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'source' => $website->logSource(),
        ], 'info', 'success', $request);

        return back()->with('success', "{$website->platformLabel()} integration configuration saved.");
    }

    /**
     * Build non-secret platform_config and encrypted platform_credentials arrays cleanly,
     * preserving existing secrets unless explicitly replaced or cleared.
     *
     * @param  array<string, mixed>  $validated
     * @return array{platform_config: array<string, mixed>|null, platform_credentials: array<string, mixed>|null}
     */
    private function buildPlatformIntegrationAttributes(string $platformType, array $validated, ?Website $existing): array
    {
        $cfg = is_array($existing?->platform_config) ? $existing->platform_config : [];
        try {
            $creds = is_array($existing?->platform_credentials) ? $existing->platform_credentials : [];
        } catch (\Throwable) {
            $creds = [];
        }

        if ($platformType === Website::PLATFORM_SHOPIFY) {
            if (array_key_exists('shopify_shop_domain', $validated)) {
                $raw = trim((string) ($validated['shopify_shop_domain'] ?? ''));
                $host = $raw !== '' ? (parse_url(str_contains($raw, '://') ? $raw : 'https://'.$raw, PHP_URL_HOST) ?: $raw) : '';
                $cfg['shop_domain'] = strtolower((string) $host);
            }
            if (array_key_exists('shopify_store_handle', $validated)) {
                $cfg['store_handle'] = strtolower(preg_replace('/[^a-z0-9-]/i', '', trim((string) ($validated['shopify_store_handle'] ?? ''))) ?: '');
            }
            if (array_key_exists('shopify_api_version', $validated)) {
                $cfg['api_version'] = trim((string) ($validated['shopify_api_version'] ?? '')) ?: '2025-01';
            } elseif (empty($cfg['api_version'])) {
                $cfg['api_version'] = '2025-01';
            }
            if (array_key_exists('shopify_auth_mode', $validated) && ! empty($validated['shopify_auth_mode'])) {
                $cfg['auth_mode'] = (string) $validated['shopify_auth_mode'];
            } elseif (empty($cfg['auth_mode'])) {
                $cfg['auth_mode'] = Website::SHOPIFY_AUTH_ADMIN_API;
            }
            if (array_key_exists('shopify_collaborator_code', $validated)) {
                $cfg['collaborator_code'] = trim((string) ($validated['shopify_collaborator_code'] ?? ''));
            }

            if (! empty($validated['clear_shopify_admin_api_token'])) {
                unset($creds['admin_api_token']);
            } elseif (! empty($validated['shopify_admin_api_token'])) {
                $creds['admin_api_token'] = trim((string) $validated['shopify_admin_api_token']);
            }

            if (! empty($validated['clear_shopify_multipass_secret'])) {
                unset($creds['multipass_secret']);
            } elseif (! empty($validated['shopify_multipass_secret'])) {
                $creds['multipass_secret'] = trim((string) $validated['shopify_multipass_secret']);
            }
        } elseif ($platformType === Website::PLATFORM_LARAVEL) {
            if (array_key_exists('connector_mode', $validated) && ! empty($validated['connector_mode'])) {
                $cfg['connector_mode'] = (string) $validated['connector_mode'];
            } elseif (empty($cfg['connector_mode'])) {
                $cfg['connector_mode'] = Website::CONNECTOR_MODE_SIGNED;
            }
            if (array_key_exists('laravel_auth_guard', $validated)) {
                $cfg['auth_guard'] = trim((string) ($validated['laravel_auth_guard'] ?? '')) ?: 'web';
            }
            if (array_key_exists('laravel_user_model', $validated)) {
                $cfg['user_model'] = trim((string) ($validated['laravel_user_model'] ?? '')) ?: 'App\\Models\\User';
            }
        } elseif ($platformType === Website::PLATFORM_MAGENTO) {
            if (array_key_exists('connector_mode', $validated) && ! empty($validated['connector_mode'])) {
                $cfg['connector_mode'] = (string) $validated['connector_mode'];
            } elseif (empty($cfg['connector_mode'])) {
                $cfg['connector_mode'] = Website::CONNECTOR_MODE_SIGNED;
            }
            if (array_key_exists('magento_admin_frontname', $validated)) {
                $cfg['admin_frontname'] = trim((string) ($validated['magento_admin_frontname'] ?? ''), '/') ?: 'admin';
            }
            if (array_key_exists('magento_edition', $validated)) {
                $cfg['edition'] = trim((string) ($validated['magento_edition'] ?? '')) ?: 'Magento Open Source';
            }
            if (! empty($validated['clear_magento_rest_api_token'])) {
                unset($creds['rest_api_token']);
            } elseif (! empty($validated['magento_rest_api_token'])) {
                $creds['rest_api_token'] = trim((string) $validated['magento_rest_api_token']);
            }
        }

        return [
            'platform_config' => $cfg !== [] ? $cfg : null,
            'platform_credentials' => $creds !== [] ? $creds : null,
        ];
    }
}
