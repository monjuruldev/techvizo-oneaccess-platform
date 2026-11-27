<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('websites', 'tier_priority')) {
            Schema::table('websites', function (Blueprint $table): void {
                $table->string('tier_priority', 20)->nullable()->index()->after('environment');
            });
        }
    }

    public function down(): void
    {
        Schema::table('websites', function (Blueprint $table): void {
            if (Schema::hasColumn('websites', 'tier_priority')) {
                $table->dropIndex(['tier_priority']);
                $table->dropColumn('tier_priority');
            }
        });
    }
};
