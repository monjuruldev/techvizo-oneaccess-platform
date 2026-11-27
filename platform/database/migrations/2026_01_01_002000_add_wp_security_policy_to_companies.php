<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->boolean('wp_policy_override')->default(false)->after('notes');
            $table->boolean('wp_password_rotation_enabled')->default(false)->after('wp_policy_override');
            $table->json('wp_password_rotation_roles')->nullable()->after('wp_password_rotation_enabled');
            $table->unsignedInteger('wp_password_rotation_interval_minutes')->default(60)->after('wp_password_rotation_roles');
            $table->boolean('wp_session_destroy_after_login')->default(false)->after('wp_password_rotation_interval_minutes');
            $table->unsignedInteger('wp_session_ttl_minutes')->default(60)->after('wp_session_destroy_after_login');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn([
                'wp_policy_override',
                'wp_password_rotation_enabled',
                'wp_password_rotation_roles',
                'wp_password_rotation_interval_minutes',
                'wp_session_destroy_after_login',
                'wp_session_ttl_minutes',
            ]);
        });
    }
};
