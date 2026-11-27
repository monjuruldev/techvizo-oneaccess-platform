<?php

namespace App\Services;

use App\Models\LoginToken;
use App\Models\RevocationTask;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsitePermission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OffboardingService
{
    public function __construct(
        private readonly WordPressConnectorService $connector,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Execute Use Case 4 (Employee Offboarding):
     * 1. Deactivate central employee account and rotate remember token.
     * 2. Destroy all central Laravel sessions.
     * 3. Invalidate all outstanding login tokens.
     * 4. Revoke all active website permissions.
     * 5. Revoke active WordPress sessions across every connected site the employee accessed.
     * 6. Record complete audit log.
     *
     * @return array{tokens_invalidated: int, permissions_revoked: int, sessions_destroyed: int, site_revocations: array<int, array<string, mixed>>}
     */
    public function offboardEmployee(User $employee, User $actor, string $reason = 'employee_offboarded'): array
    {
        // Identify all connected websites where this employee either had permission or ever logged in
        $permittedSiteIds = WebsitePermission::query()
            ->where('user_id', $employee->id)
            ->pluck('website_id');

        $loggedInSiteIds = LoginToken::query()
            ->where('user_id', $employee->id)
            ->pluck('website_id');

        $allSiteIds = $permittedSiteIds->merge($loggedInSiteIds)->unique()->values();

        // 1. Deactivate account
        $employee->forceFill([
            'is_active' => false,
            'deactivated_at' => now(),
            'deactivated_by' => $actor->id,
            'remember_token' => Str::random(60),
        ])->save();

        // 2. Kill central sessions
        $sessionsDestroyed = 0;
        if (config('session.driver') === 'database') {
            $sessionsDestroyed = DB::table(config('session.table', 'sessions'))
                ->where('user_id', $employee->id)
                ->delete();
        }

        // 3. Invalidate outstanding tokens
        $tokensInvalidated = LoginToken::query()
            ->where('user_id', $employee->id)
            ->where('status', LoginToken::STATUS_ISSUED)
            ->update([
                'status' => LoginToken::STATUS_REVOKED,
                'revoked_at' => now(),
            ]);

        // 4. Revoke all active website permissions
        $permissionsRevoked = WebsitePermission::query()
            ->where('user_id', $employee->id)
            ->where('is_active', true)
            ->update([
                'is_active' => false,
                'revoked_at' => now(),
                'revoked_by' => $actor->id,
            ]);

        // 5. Revoke sessions on all connected WordPress websites
        $websites = Website::query()
            ->whereIn('id', $allSiteIds)
            ->where('connection_status', Website::STATUS_CONNECTED)
            ->get();

        $siteRevocations = [];
        foreach ($websites as $website) {
            $task = $this->connector->revokeEmployeeOnWebsite($employee, $website, $reason, $actor);
            $siteRevocations[] = [
                'website_id' => $website->id,
                'website_name' => $website->name,
                'status' => $task->status,
                'error' => $task->last_error,
            ];
        }

        // 6. Master audit record
        $this->audit->log('revocation', 'employee.offboarded', "Offboarded employee {$employee->email}; revoked {$permissionsRevoked} website permissions and queued/executed revocation on ".count($siteRevocations).' connected sites.', [
            'actor_id' => $actor->id,
            'target_user_id' => $employee->id,
            'metadata' => [
                'reason' => $reason,
                'sessions_destroyed' => $sessionsDestroyed,
                'tokens_invalidated' => $tokensInvalidated,
                'permissions_revoked' => $permissionsRevoked,
                'site_revocations' => $siteRevocations,
            ],
        ], 'critical', 'success');

        return [
            'tokens_invalidated' => $tokensInvalidated,
            'permissions_revoked' => $permissionsRevoked,
            'sessions_destroyed' => $sessionsDestroyed,
            'site_revocations' => $siteRevocations,
        ];
    }

    /**
     * Temporarily suspend a user: blocks central login, kills active central & WordPress sessions,
     * and invalidates pending login tokens while preserving assigned website permissions for later reactivation.
     *
     * @return array{tokens_invalidated: int, sessions_destroyed: int, site_revocations: array<int, array<string, mixed>>}
     */
    public function suspendEmployee(User $employee, User $actor, string $reason = 'user_suspended'): array
    {
        $permittedSiteIds = WebsitePermission::query()
            ->where('user_id', $employee->id)
            ->pluck('website_id');

        $loggedInSiteIds = LoginToken::query()
            ->where('user_id', $employee->id)
            ->pluck('website_id');

        $allSiteIds = $permittedSiteIds->merge($loggedInSiteIds)->unique()->values();

        $employee->forceFill([
            'is_active' => false,
            'deactivated_at' => now(),
            'deactivated_by' => $actor->id,
            'remember_token' => Str::random(60),
        ])->save();

        $sessionsDestroyed = 0;
        if (config('session.driver') === 'database') {
            $sessionsDestroyed = DB::table(config('session.table', 'sessions'))
                ->where('user_id', $employee->id)
                ->delete();
        }

        $tokensInvalidated = LoginToken::query()
            ->where('user_id', $employee->id)
            ->where('status', LoginToken::STATUS_ISSUED)
            ->update([
                'status' => LoginToken::STATUS_REVOKED,
                'revoked_at' => now(),
            ]);

        $websites = Website::query()
            ->whereIn('id', $allSiteIds)
            ->where('connection_status', Website::STATUS_CONNECTED)
            ->get();

        $siteRevocations = [];
        foreach ($websites as $website) {
            $task = $this->connector->revokeEmployeeOnWebsite($employee, $website, $reason, $actor);
            $siteRevocations[] = [
                'website_id' => $website->id,
                'website_name' => $website->name,
                'status' => $task->status,
                'error' => $task->last_error,
            ];
        }

        $this->audit->log('security', 'employee.suspended', "Suspended user account {$employee->email}; terminated central sessions and revoked active WordPress sessions across ".count($siteRevocations).' connected site(s).', [
            'actor_id' => $actor->id,
            'target_user_id' => $employee->id,
            'branch_id' => $employee->branch_id,
            'metadata' => [
                'reason' => $reason,
                'sessions_destroyed' => $sessionsDestroyed,
                'tokens_invalidated' => $tokensInvalidated,
                'site_revocations' => $siteRevocations,
            ],
        ], 'warning', 'success');

        return [
            'tokens_invalidated' => $tokensInvalidated,
            'sessions_destroyed' => $sessionsDestroyed,
            'site_revocations' => $siteRevocations,
        ];
    }

    /**
     * Revoke an employee's access to a single website immediately.
     */
    public function revokeSingleWebsiteAccess(WebsitePermission $permission, User $actor, string $reason = 'permission_revoked'): ?RevocationTask
    {
        $permission->forceFill([
            'is_active' => false,
            'revoked_at' => now(),
            'revoked_by' => $actor->id,
        ])->save();

        LoginToken::query()
            ->where('user_id', $permission->user_id)
            ->where('website_id', $permission->website_id)
            ->where('status', LoginToken::STATUS_ISSUED)
            ->update([
                'status' => LoginToken::STATUS_REVOKED,
                'revoked_at' => now(),
            ]);

        $website = $permission->website;
        $employee = $permission->user;

        $this->audit->log('permission', 'permission.revoked', "Revoked {$employee->email} access to {$website->name}.", [
            'actor_id' => $actor->id,
            'target_user_id' => $employee->id,
            'website_id' => $website->id,
            'project_id' => $website->project_id,
            'metadata' => ['reason' => $reason],
        ], 'warning', 'success');

        if ($website->connection_status === Website::STATUS_CONNECTED) {
            return $this->connector->revokeEmployeeOnWebsite($employee, $website, $reason, $actor);
        }

        return null;
    }
}
