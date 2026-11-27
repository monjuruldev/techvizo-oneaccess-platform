<?php
declare(strict_types=1);

namespace ShieldPass\Connect\Helper;

use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Phrase;
use Throwable;

class Crypto
{
    public function __construct(
        private readonly Config $config,
        private readonly ResourceConnection $resourceConnection,
    ) {}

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

    public function isHttpsRequest(HttpRequest $request): bool
    {
        if ($request->isSecure()) {
            return true;
        }
        if (strtolower((string) $request->getHeader('X-Forwarded-Proto')) === 'https') {
            return true;
        }

        return str_contains((string) $request->getHeader('CF-Visitor'), '"scheme":"https"');
    }

    public function consumeJti(string $jti, int $expiresAt): bool
    {
        $connection = $this->resourceConnection->getConnection();
        $table = $this->resourceConnection->getTableName('shieldpass_used_tokens');

        try {
            $connection->insert($table, [
                'jti' => $jti,
                'expires_at' => $expiresAt,
            ]);

            if (random_int(1, 25) === 1) {
                $connection->delete($table, ['expires_at < ?' => time() - 300]);
            }

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Verify signed incoming WebAPI request from ShieldPass.
     *
     * @throws AuthorizationException
     */
    public function verifyIncomingRequest(HttpRequest $request, string $expectedPath, bool $allowHttp = false): void
    {
        $configuredKey = $this->config->getSiteKey();
        $configuredSecret = $this->config->getSiteSecret();

        if ($configuredKey === '' || $configuredSecret === '') {
            throw new AuthorizationException(new Phrase('ShieldPass Connect is not configured on this Magento store.'));
        }

        if (! $allowHttp && $this->config->requireHttps() && ! $this->isHttpsRequest($request)) {
            throw new AuthorizationException(new Phrase('HTTPS is required for ShieldPass requests.'));
        }

        $siteKey = (string) $request->getHeader('X-ShieldPass-Site-Key');
        $timestamp = (string) $request->getHeader('X-ShieldPass-Timestamp');
        $nonce = (string) $request->getHeader('X-ShieldPass-Nonce');
        $signature = (string) $request->getHeader('X-ShieldPass-Signature');

        if (! hash_equals($configuredKey, $siteKey)) {
            throw new AuthorizationException(new Phrase('Site key mismatch.'));
        }

        if ($timestamp === '' || ! ctype_digit($timestamp) || $nonce === '' || $signature === '') {
            throw new AuthorizationException(new Phrase('Missing authentication headers.'));
        }

        $skew = $this->config->getClockSkew();
        if (abs(time() - (int) $timestamp) > $skew) {
            throw new AuthorizationException(new Phrase('Request timestamp outside allowed clock skew window.'));
        }

        $expected = $this->computeRequestSignature(
            $configuredSecret,
            (string) $request->getMethod(),
            $expectedPath,
            $timestamp,
            $nonce,
            (string) $request->getContent()
        );

        if (! hash_equals($expected, $signature)) {
            throw new AuthorizationException(new Phrase('Invalid HMAC signature.'));
        }

        if (! $this->consumeJti('rest_'.hash('sha256', $nonce), time() + ($skew * 3))) {
            throw new AuthorizationException(new Phrase('Replayed request nonce rejected.'));
        }
    }

    /**
     * Verify a single-use HMAC-SHA256 SSO login token issued by ShieldPass.
     *
     * @return array<string, mixed>
     * @throws AuthorizationException
     */
    public function verifySsoToken(string $token, string $expectedSiteKey, string $secret): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            throw new AuthorizationException(new Phrase('Malformed authentication token.'));
        }

        [$encodedPayload, $encodedSig] = $parts;
        $expectedSig = $this->base64UrlEncode(hash_hmac('sha256', $encodedPayload, $secret, true));

        if (! hash_equals($expectedSig, $encodedSig)) {
            throw new AuthorizationException(new Phrase('Authentication token signature verification failed.'));
        }

        $json = $this->base64UrlDecode($encodedPayload);
        $payload = is_string($json) ? json_decode($json, true) : null;
        if (! is_array($payload)) {
            throw new AuthorizationException(new Phrase('Token payload is invalid JSON.'));
        }

        foreach (['site_key', 'jti', 'iat', 'exp', 'employee_id', 'employee_email', 'wp_role'] as $field) {
            if (empty($payload[$field])) {
                throw new AuthorizationException(new Phrase('Missing required claim: %1', [$field]));
            }
        }

        if (! hash_equals($expectedSiteKey, (string) $payload['site_key'])) {
            throw new AuthorizationException(new Phrase('Token was not issued for this Magento store.'));
        }

        $now = time();
        $skew = $this->config->getClockSkew();
        if ($now > ((int) $payload['exp'] + $skew)) {
            throw new AuthorizationException(new Phrase('Authentication token has expired.'));
        }
        if ((int) $payload['iat'] > ($now + $skew)) {
            throw new AuthorizationException(new Phrase('Authentication token timestamp is in the future.'));
        }

        return $payload;
    }
}
