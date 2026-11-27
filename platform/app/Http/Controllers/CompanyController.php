<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class CompanyController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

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

        return Inertia::render('Companies/Index', [
            'companies' => $companies,
            'canManageCompanies' => $canManage,
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->hasPermission('companies.manage') && $actor->hasGlobalCompanyScope(), 403);

        $createMasterAdmin = $request->boolean('create_master_admin', false);

        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50', 'unique:companies,code'],
            'status' => ['required', Rule::in(Company::STATUSES)],
            'contact_email' => ['nullable', 'email', 'max:190'],
            'website_url' => ['nullable', 'url', 'max:255'],
            'location' => ['nullable', 'string', 'max:150'],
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

        $code = ! empty($validated['code'])
            ? Str::upper(Str::slug($validated['code'], '-'))
            : Str::upper(Str::slug($validated['name'], '-')).'-'.random_int(10, 99);

        while (Company::query()->where('code', $code)->exists()) {
            $code = Str::upper(Str::slug($validated['name'], '-')).'-'.random_int(100, 999);
        }

        $company = DB::transaction(function () use ($validated, $code, $actor, $createMasterAdmin): Company {
            $company = Company::query()->create([
                'name' => trim($validated['name']),
                'code' => $code,
                'status' => $validated['status'],
                'registration_key' => 'oa_creg_'.bin2hex(random_bytes(24)),
                'contact_email' => $validated['contact_email'] ?? null,
                'website_url' => $validated['website_url'] ?? null,
                'location' => $validated['location'] ?? null,
                'max_branches' => isset($validated['max_branches']) && $validated['max_branches'] !== '' ? (int) $validated['max_branches'] : null,
                'max_websites' => isset($validated['max_websites']) && $validated['max_websites'] !== '' ? (int) $validated['max_websites'] : null,
                'max_users' => isset($validated['max_users']) && $validated['max_users'] !== '' ? (int) $validated['max_users'] : null,
                'notes' => $validated['notes'] ?? null,
                'suspended_at' => $validated['status'] === Company::STATUS_SUSPENDED ? now() : null,
                'created_by' => $actor->id,
            ]);

            if ($createMasterAdmin) {
                User::query()->create([
                    'name' => trim($validated['master_admin_name']),
                    'email' => strtolower(trim($validated['master_admin_email'])),
                    'password' => $validated['master_admin_password'],
                    'role' => User::ROLE_MASTER_ADMIN,
                    'company_id' => $company->id,
                    'branch_id' => null,
                    'is_active' => true,
                ]);
            }

            return $company;
        });

        $this->audit->log('company', 'company.created', "Created company {$company->name} ({$company->code}).", [
            'actor_id' => $actor->id,
            'company_id' => $company->id,
            'metadata' => ['master_admin_provisioned' => $createMasterAdmin],
        ], 'info', 'success', $request);

        $msg = "Company '{$company->name}' ({$company->code}) created with its own isolated workspace & WordPress Auto-Connect API key.";
        if ($createMasterAdmin) {
            $msg .= ' Initial Master Admin account was also provisioned.';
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
            'code' => ['required', 'string', 'max:50', Rule::unique('companies', 'code')->ignore($company->id)],
            'status' => ['required', Rule::in(Company::STATUSES)],
            'contact_email' => ['nullable', 'email', 'max:190'],
            'website_url' => ['nullable', 'url', 'max:255'],
            'location' => ['nullable', 'string', 'max:150'],
            'max_branches' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'max_websites' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'max_users' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $wasActive = $company->isActive();
        $nextStatus = $validated['status'];

        $company->update([
            'name' => trim($validated['name']),
            'code' => Str::upper(Str::slug($validated['code'], '-')),
            'status' => $nextStatus,
            'contact_email' => $validated['contact_email'] ?? null,
            'website_url' => $validated['website_url'] ?? null,
            'location' => $validated['location'] ?? null,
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
            'registration_key' => 'oa_creg_'.bin2hex(random_bytes(24)),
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

        $branchesCount = $company->branches()->count();
        $usersCount = $company->users()->count();
        $projectsCount = $company->projects()->count();
        $websitesCount = $company->websites()->count();

        if ($branchesCount > 0 || $usersCount > 0 || $projectsCount > 0 || $websitesCount > 0) {
            return back()->with(
                'error',
                "Cannot delete company '{$company->name}' while it still has {$branchesCount} branch(es), {$usersCount} user(s), {$projectsCount} project(s), and {$websitesCount} website(s). Reassign or remove them first."
            );
        }

        $name = $company->name;
        $code = $company->code;
        $company->delete();

        $this->audit->log('company', 'company.deleted', "Deleted empty company {$name} ({$code}).", [
            'actor_id' => $actor->id,
        ], 'warning', 'success', $request);

        return back()->with('success', "Company '{$name}' deleted.");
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
