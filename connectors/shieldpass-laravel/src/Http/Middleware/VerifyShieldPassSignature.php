<?php

namespace ShieldPass\LaravelConnect\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use ShieldPass\LaravelConnect\Support\ConnectionStore;
use ShieldPass\LaravelConnect\Support\ShieldPassCrypto;
use Symfony\Component\HttpFoundation\Response;

class VerifyShieldPassSignature
{
    public function __construct(private readonly ShieldPassCrypto $crypto, private readonly ConnectionStore $connections) {}

    public function handle(Request $request, Closure $next, string $allowHttp = 'false', string $requireTls = 'false'): Response
    {
        $connection = $this->connections->current();
        $configuredSiteKey = $connection['site_key'];
        $configuredSecret = $connection['site_secret'];

        if ($configuredSiteKey === '' || $configuredSecret === '') {
            return response()->json(['message' => 'ShieldPass Laravel Connect is not configured.'], 401);
        }

        $requireHttps = (bool) config('shieldpass-connect.require_https', true);
        if (($requireTls === 'true' && ! $request->isSecure())
            || ($allowHttp !== 'true' && $requireHttps && ! $this->crypto->isHttpsRequest($request))) {
            return response()->json(['message' => 'HTTPS is required for ShieldPass requests.'], 403);
        }

        $siteKey = (string) $request->header('X-ShieldPass-Site-Key', '');
        $timestamp = (string) $request->header('X-ShieldPass-Timestamp', '');
        $nonce = (string) $request->header('X-ShieldPass-Nonce', '');
        $signature = (string) $request->header('X-ShieldPass-Signature', '');

        if (! hash_equals($configuredSiteKey, $siteKey)) {
            return response()->json(['message' => 'Site key mismatch.'], 401);
        }

        if ($timestamp === '' || ! ctype_digit($timestamp) || $nonce === '' || $signature === '') {
            return response()->json(['message' => 'Missing authentication headers.'], 401);
        }

        $skew = max(10, (int) config('shieldpass-connect.clock_skew', 30));
        if (abs(time() - (int) $timestamp) > $skew) {
            return response()->json(['message' => 'Request timestamp outside allowed clock skew window.'], 401);
        }

        $path = '/'.ltrim($request->getPathInfo(), '/');
        $expected = $this->crypto->computeRequestSignature(
            $configuredSecret,
            $request->method(),
            $path,
            $timestamp,
            $nonce,
            $request->getContent()
        );

        if (! hash_equals($expected, $signature)) {
            return response()->json(['message' => 'Invalid HMAC signature.'], 401);
        }

        $nonceKey = 'rest_'.hash('sha256', $nonce);
        if (! $this->crypto->consumeJti($nonceKey, time() + ($skew * 3))) {
            return response()->json(['message' => 'Replayed request nonce rejected.'], 401);
        }

        $request->attributes->set('shieldpass.connection', $connection);

        return $next($request);
    }
}
