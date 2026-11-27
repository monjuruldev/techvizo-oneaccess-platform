<?php

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

Schedule::call(function (): void {
    if (Schema::hasTable('system_settings')) {
        SystemSetting::setValue('last_cron_heartbeat', now()->toIso8601String(), 'system');
    }
})->everyMinute()->name('shieldpass:cron-heartbeat');

Schedule::command('shieldpass:process-revocations')->everyTwoMinutes()->withoutOverlapping();
Schedule::command('shieldpass:prune-tokens')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('shieldpass:health-checks')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('shieldpass:prune-logs')->hourly()->withoutOverlapping();
