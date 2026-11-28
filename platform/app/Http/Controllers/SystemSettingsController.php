<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\AuditLogPrunerService;
use App\Services\BrandingService;
use App\Services\GitHubPlatformUpdater;
use App\Services\MaintenanceService;
use App\Services\SuperAdminAuthorizer;
use App\Services\WpSecurityPolicyService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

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
        private readonly AuditLogPrunerService $logPruner,
        private readonly BrandingService $branding,
        private readonly GitHubPlatformUpdater $githubUpdater,
        private readonly MaintenanceService $maintenance,
        private readonly SuperAdminAuthorizer $superAdminAuth,
        private readonly WpSecurityPolicyService $wpSecurity,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $wpGlobal = $this->wpSecurity->globalPolicy();
        $brandData = $this->branding->resolve();

        return Inertia::render('SystemSettings/Index', [
            'settings' => [
                'platform_name' => $brandData['platform_name'],
                'organisation_name' => $brandData['organisation_name'],
                'brand_tagline' => $brandData['tagline'],
                'use_text_logo' => $brandData['use_text_logo'],
                'two_factor_server_enabled' => SystemSetting::getBool('two_factor_server_enabled', true),
                'allow_2fa_app' => SystemSetting::getBool('allow_2fa_app', true),
                'allow_2fa_email' => SystemSetting::getBool('allow_2fa_email', true),
                'enforce_2fa_all' => SystemSetting::getBool('enforce_2fa_all', false),
                'enforce_2fa_admins' => SystemSetting::getBool('enforce_2fa_admins', true),
                'audit_retention_days' => $this->logPruner->retentionDays(),
                'audit_auto_clear_enabled' => $this->logPruner->isAutoClearEnabled(),
                'audit_last_auto_cleared_at' => $this->logPruner->lastAutoClearedAt(),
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
                'wp_block_user_management' => $wpGlobal['wp_block_user_management'],
            ],
            'wpRoles' => $this->wpSecurity->availableRoles(),
            'github' => $this->githubUpdater->getConfig(),
            'githubStatus' => $this->githubUpdater->currentStatus(),
            'maintenance' => $this->maintenance->configForUi(),
            'timezones' => timezone_identifiers_list(),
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
                'installed_locked' => is_file(config('shieldpass.installer_lock_path')),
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
            'brand_tagline' => ['nullable', 'string', 'max:140'],
            'use_text_logo' => ['sometimes', 'boolean'],
            'two_factor_server_enabled' => ['sometimes', 'boolean'],
            'allow_2fa_app' => ['sometimes', 'boolean'],
            'allow_2fa_email' => ['sometimes', 'boolean'],
            'enforce_2fa_all' => ['required', 'boolean'],
            'enforce_2fa_admins' => ['required', 'boolean'],
            'audit_retention_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'audit_auto_clear_enabled' => ['sometimes', 'boolean'],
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
            'wp_password_rotation_interval_minutes' => ['sometimes', 'integer', 'min:15', 'max:525600'],
            'wp_session_destroy_after_login' => ['sometimes', 'boolean'],
            'wp_session_ttl_minutes' => ['sometimes', 'integer', 'min:5', 'max:525600'],
            'wp_block_login_page' => ['sometimes', 'boolean'],
            'wp_block_login_title' => ['nullable', 'string', 'max:160'],
            'wp_block_login_message' => ['nullable', 'string', 'max:500'],
            'wp_block_login_platform_url' => ['nullable', 'url', 'max:255'],
            'wp_block_user_management' => ['sometimes', 'boolean'],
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
            'wp_block_user_management',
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
                'wp_block_user_management' => array_key_exists('wp_block_user_management', $validated)
                    ? (bool) $validated['wp_block_user_management']
                    : $currentWp['wp_block_user_management'],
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
        if (array_key_exists('use_text_logo', $validated)) {
            SystemSetting::setValue('use_text_logo', (bool) $validated['use_text_logo'] ? '1' : '0', 'system', false, $actor->id);
        }
        if (array_key_exists('audit_auto_clear_enabled', $validated)) {
            SystemSetting::setValue('audit_auto_clear_enabled', (bool) $validated['audit_auto_clear_enabled'] ? '1' : '0', 'system', false, $actor->id);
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

        $skipGenericKeys = array_merge($wpKeys, $mailKeys, ['mail_password', 'clear_mail_password', 'use_text_logo']);
        foreach ($validated as $key => $value) {
            if (in_array($key, $skipGenericKeys, true) || is_array($value)) {
                continue;
            }
            if (in_array($key, ['platform_name', 'organisation_name', 'brand_tagline'], true)) {
                $value = trim((string) ($value ?? ''));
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

        $result = $this->githubUpdater->runUpdate($actor, 'manual_ui');

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function rotateGitHubWebhookSecret(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $authorizer = $this->superAdminAuth->authorize($actor, $request, 'github.webhook_secret_rotated');

        $secret = 'sp_ghwh_'.bin2hex(random_bytes(24));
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

        $days = $this->logPruner->retentionDays();
        $deleted = $this->logPruner->pruneOlderThan($days, $actor->id, 'manual', $request);

        return back()->with('success', "Removed {$deleted} audit log record(s) older than {$days} day(s).");
    }

    public function uploadBrandAsset(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $validated = $request->validate([
            'slot' => ['required', Rule::in(BrandingService::SLOTS)],
            'file' => [
                'required',
                'file',
                'max:2048',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! $value instanceof \Illuminate\Http\UploadedFile) {
                        $fail('Invalid uploaded file.');

                        return;
                    }
                    $ext = strtolower((string) $value->getClientOriginalExtension());
                    $mime = strtolower((string) ($value->getMimeType() ?: $value->getClientMimeType()));
                    $allowedExt = ['png', 'jpg', 'jpeg', 'webp', 'svg', 'ico'];
                    $allowedMime = [
                        'image/png',
                        'image/jpeg',
                        'image/webp',
                        'image/svg+xml',
                        'image/x-icon',
                        'image/vnd.microsoft.icon',
                    ];

                    if (! in_array($ext, $allowedExt, true) && ! in_array($mime, $allowedMime, true)) {
                        $fail('The file must be a PNG, JPG, WebP, SVG, or ICO image.');
                    }
                },
            ],
        ]);

        try {
            $stored = $this->branding->storeAsset($validated['slot'], $request->file('file'), $actor->id);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        $label = match ($validated['slot']) {
            BrandingService::SLOT_ICON => 'Platform Icon & Favicon',
            BrandingService::SLOT_LOGO_DARK => 'Dark-Background Logo',
            default => 'Light-Background Logo',
        };

        $this->audit->log('system', 'system.brand_asset_updated', "Uploaded custom {$label}.", [
            'actor_id' => $actor->id,
            'metadata' => ['slot' => $validated['slot'], 'url' => $stored['url']],
        ], 'info', 'success', $request);

        return back()->with('success', "Uploaded custom {$label}. Updated across the portal, login, emails, and favicon.");
    }

    public function deleteBrandAsset(Request $request, string $slot): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        if (! $this->branding->deleteAsset($slot, $actor->id)) {
            abort(404);
        }

        $this->audit->log('system', 'system.brand_asset_removed', "Reset custom branding asset '{$slot}' to default.", [
            'actor_id' => $actor->id,
            'metadata' => ['slot' => $slot],
        ], 'info', 'success', $request);

        return back()->with('success', 'Reset branding asset back to default.');
    }

    public function serveBrandAsset(string $slot): BinaryFileResponse
    {
        return $this->branding->serveAsset($slot);
    }

    public function updateMaintenance(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $validated = $request->validate([
            'maintenance_mode' => ['required', Rule::in(MaintenanceService::MODES)],
            'maintenance_timezone' => ['required', 'string', Rule::in(timezone_identifiers_list())],
            'maintenance_specific_date' => ['nullable', 'date_format:Y-m-d', 'required_if:maintenance_mode,'.MaintenanceService::MODE_SPECIFIC_DATE],
            'maintenance_specific_start_time' => ['nullable', 'date_format:H:i'],
            'maintenance_specific_end_time' => ['nullable', 'date_format:H:i'],
            'maintenance_range_start' => ['nullable', 'string', 'max:32', 'required_if:maintenance_mode,'.MaintenanceService::MODE_DATE_RANGE],
            'maintenance_range_end' => ['nullable', 'string', 'max:32', 'required_if:maintenance_mode,'.MaintenanceService::MODE_DATE_RANGE],
            'maintenance_manual_until' => ['nullable', 'string', 'max:32'],
            'maintenance_title' => ['nullable', 'string', 'max:120'],
            'maintenance_message' => ['nullable', 'string', 'max:1000'],
            'maintenance_allow_super_admin' => ['sometimes', 'boolean'],
            'maintenance_show_countdown' => ['sometimes', 'boolean'],
        ]);

        $tz = (string) $validated['maintenance_timezone'];

        if ($validated['maintenance_mode'] === MaintenanceService::MODE_SPECIFIC_DATE) {
            $date = (string) ($validated['maintenance_specific_date'] ?? '');
            $startT = (string) ($validated['maintenance_specific_start_time'] ?? '00:00');
            $endT = (string) ($validated['maintenance_specific_end_time'] ?? '23:59');
            $start = CarbonImmutable::parse("{$date}T{$startT}", $tz);
            $end = CarbonImmutable::parse("{$date}T{$endT}:59", $tz);
            if ($end->lte($start)) {
                return back()->withErrors([
                    'maintenance_specific_end_time' => 'End time must be after start time on the selected date.',
                ]);
            }
        }

        if ($validated['maintenance_mode'] === MaintenanceService::MODE_DATE_RANGE) {
            try {
                $rangeStart = CarbonImmutable::parse((string) $validated['maintenance_range_start'], $tz);
                $rangeEnd = CarbonImmutable::parse((string) $validated['maintenance_range_end'], $tz);
            } catch (\Throwable) {
                return back()->withErrors([
                    'maintenance_range_start' => 'Enter valid start and end date-time values.',
                ]);
            }

            if ($rangeEnd->lte($rangeStart)) {
                return back()->withErrors([
                    'maintenance_range_end' => 'End date & time must be strictly after start date & time.',
                ]);
            }
        }

        if ($validated['maintenance_mode'] === MaintenanceService::MODE_ALWAYS && ! empty($validated['maintenance_manual_until'])) {
            try {
                CarbonImmutable::parse((string) $validated['maintenance_manual_until'], $tz);
            } catch (\Throwable) {
                return back()->withErrors([
                    'maintenance_manual_until' => 'Enter a valid expected completion date & time.',
                ]);
            }
        }

        $this->maintenance->updateSettings($validated, $actor->id);
        $eval = $this->maintenance->evaluate();

        $this->audit->log('system', 'system.maintenance_updated', "Updated maintenance mode to '{$eval['mode']}' ({$eval['status']}).", [
            'actor_id' => $actor->id,
            'metadata' => [
                'mode' => $eval['mode'],
                'status' => $eval['status'],
                'timezone' => $eval['timezone'],
                'starts_at' => $eval['starts_at_iso'],
                'ends_at' => $eval['ends_at_iso'],
            ],
        ], 'warning', 'success', $request);

        $flashMsg = match ($eval['status']) {
            'active' => 'Maintenance Mode is now ACTIVE. Visitors see the countdown maintenance page.',
            'scheduled' => "Maintenance window scheduled ({$eval['starts_at_formatted']} → {$eval['ends_at_formatted']}).",
            'completed' => 'Maintenance settings saved (selected schedule window is in the past).',
            default => 'Maintenance Mode turned off. Normal traffic enabled.',
        };

        return back()->with('success', $flashMsg);
    }

    public function rotateMaintenanceBypass(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $token = $this->maintenance->rotateBypassToken($actor->id);
        $request->session()->put('maintenance_bypass_token', $token);

        $this->audit->log('security', 'system.maintenance_bypass_rotated', 'Rotated emergency maintenance bypass link.', [
            'actor_id' => $actor->id,
        ], 'warning', 'success', $request);

        return back()->with('success', 'Generated a new secret maintenance bypass URL.');
    }

    public function previewMaintenance(Request $request): HttpResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        return response()->view('maintenance', $this->maintenance->viewPayload(null, true));
    }

    public function bypassMaintenance(Request $request, string $token): RedirectResponse
    {
        if (! $this->maintenance->matchesBypassToken($token)) {
            abort(403, 'Invalid or expired maintenance bypass link.');
        }

        $request->session()->put('maintenance_bypass_token', $token);

        $target = $request->user() ? route('dashboard') : route('login');

        return redirect($target)->with('success', 'Emergency maintenance bypass activated for your browser session.');
    }
}
