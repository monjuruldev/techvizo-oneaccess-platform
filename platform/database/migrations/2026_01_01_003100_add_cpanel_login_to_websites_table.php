<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('websites', function (Blueprint $table): void {
            if (! Schema::hasColumn('websites', 'cpanel_enabled')) {
                $table->boolean('cpanel_enabled')->default(false)->after('admin_path');
            }
            if (! Schema::hasColumn('websites', 'cpanel_url')) {
                $table->string('cpanel_url', 255)->nullable()->after('cpanel_enabled');
            }
            if (! Schema::hasColumn('websites', 'cpanel_auth_type')) {
                $table->string('cpanel_auth_type', 30)->default('credentials')->after('cpanel_url');
            }
            if (! Schema::hasColumn('websites', 'cpanel_username')) {
                $table->string('cpanel_username', 120)->nullable()->after('cpanel_auth_type');
            }
            if (! Schema::hasColumn('websites', 'cpanel_password')) {
                $table->text('cpanel_password')->nullable()->after('cpanel_username');
            }
            if (! Schema::hasColumn('websites', 'cpanel_whm_url')) {
                $table->string('cpanel_whm_url', 255)->nullable()->after('cpanel_password');
            }
            if (! Schema::hasColumn('websites', 'cpanel_whm_username')) {
                $table->string('cpanel_whm_username', 120)->nullable()->after('cpanel_whm_url');
            }
            if (! Schema::hasColumn('websites', 'cpanel_whm_api_token')) {
                $table->text('cpanel_whm_api_token')->nullable()->after('cpanel_whm_username');
            }
            if (! Schema::hasColumn('websites', 'cpanel_allow_employees')) {
                $table->boolean('cpanel_allow_employees')->default(true)->after('cpanel_whm_api_token');
            }
        });
    }

    public function down(): void
    {
        Schema::table('websites', function (Blueprint $table): void {
            $cols = [
                'cpanel_allow_employees',
                'cpanel_whm_api_token',
                'cpanel_whm_username',
                'cpanel_whm_url',
                'cpanel_password',
                'cpanel_username',
                'cpanel_auth_type',
                'cpanel_url',
                'cpanel_enabled',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('websites', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
