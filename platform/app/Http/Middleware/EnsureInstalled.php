<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->runningUnitTests()) {
            return $next($request);
        }

        if ($request->is('install') || $request->is('install/*') || $request->is('up')) {
            return $next($request);
        }

        $lockFile = config('shieldpass.installer_lock_path', storage_path('app/installed.lock'));
        if (! is_file($lockFile)) {
            return redirect()->route('install.index');
        }

        return $next($request);
    }
}
