<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('websites', function (Blueprint $table): void {
            $table->json('wp_users')->nullable()->after('installed_themes');
            $table->unsignedBigInteger('default_wp_user_id')->nullable()->after('wp_users');
            $table->string('default_wp_user_login', 120)->nullable()->after('default_wp_user_id');
            $table->string('default_wp_user_email', 190)->nullable()->after('default_wp_user_login');
            $table->string('default_wp_role', 64)->nullable()->after('default_wp_user_email');
            $table->timestamp('users_synced_at')->nullable()->after('default_wp_role');
        });

        Schema::table('website_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('wp_user_id')->nullable()->after('wp_role');
            $table->string('wp_user_login', 120)->nullable()->after('wp_user_id');
            $table->string('wp_user_email', 190)->nullable()->after('wp_user_login');
        });

        Schema::table('access_requests', function (Blueprint $table): void {
            $table->unsignedBigInteger('requested_wp_user_id')->nullable()->after('requested_wp_role');
            $table->string('requested_wp_user_login', 120)->nullable()->after('requested_wp_user_id');
            $table->string('requested_wp_user_email', 190)->nullable()->after('requested_wp_user_login');
            $table->unsignedBigInteger('approved_wp_user_id')->nullable()->after('approved_wp_role');
            $table->string('approved_wp_user_login', 120)->nullable()->after('approved_wp_user_id');
            $table->string('approved_wp_user_email', 190)->nullable()->after('approved_wp_user_login');
        });

        if (Schema::hasTable('system_settings')) {
            $now = now();
            $defaults = [
                ['key' => 'two_factor_server_enabled', 'value' => '1', 'group' => 'security'],
                ['key' => 'allow_2fa_app', 'value' => '1', 'group' => 'security'],
                ['key' => 'allow_2fa_email', 'value' => '1', 'group' => 'security'],
                ['key' => 'block_user_mgmt_admin', 'value' => '1', 'group' => 'security'],
                ['key' => 'block_user_mgmt_super_admin', 'value' => '1', 'group' => 'security'],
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
        Schema::table('access_requests', function (Blueprint $table): void {
            $table->dropColumn([
                'requested_wp_user_id',
                'requested_wp_user_login',
                'requested_wp_user_email',
                'approved_wp_user_id',
                'approved_wp_user_login',
                'approved_wp_user_email',
            ]);
        });

        Schema::table('website_permissions', function (Blueprint $table): void {
            $table->dropColumn([
                'wp_user_id',
                'wp_user_login',
                'wp_user_email',
            ]);
        });

        Schema::table('websites', function (Blueprint $table): void {
            $table->dropColumn([
                'wp_users',
                'default_wp_user_id',
                'default_wp_user_login',
                'default_wp_user_email',
                'default_wp_role',
                'users_synced_at',
            ]);
        });
    }
};
