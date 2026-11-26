<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plugin_releases', function (Blueprint $table) {
            $table->id();
            $table->string('version', 32)->unique();
            $table->string('file_path', 255);
            $table->unsignedBigInteger('file_size')->default(0);
            $table->string('sha256', 64);
            $table->text('changelog')->nullable();
            $table->string('requires_wp', 16)->default('6.0');
            $table->string('tested_up_to', 16)->default('6.7');
            $table->string('requires_php', 16)->default('7.4');
            $table->boolean('is_active')->default(false)->index();
            $table->unsignedInteger('download_count')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->useCurrent();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plugin_releases');
    }
};
