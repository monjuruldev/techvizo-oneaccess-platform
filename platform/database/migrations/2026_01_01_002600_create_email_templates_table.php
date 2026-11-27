<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('email_templates')) {
            Schema::create('email_templates', function (Blueprint $table): void {
                $table->id();
                $table->string('slug', 80)->unique();
                $table->string('name', 140);
                $table->string('category', 60)->default('general')->index();
                $table->string('description', 255)->nullable();
                $table->string('subject', 255);
                $table->string('heading', 255)->nullable();
                $table->text('body');
                $table->string('cta_label', 120)->nullable();
                $table->string('cta_url', 255)->nullable();
                $table->string('footer_note', 255)->nullable();
                $table->json('available_variables')->nullable();
                $table->boolean('is_system')->default(false);
                $table->boolean('is_active')->default(true);
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('email_templates');
    }
};
