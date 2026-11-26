<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('websites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 150);
            $table->string('url', 255)->unique();
            $table->string('admin_path', 120)->default('/wp-admin/');
            $table->string('platform_type', 40)->default('wordpress')->index();
            $table->string('environment', 32)->default('production')->index();
            $table->string('site_key', 64)->unique();
            $table->text('site_secret'); // Encrypted via Eloquent cast
            $table->string('pairing_token_hash', 64)->nullable();
            $table->timestamp('pairing_token_expires_at')->nullable();
            $table->string('connection_status', 32)->default('pending')->index(); // pending, connected, disconnected, error
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('last_connected_at')->nullable();
            $table->timestamp('last_health_check_at')->nullable();
            $table->unsignedInteger('last_health_latency_ms')->nullable();
            $table->text('last_error')->nullable();
            $table->string('wp_version', 32)->nullable();
            $table->string('plugin_version', 32)->nullable();
            $table->string('php_version', 32)->nullable();
            $table->boolean('is_https')->default(true);
            $table->json('allowed_wp_roles')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('websites');
    }
};
