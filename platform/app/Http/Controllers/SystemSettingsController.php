<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\GitHubPlatformUpdater;
use App\Services\SuperAdminAuthorizer;
use App\Services\WpSecurityPolicyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SystemSettingsController extends Controller
{
    public function sendTestEmail(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $validated = $request->validate([
            'test_email' => ['nullable', 'email', 'max:190'],
        ]);

        $recipient = trim((string) ($validated['test_email'] ?? '')) ?: $actor->email;
        $result = app(\App\Services\EmailOtpService::class)->sendTestEmail($recipient, $request->ip());

        $this->audit->log('security', 'settings.mail_test', "Dispatched 2FA test email to {$recipient}: ".($result['ok'] ? 'success' : 'failed'), [
            'actor_id' => $actor->id,
        ], $result['ok'] ? 'info' : 'warning', $result['ok'] ? 'success' : 'failure', $request);

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly GitHubPlatformUpdater $githubUpdater,
        private readonly SuperAdminAuthorizer $superAdminAuth,
        private readonly WpSecurityPolicyService $wpSecurity,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $wpGlobal = $this->wpSecurity->globalPolicy();

        return Inertia::render('SystemSettings/Index', [
            'settings' => [
                'platform_name' => SystemSetting::getValue('platform_name', config('oneaccess.platform_name')),
                'organisation_name' => SystemSetting::getValue('organisation_name', 'Techvizo/RMB'),
                'two_factor_server_enabled' => SystemSetting::getBool('two_factor_server_enabled', true),
                'allow_2fa_app' => SystemSetting::getBool('allow_2fa_app', true),
                'allow_2fa_email' => SystemSetting::getBool('allow_2fa_email', true),
                'enforce_2fa_all' => SystemSetting::getBool('enforce_2fa_all', false),
                'enforce_2fa_admins' => SystemSetting::getBool('enforce_2fa_admins', true),
                'block_user_mgmt_admin' => SystemSetting::getBool('block_user_mgmt_admin', true),
                'block_user_mgmt_super_admin' => SystemSetting::getBool('block_user_mgmt_super_admin', true),
                'audit_retention_days' => SystemSetting::getInt('audit_retention_days', 365),
                'support_email' => SystemSetting::getValue('support_email', ''),
                'mail_mailer' => SystemSetting::getValue('mail_mailer', 'env'),
                'mail_host' => SystemSetting::getValue('mail_host', ''),
                'mail_port' => SystemSetting::getInt('mail_port', 587),
                'mail_encryption' => SystemSetting::getValue('mail_encryption', 'tls'),
                'mail_username' => SystemSetting::getValue('mail_username', ''),
                'mail_password_set' => SystemSetting::getValue('mail_password', '') !== '',
                'mail_from_address' => SystemSetting::getValue('mail_from_address', ''),
                'mail_from_name' => SystemSetting::getValue('mail_from_name', ''),
                'wp_password_rotation_enabled' => $wpGlobal['wp_password_rotation_enabled'],
                'wp_password_rotation_roles' => $wpGlobal['wp_password_rotation_roles'],
                'wp_password_rotation_interval_minutes' => $wpGlobal['wp_password_rotation_interval_minutes'],
                'wp_session_destroy_after_login' => $wpGlobal['wp_session_destroy_after_login'],
                'wp_session_ttl_minutes' => $wpGlobal['wp_session_ttl_minutes'],
                'wp_block_login_page' => $wpGlobal['wp_block_login_page'],
                'wp_block_login_title' => $wpGlobal['wp_block_login_title'],
                'wp_block_login_message' => $wpGlobal['wp_block_login_message'],
                'wp_block_login_platform_url' => $wpGlobal['wp_block_login_platform_url'],
            ],
            'wpRoles' => $this->wpSecurity->availableRoles(),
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

        $validWpRoles = array_keys($this->wpSecurity->availableRoles());

        $validated = $request->validate([
            'platform_name' => ['required', 'string', 'max:120'],
            'organisation_name' => ['required', 'string', 'max:120'],
            'two_factor_server_enabled' => ['sometimes', 'boolean'],
            'allow_2fa_app' => ['sometimes', 'boolean'],
            'allow_2fa_email' => ['sometimes', 'boolean'],
            'enforce_2fa_all' => ['required', 'boolean'],
            'enforce_2fa_admins' => ['required', 'boolean'],
            'block_user_mgmt_admin' => ['sometimes', 'boolean'],
            'block_user_mgmt_super_admin' => ['sometimes', 'boolean'],
            'audit_retention_days' => ['required', 'integer', 'min:30', 'max:3650'],
            'support_email' => ['nullable', 'email', 'max:190'],
            'mail_mailer' => ['sometimes', 'in:env,smtp,sendmail,log'],
            'mail_host' => ['nullable', 'string', 'max:190'],
            'mail_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'mail_encryption' => ['nullable', 'in:tls,ssl,none'],
            'mail_username' => ['nullable', 'string', 'max:190'],
            'mail_password' => ['nullable', 'string', 'max:255'],
            'clear_mail_password' => ['sometimes', 'boolean'],
            'mail_from_address' => ['nullable', 'email', 'max:190'],
            'mail_from_name' => ['nullable', 'string', 'max:120'],
            'wp_password_rotation_enabled' => ['sometimes', 'boolean'],
            'wp_password_rotation_roles' => ['sometimes', 'array'],
            'wp_password_rotation_roles.*' => ['string', Rule::in($validWpRoles)],
            'wp_password_rotation_interval_minutes' => ['sometimes', 'integer', 'min:15', 'max:10080'],
            'wp_session_destroy_after_login' => ['sometimes', 'boolean'],
            'wp_session_ttl_minutes' => ['sometimes', 'integer', 'min:5', 'max:1440'],
            'wp_block_login_page' => ['sometimes', 'boolean'],
            'wp_block_login_title' => ['nullable', 'string', 'max:160'],
            'wp_block_login_message' => ['nullable', 'string', 'max:500'],
            'wp_block_login_platform_url' => ['nullable', 'url', 'max:255'],
        ]);

        $wpKeys = [
            'wp_password_rotation_enabled',
            'wp_password_rotation_roles',
            'wp_password_rotation_interval_minutes',
            'wp_session_destroy_after_login',
            'wp_session_ttl_minutes',
            'wp_block_login_page',
            'wp_block_login_title',
            'wp_block_login_message',
            'wp_block_login_platform_url',
        ];
        $hasWpUpdate = collect($wpKeys)->contains(fn (string $k) => array_key_exists($k, $validated));
        if ($hasWpUpdate) {
            $currentWp = $this->wpSecurity->globalPolicy();
            $nextRotationOn = array_key_exists('wp_password_rotation_enabled', $validated)
                ? (bool) $validated['wp_password_rotation_enabled']
                : $currentWp['wp_password_rotation_enabled'];
            $nextRoles = array_key_exists('wp_password_rotation_roles', $validated)
                ? $this->wpSecurity->sanitizeRoles($validated['wp_password_rotation_roles'], false)
                : $currentWp['wp_password_rotation_roles'];

            if ($nextRotationOn && $nextRoles === []) {
                return back()->withErrors([
                    'wp_password_rotation_roles' => 'Select at least one WordPress role when Password Rotation is enabled.',
                ]);
            }

            $this->wpSecurity->saveGlobalPolicy([
                'wp_password_rotation_enabled' => $nextRotationOn,
                'wp_password_rotation_roles' => $nextRoles,
                'wp_password_rotation_interval_minutes' => $validated['wp_password_rotation_interval_minutes'] ?? $currentWp['wp_password_rotation_interval_minutes'],
                'wp_session_destroy_after_login' => array_key_exists('wp_session_destroy_after_login', $validated)
                    ? (bool) $validated['wp_session_destroy_after_login']
                    : $currentWp['wp_session_destroy_after_login'],
                'wp_session_ttl_minutes' => $validated['wp_session_ttl_minutes'] ?? $currentWp['wp_session_ttl_minutes'],
                'wp_block_login_page' => array_key_exists('wp_block_login_page', $validated)
                    ? (bool) $validated['wp_block_login_page']
                    : $currentWp['wp_block_login_page'],
                'wp_block_login_title' => array_key_exists('wp_block_login_title', $validated)
                    ? $validated['wp_block_login_title']
                    : $currentWp['wp_block_login_title'],
                'wp_block_login_message' => array_key_exists('wp_block_login_message', $validated)
                    ? $validated['wp_block_login_message']
                    : $currentWp['wp_block_login_message'],
                'wp_block_login_platform_url' => array_key_exists('wp_block_login_platform_url', $validated)
                    ? $validated['wp_block_login_platform_url']
                    : $currentWp['wp_block_login_platform_url'],
            ], $actor->id);
        }

        $serverEnabled = array_key_exists('two_factor_server_enabled', $validated)
            ? (bool) $validated['two_factor_server_enabled']
            : SystemSetting::getBool('two_factor_server_enabled', true);
        $allowApp = array_key_exists('allow_2fa_app', $validated)
            ? (bool) $validated['allow_2fa_app']
            : SystemSetting::getBool('allow_2fa_app', true);
        $allowEmail = array_key_exists('allow_2fa_email', $validated)
            ? (bool) $validated['allow_2fa_email']
            : SystemSetting::getBool('allow_2fa_email', true);

        if ($serverEnabled && ! $allowApp && ! $allowEmail) {
            return back()->withErrors([
                'allow_2fa_app' => 'Keep at least one Two-Factor Authentication method (Authenticator App or Email OTP) active while Server 2FA is On.',
            ]);
        }

        if (array_key_exists('two_factor_server_enabled', $validated)) {
            SystemSetting::setValue('two_factor_server_enabled', $serverEnabled ? '1' : '0', 'security', false, $actor->id);
        }
        if (array_key_exists('allow_2fa_app', $validated)) {
            SystemSetting::setValue('allow_2fa_app', $allowApp ? '1' : '0', 'security', false, $actor->id);
        }
        if (array_key_exists('allow_2fa_email', $validated)) {
            SystemSetting::setValue('allow_2fa_email', $allowEmail ? '1' : '0', 'security', false, $actor->id);
        }
        if (array_key_exists('block_user_mgmt_admin', $validated)) {
            SystemSetting::setValue('block_user_mgmt_admin', (bool) $validated['block_user_mgmt_admin'] ? '1' : '0', 'security', false, $actor->id);
        }
        if (array_key_exists('block_user_mgmt_super_admin', $validated)) {
            SystemSetting::setValue('block_user_mgmt_super_admin', (bool) $validated['block_user_mgmt_super_admin'] ? '1' : '0', 'security', false, $actor->id);
        }

        $mailKeys = ['mail_mailer', 'mail_host', 'mail_port', 'mail_encryption', 'mail_username', 'mail_from_address', 'mail_from_name'];
        foreach ($mailKeys as $mailKey) {
            if (array_key_exists($mailKey, $validated)) {
                SystemSetting::setValue($mailKey, $validated[$mailKey] ?? '', 'mail', false, $actor->id);
            }
        }
        if (! empty($validated['clear_mail_password'])) {
            SystemSetting::setValue('mail_password', '', 'mail', false, $actor->id);
        } elseif (! empty($validated['mail_password'])) {
            SystemSetting::setValue('mail_password', (string) $validated['mail_password'], 'mail', true, $actor->id);
        }

        $skipGenericKeys = array_merge($wpKeys, $mailKeys, ['mail_password', 'clear_mail_password']);
        foreach ($validated as $key => $value) {
            if (in_array($key, $skipGenericKeys, true) || is_array($value)) {
                continue;
            }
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
