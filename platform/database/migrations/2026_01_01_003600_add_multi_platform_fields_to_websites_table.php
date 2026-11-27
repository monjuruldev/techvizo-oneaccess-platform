<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('websites')) {
            return;
        }

        Schema::table('websites', function (Blueprint $table) {
            if (! Schema::hasColumn('websites', 'platform_config')) {
                $table->json('platform_config')->nullable()->after('platform_type');
            }
            if (! Schema::hasColumn('websites', 'platform_credentials')) {
                $table->text('platform_credentials')->nullable()->after('platform_config');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('websites')) {
            return;
        }

        Schema::table('websites', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['platform_config', 'platform_credentials'],
                static fn (string $c): bool => Schema::hasColumn('websites', $c)
            ));

            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
