<?php

namespace App\Console\Commands;

use App\Services\AuditLogPrunerService;
use Illuminate\Console\Command;

class PruneOldActivityLogs extends Command
{
    protected $signature = 'shieldpass:prune-logs {--force : Ignore the cooldown interval and prune immediately when auto-clear is enabled}';

    protected $description = 'Automatically clear activity logs older than the configured retention interval when Auto Log Clear is enabled';

    public function handle(AuditLogPrunerService $pruner): int
    {
        if (! $pruner->isAutoClearEnabled()) {
            $this->info('Automatic activity log clearing is currently disabled.');

            return self::SUCCESS;
        }

        $deleted = $pruner->maybeAutoPrune((bool) $this->option('force'));
        $days = $pruner->retentionDays();
        $this->info("Auto-clear check complete (retention: {$days} day(s), removed: {$deleted} log(s)).");

        return self::SUCCESS;
    }
}
