<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\GitHubPlatformUpdater;
use App\Services\SuperAdminAuthorizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SystemSettingsController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly GitHubPlatformUpdater $githubUpdater,
        private readonly SuperAdminAuthorizer $superAdminAuth,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        return Inertia::render('SystemSettings/Index', [
            'settings' => [
                'platform_name' => SystemSetting::getValue('platform_name', config('oneaccess.platform_name')),
                'organisation_name' => SystemSetting::getValue('organisation_name', 'Techvizo/RMB'),
                'enforce_2fa_all' => SystemSetting::getBool('enforce_2fa_all', false),
                'enforce_2fa_admins' => SystemSetting::getBool('enforce_2fa_admins', true),
                'audit_retention_days' => SystemSetting::getInt('audit_retention_days', 365),
                'support_email' => SystemSetting::getValue('support_email', ''),
            ],
            'github' => $this->githubUpdater->getConfig(),
            'githubStatus' => $this->githubUpdater->currentStatus(),
            'diagnostics' => [
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
                'app_env' => config('app.env'),
                'app_url' => config('app.url'),
                'db_driver' => config('database.default'),
                'session_driver' => config('session.driver'),
                'session_lifetime_mins' => config('session.lifetime'),
                'https_request' => $request->isSecure(),
                'last_cron_heartbeat' => SystemSetting::getValue('last_cron_heartbeat'),
                'total_audit_rows' => ActivityLog::query()->count(),
                'installed_locked' => is_file(config('oneaccess.installer_lock_path')),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $validated = $request->validate([
            'platform_name' => ['required', 'string', 'max:120'],
            'organisation_name' => ['required', 'string', 'max:120'],
            'enforce_2fa_all' => ['required', 'boolean'],
            'enforce_2fa_admins' => ['required', 'boolean'],
            'audit_retention_days' => ['required', 'integer', 'min:30', 'max:3650'],
            'support_email' => ['nullable', 'email', 'max:190'],
        ]);

        foreach ($validated as $key => $value) {
            SystemSetting::setValue($key, $value, 'system', false, $actor->id);
        }

        $this->audit->log('system', 'system.settings_updated', 'Super Administrator updated platform system settings.', [
            'actor_id' => $actor->id,
            'metadata' => $validated,
        ], 'warning', 'success', $request);

        return back()->with('success', 'System settings updated.');
    }

    public function saveGitHubConfig(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $validated = $request->validate([
            'github_repo' => ['required', 'string', 'max:150', 'regex:/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/'],
            'github_branch' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_.\/-]+$/'],
            'github_token' => ['nullable', 'string', 'max:300'],
            'github_auto_deploy_webhook' => ['required', 'boolean'],
        ]);

        SystemSetting::setValue('github_repo', trim($validated['github_repo']), 'github', false, $actor->id);
        SystemSetting::setValue('github_branch', trim($validated['github_branch']), 'github', false, $actor->id);
        SystemSetting::setValue('github_auto_deploy_webhook', (bool) $validated['github_auto_deploy_webhook'], 'github', false, $actor->id);

        if (! empty($validated['github_token'])) {
            SystemSetting::setValue('github_token', trim($validated['github_token']), 'github', true, $actor->id);
        }

        $this->audit->log('system', 'github.config_updated', "Updated GitHub update repository configuration ({$validated['github_repo']}@{$validated['github_branch']}).", [
            'actor_id' => $actor->id,
            'metadata' => [
                'repo' => $validated['github_repo'],
                'branch' => $validated['github_branch'],
                'token_updated' => ! empty($validated['github_token']),
                'webhook_enabled' => (bool) $validated['github_auto_deploy_webhook'],
            ],
        ], 'warning', 'success', $request);

        return back()->with('success', 'GitHub private repository settings saved securely.');
    }

    public function checkGitHubUpdate(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $result = $this->githubUpdater->checkForUpdates($actor);

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function runGitHubUpdate(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $forceUnlock = $request->boolean('force_unlock', false);
        $result = $this->githubUpdater->runUpdate($actor, 'manual_ui', $forceUnlock);

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function unlockGitHubUpdater(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $this->githubUpdater->releaseStaleLock();

        $this->audit->log('system', 'github.updater_unlocked', 'Super Administrator manually released GitHub updater lock.', [
            'actor_id' => $actor->id,
        ], 'warning', 'success', $request);

        return back()->with('success', 'GitHub updater lock cleared. You may now run Check for Updates or Update Live Server Now.');
    }

    public function rotateGitHubWebhookSecret(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $authorizer = $this->superAdminAuth->authorize($actor, $request, 'github.webhook_secret_rotated');

        $secret = 'oa_ghwh_'.bin2hex(random_bytes(24));
        SystemSetting::setValue('github_webhook_secret', $secret, 'github', true, $actor->id);

        $this->audit->log('security', 'github.webhook_secret_rotated', 'Rotated GitHub webhook secret.', [
            'actor_id' => $actor->id,
            'metadata' => ['authorized_by_id' => $authorizer->id],
        ], 'warning', 'success', $request);

        return back()->with('success', 'GitHub webhook secret rotated safely (connected sites are unaffected). Update the secret in your GitHub repository webhook settings.');
    }

    public function pruneLogs(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $days = max(30, SystemSetting::getInt('audit_retention_days', 365));
        $deleted = ActivityLog::query()
            ->where('created_at', '<', now()->subDays($days))
            ->delete();

        $this->audit->log('system', 'system.logs_pruned', "Pruned {$deleted} audit log records older than {$days} days.", [
            'actor_id' => $actor->id,
            'metadata' => ['deleted' => $deleted, 'retention_days' => $days],
        ], 'info', 'success', $request);

        return back()->with('success', "Removed {$deleted} audit log record(s) older than {$days} days.");
    }
}
