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

        $platformName = (string) SystemSetting::getValue('platform_name', config('oneaccess.platform_name', 'Techvizo/RMB OneAccess'));
        $heading = $purpose === 'setup'
            ? 'Verify Email Two-Factor Setup'
            : 'Sign-In Verification Code';

        try {
            $this->applyServerMailConfig();
            Mail::to($user->email)->send(new TwoFactorOtpMail($code, $platformName, $heading, $ipAddress));

            return [
                'ok' => true,
                'sent' => true,
                'message' => 'A 6-digit verification code has been emailed to '.$this->maskEmail($user->email).'.',
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'sent' => false,
                'message' => 'Could not deliver OTP email: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Send a test verification email from System Settings to confirm SMTP/mail transport works.
     *
     * @return array{ok: bool, message: string}
     */
    public function sendTestEmail(string $recipientEmail, ?string $ipAddress = null): array
    {
        $platformName = (string) SystemSetting::getValue('platform_name', config('oneaccess.platform_name', 'Techvizo/RMB OneAccess'));

        try {
            $this->applyServerMailConfig();
            Mail::to($recipientEmail)->send(new TwoFactorOtpMail('123456', $platformName, 'Test 2FA Mail Configuration', $ipAddress));

            return [
                'ok' => true,
                'message' => "Test verification email dispatched to {$recipientEmail}.",
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'message' => 'Failed to send test email: '.$e->getMessage(),
            ];
        }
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
        if (app()->runningUnitTests()) {
            return;
        }

        $mode = (string) SystemSetting::getValue('mail_mailer', 'env');
        if ($mode === '' || $mode === 'env') {
            return;
        }

        Config::set('mail.default', $mode);

        if ($mode === 'smtp') {
            $host = trim((string) SystemSetting::getValue('mail_host', ''));
            $port = SystemSetting::getInt('mail_port', 587);
            $enc = trim((string) SystemSetting::getValue('mail_encryption', 'tls'));
            if ($host !== '') {
                Config::set('mail.mailers.smtp.host', $host);
                Config::set('mail.mailers.smtp.port', $port > 0 ? $port : 587);
                Config::set('mail.mailers.smtp.scheme', $enc === 'ssl' ? 'smtps' : ($enc === 'none' ? null : 'smtp'));
                Config::set('mail.mailers.smtp.username', SystemSetting::getValue('mail_username') ?: null);
                Config::set('mail.mailers.smtp.password', SystemSetting::getValue('mail_password') ?: null);
            }
        }

        $fromAddr = trim((string) SystemSetting::getValue('mail_from_address', ''));
        $fromName = trim((string) SystemSetting::getValue('mail_from_name', ''));
        if ($fromAddr !== '') {
            Config::set('mail.from.address', $fromAddr);
        }
        if ($fromName !== '') {
            Config::set('mail.from.name', $fromName);
        }
    }
}
