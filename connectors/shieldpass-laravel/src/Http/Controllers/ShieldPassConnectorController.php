<?php

namespace ShieldPass\LaravelConnect\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ShieldPass\LaravelConnect\Support\ConnectionStore;
use ShieldPass\LaravelConnect\Support\ShieldPassCrypto;
use Throwable;

class ShieldPassConnectorController extends Controller
{
    public function __construct(private readonly ShieldPassCrypto $crypto, private readonly ConnectionStore $connections) {}

    public function ssoCallback(Request $request): RedirectResponse
    {
        $connection = $this->connections->current();
        $siteKey = $connection['site_key'];
        $secret = $connection['site_secret'];

        $brandName = (string) ($connection['platform_name'] ?? 'ShieldPass') ?: 'ShieldPass';

        if ($siteKey === '' || $secret === '') {
            abort(503, "{$brandName} Laravel Connect is not configured on this application.");
        }

        if ((bool) config('shieldpass-connect.require_https', true) && ! $this->crypto->isHttpsRequest($request)) {
            abort(403, "HTTPS is required for {$brandName} one-click SSO.");
        }

        $token = trim((string) $request->input('shieldpass_token', ''));
        $incomingKey = trim((string) $request->input('shieldpass_site_key', ''));

        if ($token === '' || ! hash_equals($siteKey, $incomingKey)) {
            abort(403, "Invalid or missing {$brandName} SSO token.");
        }

        try {
            $payload = $this->crypto->verifySsoToken(
                $token,
                $siteKey,
                $secret,
                (int) config('shieldpass-connect.clock_skew', 30)
            );
        } catch (Throwable $e) {
            abort(403, $e->getMessage());
        }

        $jti = (string) $payload['jti'];
        if (! $this->crypto->consumeJti('sso_'.$jti, (int) $payload['exp'])) {
            abort(403, 'This one-click login link has already been used.');
        }

        $user = $this->resolveOrProvisionUser($payload);
        if (! $user) {
            abort(403, 'No eligible Laravel user account could be resolved for this login.');
        }

        $guard = (string) config('shieldpass-connect.guard', 'web');
        Auth::guard($guard)->login($user, false);
        $request->session()->regenerate();

        $this->confirmLoginToPlatform($jti, $user, $request, $connection);

        $redirectTo = (string) ($payload['redirect_to'] ?? $connection['admin_redirect']);
        if (! str_starts_with($redirectTo, '/') || str_starts_with($redirectTo, '//')) {
            $redirectTo = (string) $connection['admin_redirect'];
        }

        return redirect()->to($redirectTo);
    }

    public function verify(Request $request): JsonResponse
    {
        $this->syncIncomingBranding($request);

        return response()->json($this->buildTelemetryPayload());
    }

    public function health(Request $request): JsonResponse
    {
        $this->syncIncomingBranding($request);
        $dbOk = true;
        try {
            DB::connection()->getPdo();
        } catch (Throwable) {
            $dbOk = false;
        }

        $cacheOk = true;
        try {
            $probeKey = 'shieldpass_health_'.Str::random(8);
            Cache::put($probeKey, 'ok', 10);
            $cacheOk = Cache::get($probeKey) === 'ok';
            Cache::forget($probeKey);
        } catch (Throwable) {
            $cacheOk = false;
        }

        return response()->json(array_merge($this->buildTelemetryPayload(), [
            'status' => ($dbOk && $cacheOk) ? 'ok' : 'degraded',
            'database_ok' => $dbOk,
            'cache_ok' => $cacheOk,
        ]));
    }

    public function revoke(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->input('employee_email', '')));
        $user = $this->findUserByEmail($email);

        if (! $user) {
            return response()->json(['status' => 'ok', 'revoked' => false, 'message' => 'No matching Laravel user found.']);
        }

        $userId = $user->getKey();
        $table = $user->getTable();
        $activeCol = (string) config('shieldpass-connect.active_column', 'is_active');

        // Rotate remember_token to invalidate remember-me cookies
        if (Schema::hasColumn($table, 'remember_token')) {
            $user->forceFill(['remember_token' => Str::random(60)]);
        }
        if ($activeCol !== '' && Schema::hasColumn($table, $activeCol)) {
            $user->forceFill([$activeCol => false]);
        }
        $user->save();

        $sessionsDestroyed = 0;
        if (Schema::hasTable('sessions') && Schema::hasColumn('sessions', 'user_id')) {
            $sessionsDestroyed = DB::table('sessions')->where('user_id', $userId)->delete();
        }

        $tokensRevoked = 0;
        if (Schema::hasTable('personal_access_tokens')) {
            $tokensRevoked = DB::table('personal_access_tokens')
                ->where('tokenable_id', $userId)
                ->where('tokenable_type', get_class($user))
                ->delete();
        }

        return response()->json([
            'status' => 'revoked',
            'revoked' => true,
            'user_id' => $userId,
            'sessions_destroyed' => $sessionsDestroyed,
            'api_tokens_revoked' => $tokensRevoked,
        ]);
    }

    public function restore(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->input('employee_email', '')));
        $user = $this->findUserByEmail($email);

        if (! $user) {
            return response()->json(['status' => 'ok', 'restored' => false]);
        }

        $activeCol = (string) config('shieldpass-connect.active_column', 'is_active');
        if ($activeCol !== '' && Schema::hasColumn($user->getTable(), $activeCol)) {
            $user->forceFill([$activeCol => true])->save();
        }

        return response()->json([
            'status' => 'restored',
            'restored' => true,
            'user_id' => $user->getKey(),
        ]);
    }

    public function provisionUser(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->input('employee_email', '')));
        $name = trim((string) $request->input('employee_name', 'ShieldPass User'));
        $role = trim((string) $request->input('wp_role', 'editor'));

        if ($email === '') {
            return response()->json(['message' => 'Missing employee_email.'], 422);
        }

        $user = $this->resolveOrProvisionUser([
            'employee_email' => $email,
            'employee_name' => $name,
            'wp_role' => $role,
            'auto_create_wp_user' => true,
        ]);

        if (! $user) {
            return response()->json(['message' => 'Unable to provision Laravel user.'], 500);
        }

        return response()->json([
            'status' => 'provisioned',
            'created' => true,
            'wp_user' => $this->serializeUser($user),
            'wp_users' => $this->collectUsers(),
        ]);
    }

    public function rotateSecret(Request $request): JsonResponse
    {
        $newSecret = trim((string) $request->input('new_secret', ''));
        if (strlen($newSecret) < 32) {
            return response()->json(['message' => 'Invalid replacement secret.'], 422);
        }

        return $this->updateConnection($request, ['site_secret' => $newSecret], 'rotated');
    }

    public function disconnect(Request $request): JsonResponse
    {
        return $this->updateConnection($request, ['site_key' => '', 'site_secret' => ''], 'disconnected');
    }

    private function updateConnection(Request $request, array $changes, string $status): JsonResponse
    {
        if (! $this->connections->migrated()) {
            return response()->json(['message' => 'Run php artisan migrate before changing the ShieldPass connection.'], 503);
        }

        try {
            $saved = $this->connections->replace(array_replace($request->attributes->get('shieldpass.connection'), $changes));
        } catch (Throwable) {
            return response()->json(['message' => 'Could not persist the ShieldPass connection.'], 500);
        }

        if (! $saved) {
            return response()->json(['message' => 'The ShieldPass connection changed. Retry with its current credentials.'], 409);
        }

        return response()->json(['status' => $status]);
    }

    /**
     * @return array<string, mixed>
     */
    public function buildTelemetryPayload(): array
    {
        return [
            'status' => 'ok',
            'platform_type' => 'laravel',
            'wp_version' => 'Laravel '.app()->version(),
            'laravel_version' => app()->version(),
            'plugin_version' => (string) config('shieldpass-connect.version', '1.0.0'),
            'php_version' => PHP_VERSION,
            'app_env' => (string) config('app.env', 'production'),
            'auth_guard' => (string) config('shieldpass-connect.guard', 'web'),
            'user_model' => (string) config('shieldpass-connect.user_model', 'App\\Models\\User'),
            'is_https' => str_starts_with(strtolower((string) config('app.url', '')), 'https://'),
            'installed_plugins' => $this->collectComposerPackages(),
            'wp_users' => $this->collectUsers(),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveOrProvisionUser(array $payload): ?Model
    {
        $modelClass = (string) config('shieldpass-connect.user_model', 'App\\Models\\User');
        if (! class_exists($modelClass)) {
            return null;
        }

        $targetId = isset($payload['wp_user_id']) ? (int) $payload['wp_user_id'] : 0;
        $email = strtolower(trim((string) ($payload['employee_email'] ?? '')));

        if ($targetId > 0) {
            $byId = $modelClass::query()->find($targetId);
            if ($byId instanceof Model) {
                return $byId;
            }
        }

        $existing = $this->findUserByEmail($email);
        if ($existing instanceof Model) {
            return $existing;
        }

        if (! (bool) config('shieldpass-connect.auto_provision', true) && empty($payload['auto_create_wp_user'])) {
            return null;
        }

        if ($email === '') {
            return null;
        }

        $instance = new $modelClass();
        $table = $instance->getTable();
        $roleMap = (array) config('shieldpass-connect.role_map', []);
        $mappedRole = (string) ($roleMap[$payload['wp_role'] ?? 'editor'] ?? ($payload['wp_role'] ?? 'editor'));

        $attributes = [
            'name' => trim((string) ($payload['employee_name'] ?? 'ShieldPass User')),
            'email' => $email,
            'password' => Hash::make(Str::random(40)),
        ];

        $roleCol = (string) config('shieldpass-connect.role_column', 'role');
        if ($roleCol !== '' && Schema::hasColumn($table, $roleCol)) {
            $attributes[$roleCol] = $mappedRole;
        }

        $activeCol = (string) config('shieldpass-connect.active_column', 'is_active');
        if ($activeCol !== '' && Schema::hasColumn($table, $activeCol)) {
            $attributes[$activeCol] = true;
        }

        if (Schema::hasColumn($table, 'email_verified_at')) {
            $attributes['email_verified_at'] = now();
        }

        $user = new $modelClass();
        $user->forceFill($attributes)->save();

        return $user;
    }

    private function findUserByEmail(string $email): ?Model
    {
        $modelClass = (string) config('shieldpass-connect.user_model', 'App\\Models\\User');
        if ($email === '' || ! class_exists($modelClass)) {
            return null;
        }

        $found = $modelClass::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        return $found instanceof Model ? $found : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function collectUsers(): array
    {
        $modelClass = (string) config('shieldpass-connect.user_model', 'App\\Models\\User');
        if (! class_exists($modelClass)) {
            return [];
        }

        try {
            return $modelClass::query()
                ->limit(150)
                ->get()
                ->map(fn (Model $u): array => $this->serializeUser($u))
                ->values()
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeUser(Model $user): array
    {
        $roleCol = (string) config('shieldpass-connect.role_column', 'role');
        $rawRole = (string) ($user->getAttribute($roleCol) ?? 'administrator');
        $email = (string) ($user->getAttribute('email') ?? '');
        $name = (string) ($user->getAttribute('name') ?? $email);

        return [
            'id' => (int) $user->getKey(),
            'user_login' => $email !== '' ? $email : 'user_'.$user->getKey(),
            'user_email' => $email,
            'display_name' => $name,
            'wp_role' => $rawRole !== '' ? $rawRole : 'administrator',
            'role_label' => ucfirst(str_replace('_', ' ', $rawRole !== '' ? $rawRole : 'administrator')),
            'roles' => [$rawRole !== '' ? $rawRole : 'administrator'],
            'is_shieldpass_managed' => false,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function collectComposerPackages(): array
    {
        $lockPath = base_path('composer.lock');
        if (! is_file($lockPath)) {
            return [];
        }

        $json = json_decode((string) file_get_contents($lockPath), true);
        if (! is_array($json) || ! is_array($json['packages'] ?? null)) {
            return [];
        }

        $out = [];
        foreach (array_slice($json['packages'], 0, 80) as $pkg) {
            if (! is_array($pkg) || empty($pkg['name'])) {
                continue;
            }
            $out[] = [
                'slug' => (string) $pkg['name'],
                'name' => (string) $pkg['name'],
                'version' => ltrim((string) ($pkg['version'] ?? ''), 'v'),
                'new_version' => null,
                'update_available' => false,
                'is_active' => true,
                'author' => (string) ($pkg['authors'][0]['name'] ?? ''),
            ];
        }

        return $out;
    }

    private function confirmLoginToPlatform(string $jti, Model $user, Request $request, array $connection): void
    {
        $platformUrl = rtrim($connection['platform_url'], '/');
        $siteKey = $connection['site_key'];
        $secret = $connection['site_secret'];

        if ($platformUrl === '' || $siteKey === '' || $secret === '') {
            return;
        }

        $path = '/api/v1/plugin/confirm-login';
        $rawBody = json_encode([
            'jti' => $jti,
            'outcome' => 'consumed',
            'wp_user_id' => (int) $user->getKey(),
            'wp_user_login' => (string) ($user->getAttribute('email') ?? 'user_'.$user->getKey()),
            'client_ip' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ], JSON_UNESCAPED_SLASHES);

        if (! is_string($rawBody)) {
            return;
        }

        try {
            $headers = $this->crypto->buildRequestHeaders($siteKey, $secret, 'POST', $path, $rawBody);
            Http::timeout(8)->withoutRedirecting()->withHeaders($headers)->withBody($rawBody, 'application/json')->post($platformUrl.$path);
        } catch (Throwable) {
            // Non-blocking audit callback
        }
    }

    private function syncIncomingBranding(Request $request): void
    {
        try {
            $connection = $this->connections->current();
            if (($connection['site_key'] ?? '') === '' || ! $this->connections->migrated()) {
                return;
            }

            $updates = [];
            if ($request->filled('platform_name')) {
                $updates['platform_name'] = trim((string) $request->input('platform_name'));
            }
            if ($request->has('brand_tagline')) {
                $updates['brand_tagline'] = trim((string) $request->input('brand_tagline', ''));
            }
            if ($request->has('platform_logo_url')) {
                $updates['platform_logo_url'] = trim((string) $request->input('platform_logo_url', ''));
            }
            if ($request->has('platform_icon_url')) {
                $updates['platform_icon_url'] = trim((string) $request->input('platform_icon_url', ''));
            }

            if ($updates !== []) {
                $this->connections->replace(array_replace($connection, $updates));
            }
        } catch (Throwable) {
            // Non-fatal metadata update
        }
    }
}
