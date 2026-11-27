<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            if (! Schema::hasColumn('companies', 'wp_block_login_title')) {
                $table->string('wp_block_login_title', 160)->nullable()->after('wp_block_login_page');
            }
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            if (Schema::hasColumn('companies', 'wp_block_login_title')) {
                $table->dropColumn('wp_block_login_title');
            }
        });
    }
};
