<?php

namespace ShieldPass\LaravelConnect\Support;

use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class ShieldPassCrypto
{
    public function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public function base64UrlDecode(string $data): ?string
    {
        $remainder = strlen($data) % 4;
        if ($remainder !== 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($data, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }

    public function computeRequestSignature(
        string $secret,
        string $method,
        string $path,
        string $timestamp,
        string $nonce,
        string $rawBody = ''
    ): string {
        $canonical = implode("\n", [
            strtoupper($method),
            '/'.ltrim($path, '/'),
            $timestamp,
            $nonce,
            hash('sha256', $rawBody),
        ]);

        return hash_hmac('sha256', $canonical, $secret);
    }

    /**
     * @return array<string, string>
     */
    public function buildRequestHeaders(
        string $siteKey,
        string $secret,
        string $method,
        string $path,
        string $rawBody = ''
    ): array {
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(16));
        $signature = $this->computeRequestSignature($secret, $method, $path, $timestamp, $nonce, $rawBody);

        return [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'X-ShieldPass-Site-Key' => $siteKey,
            'X-ShieldPass-Timestamp' => $timestamp,
            'X-ShieldPass-Nonce' => $nonce,
            'X-ShieldPass-Signature' => $signature,
        ];
    }

    public function isHttpsRequest(Request $request): bool
    {
        if ($request->isSecure()) {
            return true;
        }

        if (strtolower((string) $request->header('X-Forwarded-Proto', '')) === 'https') {
            return true;
        }

        if (strtolower((string) $request->header('X-Forwarded-Ssl', '')) === 'on') {
            return true;
        }

        return str_contains((string) $request->header('CF-Visitor', ''), '"scheme":"https"');
    }

    /**
     * Atomically consume a single-use token JTI or request nonce (DB-backed with atomic cache fallback).
     */
    public function consumeJti(string $jti, int $expiresAt): bool
    {
        $ttl = max(30, $expiresAt - time() + 60);

        if (Schema::hasTable('shieldpass_used_tokens')) {
            try {
                DB::table('shieldpass_used_tokens')->insert([
                    'jti' => $jti,
                    'expires_at' => $expiresAt,
                    'consumed_at' => now(),
                ]);

                // Best-effort opportunistic pruning of expired tokens
                if (random_int(1, 25) === 1) {
                    DB::table('shieldpass_used_tokens')->where('expires_at', '<', time() - 300)->delete();
                }

                return true;
            } catch (QueryException) {
                return false;
            }
        }

        return Cache::add('shieldpass.jti.'.hash('sha256', $jti), true, $ttl);
    }

    /**
     * Verify a signed SSO token issued by ShieldPass.
     *
     * @return array<string, mixed>
     */
    public function verifySsoToken(string $token, string $expectedSiteKey, string $secret, int $clockSkew = 30): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            throw new RuntimeException('Malformed authentication token.');
        }

        [$encodedPayload, $encodedSig] = $parts;
        $expectedSig = $this->base64UrlEncode(hash_hmac('sha256', $encodedPayload, $secret, true));

        if (! hash_equals($expectedSig, $encodedSig)) {
            throw new RuntimeException('Authentication token signature verification failed.');
        }

        $json = $this->base64UrlDecode($encodedPayload);
        $payload = is_string($json) ? json_decode($json, true) : null;
        if (! is_array($payload)) {
            throw new RuntimeException('Token payload is invalid JSON.');
        }

        foreach (['site_key', 'jti', 'iat', 'exp', 'employee_id', 'employee_email', 'wp_role'] as $field) {
            if (empty($payload[$field])) {
                throw new RuntimeException("Missing required token claim: {$field}.");
            }
        }

        if (! hash_equals($expectedSiteKey, (string) $payload['site_key'])) {
            throw new RuntimeException('Token was not issued for this Laravel application.');
        }

        $now = time();
        $skew = max(10, $clockSkew);

        if ($now > ((int) $payload['exp'] + $skew)) {
            throw new RuntimeException('Authentication token has expired.');
        }

        if ((int) $payload['iat'] > ($now + $skew)) {
            throw new RuntimeException('Authentication token timestamp is in the future.');
        }

        return $payload;
    }

    /**
     * Safely update or append key=value entries in the host Laravel application's .env file.
     *
     * @param  array<string, string>  $pairs
     */
    public function updateEnvFile(array $pairs): bool
    {
        $envPath = base_path('.env');
        if (! is_file($envPath) || ! is_writable($envPath)) {
            return false;
        }

        $content = (string) file_get_contents($envPath);

        foreach ($pairs as $key => $value) {
            $formatted = preg_match('/\s|#|"|\'/', $value)
                ? '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"'
                : $value;

            $pattern = '/^'.preg_quote($key, '/').'=.*$/m';
            if (preg_match($pattern, $content)) {
                $content = (string) preg_replace($pattern, "{$key}={$formatted}", $content, 1);
            } else {
                $content = rtrim($content, "\r\n")."\n{$key}={$formatted}\n";
            }
        }

        return file_put_contents($envPath, $content, LOCK_EX) !== false;
    }
}
