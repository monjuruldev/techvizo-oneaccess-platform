<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\EmailOtpService;
use App\Services\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProfileController extends Controller
{
    public function __construct(
        private readonly TotpService $totp,
        private readonly EmailOtpService $emailOtp,
        private readonly AuditLogger $audit,
    ) {}

    public function show(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $serverEnabled = SystemSetting::getBool('two_factor_server_enabled', true);
        $allowAppSetting = SystemSetting::getBool('allow_2fa_app', true);
        $allowEmailSetting = SystemSetting::getBool('allow_2fa_email', true);
        $allowApp = $serverEnabled && $allowAppSetting;
        $allowEmail = $serverEnabled && $allowEmailSetting;
        $enforceAll = SystemSetting::getBool('enforce_2fa_all', false);
        $enforceAdmins = SystemSetting::getBool('enforce_2fa_admins', true);
        $policyEnforced = $serverEnabled && ($enforceAll || ($enforceAdmins && $user->isAdmin()));

        $pendingSetup = null;
        if ($allowApp && ! $user->hasAppTwoFactorEnabled() && $user->two_factor_secret) {
            $issuer = (string) SystemSetting::getValue('platform_name', config('shieldpass.platform_name'));
            $uri = $this->totp->provisioningUri($issuer, $user->email, $user->two_factor_secret);
            $pendingSetup = [
                'secret' => $user->two_factor_secret,
                'qr_svg' => $this->totp->generateQrSvg($uri, 200),
            ];
        }

        $recentLogins = ActivityLog::query()
            ->where('actor_id', $user->id)
            ->whereIn('category', ['auth', 'sso', 'security'])
            ->with('website:id,name,url')
            ->latest('created_at')
            ->limit(20)
            ->get()
            ->map(fn (ActivityLog $l) => [
                'id' => $l->id,
                'category' => $l->category,
                'event' => $l->event,
                'status' => $l->status,
                'message' => $l->message,
                'website' => $l->website?->only(['id', 'name', 'url']),
                'ip_address' => $l->ip_address,
                'created_at' => $l->created_at?->toIso8601String(),
            ]);

        $emailCooldown = 0;
        if ($user->two_factor_email_sent_at && $user->two_factor_email_sent_at->isAfter(now()->subSeconds(EmailOtpService::RESEND_COOLDOWN_SECONDS))) {
            $emailCooldown = max(1, EmailOtpService::RESEND_COOLDOWN_SECONDS - (now()->getTimestamp() - $user->two_factor_email_sent_at->getTimestamp()));
        }
        $pendingEmailSetup = (bool) $request->session()->get('shieldpass_pending_email_2fa', false)
            && $allowEmail
            && ! $user->hasEmailTwoFactorEnabled();

        return Inertia::render('Profile/Show', [
            'profile' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'role_label' => $user->roleLabel(),
                'job_title' => $user->job_title,
                'department' => $user->department,
                'phone' => $user->phone,
                'avatar_url' => $user->avatarUrl(),
                'two_factor_enabled' => $user->hasTwoFactorEnabled(),
                'two_factor_app_enabled' => $user->hasAppTwoFactorEnabled(),
                'two_factor_email_enabled' => $user->hasEmailTwoFactorEnabled(),
                'two_factor_email_masked' => $this->emailOtp->maskEmail($user->email),
                'two_factor_confirmed_at' => $user->two_factor_confirmed_at?->toIso8601String(),
                'recovery_codes_remaining' => is_array($user->two_factor_recovery_codes) ? count($user->two_factor_recovery_codes) : 0,
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'last_login_ip' => $user->last_login_ip,
            ],
            'pendingTwoFactor' => $pendingSetup,
            'pendingEmailTwoFactor' => $pendingEmailSetup ? [
                'email' => $user->email,
                'masked_email' => $this->emailOtp->maskEmail($user->email),
                'cooldown' => $emailCooldown,
            ] : null,
            'serverTwoFactor' => [
                'server_enabled' => $serverEnabled,
                'allow_app' => $allowAppSetting,
                'allow_email' => $allowEmailSetting,
                'policy_enforced' => $policyEnforced,
            ],
            'recentLogins' => $recentLogins,
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'job_title' => ['nullable', 'string', 'max:120'],
            'department' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
        ]);

        $updatePayload = [
            'name' => $validated['name'],
            'job_title' => $validated['job_title'] ?? null,
            'department' => $validated['department'] ?? null,
            'phone' => $validated['phone'] ?? null,
        ];
        if (! empty($validated['email'])) {
            $updatePayload['email'] = strtolower(trim($validated['email']));
        }

        $user->update($updatePayload);

        $this->audit->log('auth', 'profile.updated', "Updated profile details for {$user->email}.", [
            'actor_id' => $user->id,
        ], 'info', 'success', $request);

        return back()->with('success', 'Profile updated successfully.');
    }

    public function updateAvatar(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $request->validate([
            'avatar' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $file = $request->file('avatar');
        $ext = strtolower((string) ($file->extension() ?: $file->getClientOriginalExtension() ?: 'png'));
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $ext = 'png';
        }

        $dir = storage_path('app/avatars');
        File::ensureDirectoryExists($dir);

        $filename = 'u_'.$user->id.'_'.Str::lower(Str::random(16)).'.'.$ext;
        $relativePath = 'avatars/'.$filename;
        $file->move($dir, $filename);

        // Clean up previous avatar file if present
        $this->deleteAvatarFile($user->avatar_path);

        $user->forceFill([
            'avatar_path' => $relativePath,
        ])->save();

        $this->audit->log('auth', 'profile.avatar_updated', "Updated profile photo for {$user->email}.", [
            'actor_id' => $user->id,
        ], 'info', 'success', $request);

        return back()->with('success', 'Profile photo updated.');
    }

    public function destroyAvatar(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->deleteAvatarFile($user->avatar_path);

        $user->forceFill([
            'avatar_path' => null,
        ])->save();

        $this->audit->log('auth', 'profile.avatar_removed', "Removed profile photo for {$user->email}.", [
            'actor_id' => $user->id,
        ], 'info', 'success', $request);

        return back()->with('success', 'Profile photo removed.');
    }

    /**
     * Serve a user's uploaded profile image directly from storage (cPanel-safe without requiring public/storage symlinks).
     */
    public function serveAvatar(User $user): BinaryFileResponse
    {
        if (! $user->avatar_path) {
            abort(404);
        }

        $avatarsRoot = realpath(storage_path('app/avatars'));
        $target = realpath(storage_path('app/'.ltrim((string) $user->avatar_path, '/')));

        if (! $avatarsRoot || ! $target || ! str_starts_with($target, $avatarsRoot.DIRECTORY_SEPARATOR) || ! is_file($target)) {
            abort(404);
        }

        return response()->file($target, [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function deleteAvatarFile(?string $relativePath): void
    {
        if (! $relativePath) {
            return;
        }
        $avatarsRoot = realpath(storage_path('app/avatars'));
        $target = realpath(storage_path('app/'.ltrim($relativePath, '/')));
        if ($avatarsRoot && $target && str_starts_with($target, $avatarsRoot.DIRECTORY_SEPARATOR) && is_file($target)) {
            @unlink($target);
        }
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->mixedCase()->numbers()],
        ]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            return back()->withErrors(['current_password' => 'Your current password is incorrect.']);
        }

        $user->forceFill([
            'password' => $validated['password'],
            'must_change_password' => false,
        ])->save();

        $this->audit->log('security', 'profile.password_changed', "Changed central account password for {$user->email}.", [
            'actor_id' => $user->id,
        ], 'info', 'success', $request);

        return back()->with('success', 'Password updated successfully.');
    }

    public function initTwoFactor(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! (SystemSetting::getBool('two_factor_server_enabled', true) && SystemSetting::getBool('allow_2fa_app', true))) {
            return back()->with('error', 'Authenticator App 2FA is currently disabled by server policy.');
        }

        $user->forceFill([
            'two_factor_secret' => $this->totp->generateSecret(),
            'two_factor_app_enabled' => false,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();

        return back()->with('success', 'Scan the QR code with Google Authenticator, 1Password, or Authy and enter the 6-digit code to activate Authenticator 2FA.');
    }

    public function cancelTwoFactor(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->hasAppTwoFactorEnabled()) {
            $user->forceFill([
                'two_factor_secret' => null,
                'two_factor_last_step' => null,
            ])->save();
        }

        return back()->with('success', 'Authenticator App setup cancelled.');
    }

    public function initEmailTwoFactor(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! (SystemSetting::getBool('two_factor_server_enabled', true) && SystemSetting::getBool('allow_2fa_email', true))) {
            return back()->with('error', 'Email Two-Factor Authentication is currently disabled by server policy.');
        }

        $result = $this->emailOtp->issueAndSend($user, 'setup', $request->ip(), force: false);
        if (! $result['ok']) {
            return back()->with('error', $result['message']);
        }

        $request->session()->put('shieldpass_pending_email_2fa', true);

        return back()->with('success', $result['message']);
    }

    public function cancelEmailTwoFactor(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $request->session()->forget('shieldpass_pending_email_2fa');

        if (! $user->hasEmailTwoFactorEnabled()) {
            $user->forceFill([
                'two_factor_email_code_hash' => null,
                'two_factor_email_expires_at' => null,
            ])->save();
        }

        return back()->with('success', 'Email 2FA verification cancelled.');
    }

    public function confirmEmailTwoFactor(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! (SystemSetting::getBool('two_factor_server_enabled', true) && SystemSetting::getBool('allow_2fa_email', true))) {
            return back()->with('error', 'Email Two-Factor Authentication is currently disabled by server policy.');
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'min:6', 'max:12'],
        ]);

        if (! $this->emailOtp->verifyCode($user, (string) $validated['code'])) {
            return back()->withErrors([
                'email_code' => 'Invalid or expired 6-digit email verification code.',
            ]);
        }

        $user->forceFill([
            'two_factor_email_enabled' => true,
        ])->save();

        $request->session()->forget('shieldpass_pending_email_2fa');
        $request->session()->put('shieldpass_2fa_verified', true);

        $this->audit->log('security', 'profile.2fa_email_enabled', "Enabled Email Two-Factor Authentication for {$user->email}.", [
            'actor_id' => $user->id,
            'target_user_id' => $user->id,
        ], 'info', 'success', $request);

        return back()->with('success', 'Email Two-Factor Authentication is now active.');
    }

    public function disableEmailTwoFactor(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        if (! \Illuminate\Support\Facades\Hash::check($validated['password'], $user->password)) {
            return back()->withErrors([
                'password' => 'Incorrect password.',
            ]);
        }

        $serverEnabled = SystemSetting::getBool('two_factor_server_enabled', true);
        $allowApp = $serverEnabled && SystemSetting::getBool('allow_2fa_app', true);
        $enforceAll = SystemSetting::getBool('enforce_2fa_all', false);
        $enforceAdmins = SystemSetting::getBool('enforce_2fa_admins', true);
        $policyRequires2fa = $serverEnabled && ($enforceAll || ($enforceAdmins && $user->isAdmin()));

        if ($policyRequires2fa && ! ($user->hasAppTwoFactorEnabled() && $allowApp)) {
            return back()->with('error', 'Organisation security policy requires at least one active 2FA method on your account.');
        }

        $user->forceFill([
            'two_factor_email_enabled' => false,
            'two_factor_email_code_hash' => null,
            'two_factor_email_expires_at' => null,
            'two_factor_email_sent_at' => null,
        ])->save();

        $request->session()->forget('shieldpass_pending_email_2fa');

        $this->audit->log('security', 'profile.2fa_email_disabled', "Disabled Email Two-Factor Authentication for {$user->email}.", [
            'actor_id' => $user->id,
            'target_user_id' => $user->id,
        ], 'warning', 'success', $request);

        return back()->with('success', 'Email Two-Factor Authentication disabled.');
    }

    public function confirmTwoFactor(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:10'],
        ]);

        if (! $user->two_factor_secret) {
            return back()->with('error', 'Initialize two-factor setup first.');
        }

        $step = $this->totp->verifyCode($user->two_factor_secret, $validated['code']);
        if ($step === null) {
            return back()->withErrors(['code' => 'Invalid 6-digit code. Ensure your device clock is synchronized.']);
        }

        $recovery = $this->totp->generateRecoveryCodes(8);

        if (! (SystemSetting::getBool('two_factor_server_enabled', true) && SystemSetting::getBool('allow_2fa_app', true))) {
            return back()->with('error', 'Authenticator App 2FA is currently disabled by server policy.');
        }

        $user->forceFill([
            'two_factor_app_enabled' => true,
            'two_factor_confirmed_at' => now(),
            'two_factor_last_step' => $step,
            'two_factor_recovery_codes' => $recovery['hashed'],
        ])->save();

        $request->session()->put('shieldpass_2fa_verified', true);

        $request->session()->put('shieldpass_2fa_verified', true);

        $this->audit->log('security', 'profile.2fa_enabled', "Enabled two-factor authentication for {$user->email}.", [
            'actor_id' => $user->id,
        ], 'info', 'success', $request);

        return back()
            ->with('success', 'Two-factor authentication is now active. Save your one-time recovery codes in a secure vault.')
            ->with('recovery_codes', $recovery['plain']);
    }

    public function disableTwoFactor(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        if (! Hash::check($validated['password'], $user->password)) {
            return back()->withErrors(['disable_password' => 'Password verification failed.']);
        }

        $serverEnabled = SystemSetting::getBool('two_factor_server_enabled', true);
        $allowEmail = $serverEnabled && SystemSetting::getBool('allow_2fa_email', true);
        $enforceAll = SystemSetting::getBool('enforce_2fa_all', false);
        $enforceAdmins = SystemSetting::getBool('enforce_2fa_admins', true);
        $policyRequires2fa = $serverEnabled && ($enforceAll || ($enforceAdmins && $user->isAdmin()));

        if ($policyRequires2fa && ! ($user->hasEmailTwoFactorEnabled() && $allowEmail)) {
            return back()->with('error', 'Organisation security policy requires at least one active 2FA method on your account.');
        }

        $user->forceFill([
            'two_factor_app_enabled' => false,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();

        $this->audit->log('security', 'profile.2fa_disabled', "Disabled two-factor authentication for {$user->email}.", [
            'actor_id' => $user->id,
        ], 'warning', 'success', $request);

        return back()->with('warning', 'Two-factor authentication disabled.');
    }

    public function regenerateRecoveryCodes(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->hasAppTwoFactorEnabled()) {
            return back()->with('error', 'Enable 2FA before regenerating recovery codes.');
        }

        $recovery = $this->totp->generateRecoveryCodes(8);
        $user->forceFill([
            'two_factor_recovery_codes' => $recovery['hashed'],
        ])->save();

        $this->audit->log('security', 'profile.2fa_recovery_regenerated', "Regenerated 2FA recovery codes for {$user->email}.", [
            'actor_id' => $user->id,
        ], 'info', 'success', $request);

        return back()
            ->with('success', 'New recovery codes generated. Previous codes are no longer valid.')
            ->with('recovery_codes', $recovery['plain']);
    }
}
