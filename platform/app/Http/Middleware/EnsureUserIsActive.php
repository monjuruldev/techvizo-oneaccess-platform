<?php

namespace App\Http\Middleware;

use App\Services\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! $user->is_active) {
            $this->audit->log('security', 'auth.session_terminated_inactive', "Terminated active session for deactivated account {$user->email}.", [
                'actor_id' => $user->id,
                'target_user_id' => $user->id,
            ], 'warning', 'failure', $request);

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('error', 'Your account has been deactivated. Contact your administrator.');
        }

        return $next($request);
    }
}
