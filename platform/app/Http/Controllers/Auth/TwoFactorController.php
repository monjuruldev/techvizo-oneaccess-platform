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
        if (! $user || ! $user->hasTwoFactorEnabled() || $request->session()->get('shieldpass_2fa_verified', false)) {
            return redirect()->route('dashboard');
        }

        $methods = $user->allowedTwoFactorMethods();
        $emailOtp = app(\App\Services\EmailOtpService::class);
        $flashMessage = null;

        if ($methods['email'] && (! $methods['app'] || $request->query('method') === 'email')) {
            $dispatch = $emailOtp->issueAndSend($user, 'login', $request->ip(), force: false);
            if (! empty($dispatch['sent']) || ! empty($dispatch['message'])) {
                $flashMessage = $dispatch['message'];
            }
        }

        $cooldown = 0;
        if ($user->two_factor_email_sent_at && $user->two_factor_email_sent_at->isAfter(now()->subSeconds(\App\Services\EmailOtpService::RESEND_COOLDOWN_SECONDS))) {
            $cooldown = max(1, \App\Services\EmailOtpService::RESEND_COOLDOWN_SECONDS - (now()->getTimestamp() - $user->two_factor_email_sent_at->getTimestamp()));
        }

        return Inertia::render('Auth/TwoFactorChallenge', [
            'email' => $user->email,
            'maskedEmail' => $emailOtp->maskEmail($user->email),
            'methods' => $methods,
            'cooldown' => $cooldown,
            'emailStatus' => $flashMessage,
        ]);
    }

    public function sendEmailCode(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $methods = $user->allowedTwoFactorMethods();

        if (! $methods['email']) {
            return back()->with('error', 'Email Two-Factor Authentication is not enabled for your account.');
        }

        $res = app(\App\Services\EmailOtpService::class)->issueAndSend($user, 'login', $request->ip(), force: false);

        return back()->with($res['ok'] ? 'success' : 'error', $res['message']);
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

        $methods = $user->allowedTwoFactorMethods();
        $requestedMethod = (string) $request->input('method', '');
        $verified = false;
        $method = 'totp';

        if (! empty($data['recovery_code'])) {
            $method = 'recovery_code';
            $verified = $methods['app'] && $this->totp->consumeRecoveryCode($user, (string) $data['recovery_code']);
        } elseif (! empty($data['code'])) {
            if ($requestedMethod === 'email' || (! $methods['app'] && $methods['email'])) {
                $method = 'email_otp';
                $verified = $methods['email'] && app(\App\Services\EmailOtpService::class)->verifyCode($user, (string) $data['code']);
            } elseif ($methods['app'] && $user->two_factor_secret) {
                $matchedStep = $this->totp->verifyCode($user->two_factor_secret, (string) $data['code'], $user->two_factor_last_step);
                if ($matchedStep !== null) {
                    $verified = true;
                    $user->forceFill(['two_factor_last_step' => $matchedStep])->save();
                }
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
        $request->session()->put('shieldpass_2fa_verified', true);

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        $this->audit->log('auth', 'central.login.success', "Employee {$user->email} completed 2FA ({$method}) and signed into ShieldPass.", [
            'actor_id' => $user->id,
            'metadata' => ['method' => $method],
        ], 'info', 'success', $request);

        return redirect()->intended(route('dashboard'));
    }
}
