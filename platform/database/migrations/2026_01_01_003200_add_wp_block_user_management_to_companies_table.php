<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            if (! Schema::hasColumn('companies', 'wp_block_user_management')) {
                $table->boolean('wp_block_user_management')->default(true)->after('wp_block_login_platform_url');
            }
        });

        if (Schema::hasTable('system_settings')) {
            $now = now();
            $defaults = [
                ['key' => 'wp_block_user_management', 'value' => '1', 'group' => 'security'],
                ['key' => 'audit_auto_clear_enabled', 'value' => '0', 'group' => 'system'],
            ];

            foreach ($defaults as $row) {
                DB::table('system_settings')->insertOrIgnore([
                    'key' => $row['key'],
                    'value' => $row['value'],
                    'group' => $row['group'],
                    'is_encrypted' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            if (Schema::hasColumn('companies', 'wp_block_user_management')) {
                $table->dropColumn('wp_block_user_management');
            }
        });
    }
};
