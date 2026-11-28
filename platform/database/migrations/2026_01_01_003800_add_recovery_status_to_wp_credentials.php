<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('website_wp_credentials', function (Blueprint $table): void {
            $table->string('password_login_state', 16)->nullable();
            $table->unsignedBigInteger('password_revision')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('website_wp_credentials', function (Blueprint $table): void {
            $table->dropColumn(['password_login_state', 'password_revision']);
        });
    }
};
