<?php

namespace App\Services;

use App\Models\User;
use App\Models\Website;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class SuperAdminAuthorizer
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Require and rate-limit Super Administrator password confirmation before rotating any secret.
     *
     * @param  array<string, mixed>  $context
     */
    public function authorize(User $actor, Request $request, string $actionEvent, array $context = []): User
    {
        abort_unless($actor->hasPermission('websites.manage') || $actor->hasPermission('integrations.manage') || $actor->isAdmin(), 403);

        $validated = $request->validate([
            'super_admin_password' => ['required', 'string'],
        ]);

        $throttleKey = "super-admin-auth:{$actor->id}:".($request->ip() ?? 'unknown');
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'super_admin_password' => "Too many failed Super Administrator password attempts. Try again in {$seconds} second(s).",
            ]);
        }

        $password = (string) $validated['super_admin_password'];
        $authorizer = $actor->isSuperAdmin()
            ? (Hash::check($password, (string) $actor->password) ? $actor : null)
            : $this->findActiveSuperAdminByPassword($password);

        if (! $authorizer) {
            RateLimiter::hit($throttleKey, 60);

            $this->audit->log('security', 'security.super_admin_password_failed', "Failed Super Administrator password confirmation for {$actionEvent}.", [
                'actor_id' => $actor->id,
                'website_id' => $context['website_id'] ?? null,
                'project_id' => $context['project_id'] ?? null,
                'metadata' => ['action' => $actionEvent],
            ], 'warning', 'failure', $request);

            throw ValidationException::withMessages([
                'super_admin_password' => 'Invalid Super Administrator password.',
            ]);
        }

        RateLimiter::clear($throttleKey);

        return $authorizer;
    }

    /**
     * Verify password submitted from the WordPress plugin Disconnect modal against active Super Admins,
     * Admins, or active employees assigned directly to this website or its project.
     *
     * @return array{ok: bool, user?: User, status: int, message: string}
     */
    public function authorizeFromPlugin(Website $website, Request $request, string $password): array
    {
        $throttleKey = "wp-disconnect-auth:{$website->id}:".($request->ip() ?? 'unknown');
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return [
                'ok' => false,
                'status' => 429,
                'message' => "Too many incorrect password attempts from WordPress. Please wait {$seconds} second(s).",
            ];
        }

        $authorizer = $this->findDisconnectAuthorizedUser($website, $password);
        if (! $authorizer) {
            RateLimiter::hit($throttleKey, 60);

            $this->audit->log('security', 'security.wp_disconnect_password_failed', "Rejected WordPress-initiated disconnect on {$website->name}: invalid or unauthorized password.", [
                'website_id' => $website->id,
                'project_id' => $website->project_id,
                'metadata' => ['wp_user_email' => $request->input('wp_user_email')],
            ], 'warning', 'failure', $request);

            return [
                'ok' => false,
                'status' => 403,
                'message' => 'Invalid password, or that account is not assigned to this website or project.',
            ];
        }

        RateLimiter::clear($throttleKey);

        return [
            'ok' => true,
            'status' => 200,
            'user' => $authorizer,
            'message' => 'Authorized.',
        ];
    }

    /**
     * Authorize an emergency plugin unlock when the website row was removed or its secret drifted before update.
     * Restricts verification strictly to active Super Administrator or Administrator accounts.
     *
     * @return array{ok: bool, user?: User, status: int, message: string}
     */
    public function authorizeAdminForRecovery(Request $request, string $siteKey, string $password): array
    {
        $throttleKey = 'wp-recovery-auth:'.sha1($siteKey).':'.($request->ip() ?? 'unknown');
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return [
                'ok' => false,
                'status' => 429,
                'message' => "Too many failed recovery password attempts. Please wait {$seconds} second(s).",
            ];
        }

        $admins = User::query()
            ->where('is_active', true)
            ->whereIn('role', [User::ROLE_SUPER_ADMIN, User::ROLE_ADMIN])
            ->get();

        $matched = null;
        foreach ($admins as $admin) {
            if ($password !== '' && Hash::check($password, (string) $admin->password)) {
                $matched = $admin;
                break;
            }
        }

        if (! $matched) {
            RateLimiter::hit($throttleKey, 60);

            $this->audit->log('security', 'security.wp_recovery_disconnect_failed', "Rejected recovery disconnect for site_key {$siteKey}: invalid Administrator password.", [
                'metadata' => ['site_key' => $siteKey, 'wp_user_email' => $request->input('wp_user_email')],
            ], 'warning', 'failure', $request);

            return [
                'ok' => false,
                'status' => 403,
                'message' => 'Invalid password or insufficient permissions for recovery disconnect.',
            ];
        }

        RateLimiter::clear($throttleKey);

        return [
            'ok' => true,
            'status' => 200,
            'user' => $matched,
            'message' => 'Authorized.',
        ];
    }

    private function findActiveSuperAdminByPassword(string $password): ?User
    {
        if ($password === '') {
            return null;
        }

        $superAdmins = User::query()
            ->where('role', User::ROLE_SUPER_ADMIN)
            ->where('is_active', true)
            ->get();

        foreach ($superAdmins as $superAdmin) {
            if (Hash::check($password, (string) $superAdmin->password)) {
                return $superAdmin;
            }
        }

        return null;
    }

    private function findDisconnectAuthorizedUser(Website $website, string $password): ?User
    {
        if ($password === '') {
            return null;
        }

        $candidates = User::query()
            ->where('is_active', true)
            ->where(function ($q) use ($website): void {
                $q->whereIn('role', [User::ROLE_SUPER_ADMIN, User::ROLE_ADMIN])
                    ->orWhereHas('activeWebsitePermissions', fn ($pq) => $pq->where('website_id', $website->id));

                $q->orWhere(function ($mq) use ($website): void {
                    $mq->where('role', User::ROLE_MASTER_ADMIN);
                    if ($website->company_id !== null) {
                        $mq->where('company_id', $website->company_id);
                    } else {
                        $mq->whereNull('company_id');
                    }
                });

                if ($website->branch_id) {
                    $q->orWhere(function ($bq) use ($website): void {
                        $bq->where('role', User::ROLE_BRANCH_ADMIN)
                            ->where('branch_id', $website->branch_id);
                        if ($website->company_id !== null) {
                            $bq->where('company_id', $website->company_id);
                        }
                    });
                }

                if ($website->project_id) {
                    $q->orWhereHas('projects', fn ($prq) => $prq->where('projects.id', $website->project_id));
                }
            })
            ->get();

        foreach ($candidates as $candidate) {
            if (Hash::check($password, (string) $candidate->password)) {
                return $candidate;
            }
        }

        return null;
    }
}
