<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\EmailOtpService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Inertia\Inertia;
use Throwable;

class PasswordResetController extends Controller
{
    public function requestForm(): \Inertia\Response
    {
        return Inertia::render('Auth/PasswordReset');
    }

    public function send(Request $request, EmailOtpService $mailer): RedirectResponse
    {
        $email = Str::lower($request->validate(['email' => ['required', 'email', 'max:190']])['email']);
        $user = User::query()->where('email', $email)->where('is_active', true)->first();

        if ($user && $this->companyAllowsReset($user)) {
            try {
                $dispatch = app(\App\Services\EmailTemplateService::class)->dispatchWithFailover(function () use ($email): void {
                    Password::sendResetLink(['email' => $email, 'is_active' => true]);
                });
                if (! $dispatch['ok']) {
                    app(\App\Services\AuditLogger::class)->log(
                        'security',
                        'email.password_reset_failed',
                        "Password reset email for {$email} failed: ".Str::limit((string) $dispatch['error'], 260),
                        ['target_user_id' => $user->id],
                        'warning',
                        'failure',
                        $request
                    );
                }
            } catch (Throwable) {
                // Email failures must not disclose account existence or password reset tokens.
            }
        }

        return back()->with('success', 'If your account can be reset, you’ll receive an email with a link.');
    }

    public function resetForm(Request $request, string $token): Response
    {
        return Inertia::render('Auth/PasswordReset', [
            'token' => $token,
            'email' => $request->string('email')->toString(),
        ])->toResponse($request)
            ->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function reset(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'token' => ['required', 'string', 'max:128'],
            'password' => ['required', 'confirmed', 'max:72', PasswordRule::min(10)->mixedCase()->numbers()],
        ]);
        $credentials['email'] = Str::lower($credentials['email']);
        $status = DB::transaction(function () use ($credentials): string {
            $user = User::query()->where('email', $credentials['email'])->where('is_active', true)->lockForUpdate()->first();
            if (! $user || ! $this->companyAllowsReset($user)) {
                return Password::INVALID_TOKEN;
            }

            return Password::reset($credentials + ['is_active' => true], function (User $user, string $password): void {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                if (config('session.driver') === 'database') {
                    DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
                        ->where('user_id', $user->id)->delete();
                }
                event(new PasswordReset($user));
            });
        });

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('success', 'Password reset. Sign in with your new password.')
            : back()->withErrors(['email' => 'This reset link is invalid or expired. Request a new link.']);
    }

    private function companyAllowsReset(User $user): bool
    {
        return $user->company_id === null || $user->company?->isActive() === true;
    }
}
