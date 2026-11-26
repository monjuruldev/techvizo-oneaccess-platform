<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TwoFactorController extends Controller
{
    public function __construct(
        private readonly TotpService $totp,
        private readonly AuditLogger $audit,
    ) {}

    public function show(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if (! $user || ! $user->hasTwoFactorEnabled() || $request->session()->get('oneaccess_2fa_verified', false)) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('Auth/TwoFactorChallenge', [
            'email' => $user->email,
        ]);
    }

    public function verify(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:20'],
            'recovery_code' => ['nullable', 'string', 'max:32'],
        ]);

        $throttleKey = '2fa:'.$user->id.'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 8)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            throw ValidationException::withMessages([
                'code' => "Too many verification attempts. Try again in {$seconds} seconds.",
            ]);
        }

        $verified = false;
        $method = 'totp';

        if (! empty($data['recovery_code'])) {
            $method = 'recovery_code';
            $verified = $this->totp->consumeRecoveryCode($user, (string) $data['recovery_code']);
        } elseif (! empty($data['code']) && $user->two_factor_secret) {
            $matchedStep = $this->totp->verifyCode($user->two_factor_secret, (string) $data['code'], $user->two_factor_last_step);
            if ($matchedStep !== null) {
                $verified = true;
                $user->forceFill(['two_factor_last_step' => $matchedStep])->save();
            }
        }

        if (! $verified) {
            RateLimiter::hit($throttleKey, 60);
            $this->audit->log('security', 'central.2fa.failed', "Failed 2FA verification ({$method}) for {$user->email}.", [
                'actor_id' => $user->id,
                'metadata' => ['method' => $method],
            ], 'warning', 'failure', $request);

            throw ValidationException::withMessages([
                $method === 'recovery_code' ? 'recovery_code' : 'code' => 'Invalid or already used verification code.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();
        $request->session()->put('oneaccess_2fa_verified', true);

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        $this->audit->log('auth', 'central.login.success', "Employee {$user->email} completed 2FA ({$method}) and signed into OneAccess.", [
            'actor_id' => $user->id,
            'metadata' => ['method' => $method],
        ], 'info', 'success', $request);

        return redirect()->intended(route('dashboard'));
    }
}
