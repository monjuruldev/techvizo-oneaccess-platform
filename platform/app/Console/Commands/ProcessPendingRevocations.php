<?php

namespace App\Console\Commands;

use App\Models\RevocationTask;
use App\Services\WordPressConnectorService;
use Illuminate\Console\Command;

class ProcessPendingRevocations extends Command
{
    protected $signature = 'shieldpass:process-revocations';

    protected $description = 'Retry pending WordPress remote session revocations for offboarded or revoked employees';

    public function handle(WordPressConnectorService $connector): int
    {
        $tasks = RevocationTask::query()
            ->where('status', RevocationTask::STATUS_PENDING)
            ->where(function ($q): void {
                $q->whereNull('next_retry_at')->orWhere('next_retry_at', '<=', now());
            })
            ->with(['user', 'website', 'triggeredBy'])
            ->limit(50)
            ->get();

        $completed = 0;
        $stillPending = 0;

        foreach ($tasks as $task) {
            if (! $task->user || ! $task->website) {
                $task->update(['status' => RevocationTask::STATUS_FAILED, 'last_error' => 'Related user or website deleted.']);

                continue;
            }

            $updated = $connector->revokeEmployeeOnWebsite($task->user, $task->website, $task->reason, $task->triggeredBy, $task);
            if ($updated->status === RevocationTask::STATUS_COMPLETED) {
                $completed++;
            } else {
                $stillPending++;
            }
        }

        $this->info("Processed {$tasks->count()} revocation task(s): {$completed} completed, {$stillPending} pending/failed.");

        return self::SUCCESS;
    }
}
