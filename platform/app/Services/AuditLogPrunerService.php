<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\SystemSetting;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class AuditLogPrunerService
{
    public const MIN_RETENTION_DAYS = 1;
    public const MAX_RETENTION_DAYS = 3650;
    public const AUTO_PRUNE_COOLDOWN_HOURS = 6;

    public function retentionDays(): int
    {
        return max(
            self::MIN_RETENTION_DAYS,
            min(self::MAX_RETENTION_DAYS, SystemSetting::getInt('audit_retention_days', 90))
        );
    }

    public function isAutoClearEnabled(): bool
    {
        return SystemSetting::getBool('audit_auto_clear_enabled', false);
    }

    public function lastAutoClearedAt(): ?string
    {
        $val = trim((string) SystemSetting::getValue('audit_last_auto_cleared_at', ''));

        return $val !== '' ? $val : null;
    }

    /**
     * Delete activity logs older than the configured number of days.
     */
    public function pruneOlderThan(int $days, ?int $actorId = null, string $trigger = 'manual', ?Request $request = null): int
    {
        $cleanDays = max(self::MIN_RETENTION_DAYS, min(self::MAX_RETENTION_DAYS, $days));
        $cutoff = now()->subDays($cleanDays);

        $deleted = ActivityLog::query()
            ->where('created_at', '<', $cutoff)
            ->delete();

        $nowIso = now()->toIso8601String();
        SystemSetting::setValue('audit_last_auto_cleared_at', $nowIso, 'system', false, $actorId);

        if ($trigger === 'manual' || $deleted > 0) {
            app(AuditLogger::class)->log(
                'system',
                $trigger === 'manual' ? 'system.logs_pruned' : 'system.logs_auto_pruned',
                $trigger === 'manual'
                    ? "Pruned {$deleted} audit log record(s) older than {$cleanDays} day(s)."
                    : "Auto-cleared {$deleted} audit log record(s) older than {$cleanDays} day(s).",
                [
                    'actor_id' => $actorId,
                    'metadata' => [
                        'deleted' => $deleted,
                        'retention_days' => $cleanDays,
                        'trigger' => $trigger,
                    ],
                ],
                'info',
                'success',
                $request
            );
        }

        return $deleted;
    }

    /**
     * Automatically clear expired activity logs if Auto Log Clear is enabled and the cooldown window has elapsed.
     */
    public function maybeAutoPrune(bool $force = false): int
    {
        if (! Schema::hasTable('system_settings') || ! Schema::hasTable('activity_logs')) {
            return 0;
        }

        if (! $this->isAutoClearEnabled()) {
            return 0;
        }

        if (! $force) {
            $lastRaw = $this->lastAutoClearedAt();
            if ($lastRaw !== null) {
                try {
                    if (Carbon::parse($lastRaw)->gt(now()->subHours(self::AUTO_PRUNE_COOLDOWN_HOURS))) {
                        return 0;
                    }
                } catch (\Throwable) {
                    // Proceed if timestamp could not be parsed
                }
            }
        }

        return $this->pruneOlderThan($this->retentionDays(), null, 'auto_schedule');
    }
}
