<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('shieldpass_connection')) {
            Schema::create('shieldpass_connection', function (Blueprint $table) {
                $table->unsignedTinyInteger('id')->primary();
                $table->uuid('revision');
                $table->text('credentials');
            });
        }
    }

    public function down(): void
    {
        // Keep the active credentials and disconnected state through a schema rollback.
    }
};
