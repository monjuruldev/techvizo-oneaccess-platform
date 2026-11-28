<?php

namespace App\Http\Middleware;

use App\Services\MaintenanceService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class CheckMaintenanceMode
{
    public function __construct(
        private readonly MaintenanceService $maintenance,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (
            $request->is('up')
            || $request->is('install')
            || $request->is('install/*')
            || $request->is('brand/asset/*')
            || $request->is('api/*')
            || $request->is('maintenance-access/*')
        ) {
            return $next($request);
        }

        $eval = $this->maintenance->evaluate();
        if (! $eval['is_active']) {
            return $next($request);
        }

        // Let authenticated users sign out cleanly
        if ($request->is('logout') && $request->isMethod('POST')) {
            return $next($request);
        }

        // Allow Super Admins (when enabled) or validated emergency bypass sessions
        $user = $request->user();
        if ($user && method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin() && $eval['allow_super_admin']) {
            return $next($request);
        }

        $sessionBypassToken = $request->hasSession() ? (string) $request->session()->get('maintenance_bypass_token', '') : '';
        if ($sessionBypassToken !== '' && $this->maintenance->matchesBypassToken($sessionBypassToken)) {
            return $next($request);
        }

        $payload = $this->maintenance->viewPayload();
        $retryAfter = (string) ($payload['retry_after'] ?? 3600);

        // Force full-page reload when user clicks an Inertia link as maintenance activates
        if ($request->header('X-Inertia')) {
            return response('', 409, [
                'X-Inertia-Location' => $request->fullUrl(),
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            ]);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $payload['message'],
                'maintenance' => [
                    'mode' => $payload['mode'],
                    'title' => $payload['title'],
                    'timezone' => $payload['timezone'],
                    'ends_at' => $payload['ends_at_iso'],
                    'remaining_seconds' => $payload['remaining_seconds'],
                ],
            ], 503, [
                'Retry-After' => $retryAfter,
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            ]);
        }

        return response()
            ->view('maintenance', $payload, 503)
            ->header('Retry-After', $retryAfter)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }
}
