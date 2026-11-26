<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('websites', function (Blueprint $table) {
            $table->string('wp_new_version', 32)->nullable()->after('wp_version');
            $table->json('installed_plugins')->nullable()->after('allowed_wp_roles');
            $table->json('installed_themes')->nullable()->after('installed_plugins');
            $table->unsignedSmallInteger('plugins_updates_count')->default(0)->after('installed_themes');
            $table->unsignedSmallInteger('themes_updates_count')->default(0)->after('plugins_updates_count');
            $table->timestamp('inventory_synced_at')->nullable()->after('themes_updates_count');
        });
    }

    public function down(): void
    {
        Schema::table('websites', function (Blueprint $table) {
            $table->dropColumn([
                'wp_new_version',
                'installed_plugins',
                'installed_themes',
                'plugins_updates_count',
                'themes_updates_count',
                'inventory_synced_at',
            ]);
        });
    }
};
