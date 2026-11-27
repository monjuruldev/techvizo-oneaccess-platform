<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('code', 50)->unique();
            $table->string('status', 24)->default('active')->index();
            $table->text('registration_key')->nullable();
            $table->string('location', 150)->nullable();
            $table->string('contact_email', 190)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 64)->unique();
            $table->string('name', 100);
            $table->string('description', 255)->nullable();
            $table->string('scope', 24)->default('branch')->index(); // server | all_branches | branch
            $table->unsignedSmallInteger('hierarchy_level')->default(20);
            $table->json('permissions');
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('branch_id')->nullable()->after('role')->constrained('branches')->nullOnDelete();
            $table->index('branch_id');
        });

        Schema::table('projects', function (Blueprint $table): void {
            $table->foreignId('branch_id')->nullable()->after('id')->constrained('branches')->nullOnDelete();
            $table->index('branch_id');
        });

        Schema::table('websites', function (Blueprint $table): void {
            $table->foreignId('branch_id')->nullable()->after('project_id')->constrained('branches')->nullOnDelete();
            $table->index('branch_id');
        });

        Schema::table('activity_logs', function (Blueprint $table): void {
            $table->foreignId('branch_id')->nullable()->after('project_id')->constrained('branches')->nullOnDelete();
            $table->index('branch_id');
        });

        $now = now();
        $allPermissions = [
            'branches.view',
            'branches.manage',
            'employees.view',
            'employees.manage',
            'projects.view',
            'projects.manage',
            'websites.view_all',
            'websites.manage',
            'websites.health_check',
            'websites.direct_login',
            'permissions.manage',
            'access_requests.review',
            'activity_logs.view_all',
            'activity_logs.export',
            'activity_logs.delete',
            'security_audit.view',
            'integrations.manage',
            'settings.manage',
            'roles.manage',
        ];

        $seedRoles = [
            [
                'slug' => 'super_admin',
                'name' => 'Server Super Admin',
                'description' => 'Full server authority across all branches, System Settings, and Role Manager.',
                'scope' => 'server',
                'hierarchy_level' => 100,
                'permissions' => json_encode($allPermissions),
                'is_system' => true,
                'is_active' => true,
            ],
            [
                'slug' => 'admin',
                'name' => 'Server Admin',
                'description' => 'Server-wide administrator across all branches, integrations, websites, and security audits.',
                'scope' => 'server',
                'hierarchy_level' => 90,
                'permissions' => json_encode([
                    'branches.view',
                    'branches.manage',
                    'employees.view',
                    'employees.manage',
                    'projects.view',
                    'projects.manage',
                    'websites.view_all',
                    'websites.manage',
                    'websites.health_check',
                    'websites.direct_login',
                    'permissions.manage',
                    'access_requests.review',
                    'activity_logs.view_all',
                    'activity_logs.export',
                    'activity_logs.delete',
                    'security_audit.view',
                    'integrations.manage',
                ]),
                'is_system' => true,
                'is_active' => true,
            ],
            [
                'slug' => 'master_admin',
                'name' => 'Master Admin',
                'description' => 'All-branch operations administrator with full visibility across every branch.',
                'scope' => 'all_branches',
                'hierarchy_level' => 80,
                'permissions' => json_encode([
                    'branches.view',
                    'branches.manage',
                    'employees.view',
                    'employees.manage',
                    'projects.view',
                    'projects.manage',
                    'websites.view_all',
                    'websites.manage',
                    'websites.health_check',
                    'websites.direct_login',
                    'permissions.manage',
                    'access_requests.review',
                    'activity_logs.view_all',
                    'activity_logs.export',
                    'security_audit.view',
                ]),
                'is_system' => true,
                'is_active' => true,
            ],
            [
                'slug' => 'branch_admin',
                'name' => 'Branch Admin',
                'description' => 'Administrator scoped strictly to a single assigned branch and its websites, projects, and staff.',
                'scope' => 'branch',
                'hierarchy_level' => 60,
                'permissions' => json_encode([
                    'employees.view',
                    'employees.manage',
                    'projects.view',
                    'projects.manage',
                    'websites.view_all',
                    'websites.manage',
                    'websites.health_check',
                    'websites.direct_login',
                    'permissions.manage',
                    'access_requests.review',
                    'activity_logs.view_all',
                    'activity_logs.export',
                    'security_audit.view',
                ]),
                'is_system' => true,
                'is_active' => true,
            ],
            [
                'slug' => 'team_lead',
                'name' => 'Team Lead',
                'description' => 'Branch team lead managing assigned projects, team permissions, health checks, and access requests.',
                'scope' => 'branch',
                'hierarchy_level' => 40,
                'permissions' => json_encode([
                    'projects.view',
                    'websites.health_check',
                    'permissions.manage',
                    'access_requests.review',
                    'activity_logs.export',
                ]),
                'is_system' => true,
                'is_active' => true,
            ],
            [
                'slug' => 'employee',
                'name' => 'Employee',
                'description' => 'Branch employee accessing explicitly assigned client websites and submitting access requests.',
                'scope' => 'branch',
                'hierarchy_level' => 20,
                'permissions' => json_encode([]),
                'is_system' => true,
                'is_active' => true,
            ],
        ];

        foreach ($seedRoles as $roleRow) {
            DB::table('roles')->insertOrIgnore(array_merge($roleRow, [
                'created_at' => $now,
                'updated_at' => $now,
            ]));
        }
    }

    public function down(): void
    {
        Schema::table('activity_logs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('branch_id');
        });
        Schema::table('websites', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('branch_id');
        });
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('branch_id');
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('branch_id');
        });

        Schema::dropIfExists('roles');
        Schema::dropIfExists('branches');
    }
};
