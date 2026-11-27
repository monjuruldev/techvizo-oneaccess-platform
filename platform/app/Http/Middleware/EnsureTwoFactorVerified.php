<?php

namespace App\Http\Middleware;

use App\Models\SystemSetting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTwoFactorVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        if ($request->routeIs('two-factor.*', 'logout', 'profile.*')) {
            return $next($request);
        }

        // If server-wide 2FA toggle is off, never force enrollment or block navigation
        if (! SystemSetting::getBool('two_factor_server_enabled', true)) {
            return $next($request);
        }

        // If user has 2FA enabled, ensure they passed 2FA challenge in this session
        if ($user->hasTwoFactorEnabled() && ! $request->session()->get('shieldpass_2fa_verified', false)) {
            return redirect()->route('two-factor.challenge');
        }

        // If platform policy enforces 2FA and user hasn't enrolled yet, guide to profile 2FA setup
        $enforceAll = SystemSetting::getBool('enforce_2fa_all', false);
        $enforceAdmins = SystemSetting::getBool('enforce_2fa_admins', false);

        if (! $user->hasTwoFactorEnabled() && ($enforceAll || ($enforceAdmins && $user->isAdmin()))) {
            return redirect()->route('profile.show')
                ->with('warning', 'Two-factor authentication is required by organisation policy. Please enable Authenticator App or Email 2FA below to continue.');
        }

        return $next($request);
    }
}
