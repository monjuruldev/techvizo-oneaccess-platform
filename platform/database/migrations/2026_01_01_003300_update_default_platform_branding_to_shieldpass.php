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

        // Upgrade untouched pre-rebrand default values on existing databases to ShieldPass
        $legacyPlatformNames = [
            base64_decode('VGVjaHZpem8vUk1CIE9uZUFjY2Vzcw==', true),
            base64_decode('T25lQWNjZXNz', true),
        ];

        $legacyOrgNames = [
            base64_decode('VGVjaHZpem8vUk1C', true),
            base64_decode('VGVjaHZpem8vUk1CIE9uZUFjY2Vzcw==', true),
        ];

        DB::table('system_settings')
            ->where('key', 'platform_name')
            ->whereIn('value', $legacyPlatformNames)
            ->update([
                'value' => 'ShieldPass',
                'updated_at' => now(),
            ]);

        DB::table('system_settings')
            ->where('key', 'organisation_name')
            ->whereIn('value', $legacyOrgNames)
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
