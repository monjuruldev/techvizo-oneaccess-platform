<?php

namespace App\Console\Commands;

use App\Models\LoginToken;
use Illuminate\Console\Command;

class PruneExpiredTokens extends Command
{
    protected $signature = 'shieldpass:prune-tokens';

    protected $description = 'Expire overdue unused login tokens and prune stale token records';

    public function handle(): int
    {
        $expired = LoginToken::query()
            ->where('status', LoginToken::STATUS_ISSUED)
            ->where('expires_at', '<', now())
            ->update(['status' => LoginToken::STATUS_EXPIRED]);

        $pruned = LoginToken::query()
            ->where('created_at', '<', now()->subDays(90))
            ->delete();

        $this->info("Marked {$expired} token(s) expired and pruned {$pruned} old record(s).");

        return self::SUCCESS;
    }
}
