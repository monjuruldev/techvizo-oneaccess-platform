<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('company_registrations')) {
            return;
        }

        Schema::create('company_registrations', function (Blueprint $table): void {
            $table->id();
            $table->string('company_name', 150);
            $table->string('company_code', 50)->nullable()->index();
            $table->string('contact_email', 190);
            $table->string('website_url', 255)->nullable();
            $table->string('location', 150)->nullable();
            $table->string('country', 120)->nullable();
            $table->string('region', 120)->nullable();
            $table->string('admin_name', 150);
            $table->string('admin_email', 190)->index();
            $table->string('admin_password_hash', 255);
            $table->text('notes')->nullable();
            $table->string('status', 24)->default('pending')->index();
            $table->string('ip_address', 64)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->foreignId('approved_company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('approved_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_registrations');
    }
};
