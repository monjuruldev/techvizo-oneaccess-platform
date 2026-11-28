<?php

namespace App\Services;

use App\Models\SystemSetting;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class MaintenanceService
{
    public const MODE_OFF = 'off';

    public const MODE_ALWAYS = 'always';

    public const MODE_SPECIFIC_DATE = 'specific_date';

    public const MODE_DATE_RANGE = 'date_range';

    public const MODES = [
        self::MODE_OFF,
        self::MODE_ALWAYS,
        self::MODE_SPECIFIC_DATE,
        self::MODE_DATE_RANGE,
    ];

    public const DEFAULT_TITLE = 'Scheduled Platform Maintenance';

    public const DEFAULT_MESSAGE = 'We are performing essential platform updates and security maintenance. Access and one-click SSO will resume automatically once the countdown reaches zero.';

    public function hasSettingsTable(): bool
    {
        try {
            return Schema::hasTable('system_settings');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function configForUi(): array
    {
        $eval = $this->evaluate();
        $bypassToken = $this->ensureBypassToken();

        return [
            'mode' => $eval['mode'],
            'status' => $eval['status'],
            'is_active' => $eval['is_active'],
            'is_scheduled' => $eval['status'] === 'scheduled',
            'timezone' => $eval['timezone'],
            'specific_date' => $this->setting('maintenance_specific_date', ''),
            'specific_start_time' => $this->setting('maintenance_specific_start_time', '00:00') ?: '00:00',
            'specific_end_time' => $this->setting('maintenance_specific_end_time', '23:59') ?: '23:59',
            'range_start' => $this->setting('maintenance_range_start', ''),
            'range_end' => $this->setting('maintenance_range_end', ''),
            'manual_until' => $this->setting('maintenance_manual_until', ''),
            'title' => $eval['title'],
            'message' => $eval['message'],
            'allow_super_admin' => $eval['allow_super_admin'],
            'show_countdown' => $eval['show_countdown'],
            'starts_at_iso' => $eval['starts_at_iso'],
            'ends_at_iso' => $eval['ends_at_iso'],
            'starts_at_formatted' => $eval['starts_at_formatted'],
            'ends_at_formatted' => $eval['ends_at_formatted'],
            'remaining_seconds' => $eval['remaining_seconds'],
            'bypass_url' => $bypassToken !== '' ? url('/maintenance-access/'.$bypassToken) : '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function sharedSummary(): array
    {
        $eval = $this->evaluate();

        return [
            'mode' => $eval['mode'],
            'status' => $eval['status'],
            'is_active' => $eval['is_active'],
            'is_scheduled' => $eval['status'] === 'scheduled',
            'timezone' => $eval['timezone'],
            'starts_at_iso' => $eval['starts_at_iso'],
            'ends_at_iso' => $eval['ends_at_iso'],
            'starts_at_formatted' => $eval['starts_at_formatted'],
            'ends_at_formatted' => $eval['ends_at_formatted'],
            'remaining_seconds' => $eval['remaining_seconds'],
        ];
    }

    /**
     * Evaluate current maintenance schedule against UTC/configured IANA timezone.
     *
     * @return array<string, mixed>
     */
    public function evaluate(?CarbonInterface $now = null): array
    {
        $nowUtc = $now ? CarbonImmutable::instance($now)->utc() : CarbonImmutable::now('UTC');
        $mode = $this->normalizeMode($this->setting('maintenance_mode', self::MODE_OFF));
        $timezone = $this->sanitizeTimezone($this->setting('maintenance_timezone', (string) config('app.timezone', 'UTC')));
        $nowLocal = $nowUtc->setTimezone($timezone);

        $title = trim($this->setting('maintenance_title', self::DEFAULT_TITLE)) ?: self::DEFAULT_TITLE;
        $message = trim($this->setting('maintenance_message', self::DEFAULT_MESSAGE)) ?: self::DEFAULT_MESSAGE;
        $allowSuperAdmin = $this->boolSetting('maintenance_allow_super_admin', true);
        $showCountdown = $this->boolSetting('maintenance_show_countdown', true);

        $status = 'inactive';
        $isActive = false;
        $startsAt = null;
        $endsAt = null;

        if ($mode === self::MODE_ALWAYS) {
            $status = 'active';
            $isActive = true;
            $manualUntilRaw = $this->setting('maintenance_manual_until', '');
            if ($manualUntilRaw !== '') {
                $endsAt = $this->parseDateTime($manualUntilRaw, $timezone);
            }
        } elseif ($mode === self::MODE_SPECIFIC_DATE) {
            $dateStr = $this->setting('maintenance_specific_date', '');
            $startTime = $this->setting('maintenance_specific_start_time', '00:00') ?: '00:00';
            $endTime = $this->setting('maintenance_specific_end_time', '23:59') ?: '23:59';

            if ($dateStr !== '') {
                $startsAt = $this->parseDateTime("{$dateStr}T{$startTime}", $timezone, false);
                $endsAt = $this->parseDateTime("{$dateStr}T{$endTime}", $timezone, true);

                if ($startsAt && $endsAt) {
                    if ($endsAt->lte($startsAt)) {
                        $endsAt = $startsAt->endOfDay();
                    }
                    [$status, $isActive] = $this->resolveWindowState($nowLocal, $startsAt, $endsAt);
                }
            }
        } elseif ($mode === self::MODE_DATE_RANGE) {
            $rangeStartRaw = $this->setting('maintenance_range_start', '');
            $rangeEndRaw = $this->setting('maintenance_range_end', '');

            if ($rangeStartRaw !== '' && $rangeEndRaw !== '') {
                $startsAt = $this->parseDateTime($rangeStartRaw, $timezone, false);
                $endsAt = $this->parseDateTime($rangeEndRaw, $timezone, true);

                if ($startsAt && $endsAt && $endsAt->gt($startsAt)) {
                    [$status, $isActive] = $this->resolveWindowState($nowLocal, $startsAt, $endsAt);
                }
            }
        }

        $remainingSeconds = null;
        if ($endsAt instanceof CarbonImmutable) {
            $diff = $nowUtc->diffInSeconds($endsAt->utc(), false);
            $remainingSeconds = max(0, (int) $diff);
        }

        $startsInSeconds = null;
        if ($startsAt instanceof CarbonImmutable && $status === 'scheduled') {
            $startsInSeconds = max(0, (int) $nowUtc->diffInSeconds($startsAt->utc(), false));
        }

        $retryAfter = $remainingSeconds !== null && $remainingSeconds > 0
            ? min(max(60, $remainingSeconds), 86400)
            : 3600;

        return [
            'mode' => $mode,
            'status' => $status,
            'is_active' => $isActive,
            'timezone' => $timezone,
            'title' => $title,
            'message' => $message,
            'allow_super_admin' => $allowSuperAdmin,
            'show_countdown' => $showCountdown,
            'starts_at_iso' => $startsAt?->toIso8601String(),
            'ends_at_iso' => $endsAt?->toIso8601String(),
            'starts_at_formatted' => $startsAt ? $startsAt->format('M j, Y · H:i T') : null,
            'ends_at_formatted' => $endsAt ? $endsAt->format('M j, Y · H:i T') : null,
            'server_now_iso' => $nowLocal->toIso8601String(),
            'remaining_seconds' => $remainingSeconds,
            'starts_in_seconds' => $startsInSeconds,
            'retry_after' => $retryAfter,
        ];
    }

    /**
     * Build the full data payload rendered by resources/views/maintenance.blade.php.
     *
     * @return array<string, mixed>
     */
    public function viewPayload(?CarbonInterface $now = null, bool $isPreview = false): array
    {
        $eval = $this->evaluate($now);
        $supportEmail = trim($this->setting('support_email', ''));

        $countdownTargetIso = $eval['ends_at_iso'];
        $countdownTargetEpochMs = $countdownTargetIso ? CarbonImmutable::parse($countdownTargetIso)->getTimestampMs() : null;
        $serverNowEpochMs = CarbonImmutable::now('UTC')->getTimestampMs();
        $countdownLabel = 'Estimated time remaining until access resumes';
        $windowLabel = match ($eval['mode']) {
            self::MODE_SPECIFIC_DATE => 'Specific Date Window',
            self::MODE_DATE_RANGE => 'Scheduled Date Range',
            self::MODE_ALWAYS => 'Active Until Restored',
            default => 'Maintenance Preview',
        };

        if ($isPreview && ! $eval['is_active'] && ! $countdownTargetIso) {
            // In preview mode when maintenance is off or has no end timestamp, display a live 2-hour sample countdown.
            $sampleEnd = CarbonImmutable::now($eval['timezone'])->addHours(2);
            $countdownTargetIso = $sampleEnd->toIso8601String();
            $countdownTargetEpochMs = $sampleEnd->getTimestampMs();
            $eval['remaining_seconds'] = 7200;
            $eval['ends_at_formatted'] = $sampleEnd->format('M j, Y · H:i T');
            $countdownLabel = 'Sample preview countdown (live countdown uses your scheduled end time)';
        }

        $startsAtEpochMs = ! empty($eval['starts_at_iso'])
            ? CarbonImmutable::parse($eval['starts_at_iso'])->getTimestampMs()
            : null;

        return [
            ...$eval,
            'is_preview' => $isPreview,
            'window_label' => $windowLabel,
            'countdown_target_iso' => $eval['show_countdown'] ? $countdownTargetIso : null,
            'countdown_target_epoch_ms' => $eval['show_countdown'] ? $countdownTargetEpochMs : null,
            'starts_at_epoch_ms' => $startsAtEpochMs,
            'server_now_epoch_ms' => $serverNowEpochMs,
            'countdown_label' => $countdownLabel,
            'support_email' => $supportEmail !== '' ? $supportEmail : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateSettings(array $data, ?int $actorId = null): void
    {
        $mode = $this->normalizeMode((string) ($data['maintenance_mode'] ?? self::MODE_OFF));
        $timezone = $this->sanitizeTimezone((string) ($data['maintenance_timezone'] ?? 'UTC'));

        SystemSetting::setValue('maintenance_mode', $mode, 'maintenance', false, $actorId);
        SystemSetting::setValue('maintenance_timezone', $timezone, 'maintenance', false, $actorId);
        SystemSetting::setValue('maintenance_specific_date', trim((string) ($data['maintenance_specific_date'] ?? '')), 'maintenance', false, $actorId);
        SystemSetting::setValue('maintenance_specific_start_time', trim((string) ($data['maintenance_specific_start_time'] ?? '00:00')) ?: '00:00', 'maintenance', false, $actorId);
        SystemSetting::setValue('maintenance_specific_end_time', trim((string) ($data['maintenance_specific_end_time'] ?? '23:59')) ?: '23:59', 'maintenance', false, $actorId);
        SystemSetting::setValue('maintenance_range_start', trim((string) ($data['maintenance_range_start'] ?? '')), 'maintenance', false, $actorId);
        SystemSetting::setValue('maintenance_range_end', trim((string) ($data['maintenance_range_end'] ?? '')), 'maintenance', false, $actorId);
        SystemSetting::setValue('maintenance_manual_until', trim((string) ($data['maintenance_manual_until'] ?? '')), 'maintenance', false, $actorId);
        SystemSetting::setValue('maintenance_title', trim((string) ($data['maintenance_title'] ?? self::DEFAULT_TITLE)) ?: self::DEFAULT_TITLE, 'maintenance', false, $actorId);
        SystemSetting::setValue('maintenance_message', trim((string) ($data['maintenance_message'] ?? self::DEFAULT_MESSAGE)) ?: self::DEFAULT_MESSAGE, 'maintenance', false, $actorId);
        SystemSetting::setValue('maintenance_allow_super_admin', ! empty($data['maintenance_allow_super_admin']) ? '1' : '0', 'maintenance', false, $actorId);
        SystemSetting::setValue('maintenance_show_countdown', ! array_key_exists('maintenance_show_countdown', $data) || ! empty($data['maintenance_show_countdown']) ? '1' : '0', 'maintenance', false, $actorId);

        $this->ensureBypassToken($actorId);
    }

    public function ensureBypassToken(?int $actorId = null): string
    {
        if (! $this->hasSettingsTable()) {
            return '';
        }

        $existing = trim((string) SystemSetting::getValue('maintenance_bypass_token', ''));
        if ($existing !== '') {
            return $existing;
        }

        $token = 'sp_maint_'.Str::lower(Str::random(24));
        SystemSetting::setValue('maintenance_bypass_token', $token, 'maintenance', true, $actorId);

        return $token;
    }

    public function rotateBypassToken(?int $actorId = null): string
    {
        $token = 'sp_maint_'.Str::lower(Str::random(24));
        SystemSetting::setValue('maintenance_bypass_token', $token, 'maintenance', true, $actorId);

        return $token;
    }

    public function matchesBypassToken(string $candidate): bool
    {
        if ($candidate === '' || ! $this->hasSettingsTable()) {
            return false;
        }

        $stored = trim((string) SystemSetting::getValue('maintenance_bypass_token', ''));

        return $stored !== '' && hash_equals($stored, $candidate);
    }

    /**
     * @return array{0: string, 1: bool}
     */
    private function resolveWindowState(CarbonImmutable $nowLocal, CarbonImmutable $startsAt, CarbonImmutable $endsAt): array
    {
        if ($nowLocal->lt($startsAt)) {
            return ['scheduled', false];
        }

        if ($nowLocal->lte($endsAt)) {
            return ['active', true];
        }

        return ['completed', false];
    }

    private function parseDateTime(string $value, string $timezone, bool $isEndOfWindow = false): ?CarbonImmutable
    {
        $clean = trim($value);
        if ($clean === '') {
            return null;
        }

        // Append :59 when an end time ends at :59 (e.g. 23:59 full-day preset) so the final minute stays covered cleanly.
        if ($isEndOfWindow && preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:59$/', $clean)) {
            $clean .= ':59';
        }

        try {
            return CarbonImmutable::parse($clean, $timezone);
        } catch (\Throwable) {
            return null;
        }
    }

    private function normalizeMode(string $mode): string
    {
        return in_array($mode, self::MODES, true) ? $mode : self::MODE_OFF;
    }

    private function sanitizeTimezone(string $tz): string
    {
        $clean = trim($tz);

        return in_array($clean, timezone_identifiers_list(), true) ? $clean : 'UTC';
    }

    private function setting(string $key, string $default = ''): string
    {
        if (! $this->hasSettingsTable()) {
            return $default;
        }

        try {
            return (string) SystemSetting::getValue($key, $default);
        } catch (\Throwable) {
            return $default;
        }
    }

    private function boolSetting(string $key, bool $default = false): bool
    {
        if (! $this->hasSettingsTable()) {
            return $default;
        }

        try {
            return SystemSetting::getBool($key, $default);
        } catch (\Throwable) {
            return $default;
        }
    }
}
