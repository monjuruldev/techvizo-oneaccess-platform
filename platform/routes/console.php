<?php

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

Schedule::call(function (): void {
    if (Schema::hasTable('system_settings')) {
        SystemSetting::setValue('last_cron_heartbeat', now()->toIso8601String(), 'system');
    }
})->everyMinute()->name('oneaccess:cron-heartbeat');

Schedule::command('oneaccess:process-revocations')->everyTwoMinutes()->withoutOverlapping();
Schedule::command('oneaccess:prune-tokens')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('oneaccess:health-checks')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('oneaccess:prune-logs')->hourly()->withoutOverlapping();
