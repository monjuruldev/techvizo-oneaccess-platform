<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('two_factor_app_enabled')->default(false)->after('two_factor_last_step');
            $table->boolean('two_factor_email_enabled')->default(false)->after('two_factor_app_enabled');
            $table->string('two_factor_email_code_hash', 255)->nullable()->after('two_factor_email_enabled');
            $table->timestamp('two_factor_email_expires_at')->nullable()->after('two_factor_email_code_hash');
            $table->timestamp('two_factor_email_sent_at')->nullable()->after('two_factor_email_expires_at');
        });

        DB::table('users')
            ->whereNotNull('two_factor_confirmed_at')
            ->update(['two_factor_app_enabled' => true]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'two_factor_app_enabled',
                'two_factor_email_enabled',
                'two_factor_email_code_hash',
                'two_factor_email_expires_at',
                'two_factor_email_sent_at',
            ]);
        });
    }
};
