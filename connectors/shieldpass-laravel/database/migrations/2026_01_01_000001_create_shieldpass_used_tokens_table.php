<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('shieldpass_used_tokens')) {
            return;
        }

        Schema::create('shieldpass_used_tokens', function (Blueprint $table) {
            $table->string('jti', 128)->primary();
            $table->unsignedBigInteger('expires_at')->index();
            $table->timestamp('consumed_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shieldpass_used_tokens');
    }
};
