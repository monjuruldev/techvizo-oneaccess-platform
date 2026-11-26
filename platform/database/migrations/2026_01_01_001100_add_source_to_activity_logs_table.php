<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->string('source', 24)->default('platform')->after('project_id')->index();
            $table->unsignedBigInteger('external_log_id')->nullable()->after('source')->index();

            $table->unique(['website_id', 'external_log_id'], 'uniq_website_external_log');
        });
    }

    public function down(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropUnique('uniq_website_external_log');
            $table->dropColumn(['source', 'external_log_id']);
        });
    }
};
