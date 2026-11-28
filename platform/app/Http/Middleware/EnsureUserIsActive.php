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

        if ($user && $user->company_id && $user->company && ! $user->company->isActive()) {
            $this->audit->log('security', 'auth.session_terminated_company_suspended', "Terminated active session for {$user->email}: company {$user->company->name} is {$user->company->status}.", [
                'actor_id' => $user->id,
                'target_user_id' => $user->id,
                'company_id' => $user->company_id,
            ], 'warning', 'failure', $request);

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('error', 'Your company workspace has been suspended. Contact your platform administrator.');
        }

        if ($user) {
            $key = 'shieldpass.auth_password.'.$user->id;
            $session = $request->session();
            $stored = $session->get($key);
            $fingerprint = hash('sha256', $user->getAuthPassword());
            if (is_string($stored) && ! hash_equals($stored, $fingerprint)) {
                Auth::logoutCurrentDevice();
                $session->invalidate();
                $session->regenerateToken();

                return redirect()->route('login')->with('error', 'Your password changed. Please sign in again.');
            }

            $response = $next($request);
            if (Auth::check()) {
                $session->put($key, hash('sha256', $user->getAuthPassword()));
            }

            return $response;
        }

        return $next($request);
    }
}
