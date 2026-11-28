<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function show(): Response
    {
        return Inertia::render('Auth/Login', [
            'platformName' => SystemSetting::getValue('platform_name', config('shieldpass.platform_name')),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ]);

        $email = Str::lower(trim($credentials['email']));
        $throttleKey = 'login:'.sha1($email.'|'.$request->ip());
        $maxAttempts = max(3, SystemSetting::getInt('rate_limit_login_per_min', (int) config('shieldpass.security.rate_limit_login_per_min', 10)));

        if (RateLimiter::tooManyAttempts($throttleKey, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $this->audit->log('security', 'central.login.rate_limited', "Rate limited login attempts for {$email}.", [
                'metadata' => ['email' => $email, 'retry_after' => $seconds],
            ], 'warning', 'failure', $request);

            throw ValidationException::withMessages([
                'email' => "Too many login attempts. Please try again in {$seconds} seconds.",
            ]);
        }

        $user = User::query()->where('email', $email)->first();

        if ($user && ! $user->is_active) {
            RateLimiter::hit($throttleKey, 60);
            $this->audit->log('security', 'central.login.blocked_inactive', "Blocked login attempt for deactivated account {$email}.", [
                'target_user_id' => $user->id,
            ], 'warning', 'failure', $request);

            throw ValidationException::withMessages([
                'email' => 'This account has been deactivated. Contact your administrator.',
            ]);
        }

        if ($user && $user->company_id && $user->company && ! $user->company->isActive()) {
            RateLimiter::hit($throttleKey, 60);
            $this->audit->log('security', 'central.login.blocked_company_suspended', "Blocked login attempt for {$email}: company {$user->company->name} is {$user->company->status}.", [
                'target_user_id' => $user->id,
                'company_id' => $user->company_id,
            ], 'warning', 'failure', $request);

            throw ValidationException::withMessages([
                'email' => 'Your company workspace is currently suspended or inactive. Contact your platform administrator.',
            ]);
        }

        if (! Auth::attempt(['email' => $email, 'password' => $credentials['password'], 'is_active' => true], (bool) ($credentials['remember'] ?? false))) {
            RateLimiter::hit($throttleKey, 60);
            $this->audit->log('auth', 'central.login.failed', "Failed central login attempt for {$email}.", [
                'target_user_id' => $user?->id,
                'metadata' => ['email' => $email],
            ], 'warning', 'failure', $request);

            throw ValidationException::withMessages([
                'email' => 'These credentials do not match our records.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();

        /** @var User $authedUser */
        $authedUser = Auth::user();
        $request->session()->put('shieldpass.auth_password.'.$authedUser->id, hash('sha256', $authedUser->getAuthPassword()));

        if ($authedUser->hasTwoFactorEnabled()) {
            $request->session()->put('shieldpass_2fa_verified', false);

            return redirect()->route('two-factor.challenge');
        }

        $request->session()->put('shieldpass_2fa_verified', true);
        $authedUser->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        $this->audit->log('auth', 'central.login.success', "Employee {$authedUser->email} signed into ShieldPass.", [
            'actor_id' => $authedUser->id,
        ], 'info', 'success', $request);

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user) {
            $this->audit->log('auth', 'central.logout', "Employee {$user->email} signed out of ShieldPass.", [
                'actor_id' => $user->id,
            ], 'info', 'success', $request);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'You have been signed out securely.');
    }
}
