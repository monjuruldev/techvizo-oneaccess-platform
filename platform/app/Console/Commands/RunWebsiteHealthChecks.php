<?php

namespace App\Console\Commands;

use App\Models\Website;
use App\Services\WordPressConnectorService;
use Illuminate\Console\Command;

class RunWebsiteHealthChecks extends Command
{
    protected $signature = 'shieldpass:health-checks {--website= : Specific website ID}';

    protected $description = 'Check connection status and telemetry of all active registered client websites';

    public function handle(WordPressConnectorService $connector): int
    {
        $query = Website::query()
            ->where('is_active', true)
            ->whereIn('connection_status', [Website::STATUS_CONNECTED, Website::STATUS_ERROR]);

        if ($id = $this->option('website')) {
            $query->where('id', (int) $id);
        }

        $websites = $query->get();
        $okCount = 0;
        $failCount = 0;

        foreach ($websites as $website) {
            $result = $connector->checkHealth($website);
            if ($result['ok']) {
                $okCount++;
                $this->line("[OK] {$website->name} ({$result['latency_ms']}ms)");
            } else {
                $failCount++;
                $this->warn("[ERR] {$website->name}: {$result['message']}");
            }
        }

        $this->info("Health checks complete: {$okCount} healthy, {$failCount} error(s).");

        return self::SUCCESS;
    }
}
