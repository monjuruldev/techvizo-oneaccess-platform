<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function __construct(
        private readonly TotpService $totp,
        private readonly AuditLogger $audit,
    ) {}

    public function show(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $pendingSetup = null;
        if (! $user->hasTwoFactorEnabled() && $user->two_factor_secret) {
            $issuer = (string) SystemSetting::getValue('platform_name', config('oneaccess.platform_name'));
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
                'two_factor_enabled' => $user->hasTwoFactorEnabled(),
                'two_factor_confirmed_at' => $user->two_factor_confirmed_at?->toIso8601String(),
                'recovery_codes_remaining' => is_array($user->two_factor_recovery_codes) ? count($user->two_factor_recovery_codes) : 0,
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'last_login_ip' => $user->last_login_ip,
            ],
            'pendingTwoFactor' => $pendingSetup,
            'recentLogins' => $recentLogins,
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'job_title' => ['nullable', 'string', 'max:120'],
            'department' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
        ]);

        $user->update([
            'name' => $validated['name'],
            'email' => strtolower(trim($validated['email'])),
            'job_title' => $validated['job_title'] ?? null,
            'department' => $validated['department'] ?? null,
            'phone' => $validated['phone'] ?? null,
        ]);

        $this->audit->log('auth', 'profile.updated', "Updated profile details for {$user->email}.", [
            'actor_id' => $user->id,
        ], 'info', 'success', $request);

        return back()->with('success', 'Profile updated successfully.');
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

        $user->forceFill([
            'two_factor_secret' => $this->totp->generateSecret(),
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();

        return back()->with('success', 'Scan the QR code with Google Authenticator, 1Password, or Authy and enter the 6-digit code to activate 2FA.');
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

        $user->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_last_step' => $step,
            'two_factor_recovery_codes' => $recovery['hashed'],
        ])->save();

        $request->session()->put('oneaccess_2fa_verified', true);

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

        $enforceAll = SystemSetting::getBool('enforce_2fa_all', false);
        $enforceAdmins = SystemSetting::getBool('enforce_2fa_admins', false);
        if ($enforceAll || ($enforceAdmins && $user->isAdmin())) {
            return back()->with('error', 'Organisation security policy requires 2FA on your account.');
        }

        $user->forceFill([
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

        if (! $user->hasTwoFactorEnabled()) {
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
