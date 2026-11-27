<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Process;
use ZipArchive;

class GitHubPlatformUpdater
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function getConfig(): array
    {
        $webhookSecret = (string) SystemSetting::getValue('github_webhook_secret', '');
        if ($webhookSecret === '') {
            $webhookSecret = 'sp_ghwh_'.bin2hex(random_bytes(24));
            SystemSetting::setValue('github_webhook_secret', $webhookSecret, 'github', true);
        }

        return [
            'repo' => (string) SystemSetting::getValue('github_repo', ''),
            'branch' => (string) SystemSetting::getValue('github_branch', 'main'),
            'has_token' => (string) SystemSetting::getValue('github_token', '') !== '',
            'webhook_secret' => $webhookSecret,
            'webhook_url' => rtrim((string) config('app.url'), '/').'/api/v1/system/github-webhook',
            'auto_deploy_webhook' => SystemSetting::getBool('github_auto_deploy_webhook', false),
            'last_check_at' => SystemSetting::getValue('github_last_check_at'),
            'last_update_at' => SystemSetting::getValue('github_last_update_at'),
            'last_update_status' => SystemSetting::getValue('github_last_update_status'),
            'last_update_output' => SystemSetting::getValue('github_last_update_output'),
            'latest_remote_sha' => SystemSetting::getValue('github_latest_sha'),
            'latest_remote_message' => SystemSetting::getValue('github_latest_message'),
            'latest_remote_date' => SystemSetting::getValue('github_latest_date'),
        ];
    }

    public function currentStatus(): array
    {
        $gitRoot = $this->detectGitRoot();
        $localSha = null;
        $localBranch = null;

        if ($gitRoot !== null) {
            $shaProc = new Process(['git', 'rev-parse', 'HEAD'], $gitRoot);
            $shaProc->run();
            if ($shaProc->isSuccessful()) {
                $localSha = trim($shaProc->getOutput());
            }

            $branchProc = new Process(['git', 'rev-parse', '--abbrev-ref', 'HEAD'], $gitRoot);
            $branchProc->run();
            if ($branchProc->isSuccessful()) {
                $localBranch = trim($branchProc->getOutput());
            }
        }

        $releaseFile = storage_path('app/platform_release.json');
        if ($localSha === null && is_file($releaseFile)) {
            $meta = json_decode((string) file_get_contents($releaseFile), true);
            if (is_array($meta)) {
                $localSha = $meta['sha'] ?? null;
                $localBranch = $meta['branch'] ?? null;
            }
        }

        $latestRemote = SystemSetting::getValue('github_latest_sha');
        $updateAvailable = ! empty($latestRemote) && (! empty($localSha) ? ! hash_equals((string) $localSha, (string) $latestRemote) : true);

        return [
            'mode' => $gitRoot !== null ? 'git' : 'zipball',
            'git_root' => $gitRoot,
            'current_sha' => $localSha,
            'current_short_sha' => $localSha ? substr($localSha, 0, 7) : null,
            'current_branch' => $localBranch,
            'latest_remote_sha' => $latestRemote,
            'latest_remote_short_sha' => $latestRemote ? substr((string) $latestRemote, 0, 7) : null,
            'update_available' => $updateAvailable,
            'is_locked' => $this->isUpdateLocked(),
            'zip_extension_loaded' => class_exists(ZipArchive::class),
            'phar_extension_loaded' => class_exists(\PharData::class),
        ];
    }

    /**
     * Check whether the platform update lock is currently held without disrupting an active run.
     */
    public function isUpdateLocked(): bool
    {
        try {
            $probe = Cache::lock('shieldpass.platform_update', 5);
            if ($probe->get()) {
                $probe->release();

                return false;
            }

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Force-release a stuck platform update lock (e.g. after a cPanel timeout or crash).
     */
    public function releaseStaleLock(): void
    {
        Cache::lock('shieldpass.platform_update')->forceRelease();
    }

    /**
     * Check private or public GitHub repository for newer commits on the configured branch.
     *
     * @return array{ok: bool, message: string, update_available?: bool, latest_sha?: string, commits?: array<int, array<string, mixed>>}
     */
    public function checkForUpdates(?User $actor = null): array
    {
        $repo = trim((string) SystemSetting::getValue('github_repo', ''));
        $branch = trim((string) SystemSetting::getValue('github_branch', 'main')) ?: 'main';
        $token = (string) SystemSetting::getValue('github_token', '');

        if ($repo === '' || ! str_contains($repo, '/')) {
            return ['ok' => false, 'message' => 'Configure GitHub Repository (owner/repo) first.'];
        }

        $headers = [
            'Accept' => 'application/vnd.github+json',
            'X-GitHub-Api-Version' => '2022-11-28',
            'User-Agent' => 'ShieldPass-Updater/1.0',
        ];
        if ($token !== '') {
            $headers['Authorization'] = 'Bearer '.$token;
        }

        try {
            $response = Http::timeout(15)
                ->withHeaders($headers)
                ->get("https://api.github.com/repos/{$repo}/commits", [
                    'sha' => $branch,
                    'per_page' => 5,
                ]);

            if (! $response->successful()) {
                $err = $response->json('message') ?? ('GitHub API HTTP '.$response->status());

                return ['ok' => false, 'message' => "GitHub check failed: {$err}"];
            }

            $commits = $response->json();
            if (! is_array($commits) || empty($commits[0]['sha'])) {
                return ['ok' => false, 'message' => 'No commits found on branch '.$branch.'.'];
            }

            $latest = $commits[0];
            $latestSha = (string) $latest['sha'];
            $latestMsg = strtok((string) ($latest['commit']['message'] ?? ''), "\n") ?: '';
            $latestDate = (string) ($latest['commit']['committer']['date'] ?? now()->toIso8601String());

            SystemSetting::setValue('github_last_check_at', now()->toIso8601String(), 'github', false, $actor?->id);
            SystemSetting::setValue('github_latest_sha', $latestSha, 'github', false, $actor?->id);
            SystemSetting::setValue('github_latest_message', mb_substr($latestMsg, 0, 250), 'github', false, $actor?->id);
            SystemSetting::setValue('github_latest_date', $latestDate, 'github', false, $actor?->id);

            $status = $this->currentStatus();
            $updateAvailable = empty($status['current_sha']) || ! hash_equals((string) $status['current_sha'], $latestSha);

            $formatted = collect($commits)->map(fn ($c) => [
                'sha' => substr((string) ($c['sha'] ?? ''), 0, 7),
                'message' => strtok((string) ($c['commit']['message'] ?? ''), "\n"),
                'author' => $c['commit']['author']['name'] ?? 'Unknown',
                'date' => $c['commit']['author']['date'] ?? null,
            ])->all();

            return [
                'ok' => true,
                'update_available' => $updateAvailable,
                'latest_sha' => $latestSha,
                'commits' => $formatted,
                'message' => $updateAvailable
                    ? 'Update available: '.substr($latestSha, 0, 7).' — '.$latestMsg
                    : 'Platform is up to date ('.substr($latestSha, 0, 7).').',
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'GitHub connection error: '.$e->getMessage()];
        }
    }

    /**
     * Pull the latest release from private GitHub (via git or authenticated zipball on cPanel),
     * run migrations, clear caches, and repackage the WordPress plugin zip.
     *
     * @return array{ok: bool, message: string, output: string}
     */
    public function runUpdate(?User $actor = null, string $trigger = 'manual', bool $forceUnlock = false): array
    {
        @set_time_limit(300);
        @ignore_user_abort(true);

        if ($forceUnlock) {
            $this->releaseStaleLock();
        }

        $lock = Cache::lock('shieldpass.platform_update', 90);
        if (! $lock->get()) {
            return [
                'ok' => false,
                'message' => 'Another platform update is already in progress (or a previous update timed out). Wait 90 seconds or click "Reset Lock & Retry".',
                'output' => '',
            ];
        }

        $lockReleased = false;
        register_shutdown_function(function () use ($lock, &$lockReleased): void {
            if (! $lockReleased) {
                $err = error_get_last();
                if (is_array($err) && in_array($err['type'] ?? 0, [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
                    try {
                        SystemSetting::setValue('github_last_update_status', 'failure', 'github', false);
                        SystemSetting::setValue('github_last_update_output', 'PHP fatal error during update: '.($err['message'] ?? 'unknown').' in '.($err['file'] ?? '').':'.($err['line'] ?? 0), 'github', false);
                    } catch (\Throwable) {
                        // Best-effort diagnostics write
                    }
                }
                try {
                    $lock->forceRelease();
                } catch (\Throwable) {
                    // Best-effort release
                }
            }
        });

        $logLines = [];
        try {
            $repo = trim((string) SystemSetting::getValue('github_repo', ''));
            $branch = trim((string) SystemSetting::getValue('github_branch', 'main')) ?: 'main';
            $token = (string) SystemSetting::getValue('github_token', '');

            if ($repo === '' || ! str_contains($repo, '/')) {
                return ['ok' => false, 'message' => 'GitHub Repository (owner/repo) is not configured.', 'output' => ''];
            }

            $check = $this->checkForUpdates($actor);
            if (! $check['ok']) {
                return ['ok' => false, 'message' => $check['message'], 'output' => ''];
            }

            $targetSha = (string) ($check['latest_sha'] ?? '');
            $gitRoot = $this->detectGitRoot();

            if ($gitRoot !== null) {
                $logLines[] = "[git] Updating repository at {$gitRoot} (branch: {$branch})...";
                $gitResult = $this->updateViaGit($gitRoot, $repo, $branch, $token);
                $logLines[] = $gitResult['output'];
                if (! $gitResult['ok']) {
                    throw new \RuntimeException($gitResult['error']);
                }
            } else {
                $logLines[] = "[zipball] Downloading authenticated archive for {$repo}@{$branch}...";
                $zipResult = $this->updateViaZipball($repo, $branch, $token);
                $logLines[] = $zipResult['output'];
                if (! $zipResult['ok']) {
                    throw new \RuntimeException($zipResult['error']);
                }
            }

            // Invalidate PHP OPcache & file stat cache immediately so migrations & subsequent requests load fresh classes
            clearstatcache(true);
            if (function_exists('opcache_reset')) {
                @opcache_reset();
                $logLines[] = '[opcache] PHP OPcache reset.';
            }

            // Clear stale route/config/view caches before running migrations
            Artisan::call('optimize:clear');

            // Run database migrations safely
            Artisan::call('migrate', ['--force' => true]);
            $logLines[] = '[migrate] '.trim(Artisan::output());

            // Clear caches again after migrations and reset OPcache cleanly
            Artisan::call('optimize:clear');
            $logLines[] = '[cache] '.trim(Artisan::output());
            clearstatcache(true);
            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }

            // Repackage WordPress plugin zip via pure PHP ZipArchive (cPanel-safe) & auto-publish bundled release
            $this->repackageWordPressPlugin();
            $published = \App\Models\PluginRelease::syncBundledReleaseIfNewer($actor?->id);
            if ($published) {
                $logLines[] = "[wp-plugin] Synced bundled archive (active v{$published->version}).";
            }

            // Record applied version metadata
            File::put(storage_path('app/platform_release.json'), json_encode([
                'repo' => $repo,
                'branch' => $branch,
                'sha' => $targetSha,
                'trigger' => $trigger,
                'updated_at' => now()->toIso8601String(),
            ], JSON_PRETTY_PRINT));

            $output = implode("\n", array_filter($logLines));
            SystemSetting::setValue('github_last_update_at', now()->toIso8601String(), 'github', false, $actor?->id);
            SystemSetting::setValue('github_last_update_status', 'success', 'github', false, $actor?->id);
            SystemSetting::setValue('github_last_update_output', mb_substr($output, 0, 4000), 'github', false, $actor?->id);

            $this->audit->log('system', 'system.platform_updated', "Updated ShieldPass platform from GitHub {$repo}@{$branch} (".substr($targetSha, 0, 7).") via {$trigger}.", [
                'actor_id' => $actor?->id,
                'metadata' => ['repo' => $repo, 'branch' => $branch, 'sha' => $targetSha, 'trigger' => $trigger],
            ], 'info', 'success');

            return [
                'ok' => true,
                'message' => 'Platform updated successfully to commit '.substr($targetSha, 0, 7).' and migrations applied.',
                'output' => $output,
            ];
        } catch (\Throwable $e) {
            $output = implode("\n", array_filter($logLines))."\nERROR: ".$e->getMessage();
            SystemSetting::setValue('github_last_update_at', now()->toIso8601String(), 'github', false, $actor?->id);
            SystemSetting::setValue('github_last_update_status', 'failure', 'github', false, $actor?->id);
            SystemSetting::setValue('github_last_update_output', mb_substr($output, 0, 4000), 'github', false, $actor?->id);

            $this->audit->log('system', 'system.platform_update_failed', 'Platform GitHub update failed: '.$e->getMessage(), [
                'actor_id' => $actor?->id,
                'metadata' => ['trigger' => $trigger],
            ], 'critical', 'failure');

            return [
                'ok' => false,
                'message' => 'Update failed: '.$e->getMessage(),
                'output' => $output,
            ];
        } finally {
            $lockReleased = true;
            try {
                $lock->release();
            } catch (\Throwable) {
                $lock->forceRelease();
            }
        }
    }

    public function verifyWebhookSignature(string $rawBody, string $signatureHeader): bool
    {
        $secret = (string) SystemSetting::getValue('github_webhook_secret', '');
        if ($secret === '' || ! str_starts_with($signatureHeader, 'sha256=')) {
            return false;
        }

        $expected = 'sha256='.hash_hmac('sha256', $rawBody, $secret);

        return hash_equals($expected, $signatureHeader);
    }

    private function detectGitRoot(): ?string
    {
        if (is_dir(base_path('.git'))) {
            return base_path();
        }
        $parent = dirname(base_path());
        if (is_dir($parent.'/.git')) {
            return $parent;
        }

        return null;
    }

    /**
     * @return array{ok: bool, output: string, error: string}
     */
    private function updateViaGit(string $gitRoot, string $repo, string $branch, string $token): array
    {
        $remoteUrl = "https://github.com/{$repo}.git";
        $extraArgs = [];
        if ($token !== '') {
            $basic = base64_encode("x-access-token:{$token}");
            $extraArgs = ['-c', "http.extraheader=AUTHORIZATION: basic {$basic}"];
        }

        $fetchCmd = array_merge(['git'], $extraArgs, ['fetch', $remoteUrl, $branch]);
        $fetch = new Process($fetchCmd, $gitRoot);
        $fetch->setTimeout(120);
        $fetch->run();

        if (! $fetch->isSuccessful()) {
            return ['ok' => false, 'output' => $fetch->getOutput(), 'error' => trim($fetch->getErrorOutput()) ?: 'git fetch failed'];
        }

        $reset = new Process(['git', 'reset', '--hard', 'FETCH_HEAD'], $gitRoot);
        $reset->setTimeout(60);
        $reset->run();

        if (! $reset->isSuccessful()) {
            return ['ok' => false, 'output' => $reset->getOutput(), 'error' => trim($reset->getErrorOutput()) ?: 'git reset failed'];
        }

        return [
            'ok' => true,
            'output' => trim($fetch->getOutput()."\n".$reset->getOutput()),
            'error' => '',
        ];
    }

    /**
     * Fallback updater for shared cPanel deployments uploaded via ZIP (no .git directory).
     * Safely preserves .env, storage/, bootstrap/cache/, and vendor/.
     *
     * @return array{ok: bool, output: string, error: string}
     */
    private function updateViaZipball(string $repo, string $branch, string $token): array
    {
        $tmpDir = storage_path('app/tmp/gh_update_'.uniqid());
        $zipPath = $tmpDir.'/release.zip';
        $extractDir = $tmpDir.'/extracted';
        File::ensureDirectoryExists($extractDir);

        try {
            $headers = [
                'Accept' => 'application/vnd.github+json',
                'X-GitHub-Api-Version' => '2022-11-28',
                'User-Agent' => 'ShieldPass-Updater/1.0',
            ];
            if ($token !== '') {
                $headers['Authorization'] = 'Bearer '.$token;
            }

            $hasZip = class_exists(ZipArchive::class);
            $hasPhar = class_exists(\PharData::class);

            if (! $hasZip && ! $hasPhar) {
                return [
                    'ok' => false,
                    'output' => '',
                    'error' => 'Neither PHP ZipArchive nor PharData extension is enabled on this server. Enable the "zip" extension in cPanel -> Select PHP Version -> Extensions.',
                ];
            }

            if ($hasZip) {
                $response = Http::timeout(120)
                    ->withHeaders($headers)
                    ->sink($zipPath)
                    ->get("https://api.github.com/repos/{$repo}/zipball/{$branch}");

                if (! $response->successful() || ! is_file($zipPath) || filesize($zipPath) === 0) {
                    return ['ok' => false, 'output' => '', 'error' => 'Failed to download GitHub archive (HTTP '.$response->status().').'];
                }

                $zip = new ZipArchive();
                if ($zip->open($zipPath) !== true) {
                    return ['ok' => false, 'output' => '', 'error' => 'Downloaded GitHub archive could not be opened.'];
                }
                $zip->extractTo($extractDir);
                $zip->close();
            } else {
                $tarGzPath = $tmpDir.'/release.tar.gz';
                $response = Http::timeout(120)
                    ->withHeaders($headers)
                    ->sink($tarGzPath)
                    ->get("https://api.github.com/repos/{$repo}/tarball/{$branch}");

                if (! $response->successful() || ! is_file($tarGzPath) || filesize($tarGzPath) === 0) {
                    return ['ok' => false, 'output' => '', 'error' => 'Failed to download GitHub tarball (HTTP '.$response->status().').'];
                }

                $phar = new \PharData($tarGzPath);
                $phar->extractTo($extractDir, null, true);
            }

            $roots = File::directories($extractDir);
            if (empty($roots)) {
                return ['ok' => false, 'output' => '', 'error' => 'Extracted GitHub archive was empty.'];
            }

            $repoExtractRoot = $roots[0];
            $platformSource = is_dir($repoExtractRoot.'/platform') ? $repoExtractRoot.'/platform' : $repoExtractRoot;

            $syncDirs = ['app', 'bootstrap', 'config', 'database', 'resources', 'routes', 'public/build', 'public/brand'];
            $copied = 0;

            foreach ($syncDirs as $relDir) {
                $src = $platformSource.'/'.$relDir;
                $dst = base_path($relDir);
                if (is_dir($src)) {
                    if ($relDir === 'bootstrap') {
                        // Preserve bootstrap/cache
                        foreach (File::files($src) as $file) {
                            File::copy($file->getPathname(), $dst.'/'.$file->getFilename());
                            $copied++;
                        }
                    } else {
                        File::copyDirectory($src, $dst);
                        $copied++;

                        // On cPanel installs where public_html is separate from base_path('public'), keep public_path() in sync too
                        if (in_array($relDir, ['public/build', 'public/brand'], true)) {
                            $pubTarget = public_path(substr($relDir, 7));
                            if (realpath($pubTarget) !== realpath($dst)) {
                                File::ensureDirectoryExists($pubTarget);
                                File::copyDirectory($src, $pubTarget);
                            }
                        }
                    }
                }
            }

            foreach (['favicon.svg', 'favicon.ico', 'apple-touch-icon.png'] as $pubFile) {
                $srcFile = $platformSource.'/public/'.$pubFile;
                if (is_file($srcFile)) {
                    File::copy($srcFile, base_path('public/'.$pubFile));
                    if (realpath(public_path()) !== realpath(base_path('public'))) {
                        File::copy($srcFile, public_path($pubFile));
                    }
                }
            }

            // Also sync bundled WP plugin source and prebuilt ZIP so Integration Settings always serves the latest version
            $wpSrc = $repoExtractRoot.'/wp-plugin/shieldpass-connect';
            $wpDst = dirname(base_path()).'/wp-plugin/shieldpass-connect';
            if (is_dir($wpSrc) && is_writable(dirname(base_path()))) {
                File::ensureDirectoryExists(dirname($wpDst));
                File::copyDirectory($wpSrc, $wpDst);
            }
            $distPluginZip = $repoExtractRoot.'/dist/shieldpass-connect.zip';
            if (is_file($distPluginZip)) {
                $targetZip = config('shieldpass.plugin_zip_path');
                File::ensureDirectoryExists(dirname($targetZip));
                File::copy($distPluginZip, $targetZip);
            }

            foreach (['laravel' => 'shieldpass-laravel-connect.zip', 'magento' => 'shieldpass-magento-connect.zip', 'shopify' => 'shieldpass-shopify-app.zip'] as $connectorKey => $zipName) {
                $connSrc = $repoExtractRoot."/connectors/shieldpass-{$connectorKey}";
                $connDst = dirname(base_path())."/connectors/shieldpass-{$connectorKey}";
                if (is_dir($connSrc) && is_writable(dirname(base_path()))) {
                    File::ensureDirectoryExists(dirname($connDst));
                    File::copyDirectory($connSrc, $connDst);
                }
                $connZipSrc = $repoExtractRoot."/dist/{$zipName}";
                $connZipDst = resource_path("connectors/{$zipName}");
                if (is_file($connZipSrc)) {
                    File::ensureDirectoryExists(dirname($connZipDst));
                    File::copy($connZipSrc, $connZipDst);
                }
            }

            return [
                'ok' => true,
                'output' => "Extracted and synced {$copied} application paths cleanly (preserved .env, storage, vendor).",
                'error' => '',
            ];
        } finally {
            File::deleteDirectory($tmpDir);
        }
    }

    private function repackageWordPressPlugin(): bool
    {
        $pluginDir = dirname(base_path()).'/wp-plugin/shieldpass-connect';
        if (! is_dir($pluginDir) || ! class_exists(ZipArchive::class)) {
            return false;
        }

        $targetZip = config('shieldpass.plugin_zip_path');
        File::ensureDirectoryExists(dirname($targetZip));

        $zip = new ZipArchive();
        if ($zip->open($targetZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return false;
        }

        $files = File::allFiles($pluginDir);
        foreach ($files as $file) {
            $relPath = 'shieldpass-connect/'.str_replace('\\', '/', $file->getRelativePathname());
            $zip->addFile($file->getPathname(), $relPath);
        }
        $zip->close();

        return true;
    }
}
