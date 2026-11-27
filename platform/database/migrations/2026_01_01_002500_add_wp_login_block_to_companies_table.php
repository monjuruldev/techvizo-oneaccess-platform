<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            if (! Schema::hasColumn('companies', 'wp_block_login_page')) {
                $table->boolean('wp_block_login_page')->default(false)->after('wp_session_ttl_minutes');
            }
            if (! Schema::hasColumn('companies', 'wp_block_login_message')) {
                $table->string('wp_block_login_message', 500)->nullable()->after('wp_block_login_page');
            }
            if (! Schema::hasColumn('companies', 'wp_block_login_platform_url')) {
                $table->string('wp_block_login_platform_url', 255)->nullable()->after('wp_block_login_message');
            }
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $drop = array_values(array_filter(
                ['wp_block_login_page', 'wp_block_login_message', 'wp_block_login_platform_url'],
                fn (string $col) => Schema::hasColumn('companies', $col)
            ));
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
