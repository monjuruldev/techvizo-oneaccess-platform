<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('website_permissions') && ! Schema::hasColumn('website_permissions', 'auto_create_wp_user')) {
            Schema::table('website_permissions', function (Blueprint $table): void {
                $table->boolean('auto_create_wp_user')->default(false)->after('wp_user_email');
            });
        }

        if (Schema::hasTable('access_requests') && ! Schema::hasColumn('access_requests', 'auto_create_wp_user')) {
            Schema::table('access_requests', function (Blueprint $table): void {
                $table->boolean('auto_create_wp_user')->default(false)->after('approved_wp_user_email');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('website_permissions') && Schema::hasColumn('website_permissions', 'auto_create_wp_user')) {
            Schema::table('website_permissions', function (Blueprint $table): void {
                $table->dropColumn('auto_create_wp_user');
            });
        }

        if (Schema::hasTable('access_requests') && Schema::hasColumn('access_requests', 'auto_create_wp_user')) {
            Schema::table('access_requests', function (Blueprint $table): void {
                $table->dropColumn('auto_create_wp_user');
            });
        }
    }
};
