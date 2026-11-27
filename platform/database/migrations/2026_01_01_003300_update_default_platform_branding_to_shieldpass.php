<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('system_settings')) {
            return;
        }

        // Only update untouched legacy default brand values so custom white-label names remain intact
        DB::table('system_settings')
            ->where('key', 'platform_name')
            ->whereIn('value', ['Techvizo/RMB OneAccess', 'OneAccess'])
            ->update([
                'value' => 'ShieldPass',
                'updated_at' => now(),
            ]);

        DB::table('system_settings')
            ->where('key', 'organisation_name')
            ->whereIn('value', ['Techvizo/RMB', 'Techvizo/RMB OneAccess'])
            ->update([
                'value' => 'ShieldPass',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Non-destructive branding migration
    }
};
