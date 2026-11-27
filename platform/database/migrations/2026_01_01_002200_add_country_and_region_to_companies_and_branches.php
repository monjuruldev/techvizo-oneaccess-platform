<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->string('country', 120)->nullable()->after('location');
            $table->string('region', 120)->nullable()->after('country');
        });

        Schema::table('branches', function (Blueprint $table): void {
            $table->string('country', 120)->nullable()->after('location');
            $table->string('region', 120)->nullable()->after('country');
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table): void {
            $table->dropColumn(['country', 'region']);
        });

        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn(['country', 'region']);
        });
    }
};
