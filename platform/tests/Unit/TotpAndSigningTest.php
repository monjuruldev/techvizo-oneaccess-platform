<?php

namespace Tests\Unit;

use App\Services\SigningService;
use App\Services\TotpService;
use Tests\TestCase;

class TotpAndSigningTest extends TestCase
{
    public function test_totp_verifies_valid_code_and_blocks_replay(): void
    {
        $totp = new TotpService();
        $secret = $totp->generateSecret();
        $now = 1760000000;
        $step = (int) floor($now / 30);

        $code = $totp->generateCodeAtStep($secret, $step);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);

        // First verification succeeds
        $matched = $totp->verifyCode($secret, $code, null, 1, $now);
        $this->assertSame($step, $matched);

        // Replaying the same code at the same time step is rejected
        $replayed = $totp->verifyCode($secret, $code, $matched, 1, $now);
        $this->assertNull($replayed);

        // SVG QR code generates locally without external network calls
        $uri = $totp->provisioningUri('Techvizo/RMB OneAccess', 'dev@techvizo.com', $secret);
        $svg = $totp->generateQrSvg($uri);
        $this->assertStringContainsString('<svg', $svg);
    }

    public function test_signed_sso_token_validates_and_rejects_tampering_or_expiry(): void
    {
        $signer = new SigningService();
        $secret = $signer->generateSiteSecret();

        $payload = [
            'ver' => 1,
            'site_key' => 'oa_site_test123',
            'jti' => $signer->generateJti(),
            'iat' => time(),
            'exp' => time() + 60,
            'employee_id' => 7,
            'employee_email' => 'dev@techvizo.com',
            'wp_role' => 'administrator',
        ];

        $token = $signer->signLoginPayload($payload, $secret);
        $verified = $signer->verifyLoginToken($token, $secret);

        $this->assertNotNull($verified);
        $this->assertSame('dev@techvizo.com', $verified['employee_email']);

        // Tampered payload rejected
        $tampered = $token.'x';
        $this->assertNull($signer->verifyLoginToken($tampered, $secret));

        // Wrong secret rejected
        $this->assertNull($signer->verifyLoginToken($token, $signer->generateSiteSecret()));

        // Expired token rejected
        $expiredPayload = array_merge($payload, ['iat' => time() - 300, 'exp' => time() - 120]);
        $expiredToken = $signer->signLoginPayload($expiredPayload, $secret);
        $this->assertNull($signer->verifyLoginToken($expiredToken, $secret));
    }

    public function test_hmac_rest_signature_blocks_replay_nonces(): void
    {
        $signer = new SigningService();
        $secret = $signer->generateSiteSecret();
        $body = json_encode(['jti' => 'abc', 'outcome' => 'consumed']);
        $headers = $signer->buildRequestHeaders('oa_site_1', $secret, 'POST', '/api/v1/plugin/confirm-login', $body);

        $first = $signer->verifyIncomingRequest(
            $secret,
            'POST',
            '/api/v1/plugin/confirm-login',
            $headers['X-OneAccess-Timestamp'],
            $headers['X-OneAccess-Nonce'],
            $headers['X-OneAccess-Signature'],
            $body
        );
        $this->assertTrue($first);

        // Exact same signed request replayed immediately must be rejected
        $replay = $signer->verifyIncomingRequest(
            $secret,
            'POST',
            '/api/v1/plugin/confirm-login',
            $headers['X-OneAccess-Timestamp'],
            $headers['X-OneAccess-Nonce'],
            $headers['X-OneAccess-Signature'],
            $body
        );
        $this->assertFalse($replay);
    }
}
