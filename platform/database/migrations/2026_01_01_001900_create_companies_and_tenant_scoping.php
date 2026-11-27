<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('companies')) {
            Schema::create('companies', function (Blueprint $table): void {
                $table->id();
                $table->string('name', 150);
                $table->string('code', 50)->unique();
                $table->string('status', 20)->default('active')->index(); // active, suspended, inactive
                $table->text('registration_key')->nullable(); // AES-encrypted via Company model cast
                $table->string('contact_email', 190)->nullable();
                $table->string('website_url', 255)->nullable();
                $table->string('location', 150)->nullable();
                $table->unsignedInteger('max_branches')->nullable();
                $table->unsignedInteger('max_websites')->nullable();
                $table->unsignedInteger('max_users')->nullable();
                $table->text('notes')->nullable();
                $table->timestamp('suspended_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        foreach (['branches', 'users', 'projects', 'websites', 'activity_logs'] as $tableName) {
            if (Schema::hasTable($tableName) && ! Schema::hasColumn($tableName, 'company_id')) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                    $afterColumn = match ($tableName) {
                        'branches' => 'id',
                        'users' => 'role',
                        'projects' => 'id',
                        'websites' => 'project_id',
                        'activity_logs' => 'project_id',
                        default => 'id',
                    };

                    $table->foreignId('company_id')
                        ->nullable()
                        ->after($afterColumn)
                        ->constrained('companies')
                        ->nullOnDelete();
                    $table->index('company_id');
                });
            }
        }

        // Grant companies.view & companies.manage to built-in Server Super Admin & Server Admin roles
        if (Schema::hasTable('roles')) {
            foreach (['super_admin', 'admin'] as $slug) {
                $row = DB::table('roles')->where('slug', $slug)->first();
                if ($row) {
                    $perms = json_decode((string) $row->permissions, true);
                    if (! is_array($perms)) {
                        $perms = [];
                    }
                    foreach (['companies.view', 'companies.manage'] as $p) {
                        if (! in_array($p, $perms, true)) {
                            $perms[] = $p;
                        }
                    }
                    DB::table('roles')->where('id', $row->id)->update([
                        'permissions' => json_encode(array_values($perms)),
                        'updated_at' => now(),
                    ]);
                }
            }

            DB::table('roles')->where('slug', 'master_admin')->update([
                'description' => 'Company Master Admin — sees and manages all branches, projects, websites, and users within their assigned company.',
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        foreach (['activity_logs', 'websites', 'projects', 'users', 'branches'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'company_id')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->dropConstrainedForeignId('company_id');
                });
            }
        }

        Schema::dropIfExists('companies');
    }
};
