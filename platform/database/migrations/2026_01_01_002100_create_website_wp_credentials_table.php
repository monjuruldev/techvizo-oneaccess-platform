<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_wp_credentials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
            $table->unsignedBigInteger('wp_user_id');
            $table->string('wp_user_login', 120);
            $table->string('wp_user_email', 190)->nullable();
            $table->string('wp_role', 64)->nullable();
            $table->text('password_encrypted');
            $table->string('rotation_reason', 64)->nullable();
            $table->timestamp('rotated_at')->nullable();
            $table->timestamps();

            $table->unique(['website_id', 'wp_user_id']);
            $table->index(['website_id', 'rotated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_wp_credentials');
    }
};
