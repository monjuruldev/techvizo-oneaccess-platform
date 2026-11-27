<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureNotInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        $lockFile = config('shieldpass.installer_lock_path', storage_path('app/installed.lock'));
        if (is_file($lockFile)) {
            abort(404);
        }

        return $next($request);
    }
}
