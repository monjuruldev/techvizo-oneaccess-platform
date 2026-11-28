<?php

namespace App\Http\Controllers;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use PDO;

class InstallController extends Controller
{
    public function index(): View
    {
        $requirements = $this->checkRequirements();
        $permissions = $this->checkPermissions();

        $allPassed = collect($requirements)->every(fn ($r) => $r['passed'])
            && collect($permissions)->every(fn ($p) => $p['passed']);

        return view('install.step1', [
            'step' => 1,
            'requirements' => $requirements,
            'permissions' => $permissions,
            'allPassed' => $allPassed,
        ]);
    }

    public function environment(): View
    {
        return view('install.step2', [
            'step' => 2,
            'defaults' => [
                'app_name' => env('APP_NAME', 'ShieldPax'),
                'app_url' => env('APP_URL', url('/')),
                'db_connection' => env('DB_CONNECTION', 'mysql'),
                'db_host' => env('DB_HOST', '127.0.0.1'),
                'db_port' => env('DB_PORT', '3306'),
                'db_database' => env('DB_DATABASE', 'shieldpass_db'),
                'db_username' => env('DB_USERNAME', ''),
                'require_https' => str_starts_with(strtolower(url('/')), 'https://'),
            ],
        ]);
    }

    public function saveEnvironment(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'app_name' => ['required', 'string', 'max:120'],
            'app_url' => ['required', 'url', 'max:255'],
            'db_connection' => ['required', 'in:mysql,sqlite'],
            'db_host' => ['required_if:db_connection,mysql', 'nullable', 'string', 'max:190'],
            'db_port' => ['required_if:db_connection,mysql', 'nullable', 'integer', 'min:1', 'max:65535'],
            'db_database' => ['required', 'string', 'max:190'],
            'db_username' => ['required_if:db_connection,mysql', 'nullable', 'string', 'max:190'],
            'db_password' => ['nullable', 'string', 'max:190'],
            'require_https' => ['nullable', 'boolean'],
        ]);

        // Test live database connectivity before writing .env
        $resolvedDatabase = $validated['db_database'];
        try {
            if ($validated['db_connection'] === 'mysql') {
                $dsn = sprintf(
                    'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                    $validated['db_host'],
                    (int) $validated['db_port'],
                    $validated['db_database']
                );
                new PDO($dsn, (string) $validated['db_username'], (string) ($validated['db_password'] ?? ''), [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_TIMEOUT => 5,
                ]);
            } else {
                $sqliteName = $validated['db_database'];
                if (! str_ends_with($sqliteName, '.sqlite') && ! str_starts_with($sqliteName, '/')) {
                    $sqliteName .= '.sqlite';
                }
                $sqlitePath = str_starts_with($sqliteName, '/')
                    ? $sqliteName
                    : database_path($sqliteName);
                if (! is_file($sqlitePath)) {
                    touch($sqlitePath);
                }
                new PDO('sqlite:'.$sqlitePath);
                $resolvedDatabase = $sqlitePath;
            }
        } catch (\Throwable $e) {
            return back()->withInput($request->except('db_password'))
                ->withErrors(['db_connection' => 'Database connection failed: '.$e->getMessage()]);
        }

        $envPath = base_path('.env');
        if (! is_file($envPath) && is_file(base_path('.env.example'))) {
            File::copy(base_path('.env.example'), $envPath);
        }

        $existingKey = env('APP_KEY');
        if (empty($existingKey)) {
            $existingKey = 'base64:'.base64_encode(random_bytes(32));
        }

        $requireHttps = $request->boolean('require_https');
        $isHttpsUrl = str_starts_with(strtolower($validated['app_url']), 'https://');
        $appHost = strtolower((string) parse_url($validated['app_url'], PHP_URL_HOST));

        $envPairs = [
            'APP_NAME' => '"'.str_replace('"', '\"', $validated['app_name']).'"',
            'APP_ENV' => 'production',
            'APP_KEY' => $existingKey,
            'APP_DEBUG' => 'false',
            'APP_URL' => rtrim($validated['app_url'], '/'),
            'DB_CONNECTION' => $validated['db_connection'],
            'DB_HOST' => (string) ($validated['db_host'] ?? '127.0.0.1'),
            'DB_PORT' => (string) ($validated['db_port'] ?? '3306'),
            'DB_DATABASE' => $resolvedDatabase,
            'DB_USERNAME' => (string) ($validated['db_username'] ?? ''),
            'DB_PASSWORD' => '"'.str_replace('"', '\"', (string) ($validated['db_password'] ?? '')).'"',
            'SESSION_DRIVER' => 'file',
            'CACHE_STORE' => 'file',
            'SESSION_ENCRYPT' => 'true',
            'SESSION_SECURE_COOKIE' => $isHttpsUrl ? 'true' : 'false',
            'SHIELDPASS_REQUIRE_HTTPS' => $requireHttps ? 'true' : 'false',
        ];

        $currentFrom = strtolower(trim((string) env('MAIL_FROM_ADDRESS', '')));
        if (
            $appHost !== ''
            && ! in_array($appHost, ['localhost', '127.0.0.1', '::1'], true)
            && ! filter_var($appHost, FILTER_VALIDATE_IP)
            && ($currentFrom === '' || str_ends_with($currentFrom, '@example.com'))
        ) {
            $envPairs['MAIL_FROM_ADDRESS'] = '"no-reply@'.$appHost.'"';
        }

        // Keep session & cache drivers on file until Step 3 creates the database tables
        $this->updateEnvFile($envPath, $envPairs);

        Artisan::call('config:clear');

        return redirect()->route('install.migrate')->with('status', 'Database connection verified and environment saved.');
    }

    public function showMigrate(): View
    {
        return view('install.step3', [
            'step' => 3,
            'dbDriver' => config('database.default'),
            'dbName' => config('database.connections.'.config('database.default').'.database'),
        ]);
    }

    public function runMigrate(): RedirectResponse
    {
        try {
            DB::purge();
            if (Artisan::call('migrate', ['--force' => true]) !== 0) {
                throw new \RuntimeException('Database migrations did not complete.');
            }

            SystemSetting::setValue('platform_name', config('app.name', 'ShieldPax'), 'system');
            SystemSetting::setValue('organisation_name', 'ShieldPax', 'system');
            SystemSetting::setValue('require_https', (bool) config('shieldpax.security.require_https', true), 'integration');
            SystemSetting::setValue('enforce_2fa_admins', false, 'system');
            SystemSetting::setValue('enforce_2fa_all', false, 'system');
            SystemSetting::setValue('audit_retention_days', 365, 'system');
            SystemSetting::setValue('token_ttl_seconds', 60, 'integration');
            SystemSetting::setValue('clock_skew_seconds', 30, 'integration');
            SystemSetting::setValue('http_timeout_seconds', 15, 'integration');
            SystemSetting::setValue('rate_limit_login_per_min', 10, 'integration');
            SystemSetting::setValue('health_check_interval_mins', 15, 'integration');

            // Now that sessions & cache tables exist, switch to database drivers
            $envPath = base_path('.env');
            if (is_file($envPath)) {
                $this->updateEnvFile($envPath, [
                    'SESSION_DRIVER' => 'database',
                    'CACHE_STORE' => 'database',
                ]);
                Artisan::call('config:clear');
            }
        } catch (\Throwable $e) {
            return back()->withErrors(['migrate' => 'Migration failed: '.$e->getMessage()]);
        }

        return redirect()->route('install.admin')->with('status', 'Database tables migrated successfully.');
    }

    public function showAdmin(): View
    {
        return view('install.step4', [
            'step' => 4,
            'existingUsersCount' => User::query()->count(),
        ]);
    }

    public function createAdmin(Request $request, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:190'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->mixedCase()->numbers()],
        ]);

        $email = strtolower(trim($validated['email']));

        $admin = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => $validated['name'],
                'password' => $validated['password'],
                'role' => User::ROLE_SUPER_ADMIN,
                'job_title' => 'Super Administrator',
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        // Lock installer permanently so /install returns 404
        $lockPath = config('shieldpax.installer_lock_path', storage_path('app/installed.lock'));
        File::ensureDirectoryExists(dirname($lockPath));
        File::put($lockPath, json_encode([
            'installed_at' => now()->toIso8601String(),
            'version' => config('shieldpax.plugin_version', '1.0.0'),
            'super_admin_email' => $admin->email,
        ], JSON_PRETTY_PRINT));

        $audit->log('system', 'system.installed', "Completed ShieldPax web installation and created Super Administrator {$admin->email}.", [
            'actor_id' => $admin->id,
        ], 'info', 'success', $request);

        Auth::login($admin);
        $request->session()->regenerate();
        $request->session()->put('shieldpass_2fa_verified', true);

        return redirect()->route('dashboard')
            ->with('success', 'ShieldPax is installed and locked. Enable 2FA on your Profile page for maximum security.');
    }

    /**
     * @return array<int, array{name: string, required: string, current: string, passed: bool}>
     */
    private function checkRequirements(): array
    {
        $extensions = ['openssl', 'pdo_mysql', 'mbstring', 'tokenizer', 'xml', 'ctype', 'json', 'bcmath', 'curl', 'fileinfo', 'zip'];
        $checks = [[
            'name' => 'PHP Version',
            'required' => '>= 8.3.0',
            'current' => PHP_VERSION,
            'passed' => version_compare(PHP_VERSION, '8.3.0', '>='),
        ]];

        foreach ($extensions as $ext) {
            $loaded = extension_loaded($ext);
            $checks[] = [
                'name' => "PHP Extension: {$ext}",
                'required' => 'Enabled',
                'current' => $loaded ? 'Enabled' : 'Missing',
                'passed' => $loaded,
            ];
        }

        return $checks;
    }

    /**
     * @return array<int, array{path: string, passed: bool}>
     */
    private function checkPermissions(): array
    {
        $paths = [
            'storage/app' => storage_path('app'),
            'storage/framework' => storage_path('framework'),
            'storage/logs' => storage_path('logs'),
            'bootstrap/cache' => base_path('bootstrap/cache'),
            'Project root (.env)' => base_path(),
        ];

        $result = [];
        foreach ($paths as $label => $fullPath) {
            $result[] = [
                'path' => $label,
                'passed' => is_dir($fullPath) && is_writable($fullPath),
            ];
        }

        return $result;
    }

    /**
     * Safely update key=value entries in .env without corrupting existing lines.
     *
     * @param  array<string, string>  $pairs
     */
    private function updateEnvFile(string $envPath, array $pairs): void
    {
        $content = is_file($envPath) ? (string) File::get($envPath) : '';

        foreach ($pairs as $key => $value) {
            $pattern = "/^#?\\s*{$key}=.*$/m";
            $replacement = "{$key}={$value}";

            if (preg_match($pattern, $content)) {
                $content = (string) preg_replace($pattern, str_replace('$', '\$', $replacement), $content, 1);
            } else {
                $content .= "\n{$replacement}";
            }
        }

        File::put($envPath, ltrim($content, "\n"));
    }
}
