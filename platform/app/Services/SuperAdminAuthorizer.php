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
        abort_unless($actor->isAdmin(), 403);

        $validated = $request->validate([
            'super_admin_password' => ['required', 'string'],
            'super_admin_email' => ['nullable', 'email'],
        ]);

        $throttleKey = "super-admin-auth:{$actor->id}:".($request->ip() ?? 'unknown');
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'super_admin_password' => "Too many failed Super Administrator password attempts. Try again in {$seconds} second(s).",
            ]);
        }

        $password = (string) $validated['super_admin_password'];
        $email = isset($validated['super_admin_email']) ? trim((string) $validated['super_admin_email']) : null;
        $authorizer = $actor->isSuperAdmin()
            ? (Hash::check($password, (string) $actor->password) ? $actor : null)
            : $this->findActiveSuperAdminByPassword($password, $email);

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
     * Verify Super Administrator password submitted from the WordPress connector plugin disconnect dialog.
     *
     * @return array{ok: bool, user?: User, status: int, message: string}
     */
    public function authorizeFromPlugin(Website $website, Request $request, string $password, ?string $email = null): array
    {
        $throttleKey = "super-admin-wp-disconnect:{$website->id}:".($request->ip() ?? 'unknown');
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return [
                'ok' => false,
                'status' => 429,
                'message' => "Too many incorrect password attempts from WordPress. Please wait {$seconds} second(s).",
            ];
        }

        $authorizer = $this->findActiveSuperAdminByPassword($password, $email ? trim($email) : null);
        if (! $authorizer) {
            RateLimiter::hit($throttleKey, 60);

            $this->audit->log('security', 'security.wp_disconnect_password_failed', "Rejected WordPress-initiated disconnect on {$website->name}: invalid Super Administrator password.", [
                'website_id' => $website->id,
                'project_id' => $website->project_id,
                'metadata' => ['wp_user_email' => $request->input('wp_user_email')],
            ], 'warning', 'failure', $request);

            return [
                'ok' => false,
                'status' => 403,
                'message' => 'Invalid Super Administrator password. Plugin remains locked.',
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

    private function findActiveSuperAdminByPassword(string $password, ?string $email): ?User
    {
        if ($password === '') {
            return null;
        }

        $query = User::query()
            ->where('role', User::ROLE_SUPER_ADMIN)
            ->where('is_active', true);

        if ($email !== null && $email !== '') {
            $query->where('email', $email);
        }

        foreach ($query->get() as $superAdmin) {
            if (Hash::check($password, (string) $superAdmin->password)) {
                return $superAdmin;
            }
        }

        return null;
    }
}
