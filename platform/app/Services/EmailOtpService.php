<?php

namespace App\Services;

use App\Mail\TwoFactorOtpMail;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class EmailOtpService
{
    public const RESEND_COOLDOWN_SECONDS = 30;

    public const EXPIRY_MINUTES = 10;

    /**
     * Issue and email a fresh 6-digit single-use OTP to the user.
     *
     * @return array{ok: bool, sent: bool, cooldown?: int, message: string}
     */
    public function issueAndSend(User $user, string $purpose = 'login', ?string $ipAddress = null, bool $force = false): array
    {
        if (! $force && $user->two_factor_email_sent_at) {
            $elapsed = now()->diffInSeconds($user->two_factor_email_sent_at, absolute: true);
            if ($user->two_factor_email_sent_at->isAfter(now()->subSeconds(self::RESEND_COOLDOWN_SECONDS))) {
                $remaining = max(1, self::RESEND_COOLDOWN_SECONDS - (int) $elapsed);

                return [
                    'ok' => true,
                    'sent' => false,
                    'cooldown' => $remaining,
                    'message' => "A verification code was just emailed. Wait {$remaining}s before resending.",
                ];
            }
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $user->forceFill([
            'two_factor_email_code_hash' => Hash::make($code),
            'two_factor_email_expires_at' => now()->addMinutes(self::EXPIRY_MINUTES),
            'two_factor_email_sent_at' => now(),
        ])->save();

        $platformName = (string) SystemSetting::getValue('platform_name', config('shieldpass.platform_name', 'ShieldPass'));
        $heading = $purpose === 'setup'
            ? 'Verify Email Two-Factor Setup'
            : 'Sign-In Verification Code';

        $dispatch = app(EmailTemplateService::class)->dispatchWithFailover(function () use ($user, $code, $platformName, $heading, $ipAddress): void {
            Mail::to($user->email)->send(new TwoFactorOtpMail($code, $platformName, $heading, $ipAddress));
        });

        if ($dispatch['ok']) {
            return [
                'ok' => true,
                'sent' => true,
                'message' => 'A 6-digit verification code has been emailed to '.$this->maskEmail($user->email).'.',
            ];
        }

        return [
            'ok' => false,
            'sent' => false,
            'message' => 'Could not deliver OTP email: '.($dispatch['error'] ?: 'Unknown mail transport error.'),
        ];
    }

    /**
     * Send a test verification email from System Settings to confirm SMTP/mail transport works.
     *
     * @return array{ok: bool, message: string}
     */
    public function sendTestEmail(string $recipientEmail, ?string $ipAddress = null): array
    {
        $platformName = (string) SystemSetting::getValue('platform_name', config('shieldpass.platform_name', 'ShieldPass'));

        $dispatch = app(EmailTemplateService::class)->dispatchWithFailover(function () use ($recipientEmail, $platformName, $ipAddress): void {
            Mail::to($recipientEmail)->send(new TwoFactorOtpMail('123456', $platformName, 'Test 2FA Mail Configuration', $ipAddress));
        });

        if ($dispatch['ok']) {
            $via = $dispatch['provider_name'] ? " via {$dispatch['provider_name']}" : '';

            return [
                'ok' => true,
                'message' => "Test verification email dispatched to {$recipientEmail}{$via}.",
            ];
        }

        return [
            'ok' => false,
            'message' => 'Failed to send test email: '.($dispatch['error'] ?: 'Unknown mail transport error.'),
        ];
    }

    public function verifyCode(User $user, string $rawCode): bool
    {
        $normalized = preg_replace('/\s+/', '', trim($rawCode));
        if (! preg_match('/^\d{6}$/', (string) $normalized)) {
            return false;
        }

        if (! $user->two_factor_email_code_hash || ! $user->two_factor_email_expires_at || $user->two_factor_email_expires_at->isPast()) {
            return false;
        }

        if (! Hash::check((string) $normalized, (string) $user->two_factor_email_code_hash)) {
            return false;
        }

        $user->forceFill([
            'two_factor_email_code_hash' => null,
            'two_factor_email_expires_at' => null,
            'two_factor_email_sent_at' => null,
        ])->save();

        return true;
    }

    public function maskEmail(string $email): string
    {
        $parts = explode('@', $email, 2);
        if (count($parts) !== 2) {
            return $email;
        }
        $local = $parts[0];
        $visible = mb_substr($local, 0, min(2, mb_strlen($local)));

        return $visible.'***@'.$parts[1];
    }

    /**
     * Apply optional SystemSetting mail/SMTP overrides in production without overriding Mail::fake() in tests.
     */
    public function applyServerMailConfig(): void
    {
        app(EmailTemplateService::class)->applyServerMailConfig();
    }
}
