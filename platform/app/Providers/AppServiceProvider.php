<?php

namespace App\Providers;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        ResetPassword::createUrlUsing(fn (User $user, string $token): string => rtrim((string) config('app.url'), '/')
            .route('password.reset', ['token' => $token, 'email' => $user->email], absolute: false));

        RateLimiter::for('plugin-api', function (Request $request) {
            $limit = max(20, SystemSetting::getInt('rate_limit_api_per_min', (int) config('shieldpass.security.rate_limit_api_per_min', 60)));

            return Limit::perMinute($limit)->by($request->header('X-ShieldPass-Site-Key') ?: $request->ip());
        });

        RateLimiter::for('sso-launch', function (Request $request) {
            return Limit::perMinute(30)->by((string) ($request->user()?->id ?: $request->ip()));
        });
    }
}
