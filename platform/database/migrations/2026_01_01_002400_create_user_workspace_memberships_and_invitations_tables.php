<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_workspace_memberships')) {
            Schema::create('user_workspace_memberships', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('company_id')->nullable()->constrained('companies')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->cascadeOnDelete();
                $table->string('role', 64)->default('employee');
                $table->boolean('is_primary')->default(false);
                $table->boolean('is_active')->default(true);
                $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['user_id', 'is_active']);
                $table->index(['company_id', 'branch_id']);
                $table->index(['user_id', 'company_id', 'branch_id'], 'uwm_user_co_br_idx');
            });

            // Backfill primary workspace membership for all existing non-server users assigned to a company or branch
            $now = now();
            $users = DB::table('users')
                ->whereNotIn('role', ['super_admin', 'admin'])
                ->where(function ($q): void {
                    $q->whereNotNull('company_id')->orWhereNotNull('branch_id');
                })
                ->get(['id', 'company_id', 'branch_id', 'role']);

            foreach ($users as $u) {
                DB::table('user_workspace_memberships')->insert([
                    'user_id' => $u->id,
                    'company_id' => $u->company_id,
                    'branch_id' => $u->branch_id,
                    'role' => $u->role ?: 'employee',
                    'is_primary' => true,
                    'is_active' => true,
                    'granted_by' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        if (! Schema::hasTable('workspace_invitations')) {
            Schema::create('workspace_invitations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->cascadeOnDelete();
                $table->foreignId('invited_user_id')->nullable()->constrained('users')->cascadeOnDelete();
                $table->string('email', 190)->index();
                $table->string('role', 64)->default('employee');
                $table->string('status', 20)->default('pending')->index();
                $table->string('note', 255)->nullable();
                $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('responded_at')->nullable();
                $table->timestamps();

                $table->index(['company_id', 'status']);
                $table->index(['invited_user_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_invitations');
        Schema::dropIfExists('user_workspace_memberships');
    }
};
