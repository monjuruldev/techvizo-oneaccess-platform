<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Project;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsitePermission;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class CsvImportService
{
    public const RESOURCES = [
        'companies',
        'branches',
        'users',
        'employees',
        'projects',
        'websites',
        'permissions',
        'roles',
    ];

    public const MAX_ROWS = 2000;

    public function __construct(
        private readonly SigningService $signer,
        private readonly AuditLogger $audit,
    ) {}

    public function isValidResource(string $resource): bool
    {
        return in_array($resource, self::RESOURCES, true);
    }

    public function authorize(User $actor, string $resource): void
    {
        if (! $this->isValidResource($resource)) {
            abort(404, 'Unknown CSV import resource.');
        }

        match ($resource) {
            'companies' => abort_unless($actor->hasPermission('companies.manage') && $actor->hasGlobalCompanyScope(), 403),
            'branches' => abort_unless($actor->hasPermission('branches.manage') && $actor->hasGlobalBranchScope(), 403),
            'users', 'employees' => $this->authorizeUsersImport($actor),
            'projects' => abort_unless($actor->hasPermission('projects.manage'), 403),
            'websites' => abort_unless($actor->hasPermission('websites.manage'), 403),
            'permissions' => abort_unless($actor->hasPermission('permissions.manage'), 403),
            'roles' => abort_unless($actor->isSuperAdmin(), 403),
        };
    }

    private function authorizeUsersImport(User $actor): void
    {
        abort_unless($actor->hasPermission('employees.manage'), 403);

        if ($actor->isSuperAdmin() && SystemSetting::getBool('block_user_mgmt_super_admin', true)) {
            abort(403, 'User creation & editing is blocked for Super Administrators by Server Security Policy.');
        }

        if ($actor->role === User::ROLE_ADMIN && SystemSetting::getBool('block_user_mgmt_admin', true)) {
            abort(403, 'User creation & editing is blocked for Administrators by Server Security Policy.');
        }
    }

    /**
     * Build a downloadable RFC-4180 demo CSV template for the requested resource.
     */
    public function buildDemoCsv(string $resource): string
    {
        $spec = $this->templateSpec($resource);
        $fh = fopen('php://temp', 'r+');
        if ($fh === false) {
            throw new \RuntimeException('Unable to open temporary stream for CSV template.');
        }

        fputcsv($fh, $spec['headers']);
        foreach ($spec['rows'] as $row) {
            fputcsv($fh, $row);
        }
        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);

        return is_string($csv) ? $csv : '';
    }

    /**
     * @return array{headers: array<int, string>, rows: array<int, array<int, string>>}
     */
    public function templateSpec(string $resource): array
    {
        return match ($resource) {
            'companies' => [
                'headers' => ['name', 'code', 'status', 'contact_email', 'website_url', 'country', 'region', 'location', 'max_branches', 'max_websites', 'max_users', 'notes'],
                'rows' => [
                    ['Acme Digital Holdings', 'ACME', 'active', 'ops@acme-digital.example.com', 'https://acme-digital.example.com', 'United Kingdom', 'Europe', 'London, UK', '10', '50', '100', 'Primary European agency tenant'],
                    ['Northstar Commerce Group', 'NORTHSTAR', 'active', 'admin@northstar.example.com', 'https://northstar.example.com', 'Canada', 'North America', 'Toronto, ON', '5', '25', '50', 'Retail WooCommerce division'],
                ],
            ],
            'branches' => [
                'headers' => ['name', 'code', 'company_code', 'status', 'country', 'region', 'location', 'contact_email', 'notes'],
                'rows' => [
                    ['London Engineering Desk', 'ACME-LON', 'ACME', 'active', 'United Kingdom', 'Europe', 'London, UK', 'london@acme-digital.example.com', 'EMEA delivery team'],
                    ['Austin Growth Hub', 'ACME-ATX', 'ACME', 'active', 'United States', 'North America', 'Austin, TX', 'austin@acme-digital.example.com', 'North America support desk'],
                ],
            ],
            'users' => [
                'headers' => ['name', 'email', 'role', 'company_code', 'branch_code', 'job_title', 'department', 'phone', 'password', 'status'],
                'rows' => [
                    ['Sarah Jenkins', 'sarah.jenkins@acme.example.com', 'master_admin', 'ACME', '', 'Operations Director', 'Executive', '+44-20-7946-0101', 'StrongPass#2026!', 'active'],
                    ['Marcus Vance', 'marcus.vance@acme.example.com', 'branch_admin', 'ACME', 'ACME-LON', 'Branch Lead', 'Engineering', '+44-20-7946-0102', 'StrongPass#2026!', 'active'],
                ],
            ],
            'employees' => [
                'headers' => ['name', 'email', 'company_code', 'branch_code', 'job_title', 'department', 'phone', 'password', 'status'],
                'rows' => [
                    ['Elena Rostova', 'elena.rostova@acme.example.com', 'ACME', 'ACME-LON', 'Senior WordPress Engineer', 'Web Engineering', '+44-20-7946-0201', 'StrongPass#2026!', 'active'],
                    ['Liam OConnor', 'liam.oconnor@acme.example.com', 'ACME', 'ACME-LON', 'Content & SEO Specialist', 'Growth', '+44-20-7946-0202', 'StrongPass#2026!', 'active'],
                ],
            ],
            'projects' => [
                'headers' => ['name', 'code', 'client_name', 'company_code', 'branch_code', 'tier_priority', 'status', 'description'],
                'rows' => [
                    ['Acme Flagship Storefront', 'ACME-SHOP', 'Acme Retail Ltd', 'ACME', 'ACME-LON', 'tier_1', 'active', 'High-availability WooCommerce production cluster'],
                    ['Northstar Marketing Portal', 'NSTAR-WEB', 'Northstar Inc', 'ACME', 'ACME-LON', 'tier_2', 'active', 'Corporate WordPress editorial & landing sites'],
                ],
            ],
            'websites' => [
                'headers' => ['name', 'url', 'company_code', 'branch_code', 'project_code', 'platform_type', 'environment', 'admin_path', 'is_active', 'notes'],
                'rows' => [
                    ['Acme Flagship Shop', 'https://shop.acme-digital.example.com', 'ACME', 'ACME-LON', 'ACME-SHOP', 'woocommerce', 'production', '/wp-admin/', '1', 'Primary production eCommerce store'],
                    ['Acme Editorial Blog', 'https://blog.acme-digital.example.com', 'ACME', 'ACME-LON', 'NSTAR-WEB', 'wordpress', 'staging', '/wp-admin/', '1', 'Staging editorial site'],
                ],
            ],
            'permissions' => [
                'headers' => ['employee_email', 'website_url', 'wp_role', 'wp_user_login', 'expires_at', 'notes'],
                'rows' => [
                    ['elena.rostova@acme.example.com', 'https://shop.acme-digital.example.com', 'administrator', 'wpadmin', '', 'Full technical maintenance access'],
                    ['liam.oconnor@acme.example.com', 'https://blog.acme-digital.example.com', 'editor', '', '2027-12-31 23:59:59', 'Editorial campaign window'],
                ],
            ],
            'roles' => [
                'headers' => ['slug', 'name', 'description', 'scope', 'hierarchy_level', 'permissions', 'is_active'],
                'rows' => [
                    ['qa_auditor', 'QA & Security Auditor', 'Read-only audit and website health checks within branch', 'branch', '35', 'websites.view_all|websites.health_check|activity_logs.view_all', '1'],
                    ['regional_director', 'Regional Director', 'Oversees projects and permissions across all company branches', 'all_branches', '70', 'branches.view|employees.view|projects.view|projects.manage|websites.view_all|permissions.manage', '1'],
                ],
            ],
            default => abort(404, 'Unknown CSV template resource.'),
        };
    }

    /**
     * Parse and import a CSV upload for the given resource under the actor's exact tenant/RBAC rules.
     *
     * @param  array<string, mixed>  $context
     * @return array{
     *   total_rows: int,
     *   created: int,
     *   updated: int,
     *   skipped: int,
     *   failed: int,
     *   failed_rows: array<int, array{row: int, identifier: string, message: string}>
     * }
     */
    public function import(User $actor, string $resource, UploadedFile $file, array $context = [], ?Request $request = null): array
    {
        $this->authorize($actor, $resource);

        $duplicateMode = ($context['duplicate_mode'] ?? 'skip') === 'update' ? 'update' : 'skip';
        $parsed = $this->parseCsvFile($file);
        $rows = $parsed['rows'];

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $failedRows = [];

        foreach ($rows as $rowEntry) {
            $lineNo = $rowEntry['line'];
            $row = $rowEntry['data'];

            try {
                $outcome = match ($resource) {
                    'companies' => $this->importCompanyRow($actor, $row, $duplicateMode),
                    'branches' => $this->importBranchRow($actor, $row, $duplicateMode, $context),
                    'users' => $this->importUserRow($actor, $row, $duplicateMode, false, $context),
                    'employees' => $this->importUserRow($actor, $row, $duplicateMode, true, $context),
                    'projects' => $this->importProjectRow($actor, $row, $duplicateMode, $context),
                    'websites' => $this->importWebsiteRow($actor, $row, $duplicateMode, $context),
                    'permissions' => $this->importPermissionRow($actor, $row, $duplicateMode),
                    'roles' => $this->importRoleRow($row, $duplicateMode),
                };

                if ($outcome === 'created') {
                    $created++;
                } elseif ($outcome === 'updated') {
                    $updated++;
                } else {
                    $skipped++;
                }
            } catch (HttpException $e) {
                $failedRows[] = [
                    'row' => $lineNo,
                    'identifier' => $this->guessIdentifier($row),
                    'message' => $e->getMessage() ?: 'Permission denied for this row.',
                ];
            } catch (\Throwable $e) {
                $failedRows[] = [
                    'row' => $lineNo,
                    'identifier' => $this->guessIdentifier($row),
                    'message' => $e->getMessage(),
                ];
            }
        }

        $total = count($rows);
        $failed = count($failedRows);

        $this->audit->log('system', "csv.import.{$resource}", "CSV import for {$resource}: {$created} created, {$updated} updated, {$skipped} skipped, {$failed} failed (of {$total} rows).", [
            'actor_id' => $actor->id,
            'company_id' => $actor->company_id,
            'branch_id' => $actor->branch_id,
            'metadata' => [
                'resource' => $resource,
                'duplicate_mode' => $duplicateMode,
                'total_rows' => $total,
                'created' => $created,
                'updated' => $updated,
                'skipped' => $skipped,
                'failed' => $failed,
            ],
        ], $failed > 0 ? 'warning' : 'info', 'success', $request);

        return [
            'total_rows' => $total,
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'failed' => $failed,
            'failed_rows' => array_slice($failedRows, 0, 100),
        ];
    }

    /**
     * @return array{headers: array<int, string>, rows: array<int, array{line: int, data: array<string, string>}>}
     */
    private function parseCsvFile(UploadedFile $file): array
    {
        $realPath = $file->getRealPath();
        if (! $realPath || ! is_readable($realPath)) {
            throw new \InvalidArgumentException('Uploaded CSV file could not be read.');
        }

        $handle = fopen($realPath, 'rb');
        if ($handle === false) {
            throw new \InvalidArgumentException('Unable to open uploaded CSV file.');
        }

        try {
            $rawHeader = fgetcsv($handle, 0, ',', '"', '\\');
            if (! is_array($rawHeader) || $rawHeader === []) {
                throw new \InvalidArgumentException('CSV file is empty or missing a header row.');
            }

            $headers = [];
            foreach ($rawHeader as $idx => $col) {
                $clean = (string) $col;
                if ($idx === 0) {
                    $clean = preg_replace('/^\xEF\xBB\xBF/', '', $clean) ?? $clean;
                }
                $normalized = Str::snake(strtolower(trim(preg_replace('/[^a-zA-Z0-9_ ]+/', '_', $clean) ?? $clean)));
                $headers[] = trim($normalized, '_');
            }

            if (array_filter($headers) === []) {
                throw new \InvalidArgumentException('CSV header row contains no valid column names.');
            }

            $rows = [];
            $lineNo = 1;
            while (($rawRow = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
                $lineNo++;
                if (! is_array($rawRow)) {
                    continue;
                }
                // Skip completely blank lines
                if (count($rawRow) === 1 && trim((string) ($rawRow[0] ?? '')) === '') {
                    continue;
                }
                if (count(array_filter($rawRow, fn ($v) => trim((string) $v) !== '')) === 0) {
                    continue;
                }

                $assoc = [];
                foreach ($headers as $i => $key) {
                    if ($key !== '') {
                        $assoc[$key] = trim((string) ($rawRow[$i] ?? ''));
                    }
                }
                $rows[] = [
                    'line' => $lineNo,
                    'data' => $assoc,
                ];

                if (count($rows) > self::MAX_ROWS) {
                    throw new \InvalidArgumentException('CSV upload exceeds maximum batch size of '.self::MAX_ROWS.' data rows.');
                }
            }

            if ($rows === []) {
                throw new \InvalidArgumentException('CSV file contains headers only — add at least one data row.');
            }

            return [
                'headers' => $headers,
                'rows' => $rows,
            ];
        } finally {
            fclose($handle);
        }
    }

    private function guessIdentifier(array $row): string
    {
        foreach (['email', 'employee_email', 'url', 'website_url', 'code', 'slug', 'name'] as $key) {
            if (! empty($row[$key])) {
                return (string) $row[$key];
            }
        }

        return 'Row';
    }

    private function parseNullableInt(string $value): ?int
    {
        if ($value === '') {
            return null;
        }
        if (! is_numeric($value)) {
            throw new \InvalidArgumentException("Invalid integer value '{$value}'.");
        }
        $num = (int) $value;

        return $num > 0 ? $num : null;
    }

    private function parseBoolean(string $value, bool $default = true): bool
    {
        if ($value === '') {
            return $default;
        }
        $lower = strtolower(trim($value));
        if (in_array($lower, ['1', 'true', 'yes', 'y', 'active', 'enabled', 'on'], true)) {
            return true;
        }
        if (in_array($lower, ['0', 'false', 'no', 'n', 'inactive', 'suspended', 'disabled', 'off'], true)) {
            return false;
        }

        return $default;
    }

    private function importCompanyRow(User $actor, array $row, string $duplicateMode): string
    {
        $name = $row['name'] ?? '';
        if ($name === '') {
            throw new \InvalidArgumentException('Missing required column: name.');
        }

        $code = ! empty($row['code'])
            ? Str::upper(Str::slug($row['code'], '-'))
            : Str::upper(Str::slug($name, '-'));
        if ($code === '') {
            $code = 'COMP-'.random_int(100, 999);
        }

        $status = strtolower($row['status'] ?? Company::STATUS_ACTIVE) ?: Company::STATUS_ACTIVE;
        if (! in_array($status, Company::STATUSES, true)) {
            throw new \InvalidArgumentException("Invalid company status '{$status}' (use active or suspended).");
        }

        $email = $row['contact_email'] ?? '';
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException("Invalid contact_email '{$email}'.");
        }

        $websiteUrl = $row['website_url'] ?? '';
        if ($websiteUrl !== '' && ! filter_var($websiteUrl, FILTER_VALIDATE_URL)) {
            throw new \InvalidArgumentException("Invalid website_url '{$websiteUrl}'.");
        }

        $existing = Company::query()->where('code', $code)->first();
        if ($existing) {
            if ($duplicateMode === 'skip') {
                return 'skipped';
            }

            $existing->update([
                'name' => mb_substr($name, 0, 150),
                'status' => $status,
                'suspended_at' => $status === Company::STATUS_SUSPENDED ? ($existing->suspended_at ?? now()) : null,
                'contact_email' => $email !== '' ? $email : $existing->contact_email,
                'website_url' => $websiteUrl !== '' ? $websiteUrl : $existing->website_url,
                'country' => ($row['country'] ?? '') !== '' ? mb_substr($row['country'], 0, 120) : $existing->country,
                'region' => ($row['region'] ?? '') !== '' ? mb_substr($row['region'], 0, 120) : $existing->region,
                'location' => ($row['location'] ?? '') !== '' ? mb_substr($row['location'], 0, 150) : $existing->location,
                'max_branches' => array_key_exists('max_branches', $row) && $row['max_branches'] !== '' ? $this->parseNullableInt($row['max_branches']) : $existing->max_branches,
                'max_websites' => array_key_exists('max_websites', $row) && $row['max_websites'] !== '' ? $this->parseNullableInt($row['max_websites']) : $existing->max_websites,
                'max_users' => array_key_exists('max_users', $row) && $row['max_users'] !== '' ? $this->parseNullableInt($row['max_users']) : $existing->max_users,
                'notes' => ($row['notes'] ?? '') !== '' ? mb_substr($row['notes'], 0, 2000) : $existing->notes,
            ]);

            return 'updated';
        }

        Company::query()->create([
            'name' => mb_substr($name, 0, 150),
            'code' => mb_substr($code, 0, 40),
            'status' => $status,
            'suspended_at' => $status === Company::STATUS_SUSPENDED ? now() : null,
            'contact_email' => $email !== '' ? $email : null,
            'website_url' => $websiteUrl !== '' ? $websiteUrl : null,
            'country' => ($row['country'] ?? '') !== '' ? mb_substr($row['country'], 0, 120) : null,
            'region' => ($row['region'] ?? '') !== '' ? mb_substr($row['region'], 0, 120) : null,
            'location' => ($row['location'] ?? '') !== '' ? mb_substr($row['location'], 0, 150) : null,
            'registration_key' => 'oa_creg_'.bin2hex(random_bytes(24)),
            'max_branches' => $this->parseNullableInt($row['max_branches'] ?? ''),
            'max_websites' => $this->parseNullableInt($row['max_websites'] ?? ''),
            'max_users' => $this->parseNullableInt($row['max_users'] ?? ''),
            'notes' => ($row['notes'] ?? '') !== '' ? mb_substr($row['notes'], 0, 2000) : null,
            'created_by' => $actor->id,
        ]);

        return 'created';
    }

    private function resolveCompanyFromRow(User $actor, array $row, array $context = []): ?Company
    {
        if (! $actor->hasGlobalCompanyScope()) {
            return $actor->company_id ? Company::query()->findOrFail($actor->company_id) : null;
        }

        $companyCode = Str::upper(trim((string) ($row['company_code'] ?? $row['company'] ?? '')));
        if ($companyCode !== '') {
            $company = Company::query()
                ->whereRaw('UPPER(code) = ?', [$companyCode])
                ->orWhereRaw('LOWER(name) = ?', [strtolower($companyCode)])
                ->first();

            if (! $company) {
                throw new \InvalidArgumentException("Company '{$companyCode}' was not found.");
            }

            return $company;
        }

        if (! empty($context['default_company_id'])) {
            return Company::query()->find((int) $context['default_company_id']);
        }

        return null;
    }

    private function resolveBranchFromRow(User $actor, array $row, ?Company $company, array $context = []): ?Branch
    {
        if ($actor->isBranchScoped()) {
            return $actor->branch_id ? Branch::query()->findOrFail($actor->branch_id) : null;
        }

        $branchCode = Str::upper(trim((string) ($row['branch_code'] ?? $row['branch'] ?? '')));
        if ($branchCode !== '') {
            $q = Branch::query();
            if ($company) {
                $q->where('company_id', $company->id);
            }
            $branch = $q->where(function ($sub) use ($branchCode): void {
                $sub->whereRaw('UPPER(code) = ?', [$branchCode])
                    ->orWhereRaw('LOWER(name) = ?', [strtolower($branchCode)]);
            })->first();

            if (! $branch) {
                throw new \InvalidArgumentException("Branch '{$branchCode}' was not found".($company ? " in company {$company->code}" : '').'.');
            }

            if (! $actor->canAccessBranch($branch->id, $branch->company_id)) {
                throw new HttpException(403, "Cannot access branch '{$branch->code}'.");
            }

            return $branch;
        }

        if (! empty($context['default_branch_id'])) {
            $branch = Branch::query()->find((int) $context['default_branch_id']);
            if ($branch && (! $company || $branch->company_id === $company->id)) {
                return $branch;
            }
        }

        return null;
    }

    private function importBranchRow(User $actor, array $row, string $duplicateMode, array $context): string
    {
        $name = $row['name'] ?? '';
        if ($name === '') {
            throw new \InvalidArgumentException('Missing required column: name.');
        }

        $company = $this->resolveCompanyFromRow($actor, $row, $context);
        $code = ! empty($row['code'])
            ? Str::upper(Str::slug($row['code'], '-'))
            : Str::upper(Str::slug($name, '-'));
        if ($code === '') {
            $code = 'BR-'.random_int(100, 999);
        }

        $status = strtolower($row['status'] ?? Branch::STATUS_ACTIVE) ?: Branch::STATUS_ACTIVE;
        if (! in_array($status, [Branch::STATUS_ACTIVE, Branch::STATUS_INACTIVE], true)) {
            throw new \InvalidArgumentException("Invalid branch status '{$status}' (use active or inactive).");
        }

        $email = $row['contact_email'] ?? '';
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException("Invalid contact_email '{$email}'.");
        }

        $existing = Branch::query()->where('code', $code)->first();
        if ($existing) {
            if (! $actor->canAccessCompany($existing->company_id)) {
                throw new HttpException(403, "Branch '{$code}' belongs to another company.");
            }
            if ($duplicateMode === 'skip') {
                return 'skipped';
            }

            $existing->update([
                'name' => mb_substr($name, 0, 150),
                'status' => $status,
                'country' => ($row['country'] ?? '') !== '' ? mb_substr($row['country'], 0, 120) : $existing->country,
                'region' => ($row['region'] ?? '') !== '' ? mb_substr($row['region'], 0, 120) : $existing->region,
                'location' => ($row['location'] ?? '') !== '' ? mb_substr($row['location'], 0, 150) : $existing->location,
                'contact_email' => $email !== '' ? $email : $existing->contact_email,
                'notes' => ($row['notes'] ?? '') !== '' ? mb_substr($row['notes'], 0, 2000) : $existing->notes,
            ]);

            return 'updated';
        }

        if ($company && ! $company->canAddBranch()) {
            throw new \InvalidArgumentException("Company '{$company->name}' has reached its max_branches limit ({$company->max_branches}).");
        }

        Branch::query()->create([
            'company_id' => $company?->id,
            'name' => mb_substr($name, 0, 150),
            'code' => mb_substr($code, 0, 40),
            'status' => $status,
            'country' => ($row['country'] ?? '') !== '' ? mb_substr($row['country'], 0, 120) : null,
            'region' => ($row['region'] ?? '') !== '' ? mb_substr($row['region'], 0, 120) : null,
            'location' => ($row['location'] ?? '') !== '' ? mb_substr($row['location'], 0, 150) : null,
            'contact_email' => $email !== '' ? $email : null,
            'registration_key' => 'oa_breg_'.bin2hex(random_bytes(24)),
            'notes' => ($row['notes'] ?? '') !== '' ? mb_substr($row['notes'], 0, 2000) : null,
            'created_by' => $actor->id,
        ]);

        return 'created';
    }

    private function importUserRow(User $actor, array $row, string $duplicateMode, bool $forceEmployeeRole, array $context): string
    {
        $name = $row['name'] ?? '';
        $email = strtolower(trim((string) ($row['email'] ?? '')));
        if ($name === '' || $email === '') {
            throw new \InvalidArgumentException('Missing required columns: name and email.');
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException("Invalid email address '{$email}'.");
        }

        $assignableSlugs = array_keys(Role::assignableMapFor($actor));
        if (in_array(User::ROLE_TEAM_LEAD, $assignableSlugs, true)) {
            $assignableSlugs[] = User::ROLE_PROJECT_MANAGER;
        }
        if (in_array(User::ROLE_EMPLOYEE, $assignableSlugs, true)) {
            $assignableSlugs[] = User::ROLE_DEVELOPER;
        }

        $roleSlug = $forceEmployeeRole
            ? User::ROLE_EMPLOYEE
            : strtolower(trim((string) ($row['role'] ?? User::ROLE_EMPLOYEE)));
        $canonicalRole = Role::canonicalSlug($roleSlug);

        if (! in_array($roleSlug, $assignableSlugs, true) && ! in_array($canonicalRole, $assignableSlugs, true)) {
            throw new \InvalidArgumentException("Role '{$roleSlug}' is invalid or outside your assignable hierarchy.");
        }

        $roleModel = Role::findBySlug($canonicalRole);
        $targetScope = $roleModel?->scope ?? Role::SCOPE_BRANCH;

        $company = $this->resolveCompanyFromRow($actor, $row, $context);
        $branch = $this->resolveBranchFromRow($actor, $row, $company, $context);

        if ($targetScope === Role::SCOPE_SERVER) {
            $companyId = null;
            $branchId = null;
        } elseif ($targetScope === Role::SCOPE_ALL_BRANCHES) {
            if (! $company) {
                throw new \InvalidArgumentException("Role '{$canonicalRole}' requires a valid company_code.");
            }
            $companyId = $company->id;
            $branchId = null;
        } else {
            if (! $branch) {
                throw new \InvalidArgumentException("Role '{$canonicalRole}' requires a valid branch_code.");
            }
            $branchId = $branch->id;
            $companyId = $branch->company_id ?? $company?->id;
        }

        $isActive = $this->parseBoolean($row['status'] ?? ($row['is_active'] ?? 'active'), true);

        $existing = User::query()->where('email', $email)->first();
        if ($existing) {
            if (! $actor->canAccessCompany($existing->company_id) || ! $actor->canAccessBranch($existing->branch_id, $existing->company_id)) {
                throw new HttpException(403, "User '{$email}' belongs to another company or branch.");
            }
            if ($existing->isSuperAdmin() && ! $actor->isSuperAdmin()) {
                throw new HttpException(403, 'Only Super Administrators can modify a Super Admin user.');
            }
            if (! $actor->isSuperAdmin() && $existing->id !== $actor->id && $existing->roleHierarchyLevel() > $actor->roleHierarchyLevel()) {
                throw new HttpException(403, "Cannot modify '{$email}' (higher role hierarchy).");
            }
            if ($duplicateMode === 'skip') {
                return 'skipped';
            }

            $existing->update([
                'name' => mb_substr($name, 0, 150),
                'role' => $canonicalRole,
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'job_title' => ($row['job_title'] ?? '') !== '' ? mb_substr($row['job_title'], 0, 120) : $existing->job_title,
                'department' => ($row['department'] ?? '') !== '' ? mb_substr($row['department'], 0, 120) : $existing->department,
                'phone' => ($row['phone'] ?? '') !== '' ? mb_substr($row['phone'], 0, 40) : $existing->phone,
                'is_active' => $existing->id === $actor->id ? true : $isActive,
            ]);

            if (! empty($row['password'])) {
                $existing->forceFill(['password' => Hash::make((string) $row['password'])])->save();
            }

            return 'updated';
        }

        if ($companyId !== null) {
            $coModel = Company::query()->find($companyId);
            if ($coModel && ! $coModel->canAddUser()) {
                throw new \InvalidArgumentException("Company '{$coModel->name}' has reached its max_users limit ({$coModel->max_users}).");
            }
        }

        $plainPassword = ! empty($row['password'])
            ? (string) $row['password']
            : Str::password(16);

        User::query()->create([
            'name' => mb_substr($name, 0, 150),
            'email' => $email,
            'role' => $canonicalRole,
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'job_title' => ($row['job_title'] ?? '') !== '' ? mb_substr($row['job_title'], 0, 120) : null,
            'department' => ($row['department'] ?? '') !== '' ? mb_substr($row['department'], 0, 120) : null,
            'phone' => ($row['phone'] ?? '') !== '' ? mb_substr($row['phone'], 0, 40) : null,
            'password' => $plainPassword,
            'is_active' => $isActive,
            'deactivated_at' => $isActive ? null : now(),
        ]);

        return 'created';
    }

    private function importProjectRow(User $actor, array $row, string $duplicateMode, array $context): string
    {
        $name = $row['name'] ?? '';
        $clientName = $row['client_name'] ?? '';
        if ($name === '' || $clientName === '') {
            throw new \InvalidArgumentException('Missing required columns: name and client_name.');
        }

        $company = $this->resolveCompanyFromRow($actor, $row, $context);
        $branch = $this->resolveBranchFromRow($actor, $row, $company, $context);
        $companyId = $actor->hasGlobalCompanyScope()
            ? ($branch?->company_id ?? $company?->id)
            : $actor->company_id;
        $branchId = $actor->isBranchScoped() ? $actor->branch_id : $branch?->id;

        $code = ! empty($row['code'])
            ? Str::upper(Str::slug($row['code'], '-'))
            : Str::upper(Str::slug($name, '-')).'-'.random_int(100, 999);

        $tier = strtolower(trim((string) ($row['tier_priority'] ?? Project::TIER_3))) ?: Project::TIER_3;
        if (! in_array($tier, Project::TIERS, true)) {
            throw new \InvalidArgumentException("Invalid tier_priority '{$tier}'.");
        }

        $status = strtolower(trim((string) ($row['status'] ?? Project::STATUS_ACTIVE))) ?: Project::STATUS_ACTIVE;
        if (! in_array($status, [Project::STATUS_ACTIVE, Project::STATUS_ON_HOLD, Project::STATUS_ARCHIVED], true)) {
            throw new \InvalidArgumentException("Invalid project status '{$status}'.");
        }

        $existing = Project::query()->where('code', $code)->first();
        if ($existing) {
            if (! $actor->canAccessCompany($existing->company_id) || ! $actor->canAccessBranch($existing->branch_id, $existing->company_id)) {
                throw new HttpException(403, "Project '{$code}' belongs to another company or branch.");
            }
            if ($duplicateMode === 'skip') {
                return 'skipped';
            }

            $existing->update([
                'company_id' => $companyId ?? $existing->company_id,
                'branch_id' => $branchId ?? $existing->branch_id,
                'name' => mb_substr($name, 0, 150),
                'client_name' => mb_substr($clientName, 0, 150),
                'tier_priority' => $tier,
                'status' => $status,
                'description' => ($row['description'] ?? '') !== '' ? mb_substr($row['description'], 0, 2000) : $existing->description,
            ]);

            return 'updated';
        }

        Project::query()->create([
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'name' => mb_substr($name, 0, 150),
            'code' => mb_substr($code, 0, 50),
            'client_name' => mb_substr($clientName, 0, 150),
            'tier_priority' => $tier,
            'status' => $status,
            'description' => ($row['description'] ?? '') !== '' ? mb_substr($row['description'], 0, 2000) : null,
            'created_by' => $actor->id,
        ]);

        return 'created';
    }

    private function importWebsiteRow(User $actor, array $row, string $duplicateMode, array $context): string
    {
        $name = $row['name'] ?? '';
        $rawUrl = rtrim(trim((string) ($row['url'] ?? '')), '/');
        if ($name === '' || $rawUrl === '') {
            throw new \InvalidArgumentException('Missing required columns: name and url.');
        }
        if (! filter_var($rawUrl, FILTER_VALIDATE_URL)) {
            throw new \InvalidArgumentException("Invalid website URL '{$rawUrl}'.");
        }

        $requireHttps = SystemSetting::getBool('require_https', (bool) config('oneaccess.security.require_https', true));
        if ($requireHttps && ! str_starts_with(strtolower($rawUrl), 'https://')) {
            throw new \InvalidArgumentException("HTTPS-only policy requires https:// URL ({$rawUrl}).");
        }

        $platformType = strtolower(trim((string) ($row['platform_type'] ?? Website::PLATFORM_WORDPRESS))) ?: Website::PLATFORM_WORDPRESS;
        if (! array_key_exists($platformType, config('oneaccess.platforms', []))) {
            throw new \InvalidArgumentException("Invalid platform_type '{$platformType}' (use wordpress or woocommerce).");
        }

        $environment = strtolower(trim((string) ($row['environment'] ?? 'production'))) ?: 'production';
        if (! in_array($environment, ['production', 'staging', 'development'], true)) {
            throw new \InvalidArgumentException("Invalid environment '{$environment}'.");
        }

        $project = null;
        $projectCode = Str::upper(trim((string) ($row['project_code'] ?? '')));
        if ($projectCode !== '') {
            $project = Project::query()->whereRaw('UPPER(code) = ?', [$projectCode])->first();
            if (! $project) {
                throw new \InvalidArgumentException("Project code '{$projectCode}' was not found.");
            }
            if (! $actor->canAccessCompany($project->company_id) || ! $actor->canAccessBranch($project->branch_id, $project->company_id)) {
                throw new HttpException(403, "Project '{$projectCode}' is outside your company or branch.");
            }
        }

        $company = $this->resolveCompanyFromRow($actor, $row, $context);
        $branch = $this->resolveBranchFromRow($actor, $row, $company, $context);

        $branchId = $actor->isBranchScoped()
            ? $actor->branch_id
            : ($branch?->id ?? $project?->branch_id);

        $companyId = $actor->hasGlobalCompanyScope()
            ? ($branch?->company_id ?? $project?->company_id ?? $company?->id)
            : $actor->company_id;

        $isActive = $this->parseBoolean($row['is_active'] ?? '1', true);
        $adminPath = ($row['admin_path'] ?? '') !== '' ? mb_substr($row['admin_path'], 0, 120) : '/wp-admin/';

        $existing = Website::query()->where('url', $rawUrl)->first();
        if ($existing) {
            if (! $actor->canAccessCompany($existing->company_id) || ! $actor->canAccessBranch($existing->branch_id, $existing->company_id)) {
                throw new HttpException(403, "Website '{$rawUrl}' belongs to another company or branch.");
            }
            if ($duplicateMode === 'skip') {
                return 'skipped';
            }

            $existing->update([
                'name' => mb_substr($name, 0, 150),
                'project_id' => $project?->id ?? $existing->project_id,
                'company_id' => $companyId ?? $existing->company_id,
                'branch_id' => $branchId ?? $existing->branch_id,
                'platform_type' => $platformType,
                'environment' => $environment,
                'admin_path' => $adminPath,
                'is_active' => $isActive,
                'is_https' => str_starts_with(strtolower($rawUrl), 'https://'),
                'notes' => ($row['notes'] ?? '') !== '' ? mb_substr($row['notes'], 0, 2000) : $existing->notes,
            ]);

            return 'updated';
        }

        if ($companyId !== null) {
            $coModel = Company::query()->find($companyId);
            if ($coModel && ! $coModel->canAddWebsite()) {
                throw new \InvalidArgumentException("Company '{$coModel->name}' has reached its max_websites limit ({$coModel->max_websites}).");
            }
        }

        $pairingToken = $this->signer->generatePairingToken();
        $pairingTtl = (int) config('oneaccess.security.pairing_ttl_minutes', 30);

        Website::query()->create([
            'project_id' => $project?->id,
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'name' => mb_substr($name, 0, 150),
            'url' => $rawUrl,
            'admin_path' => $adminPath,
            'platform_type' => $platformType,
            'environment' => $environment,
            'site_key' => $this->signer->generateSiteKey(),
            'site_secret' => $this->signer->generateSiteSecret(),
            'pairing_token_hash' => hash('sha256', $pairingToken),
            'pairing_token_expires_at' => now()->addMinutes($pairingTtl),
            'connection_status' => Website::STATUS_PENDING,
            'is_active' => $isActive,
            'is_https' => str_starts_with(strtolower($rawUrl), 'https://'),
            'notes' => ($row['notes'] ?? '') !== '' ? mb_substr($row['notes'], 0, 2000) : null,
            'created_by' => $actor->id,
        ]);

        return 'created';
    }

    private function importPermissionRow(User $actor, array $row, string $duplicateMode): string
    {
        $employeeEmail = strtolower(trim((string) ($row['employee_email'] ?? $row['email'] ?? '')));
        $websiteUrl = rtrim(trim((string) ($row['website_url'] ?? $row['url'] ?? '')), '/');
        $wpRole = strtolower(trim((string) ($row['wp_role'] ?? 'editor'))) ?: 'editor';

        if ($employeeEmail === '' || $websiteUrl === '') {
            throw new \InvalidArgumentException('Missing required columns: employee_email and website_url.');
        }
        if (! array_key_exists($wpRole, config('oneaccess.wp_roles', []))) {
            throw new \InvalidArgumentException("Invalid wp_role '{$wpRole}'.");
        }

        $employee = User::query()->where('email', $employeeEmail)->first();
        if (! $employee || ! $employee->is_active) {
            throw new \InvalidArgumentException("Active user '{$employeeEmail}' was not found.");
        }
        if (! $actor->canAccessCompany($employee->company_id) || ! $actor->canAccessBranch($employee->branch_id, $employee->company_id)) {
            throw new HttpException(403, "User '{$employeeEmail}' is outside your company or branch scope.");
        }

        $website = Website::query()->where('url', $websiteUrl)->first();
        if (! $website) {
            throw new \InvalidArgumentException("Website '{$websiteUrl}' was not found.");
        }
        if (! $actor->canAccessCompany($website->company_id) || ! $actor->canAccessBranch($website->branch_id, $website->company_id)) {
            throw new HttpException(403, "Website '{$websiteUrl}' is outside your company or branch scope.");
        }
        if (! $actor->hasPermission('websites.manage') && ! $actor->managedProjects()->where('projects.id', $website->project_id)->exists()) {
            throw new HttpException(403, "Website '{$websiteUrl}' is not inside a project you manage.");
        }

        $expiresAt = null;
        if (! empty($row['expires_at'])) {
            $expiresAt = Carbon::parse($row['expires_at']);
        }

        $wpUserId = null;
        $wpUserLogin = null;
        $wpUserEmail = null;
        $requestedLogin = trim((string) ($row['wp_user_login'] ?? ''));
        if ($requestedLogin !== '' && is_array($website->wp_users)) {
            foreach ($website->wp_users as $wpU) {
                if (is_array($wpU) && strcasecmp((string) ($wpU['user_login'] ?? ''), $requestedLogin) === 0) {
                    $wpUserId = (int) ($wpU['id'] ?? 0) ?: null;
                    $wpUserLogin = (string) ($wpU['user_login'] ?? $requestedLogin);
                    $wpUserEmail = (string) ($wpU['user_email'] ?? '');
                    break;
                }
            }
        } elseif ($website->default_wp_user_id) {
            $wpUserId = $website->default_wp_user_id;
            $wpUserLogin = $website->default_wp_user_login;
            $wpUserEmail = $website->default_wp_user_email;
        }

        $existing = WebsitePermission::query()
            ->where('user_id', $employee->id)
            ->where('website_id', $website->id)
            ->first();

        if ($existing && $existing->is_active && $duplicateMode === 'skip') {
            return 'skipped';
        }

        WebsitePermission::query()->updateOrCreate(
            [
                'user_id' => $employee->id,
                'website_id' => $website->id,
            ],
            [
                'wp_role' => $wpRole,
                'wp_user_id' => $wpUserId,
                'wp_user_login' => $wpUserLogin,
                'wp_user_email' => $wpUserEmail,
                'is_active' => true,
                'expires_at' => $expiresAt,
                'granted_by' => $actor->id,
                'revoked_at' => null,
                'revoked_by' => null,
                'notes' => ($row['notes'] ?? '') !== '' ? mb_substr($row['notes'], 0, 255) : 'Imported via CSV',
            ]
        );

        return $existing ? 'updated' : 'created';
    }

    private function importRoleRow(array $row, string $duplicateMode): string
    {
        $name = $row['name'] ?? '';
        $slug = ! empty($row['slug'])
            ? strtolower(trim($row['slug']))
            : Str::slug($name, '_');

        if ($name === '' || $slug === '') {
            throw new \InvalidArgumentException('Missing required columns: slug and name.');
        }
        if (! preg_match('/^[a-z0-9_]+$/', $slug)) {
            throw new \InvalidArgumentException("Invalid role slug '{$slug}' (lowercase letters, digits, underscores only).");
        }
        if ($slug === User::ROLE_SUPER_ADMIN) {
            return 'skipped';
        }

        $scope = strtolower(trim((string) ($row['scope'] ?? Role::SCOPE_BRANCH))) ?: Role::SCOPE_BRANCH;
        if (! in_array($scope, Role::SCOPES, true)) {
            throw new \InvalidArgumentException("Invalid role scope '{$scope}' (use server, all_branches, or branch).");
        }

        $level = max(1, min(95, (int) ($row['hierarchy_level'] ?? 30)));
        $validPerms = array_keys(config('oneaccess.permissions_catalog', []));
        $rawPerms = preg_split('/[|,;\s]+/', (string) ($row['permissions'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $perms = array_values(array_unique(array_diff(
            array_intersect($rawPerms, $validPerms),
            ['settings.manage', 'roles.manage']
        )));
        $isActive = $this->parseBoolean($row['is_active'] ?? '1', true);

        $existing = Role::query()->where('slug', $slug)->first();
        if ($existing) {
            if ($duplicateMode === 'skip') {
                return 'skipped';
            }

            $existing->update([
                'name' => mb_substr($name, 0, 100),
                'description' => ($row['description'] ?? '') !== '' ? mb_substr($row['description'], 0, 255) : $existing->description,
                'scope' => $existing->is_system ? $existing->scope : $scope,
                'hierarchy_level' => $level,
                'permissions' => $perms,
                'is_active' => $existing->is_system ? true : $isActive,
            ]);
            Role::clearCache();

            return 'updated';
        }

        Role::query()->create([
            'slug' => mb_substr($slug, 0, 64),
            'name' => mb_substr($name, 0, 100),
            'description' => ($row['description'] ?? '') !== '' ? mb_substr($row['description'], 0, 255) : null,
            'scope' => $scope,
            'hierarchy_level' => $level,
            'permissions' => $perms,
            'is_system' => false,
            'is_active' => $isActive,
        ]);
        Role::clearCache();

        return 'created';
    }
}
