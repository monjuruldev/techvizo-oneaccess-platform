<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Project;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserWorkspaceMembership;
use App\Models\Website;
use App\Models\WebsitePermission;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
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
        private readonly CodeUniquenessService $codes,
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
                'headers' => ['name', 'url', 'company_code', 'branch_code', 'project_code', 'platform_type', 'environment', 'tier_priority', 'admin_path', 'is_active', 'cpanel_enabled', 'cpanel_url', 'cpanel_auth_type', 'cpanel_username', 'cpanel_password', 'cpanel_allow_employees', 'notes'],
                'rows' => [
                    ['Acme Flagship Shop', 'https://shop.acme-digital.example.com', 'ACME', 'ACME-LON', 'ACME-SHOP', 'woocommerce', 'production', 'tier_1', '/wp-admin/', '1', '1', 'https://cpanel.acme-digital.example.com:2083', 'url_only', '', '', '0', 'Primary production WooCommerce store'],
                    ['Acme Shopify Storefront', 'https://acme-brand.myshopify.com', 'ACME', 'ACME-LON', 'ACME-SHOP', 'shopify', 'production', 'tier_1', '/admin', '1', '0', '', '', '', '', '0', 'Shopify Plus flagship store'],
                    ['Acme SaaS Portal', 'https://portal.acme-digital.example.com', 'ACME', 'ACME-LON', 'NSTAR-WEB', 'laravel', 'production', 'tier_2', '/admin', '1', '0', '', '', '', '', '1', 'Laravel 12 client dashboard'],
                    ['Acme Enterprise B2B', 'https://b2b.acme-digital.example.com', 'ACME', 'ACME-LON', 'ACME-SHOP', 'magento', 'production', 'tier_1', '/admin', '1', '0', '', '', '', '', '0', 'Adobe Commerce / Magento 2.4 B2B storefront'],
                    ['Acme Editorial Staging', 'https://staging.acme-digital.example.com', 'ACME', 'ACME-LON', 'NSTAR-WEB', 'wordpress', 'staging', 'tier_3', '/wp-admin/', '1', '0', '', '', '', '', '1', 'Staging editorial site for QA'],
                    ['Acme Dev Sandbox', 'https://dev.acme-digital.example.com', 'ACME', 'ACME-LON', 'NSTAR-WEB', 'wordpress', 'development', 'tier_4', '/wp-admin/', '1', '0', '', '', '', '', '1', 'Active development build'],
                ],
            ],
            'permissions' => [
                'headers' => ['employee_email', 'website_url', 'wp_role', 'wp_user_login', 'auto_create_wp_user', 'expires_at', 'notes'],
                'rows' => [
                    ['elena.rostova@acme.example.com', 'https://shop.acme-digital.example.com', 'administrator', 'wpadmin', '0', '', 'Full technical maintenance access'],
                    ['liam.oconnor@acme.example.com', 'https://staging.acme-digital.example.com', 'editor', '', '1', '2027-12-31 23:59:59', 'Auto-create dedicated WP editor account on first login'],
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
     * Inspect an uploaded CSV before importing to detect any unique field collisions
     * (cross-entity company/branch codes, existing DB records, or duplicates within the CSV).
     *
     * @param  array<string, mixed>  $context
     * @return array{
     *   resource: string,
     *   total_rows: int,
     *   unique_field: ?string,
     *   has_conflicts: bool,
     *   has_blocking_conflicts: bool,
     *   conflicts: array<int, array<string, mixed>>
     * }
     */
    public function preflight(User $actor, string $resource, UploadedFile $file, array $context = []): array
    {
        $this->authorize($actor, $resource);

        $parsed = $this->parseCsvFile($file);
        $rows = $parsed['rows'];
        $overrides = is_array($context['overrides'] ?? null) ? $context['overrides'] : [];

        $uniqueField = match ($resource) {
            'companies', 'branches', 'projects' => 'code',
            'users', 'employees' => 'email',
            'websites' => 'url',
            'permissions' => 'employee_email',
            'roles' => 'slug',
            default => null,
        };

        $conflicts = [];
        $seen = [];
        $reservedCodes = [];

        foreach ($rows as $entry) {
            $lineNo = $entry['line'];
            $row = $entry['data'];
            $rowKey = (string) $lineNo;
            if (isset($overrides[$rowKey]) && is_array($overrides[$rowKey])) {
                foreach ($overrides[$rowKey] as $col => $val) {
                    $row[(string) $col] = trim((string) $val);
                }
            }

            if ($uniqueField === null) {
                continue;
            }

            $label = $this->guessIdentifier($row);

            if ($resource === 'companies' || $resource === 'branches') {
                $name = (string) ($row['name'] ?? '');
                $rawCode = trim((string) ($row['code'] ?? ''));
                $code = $rawCode !== ''
                    ? $this->codes->normalize($rawCode)
                    : $this->codes->normalize($name);

                if ($code === '') {
                    continue;
                }

                if (isset($seen[$code])) {
                    $suggested = $this->codes->suggestAvailableCode($code, $reservedCodes + $seen);
                    $reservedCodes[$suggested] = true;
                    $conflicts[] = [
                        'row' => $lineNo,
                        'field' => 'code',
                        'identifier' => $label,
                        'current_value' => $code,
                        'conflict_type' => 'duplicate_in_csv',
                        'blocking' => true,
                        'suggested_value' => $suggested,
                        'message' => "Duplicate code '{$code}' in CSV (also on row {$seen[$code]}). Every company and branch code must be unique.",
                    ];
                    continue;
                }
                $seen[$code] = $lineNo;
                $reservedCodes[$code] = true;

                $entityType = $resource === 'companies'
                    ? CodeUniquenessService::ENTITY_COMPANY
                    : CodeUniquenessService::ENTITY_BRANCH;

                $check = $this->codes->check($entityType, $code);
                if (! $check['available']) {
                    $isCrossEntity = $check['conflict_type'] !== $entityType;
                    $suggested = $this->codes->suggestAvailableCode($code, $reservedCodes);
                    $reservedCodes[$suggested] = true;

                    $conflicts[] = [
                        'row' => $lineNo,
                        'field' => 'code',
                        'identifier' => $label,
                        'current_value' => $code,
                        'conflict_type' => $isCrossEntity ? 'cross_entity' : 'existing_record',
                        'blocking' => $isCrossEntity,
                        'suggested_value' => $suggested,
                        'message' => $check['message'],
                    ];
                }
                continue;
            }

            if ($resource === 'users' || $resource === 'employees') {
                $email = strtolower(trim((string) ($row['email'] ?? '')));
                if ($email === '') {
                    continue;
                }
                if (isset($seen[$email])) {
                    $suggested = $this->suggestUniqueEmail($email, $reservedCodes + $seen);
                    $reservedCodes[$suggested] = true;
                    $conflicts[] = [
                        'row' => $lineNo,
                        'field' => 'email',
                        'identifier' => $label,
                        'current_value' => $email,
                        'conflict_type' => 'duplicate_in_csv',
                        'blocking' => true,
                        'suggested_value' => $suggested,
                        'message' => "Duplicate email '{$email}' in CSV (also on row {$seen[$email]}). User emails must be unique.",
                    ];
                    continue;
                }
                $seen[$email] = $lineNo;
                $reservedCodes[$email] = true;

                if (User::query()->where('email', $email)->exists()) {
                    $suggested = $this->suggestUniqueEmail($email, $reservedCodes);
                    $reservedCodes[$suggested] = true;
                    $conflicts[] = [
                        'row' => $lineNo,
                        'field' => 'email',
                        'identifier' => $label,
                        'current_value' => $email,
                        'conflict_type' => 'existing_record',
                        'blocking' => false,
                        'suggested_value' => $suggested,
                        'message' => "Email '{$email}' already belongs to an existing user.",
                    ];
                }
                continue;
            }

            if ($resource === 'projects') {
                $rawCode = trim((string) ($row['code'] ?? ''));
                if ($rawCode === '') {
                    continue;
                }
                $code = $this->codes->normalize($rawCode);
                if ($code === '') {
                    continue;
                }
                if (isset($seen[$code])) {
                    $suggested = $this->suggestProjectCode($code, $reservedCodes + $seen);
                    $reservedCodes[$suggested] = true;
                    $conflicts[] = [
                        'row' => $lineNo,
                        'field' => 'code',
                        'identifier' => $label,
                        'current_value' => $code,
                        'conflict_type' => 'duplicate_in_csv',
                        'blocking' => true,
                        'suggested_value' => $suggested,
                        'message' => "Duplicate project code '{$code}' in CSV (also on row {$seen[$code]}).",
                    ];
                    continue;
                }
                $seen[$code] = $lineNo;
                $reservedCodes[$code] = true;

                if (Project::query()->whereRaw('UPPER(code) = ?', [$code])->exists()) {
                    $suggested = $this->suggestProjectCode($code, $reservedCodes);
                    $reservedCodes[$suggested] = true;
                    $conflicts[] = [
                        'row' => $lineNo,
                        'field' => 'code',
                        'identifier' => $label,
                        'current_value' => $code,
                        'conflict_type' => 'existing_record',
                        'blocking' => false,
                        'suggested_value' => $suggested,
                        'message' => "Project code '{$code}' already exists in ShieldPass.",
                    ];
                }
                continue;
            }

            if ($resource === 'websites') {
                $url = rtrim(trim((string) ($row['url'] ?? '')), '/');
                if ($url === '') {
                    continue;
                }
                $urlKey = strtolower($url);
                if (isset($seen[$urlKey])) {
                    $conflicts[] = [
                        'row' => $lineNo,
                        'field' => 'url',
                        'identifier' => $label,
                        'current_value' => $url,
                        'conflict_type' => 'duplicate_in_csv',
                        'blocking' => true,
                        'suggested_value' => '',
                        'message' => "Duplicate website URL '{$url}' in CSV (also on row {$seen[$urlKey]}).",
                    ];
                    continue;
                }
                $seen[$urlKey] = $lineNo;

                if (Website::query()->whereRaw('LOWER(url) = ?', [$urlKey])->exists()) {
                    $conflicts[] = [
                        'row' => $lineNo,
                        'field' => 'url',
                        'identifier' => $label,
                        'current_value' => $url,
                        'conflict_type' => 'existing_record',
                        'blocking' => false,
                        'suggested_value' => '',
                        'message' => "Website URL '{$url}' already exists in ShieldPass.",
                    ];
                }
                continue;
            }

            if ($resource === 'permissions') {
                $empEmail = strtolower(trim((string) ($row['employee_email'] ?? $row['email'] ?? '')));
                $siteUrl = strtolower(rtrim(trim((string) ($row['website_url'] ?? $row['url'] ?? '')), '/'));
                if ($empEmail === '' || $siteUrl === '') {
                    continue;
                }
                $pairKey = $empEmail.'|'.$siteUrl;
                if (isset($seen[$pairKey])) {
                    $conflicts[] = [
                        'row' => $lineNo,
                        'field' => 'employee_email',
                        'identifier' => "{$empEmail} → {$siteUrl}",
                        'current_value' => $empEmail,
                        'conflict_type' => 'duplicate_in_csv',
                        'blocking' => true,
                        'suggested_value' => '',
                        'message' => "Duplicate permission entry for '{$empEmail}' on '{$siteUrl}' in CSV (also on row {$seen[$pairKey]}).",
                    ];
                    continue;
                }
                $seen[$pairKey] = $lineNo;

                $empId = User::query()->where('email', $empEmail)->value('id');
                $siteId = Website::query()->whereRaw('LOWER(url) = ?', [$siteUrl])->value('id');
                if ($empId && $siteId && WebsitePermission::query()->where('user_id', $empId)->where('website_id', $siteId)->where('is_active', true)->exists()) {
                    $conflicts[] = [
                        'row' => $lineNo,
                        'field' => 'employee_email',
                        'identifier' => "{$empEmail} → {$siteUrl}",
                        'current_value' => $empEmail,
                        'conflict_type' => 'existing_record',
                        'blocking' => false,
                        'suggested_value' => '',
                        'message' => "An active permission already exists for '{$empEmail}' on '{$siteUrl}'.",
                    ];
                }
                continue;
            }

            if ($resource === 'roles') {
                $name = (string) ($row['name'] ?? '');
                $slug = ! empty($row['slug'])
                    ? strtolower(trim((string) $row['slug']))
                    : Str::slug($name, '_');
                if ($slug === '' || $slug === User::ROLE_SUPER_ADMIN) {
                    continue;
                }
                if (isset($seen[$slug])) {
                    $suggested = $this->suggestRoleSlug($slug, $reservedCodes + $seen);
                    $reservedCodes[$suggested] = true;
                    $conflicts[] = [
                        'row' => $lineNo,
                        'field' => 'slug',
                        'identifier' => $label,
                        'current_value' => $slug,
                        'conflict_type' => 'duplicate_in_csv',
                        'blocking' => true,
                        'suggested_value' => $suggested,
                        'message' => "Duplicate role slug '{$slug}' in CSV (also on row {$seen[$slug]}).",
                    ];
                    continue;
                }
                $seen[$slug] = $lineNo;
                $reservedCodes[$slug] = true;

                if (Role::query()->where('slug', $slug)->exists()) {
                    $suggested = $this->suggestRoleSlug($slug, $reservedCodes);
                    $reservedCodes[$suggested] = true;
                    $conflicts[] = [
                        'row' => $lineNo,
                        'field' => 'slug',
                        'identifier' => $label,
                        'current_value' => $slug,
                        'conflict_type' => 'existing_record',
                        'blocking' => false,
                        'suggested_value' => $suggested,
                        'message' => "Role slug '{$slug}' already exists in ShieldPass.",
                    ];
                }
            }
        }

        return [
            'resource' => $resource,
            'total_rows' => count($rows),
            'unique_field' => $uniqueField,
            'has_conflicts' => $conflicts !== [],
            'has_blocking_conflicts' => collect($conflicts)->contains(fn (array $c) => (bool) ($c['blocking'] ?? false)),
            'conflicts' => array_slice($conflicts, 0, 100),
        ];
    }

    private function suggestUniqueEmail(string $email, array $reserved = []): string
    {
        if (! str_contains($email, '@')) {
            return $email;
        }
        [$local, $domain] = explode('@', $email, 2);
        $baseLocal = preg_replace('/\+\d+$/', '', $local) ?: $local;
        $n = 2;
        while ($n < 500) {
            $candidate = "{$baseLocal}+{$n}@{$domain}";
            if (! isset($reserved[$candidate]) && ! User::query()->where('email', $candidate)->exists()) {
                return $candidate;
            }
            $n++;
        }

        return $baseLocal.'+'.random_int(1000, 9999).'@'.$domain;
    }

    private function suggestProjectCode(string $baseCode, array $reserved = []): string
    {
        $n = 2;
        while ($n < 500) {
            $candidate = mb_substr($baseCode, 0, 44).'-'.$n;
            if (! isset($reserved[$candidate]) && ! Project::query()->whereRaw('UPPER(code) = ?', [$candidate])->exists()) {
                return $candidate;
            }
            $n++;
        }

        return mb_substr($baseCode, 0, 40).'-'.random_int(1000, 9999);
    }

    private function suggestRoleSlug(string $baseSlug, array $reserved = []): string
    {
        $n = 2;
        while ($n < 500) {
            $candidate = mb_substr($baseSlug, 0, 58).'_'.$n;
            if (! isset($reserved[$candidate]) && ! Role::query()->where('slug', $candidate)->exists()) {
                return $candidate;
            }
            $n++;
        }

        return mb_substr($baseSlug, 0, 54).'_'.random_int(1000, 9999);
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

        $rawMode = (string) ($context['duplicate_mode'] ?? 'skip');
        $duplicateMode = in_array($rawMode, ['skip', 'update', 'require_unique'], true) ? $rawMode : 'skip';
        $overrides = is_array($context['overrides'] ?? null) ? $context['overrides'] : [];
        $parsed = $this->parseCsvFile($file);
        $rows = $parsed['rows'];

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $failedRows = [];

        foreach ($rows as $rowEntry) {
            $lineNo = $rowEntry['line'];
            $row = $rowEntry['data'];
            $rowKey = (string) $lineNo;
            if (isset($overrides[$rowKey]) && is_array($overrides[$rowKey])) {
                foreach ($overrides[$rowKey] as $col => $val) {
                    $row[(string) $col] = trim((string) $val);
                }
            }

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

    private function normalizeEnvironment(string $raw): string
    {
        $clean = strtolower(trim($raw));
        if ($clean === '') {
            return 'production';
        }

        return match ($clean) {
            'prod', 'live', 'production' => 'production',
            'stage', 'staging', 'uat', 'qa' => 'staging',
            'dev', 'development', 'local', 'sandbox' => 'development',
            default => $clean,
        };
    }

    private function normalizeTierPriority(string $raw, string $default = ''): string
    {
        $clean = strtolower(trim($raw));
        if ($clean === '') {
            return $default;
        }

        $normalized = preg_replace('/[\s\-]+/', '_', $clean) ?? $clean;

        return match ($normalized) {
            '1', 't1', 'tier1', 'tier_1' => Project::TIER_1,
            '2', 't2', 'tier2', 'tier_2' => Project::TIER_2,
            '3', 't3', 'tier3', 'tier_3' => Project::TIER_3,
            '4', 't4', 'tier4', 'tier_4' => Project::TIER_4,
            default => $normalized,
        };
    }

    private function importCompanyRow(User $actor, array $row, string $duplicateMode): string
    {
        $name = $row['name'] ?? '';
        if ($name === '') {
            throw new \InvalidArgumentException('Missing required column: name.');
        }

        $explicitCode = trim((string) ($row['code'] ?? ''));
        $code = $explicitCode !== ''
            ? $this->codes->normalize($explicitCode)
            : $this->codes->normalize($name);
        if ($code === '') {
            $code = 'COMP-'.random_int(100, 999);
            while ($this->codes->existsAnywhere($code)) {
                $code = 'COMP-'.random_int(1000, 9999);
            }
        } elseif ($explicitCode === '' && Branch::query()->whereRaw('UPPER(code) = ?', [$code])->exists()) {
            $code = $this->codes->suggestAvailableCode($code);
        }

        if (Branch::query()->whereRaw('UPPER(code) = ?', [$code])->exists()) {
            throw new \InvalidArgumentException("Company code '{$code}' already belongs to an existing branch. Company code and branch code cannot be the same.");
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

        $existing = Company::query()->whereRaw('UPPER(code) = ?', [$code])->first();
        if ($existing) {
            if ($duplicateMode === 'require_unique') {
                throw new \InvalidArgumentException("Company code '{$code}' already exists — change this code to a unique value.");
            }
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
            'registration_key' => 'sp_creg_'.bin2hex(random_bytes(24)),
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
            $effCompanyId = $actor->effectiveCompanyId();

            return $effCompanyId ? Company::query()->findOrFail($effCompanyId) : null;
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
            $effBranchId = $actor->effectiveBranchId();

            return $effBranchId ? Branch::query()->findOrFail($effBranchId) : null;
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
        $explicitCode = trim((string) ($row['code'] ?? ''));
        $code = $explicitCode !== ''
            ? $this->codes->normalize($explicitCode)
            : $this->codes->normalize($name);
        if ($code === '') {
            $code = 'BR-'.random_int(100, 999);
            while ($this->codes->existsAnywhere($code)) {
                $code = 'BR-'.random_int(1000, 9999);
            }
        } elseif ($explicitCode === '' && Company::query()->whereRaw('UPPER(code) = ?', [$code])->exists()) {
            $code = $this->codes->suggestAvailableCode($code);
        }

        if (Company::query()->whereRaw('UPPER(code) = ?', [$code])->exists()) {
            throw new \InvalidArgumentException("Branch code '{$code}' already belongs to an existing company. Company code and branch code cannot be the same.");
        }

        $status = strtolower($row['status'] ?? Branch::STATUS_ACTIVE) ?: Branch::STATUS_ACTIVE;
        if (! in_array($status, [Branch::STATUS_ACTIVE, Branch::STATUS_INACTIVE], true)) {
            throw new \InvalidArgumentException("Invalid branch status '{$status}' (use active or inactive).");
        }

        $email = $row['contact_email'] ?? '';
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException("Invalid contact_email '{$email}'.");
        }

        $existing = Branch::query()->whereRaw('UPPER(code) = ?', [$code])->first();
        if ($existing) {
            if (! $actor->canAccessCompany($existing->company_id)) {
                throw new HttpException(403, "Branch '{$code}' belongs to another company.");
            }
            if ($duplicateMode === 'require_unique') {
                throw new \InvalidArgumentException("Branch code '{$code}' already exists — change this code to a unique value.");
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
            'registration_key' => 'sp_breg_'.bin2hex(random_bytes(24)),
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
            if ($duplicateMode === 'require_unique') {
                throw new \InvalidArgumentException("Email '{$email}' already belongs to an existing user — change it to a unique email.");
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

        $createdUser = User::query()->create([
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

        if (($companyId !== null || $branchId !== null) && ! $createdUser->isServerAdmin() && Schema::hasTable('user_workspace_memberships')) {
            UserWorkspaceMembership::query()->updateOrCreate(
                [
                    'user_id' => $createdUser->id,
                    'company_id' => $companyId,
                    'branch_id' => $branchId,
                ],
                [
                    'role' => $canonicalRole,
                    'is_primary' => true,
                    'is_active' => $isActive,
                    'granted_by' => $actor->id,
                ]
            );
        }

        if ($isActive) {
            try {
                app(EmailTemplateService::class)->sendWelcomeEmail($createdUser);
            } catch (\Throwable) {
                // Non-blocking welcome email on bulk CSV employee import
            }
        }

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
            : $actor->effectiveCompanyId();
        $branchId = $actor->isBranchScoped() ? $actor->effectiveBranchId() : $branch?->id;

        $code = ! empty($row['code'])
            ? Str::upper(Str::slug($row['code'], '-'))
            : Str::upper(Str::slug($name, '-')).'-'.random_int(100, 999);

        $tier = $this->normalizeTierPriority((string) ($row['tier_priority'] ?? ''), Project::TIER_3);
        if (! in_array($tier, Project::TIERS, true)) {
            throw new \InvalidArgumentException("Invalid tier_priority '{$tier}' (use tier_1, tier_2, tier_3, or tier_4).");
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
            if ($duplicateMode === 'require_unique') {
                throw new \InvalidArgumentException("Project code '{$code}' already exists — change this code to a unique value.");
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

        $requireHttps = SystemSetting::getBool('require_https', (bool) config('shieldpass.security.require_https', true));
        if ($requireHttps && ! str_starts_with(strtolower($rawUrl), 'https://')) {
            throw new \InvalidArgumentException("HTTPS-only policy requires https:// URL ({$rawUrl}).");
        }

        $rawPlatform = strtolower(trim((string) ($row['platform_type'] ?? Website::PLATFORM_WORDPRESS)));
        $platformAliases = [
            '' => Website::PLATFORM_WORDPRESS,
            'wp' => Website::PLATFORM_WORDPRESS,
            'woo' => Website::PLATFORM_WOOCOMMERCE,
            'shopify plus' => Website::PLATFORM_SHOPIFY,
            'shopify_plus' => Website::PLATFORM_SHOPIFY,
            'laravel app' => Website::PLATFORM_LARAVEL,
            'magento 2' => Website::PLATFORM_MAGENTO,
            'magento2' => Website::PLATFORM_MAGENTO,
            'adobe commerce' => Website::PLATFORM_MAGENTO,
            'adobe_commerce' => Website::PLATFORM_MAGENTO,
            'magento / adobe commerce' => Website::PLATFORM_MAGENTO,
        ];
        $platformType = $platformAliases[$rawPlatform] ?? $rawPlatform;
        if (! array_key_exists($platformType, config('shieldpass.platforms', []))) {
            $validList = implode(', ', array_keys(config('shieldpass.platforms', [])));
            throw new \InvalidArgumentException("Invalid platform_type '{$platformType}' (use {$validList}).");
        }

        $environment = $this->normalizeEnvironment((string) ($row['environment'] ?? 'production'));
        if (! in_array($environment, ['production', 'staging', 'development'], true)) {
            throw new \InvalidArgumentException("Invalid environment '{$environment}' (use production, staging, or development).");
        }

        $tierPriority = $this->normalizeTierPriority((string) ($row['tier_priority'] ?? ''), '');
        if ($tierPriority !== '' && ! in_array($tierPriority, Website::TIERS, true)) {
            throw new \InvalidArgumentException("Invalid tier_priority '{$tierPriority}' (use tier_1, tier_2, tier_3, or tier_4).");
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
            ? $actor->effectiveBranchId()
            : ($branch?->id ?? $project?->branch_id);

        $companyId = $actor->hasGlobalCompanyScope()
            ? ($branch?->company_id ?? $project?->company_id ?? $company?->id)
            : $actor->effectiveCompanyId();

        $isActive = $this->parseBoolean($row['is_active'] ?? '1', true);
        $defaultAdminPath = (string) config("shieldpass.platform_meta.{$platformType}.default_admin_path", '/wp-admin/');
        $adminPath = ($row['admin_path'] ?? '') !== '' ? mb_substr($row['admin_path'], 0, 120) : $defaultAdminPath;

        // Optional cPanel hosting login metadata
        $hasCpanelColumn = array_key_exists('cpanel_enabled', $row)
            || array_key_exists('cpanel_url', $row)
            || array_key_exists('cpanel_auth_type', $row);
        $cpanelEnabled = array_key_exists('cpanel_enabled', $row)
            ? $this->parseBoolean((string) $row['cpanel_enabled'], false)
            : (trim((string) ($row['cpanel_url'] ?? '')) !== '');
        $cpanelAuthType = strtolower(trim((string) ($row['cpanel_auth_type'] ?? Website::CPANEL_AUTH_CREDENTIALS))) ?: Website::CPANEL_AUTH_CREDENTIALS;
        if ($cpanelEnabled && ! in_array($cpanelAuthType, Website::CPANEL_AUTH_TYPES, true)) {
            throw new \InvalidArgumentException("Invalid cpanel_auth_type '{$cpanelAuthType}' (use credentials, whm_token, or url_only).");
        }
        $cpanelUrl = rtrim(trim((string) ($row['cpanel_url'] ?? '')), '/');
        if ($cpanelUrl !== '' && ! filter_var($cpanelUrl, FILTER_VALIDATE_URL)) {
            throw new \InvalidArgumentException("Invalid cpanel_url '{$cpanelUrl}'.");
        }
        $cpanelUsername = trim((string) ($row['cpanel_username'] ?? ''));
        $cpanelPassword = (string) ($row['cpanel_password'] ?? '');
        $cpanelWhmUrl = rtrim(trim((string) ($row['cpanel_whm_url'] ?? '')), '/');
        $cpanelWhmUsername = trim((string) ($row['cpanel_whm_username'] ?? ''));
        $cpanelWhmToken = (string) ($row['cpanel_whm_api_token'] ?? '');
        $cpanelAllowEmployees = array_key_exists('cpanel_allow_employees', $row)
            ? $this->parseBoolean((string) $row['cpanel_allow_employees'], true)
            : true;

        $existing = Website::query()->whereRaw('LOWER(url) = ?', [strtolower($rawUrl)])->first();
        if ($existing) {
            if (! $actor->canAccessCompany($existing->company_id) || ! $actor->canAccessBranch($existing->branch_id, $existing->company_id)) {
                throw new HttpException(403, "Website '{$rawUrl}' belongs to another company or branch.");
            }
            if ($duplicateMode === 'require_unique') {
                throw new \InvalidArgumentException("Website URL '{$rawUrl}' already exists — change this URL to a unique value.");
            }
            if ($duplicateMode === 'skip') {
                return 'skipped';
            }

            $updateData = [
                'name' => mb_substr($name, 0, 150),
                'project_id' => $project?->id ?? $existing->project_id,
                'company_id' => $companyId ?? $existing->company_id,
                'branch_id' => $branchId ?? $existing->branch_id,
                'platform_type' => $platformType,
                'environment' => $environment,
                'tier_priority' => $tierPriority !== ''
                    ? $tierPriority
                    : ($existing->tier_priority ?: ($project?->tier_priority ?: Website::TIER_3)),
                'admin_path' => $adminPath,
                'is_active' => $isActive,
                'is_https' => str_starts_with(strtolower($rawUrl), 'https://'),
                'notes' => ($row['notes'] ?? '') !== '' ? mb_substr($row['notes'], 0, 2000) : $existing->notes,
            ];

            if ($hasCpanelColumn) {
                $updateData['cpanel_enabled'] = $cpanelEnabled;
                $updateData['cpanel_auth_type'] = $cpanelAuthType;
                if ($cpanelUrl !== '') {
                    $updateData['cpanel_url'] = mb_substr($cpanelUrl, 0, 255);
                }
                if ($cpanelUsername !== '') {
                    $updateData['cpanel_username'] = mb_substr($cpanelUsername, 0, 120);
                }
                if ($cpanelPassword !== '') {
                    $updateData['cpanel_password'] = $cpanelPassword;
                }
                if ($cpanelWhmUrl !== '') {
                    $updateData['cpanel_whm_url'] = mb_substr($cpanelWhmUrl, 0, 255);
                }
                if ($cpanelWhmUsername !== '') {
                    $updateData['cpanel_whm_username'] = mb_substr($cpanelWhmUsername, 0, 120);
                }
                if ($cpanelWhmToken !== '') {
                    $updateData['cpanel_whm_api_token'] = $cpanelWhmToken;
                }
                $updateData['cpanel_allow_employees'] = $cpanelAllowEmployees;
            }

            $existing->update($updateData);

            return 'updated';
        }

        if ($companyId !== null) {
            $coModel = Company::query()->find($companyId);
            if ($coModel && ! $coModel->canAddWebsite()) {
                throw new \InvalidArgumentException("Company '{$coModel->name}' has reached its max_websites limit ({$coModel->max_websites}).");
            }
        }

        $pairingToken = $this->signer->generatePairingToken();
        $pairingTtl = (int) config('shieldpass.security.pairing_ttl_minutes', 30);

        Website::query()->create([
            'project_id' => $project?->id,
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'name' => mb_substr($name, 0, 150),
            'url' => $rawUrl,
            'admin_path' => $adminPath,
            'cpanel_enabled' => $cpanelEnabled,
            'cpanel_url' => $cpanelUrl !== '' ? mb_substr($cpanelUrl, 0, 255) : null,
            'cpanel_auth_type' => $cpanelAuthType,
            'cpanel_username' => $cpanelUsername !== '' ? mb_substr($cpanelUsername, 0, 120) : null,
            'cpanel_password' => $cpanelPassword !== '' ? $cpanelPassword : null,
            'cpanel_whm_url' => $cpanelWhmUrl !== '' ? mb_substr($cpanelWhmUrl, 0, 255) : null,
            'cpanel_whm_username' => $cpanelWhmUsername !== '' ? mb_substr($cpanelWhmUsername, 0, 120) : null,
            'cpanel_whm_api_token' => $cpanelWhmToken !== '' ? $cpanelWhmToken : null,
            'cpanel_allow_employees' => $cpanelAllowEmployees,
            'platform_type' => $platformType,
            'environment' => $environment,
            'tier_priority' => $tierPriority !== '' ? $tierPriority : ($project?->tier_priority ?: Website::TIER_3),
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
        if (! array_key_exists($wpRole, config('shieldpass.wp_roles', []))) {
            throw new \InvalidArgumentException("Invalid wp_role '{$wpRole}'.");
        }

        $employee = User::query()->where('email', $employeeEmail)->first();
        if (! $employee || ! $employee->is_active) {
            throw new \InvalidArgumentException("Active user '{$employeeEmail}' was not found.");
        }
        if (! $actor->canAccessCompany($employee->company_id) || ! $actor->canAccessBranch($employee->branch_id, $employee->company_id)) {
            throw new HttpException(403, "User '{$employeeEmail}' is outside your company or branch scope.");
        }

        $website = Website::query()->whereRaw('LOWER(url) = ?', [strtolower($websiteUrl)])->first();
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

        $autoCreateWpUser = $this->parseBoolean((string) ($row['auto_create_wp_user'] ?? '0'), false);

        $wpUserId = null;
        $wpUserLogin = null;
        $wpUserEmail = null;
        if (! $autoCreateWpUser) {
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
        }

        $existing = WebsitePermission::query()
            ->where('user_id', $employee->id)
            ->where('website_id', $website->id)
            ->first();

        if ($existing && $existing->is_active) {
            if ($duplicateMode === 'require_unique') {
                throw new \InvalidArgumentException("Active permission for '{$employeeEmail}' on '{$websiteUrl}' already exists.");
            }
            if ($duplicateMode === 'skip') {
                return 'skipped';
            }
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
                'auto_create_wp_user' => $autoCreateWpUser,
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
        $validPerms = array_keys(config('shieldpass.permissions_catalog', []));
        $rawPerms = preg_split('/[|,;\s]+/', (string) ($row['permissions'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $perms = array_values(array_unique(array_diff(
            array_intersect($rawPerms, $validPerms),
            ['settings.manage', 'roles.manage']
        )));
        $isActive = $this->parseBoolean($row['is_active'] ?? '1', true);

        $existing = Role::query()->where('slug', $slug)->first();
        if ($existing) {
            if ($duplicateMode === 'require_unique') {
                throw new \InvalidArgumentException("Role slug '{$slug}' already exists — change this slug to a unique value.");
            }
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
