<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Company;
use App\Models\PluginRelease;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WpPluginController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Accessible to Company Master Admins, Branch Admins, Team Leads, and Employees
     * to download the bundled Techvizo/RMB Connect WordPress plugin, inspect release notes,
     * and access their scoped One-Click Connection Keys.
     * Server Super Admins and Server Admins manage plugin releases directly under Integrations.
     */
    public function index(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->isServerAdmin()) {
            return redirect()->route('integrations.index');
        }

        $activeRelease = PluginRelease::syncBundledReleaseIfNewer();
        $fallbackPath = (string) config('oneaccess.bundled_plugin_zip_path', resource_path('plugins/techvizo-rmb-connect.zip'));
        if (! is_file($fallbackPath)) {
            $fallbackPath = (string) config('oneaccess.plugin_zip_path');
        }

        $activePath = $activeRelease && is_file($activeRelease->absoluteFilePath())
            ? $activeRelease->absoluteFilePath()
            : $fallbackPath;
        $pluginAvailable = is_file($activePath);
        $activeVersion = $activeRelease?->version ?? (string) config('oneaccess.plugin_version', '1.2.5');

        $releases = PluginRelease::query()
            ->with('uploader:id,name')
            ->orderByDesc('is_active')
            ->orderByDesc('published_at')
            ->get()
            ->map(fn (PluginRelease $r) => [
                'id' => $r->id,
                'version' => $r->version,
                'size_kb' => round($r->file_size / 1024, 1),
                'sha256' => $r->sha256,
                'changelog' => $r->changelog,
                'requires_wp' => $r->requires_wp,
                'tested_up_to' => $r->tested_up_to,
                'requires_php' => $r->requires_php,
                'is_active' => (bool) $r->is_active,
                'download_count' => (int) $r->download_count,
                'file_exists' => is_file($r->absoluteFilePath()),
                'uploaded_by' => $r->uploader?->name ?? 'OneAccess Platform',
                'published_at' => $r->published_at?->toIso8601String(),
                'download_url' => route('wp-plugin.releases.download', $r),
            ])
            ->values();

        return Inertia::render('WpPlugin/Index', [
            'plugin' => [
                'name' => 'Techvizo/RMB Connect',
                'slug' => 'techvizo-rmb-connect',
                'version' => $activeVersion,
                'available' => $pluginAvailable,
                'size_kb' => $pluginAvailable ? round((filesize($activePath) ?: 0) / 1024, 1) : 0,
                'sha256' => $activeRelease?->sha256 ?: ($pluginAvailable ? hash_file('sha256', $activePath) : null),
                'requires_wp' => $activeRelease?->requires_wp ?: '6.0',
                'tested_up_to' => $activeRelease?->tested_up_to ?: '6.7',
                'requires_php' => $activeRelease?->requires_php ?: '7.4',
                'changelog' => $activeRelease?->changelog ?: PluginRelease::bundledChangelogFor($activeVersion),
                'published_at' => $activeRelease?->published_at?->toIso8601String(),
                'download_count' => (int) ($activeRelease?->download_count ?? 0),
                'download_url' => route('wp-plugin.download'),
            ],
            'releases' => $releases,
            'connectionKeys' => $this->resolveScopedConnectionKeys($user),
            'platformUrl' => rtrim((string) config('app.url'), '/'),
        ]);
    }

    /**
     * Gather all authorized Company / Branch One-Click WordPress Connection Keys
     * belonging to the user's active workspace scopes (when permitted to manage websites).
     *
     * @return array<int, array<string, mixed>>
     */
    private function resolveScopedConnectionKeys(User $user): array
    {
        if (! $user->hasPermission('websites.manage')) {
            return [];
        }

        $keys = [];
        $seenCompanies = [];
        $seenBranches = [];

        foreach ($user->accessibleWorkspaceScopes() as $scope) {
            $companyId = $scope['company_id'];
            $branchId = $scope['branch_id'];
            $isCompanyWide = ($scope['scope'] ?? '') === Role::SCOPE_ALL_BRANCHES;

            if ($isCompanyWide && $companyId !== null && ! isset($seenCompanies[$companyId])) {
                $company = Company::query()->where('status', Company::STATUS_ACTIVE)->find($companyId);
                if ($company) {
                    $seenCompanies[$companyId] = true;
                    if (! $company->registration_key) {
                        $company->forceFill([
                            'registration_key' => 'oa_creg_'.bin2hex(random_bytes(24)),
                        ])->save();
                    }
                    $encoded = $company->encodedApiKey();
                    if ($encoded) {
                        $keys[] = [
                            'id' => "company-{$company->id}",
                            'type' => 'company',
                            'scope_label' => 'Company Key',
                            'name' => $company->name,
                            'code' => $company->code,
                            'description' => "Connects WordPress sites directly under {$company->name} (all branches).",
                            'api_key' => $encoded,
                        ];
                    }

                    $branches = $company->branches()
                        ->where('status', Branch::STATUS_ACTIVE)
                        ->orderBy('name')
                        ->get();

                    foreach ($branches as $branch) {
                        if (isset($seenBranches[$branch->id])) {
                            continue;
                        }
                        if (! $branch->registration_key) {
                            $branch->forceFill([
                                'registration_key' => 'oa_breg_'.bin2hex(random_bytes(24)),
                            ])->save();
                        }
                        $branchKey = $branch->encodedApiKey();
                        if ($branchKey) {
                            $seenBranches[$branch->id] = true;
                            $keys[] = [
                                'id' => "branch-{$branch->id}",
                                'type' => 'branch',
                                'scope_label' => 'Branch Key',
                                'name' => "{$company->name} — {$branch->name}",
                                'code' => $branch->code,
                                'description' => "Auto-assigns connected WordPress sites directly to branch {$branch->name}.",
                                'api_key' => $branchKey,
                            ];
                        }
                    }
                }
            } elseif ($branchId !== null && ! isset($seenBranches[$branchId])) {
                $branch = Branch::query()->with('company:id,name,code,status')->where('status', Branch::STATUS_ACTIVE)->find($branchId);
                if ($branch && (! $branch->company || $branch->company->isActive())) {
                    if (! $branch->registration_key) {
                        $branch->forceFill([
                            'registration_key' => 'oa_breg_'.bin2hex(random_bytes(24)),
                        ])->save();
                    }
                    $branchKey = $branch->encodedApiKey();
                    if ($branchKey) {
                        $seenBranches[$branch->id] = true;
                        $prefix = $branch->company ? "{$branch->company->name} — " : '';
                        $keys[] = [
                            'id' => "branch-{$branch->id}",
                            'type' => 'branch',
                            'scope_label' => 'Branch Key',
                            'name' => "{$prefix}{$branch->name}",
                            'code' => $branch->code,
                            'description' => "Auto-assigns connected WordPress sites directly to branch {$branch->name}.",
                            'api_key' => $branchKey,
                        ];
                    }
                }
            }
        }

        return $keys;
    }

    public function downloadLatest(Request $request): BinaryFileResponse|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $active = PluginRelease::syncBundledReleaseIfNewer();
        if ($active && is_file($active->absoluteFilePath())) {
            $active->increment('download_count');

            $this->audit->log('website', 'plugin.downloaded', "{$user->email} downloaded Techvizo/RMB Connect v{$active->version}.", [
                'actor_id' => $user->id,
                'metadata' => ['version' => $active->version, 'source' => 'wp_plugin_page'],
            ], 'info', 'success', $request);

            return response()->download($active->absoluteFilePath(), "techvizo-rmb-connect-{$active->version}.zip", [
                'Content-Type' => 'application/zip',
            ]);
        }

        $bundledPath = (string) config('oneaccess.bundled_plugin_zip_path', resource_path('plugins/techvizo-rmb-connect.zip'));
        $fallbackPath = is_file($bundledPath) ? $bundledPath : (string) config('oneaccess.plugin_zip_path');

        if (! is_file($fallbackPath)) {
            return back()->with('error', 'WordPress plugin archive is not currently available on this server.');
        }

        $version = (string) config('oneaccess.plugin_version', '1.2.5');

        $this->audit->log('website', 'plugin.downloaded', "{$user->email} downloaded bundled Techvizo/RMB Connect v{$version}.", [
            'actor_id' => $user->id,
            'metadata' => ['version' => $version, 'source' => 'wp_plugin_page'],
        ], 'info', 'success', $request);

        return response()->download($fallbackPath, "techvizo-rmb-connect-{$version}.zip", [
            'Content-Type' => 'application/zip',
        ]);
    }

    public function downloadRelease(Request $request, PluginRelease $release): BinaryFileResponse|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $path = $release->absoluteFilePath();
        if (! is_file($path)) {
            return back()->with('error', "Release archive for v{$release->version} is missing on disk.");
        }

        $release->increment('download_count');

        $this->audit->log('website', 'plugin.downloaded', "{$user->email} downloaded Techvizo/RMB Connect v{$release->version}.", [
            'actor_id' => $user->id,
            'metadata' => ['version' => $release->version, 'release_id' => $release->id, 'source' => 'wp_plugin_page'],
        ], 'info', 'success', $request);

        return response()->download($path, "techvizo-rmb-connect-{$release->version}.zip", [
            'Content-Type' => 'application/zip',
        ]);
    }
}
