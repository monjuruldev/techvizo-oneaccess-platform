<?php

namespace App\Services;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class SigningService
{
    public function generateSiteKey(): string
    {
        return 'oa_site_'.bin2hex(random_bytes(16));
    }

    public function generateSiteSecret(): string
    {
        return bin2hex(random_bytes(32)); // 256-bit secret
    }

    public function generatePairingToken(): string
    {
        return 'oa_pair_'.bin2hex(random_bytes(24));
    }

    /**
     * Build signed headers for server-to-server REST API requests.
     *
     * @return array<string, string>
     */
    public function buildRequestHeaders(string $siteKey, string $siteSecret, string $method, string $path, string $rawBody = ''): array
    {
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(16));
        $signature = $this->computeRequestSignature($siteSecret, $method, $path, $timestamp, $nonce, $rawBody);

        return [
            'X-OneAccess-Site-Key' => $siteKey,
            'X-OneAccess-Timestamp' => $timestamp,
            'X-OneAccess-Nonce' => $nonce,
            'X-OneAccess-Signature' => $signature,
        ];
    }

    public function computeRequestSignature(
        string $siteSecret,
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

        return hash_hmac('sha256', $canonical, $siteSecret);
    }

    /**
     * Verify incoming signed REST request from a connected WordPress site.
     */
    public function verifyIncomingRequest(
        string $siteSecret,
        string $method,
        string $path,
        string $timestamp,
        string $nonce,
        string $signature,
        string $rawBody = ''
    ): bool {
        if ($timestamp === '' || $nonce === '' || $signature === '' || ! ctype_digit($timestamp)) {
            return false;
        }

        $skew = SystemSetting::getInt('clock_skew_seconds', (int) config('oneaccess.security.clock_skew_seconds', 30));
        if (abs(time() - (int) $timestamp) > max(10, $skew)) {
            return false;
        }

        $expected = $this->computeRequestSignature($siteSecret, $method, $path, $timestamp, $nonce, $rawBody);
        if (! hash_equals($expected, $signature)) {
            return false;
        }

        // Atomic replay check on nonce
        $cacheKey = 'oneaccess.nonce.'.hash('sha256', $nonce);
        if (! Cache::add($cacheKey, 1, max(60, $skew * 3))) {
            return false;
        }

        return true;
    }

    /**
     * Sign a short-lived single-use SSO login payload (base64url(json).base64url(hmac_sha256)).
     *
     * @param  array<string, mixed>  $payload
     */
    public function signLoginPayload(array $payload, string $siteSecret): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $encodedPayload = $this->base64UrlEncode($json);
        $signature = hash_hmac('sha256', $encodedPayload, $siteSecret, true);

        return $encodedPayload.'.'.$this->base64UrlEncode($signature);
    }

    /**
     * Verify and decode a signed SSO token.
     *
     * @return array<string, mixed>|null
     */
    public function verifyLoginToken(string $token, string $siteSecret): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return null;
        }

        [$encodedPayload, $encodedSig] = $parts;
        $expectedSig = $this->base64UrlEncode(hash_hmac('sha256', $encodedPayload, $siteSecret, true));

        if (! hash_equals($expectedSig, $encodedSig)) {
            return null;
        }

        $decoded = $this->base64UrlDecode($encodedPayload);
        if ($decoded === false) {
            return null;
        }

        $data = json_decode($decoded, true);
        if (! is_array($data)) {
            return null;
        }

        $skew = SystemSetting::getInt('clock_skew_seconds', (int) config('oneaccess.security.clock_skew_seconds', 30));
        $now = time();

        if (! isset($data['exp'], $data['iat'], $data['jti'])) {
            return null;
        }

        if ($now > ((int) $data['exp'] + $skew)) {
            return null;
        }

        if ((int) $data['iat'] > ($now + $skew)) {
            return null;
        }

        return $data;
    }

    public function generateJti(): string
    {
        return Str::uuid()->toString().'-'.bin2hex(random_bytes(8));
    }

    public function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public function base64UrlDecode(string $data): string|false
    {
        $remainder = strlen($data) % 4;
        if ($remainder !== 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }

        return base64_decode(strtr($data, '-_', '+/'), true);
    }
}
