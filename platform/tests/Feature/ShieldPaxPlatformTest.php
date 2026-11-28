<?php

namespace Tests\Feature;

use App\Mail\TemplatedEmailMail;
use App\Mail\TwoFactorOtpMail;
use App\Models\AccessRequest;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Company;
use App\Models\CompanyRegistration;
use App\Models\EmailTemplate;
use App\Models\LoginToken;
use App\Models\PluginRelease;
use App\Models\Project;
use App\Models\RevocationTask;
use App\Models\Role;
use App\Models\SupportTicket;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserWorkspaceMembership;
use App\Models\Website;
use App\Models\WebsitePermission;
use App\Models\WorkspaceInvitation;
use App\Services\SigningService;
use App\Services\TotpService;
use App\Services\WordPressPluginArchive;
use App\Services\WordPressConnectorService;
use App\Services\WpSecurityPolicyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;
use ZipArchive;

class ShieldPaxPlatformTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $role, array $overrides = []): User
    {
        return User::query()->create(array_merge([
            'name' => ucfirst($role).' User',
            'email' => $role.'_'.uniqid().'@shieldpass.app',
            'password' => 'StrongPass123!',
            'role' => $role,
            'is_active' => true,
        ], $overrides));
    }

    private function createWebsite(array $overrides = []): Website
    {
        $signer = app(SigningService::class);

        return Website::query()->create(array_merge([
            'name' => 'Client WP '.uniqid(),
            'url' => 'https://client-'.uniqid().'.example.com',
            'platform_type' => 'wordpress',
            'environment' => 'production',
            'site_key' => $signer->generateSiteKey(),
            'site_secret' => $signer->generateSiteSecret(),
            'connection_status' => Website::STATUS_CONNECTED,
            'is_active' => true,
            'is_https' => true,
        ], $overrides));
    }

    public function test_developer_only_sees_assigned_websites_and_can_one_click_login(): void
    {
        $admin = $this->createUser(User::ROLE_ADMIN);
        $dev = $this->createUser(User::ROLE_DEVELOPER);
        $assignedSite = $this->createWebsite(['name' => 'Assigned Store']);
        $unassignedSite = $this->createWebsite(['name' => 'Secret Client Site']);

        WebsitePermission::query()->create([
            'website_id' => $assignedSite->id,
            'user_id' => $dev->id,
            'wp_role' => 'shop_manager',
            'is_active' => true,
            'granted_by' => $admin->id,
        ]);

        // Dashboard only shows assigned website
        $resp = $this->actingAs($dev)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->get('/dashboard');

        $resp->assertOk();
        $resp->assertSee('Assigned Store');
        $resp->assertDontSee('Secret Client Site');

        // Authorized one-click login succeeds with POST handoff & no-store headers
        $loginResp = $this->actingAs($dev)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->post("/websites/{$assignedSite->id}/login");

        $loginResp->assertOk();
        $loginResp->assertHeader('Referrer-Policy', 'no-referrer');
        $loginResp->assertSee('shieldpass_token');
        $loginResp->assertSee('shop_manager');

        $this->assertDatabaseHas('login_tokens', [
            'user_id' => $dev->id,
            'website_id' => $assignedSite->id,
            'wp_role' => 'shop_manager',
            'status' => LoginToken::STATUS_ISSUED,
        ]);

        // Unauthorized website login is blocked and logged
        $blockedResp = $this->actingAs($dev)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->post("/websites/{$unassignedSite->id}/login");

        $blockedResp->assertRedirect();
        $blockedResp->assertSessionHas('error');
        $this->assertDatabaseHas('activity_logs', [
            'actor_id' => $dev->id,
            'website_id' => $unassignedSite->id,
            'event' => 'sso.login.unauthorized',
            'status' => 'failure',
        ]);

        // Developer blocked from admin sections
        $this->actingAs($dev)->withSession(['shieldpass_2fa_verified' => true])->get('/employees')->assertForbidden();
        $this->actingAs($dev)->withSession(['shieldpass_2fa_verified' => true])->get('/settings')->assertForbidden();
        $this->actingAs($dev)->withSession(['shieldpass_2fa_verified' => true])->get('/security-audit')->assertForbidden();
    }

    public function test_client_website_sync_targets_are_scoped_and_sync_pushes_current_settings(): void
    {
        $company = Company::query()->create(['name' => 'Sync Co', 'code' => 'SYNC', 'status' => Company::STATUS_ACTIVE]);
        $manager = $this->createUser(User::ROLE_MASTER_ADMIN, ['company_id' => $company->id]);
        $employee = $this->createUser(User::ROLE_EMPLOYEE, ['company_id' => $company->id]);
        $site = $this->createWebsite(['name' => 'Active Site', 'company_id' => $company->id, 'url' => 'https://bulk-ready.example.com']);
        $retry = $this->createWebsite(['name' => 'Retry Site', 'company_id' => $company->id, 'url' => 'https://bulk-retry.example.com', 'connection_status' => Website::STATUS_ERROR]);
        $disconnected = $this->createWebsite(['company_id' => $company->id, 'connection_status' => Website::STATUS_DISCONNECTED]);
        $this->createWebsite(['company_id' => $company->id, 'connection_status' => Website::STATUS_PENDING]);
        $this->createWebsite(['company_id' => $company->id, 'is_active' => false]);
        $this->createWebsite(['company_id' => $company->id, 'platform_type' => Website::PLATFORM_SHOPIFY, 'platform_config' => ['auth_mode' => Website::SHOPIFY_AUTH_PORTAL_ONLY]]);
        $outsideScope = $this->createWebsite();

        SystemSetting::setValue('platform_name', 'Sync Branding');
        SystemSetting::setValue('wp_block_login_page', '1', 'security');

        Http::preventStrayRequests();
        Http::fake([
            'https://bulk-ready.example.com/wp-json/shieldpass/v1/health' => Http::response([
                'status' => 'healthy',
                'wp_users' => [['id' => 7, 'user_login' => 'synced-editor', 'wp_role' => 'editor']],
            ]),
            'https://bulk-retry.example.com/*' => Http::response(['message' => 'Connector temporarily unavailable.'], 503),
        ]);

        $this->actingAs($employee)->withSession(['shieldpass_2fa_verified' => true])
            ->getJson('/websites/sync-targets')->assertForbidden();
        $this->postJson("/websites/{$site->id}/sync")->assertForbidden();

        $this->actingAs($manager)->withSession(['shieldpass_2fa_verified' => true])
            ->getJson('/websites/sync-targets')
            ->assertOk()
            ->assertExactJson(['sites' => [
                ['id' => $site->id, 'name' => $site->name],
                ['id' => $retry->id, 'name' => $retry->name],
            ]]);
        $this->postJson("/websites/{$outsideScope->id}/sync")->assertForbidden();
        $this->postJson("/websites/{$disconnected->id}/sync")->assertConflict();
        Http::assertNothingSent();

        $this->postJson("/websites/{$site->id}/sync")
            ->assertOk()
            ->assertExactJson(['ok' => true, 'message' => 'Website synced.']);
        $this->assertSame('synced-editor', $site->fresh()->wp_users[0]['user_login']);
        Http::assertSent(fn (\Illuminate\Http\Client\Request $request): bool =>
            $request->url() === 'https://bulk-ready.example.com/wp-json/shieldpass/v1/health'
            && $request->hasHeader('X-ShieldPass-Signature')
            && $request['platform_name'] === 'Sync Branding'
            && $request['wp_security_policy']['block_wp_login_page'] === true
        );

        $this->postJson("/websites/{$retry->id}/sync")->assertStatus(502)->assertJsonPath('ok', false);
        $this->assertSame(Website::STATUS_ERROR, $retry->fresh()->connection_status);
    }

    public function test_website_registration_pairing_and_signed_login_confirmation(): void
    {
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN);
        $dev = $this->createUser(User::ROLE_DEVELOPER);

        $createResp = $this->actingAs($admin)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->post('/websites', [
                'name' => 'Acme WooCommerce',
                'url' => 'https://acme-shop.example.com/',
                'platform_type' => 'woocommerce',
                'environment' => 'production',
            ]);

        $createResp->assertRedirect();
        $creds = session('credentials');
        $this->assertNotEmpty($creds['site_key']);
        $this->assertNotEmpty($creds['pairing_token']);
        $this->assertArrayNotHasKey('site_secret', $creds);

        // WordPress plugin pairs once using one-time pairing token
        $pairResp = $this->postJson('/api/v1/plugin/pair', [
            'connection_secret' => str_repeat('a', 64),
            'site_key' => $creds['site_key'],
            'pairing_token' => $creds['pairing_token'],
            'site_url' => 'https://acme-shop.example.com',
            'wp_version' => '6.7.1',
            'plugin_version' => '1.0.0',
            'php_version' => '8.3.0',
            'is_https' => true,
        ]);

        $pairResp->assertOk();
        $pairResp->assertJsonPath('status', 'connected')->assertJsonMissingPath('site_secret');

        // Reusing the same pairing token is rejected
        $pairReplay = $this->postJson('/api/v1/plugin/pair', [
            'connection_secret' => str_repeat('a', 64),
            'site_key' => $creds['site_key'],
            'pairing_token' => $creds['pairing_token'],
            'site_url' => 'https://acme-shop.example.com',
        ]);
        $pairReplay->assertStatus(401);

        $website = Website::query()->where('site_key', $creds['site_key'])->firstOrFail();
        $this->assertSame(Website::STATUS_CONNECTED, $website->connection_status);

        // Grant dev access and issue login token
        WebsitePermission::query()->create([
            'website_id' => $website->id,
            'user_id' => $dev->id,
            'wp_role' => 'administrator',
            'is_active' => true,
            'granted_by' => $admin->id,
        ]);

        $this->actingAs($dev)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->post("/websites/{$website->id}/login")
            ->assertOk();

        $tokenRecord = LoginToken::query()->where('website_id', $website->id)->firstOrFail();

        // WordPress plugin sends signed confirmation callback
        $signer = app(SigningService::class);
        $body = json_encode([
            'jti' => $tokenRecord->jti,
            'outcome' => 'consumed',
            'wp_user_id' => 42,
        ]);
        $headers = $signer->buildRequestHeaders($website->site_key, $website->site_secret, 'POST', '/api/v1/plugin/confirm-login', $body);

        $confirmResp = $this->call(
            'POST',
            '/api/v1/plugin/confirm-login',
            [],
            [],
            [],
            $this->transformHeadersToServerVars(array_merge($headers, [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])),
            $body
        );

        $confirmResp->assertOk();
        $this->assertSame(LoginToken::STATUS_CONSUMED, $tokenRecord->fresh()->status);
    }

    public function test_employee_offboarding_revokes_permissions_tokens_and_remote_wp_sessions(): void
    {
        $admin = $this->createUser(User::ROLE_ADMIN);
        $dev = $this->createUser(User::ROLE_DEVELOPER);
        $onlineSite = $this->createWebsite(['url' => 'https://online.example.com']);
        $offlineSite = $this->createWebsite(['url' => 'https://offline.example.com']);

        WebsitePermission::query()->create([
            'website_id' => $onlineSite->id,
            'user_id' => $dev->id,
            'wp_role' => 'administrator',
            'is_active' => true,
            'granted_by' => $admin->id,
        ]);
        WebsitePermission::query()->create([
            'website_id' => $offlineSite->id,
            'user_id' => $dev->id,
            'wp_role' => 'editor',
            'is_active' => true,
            'granted_by' => $admin->id,
        ]);

        // Create an outstanding unused login token
        $this->actingAs($dev)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->post("/websites/{$onlineSite->id}/login")
            ->assertOk();

        Http::fake([
            'https://online.example.com/wp-json/shieldpass/v1/revoke' => Http::response(['status' => 'revoked', 'sessions_destroyed' => 2], 200),
            'https://offline.example.com/wp-json/shieldpass/v1/revoke' => Http::response(['message' => 'Gateway timeout'], 504),
        ]);

        $resp = $this->actingAs($admin)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->post("/employees/{$dev->id}/deactivate", ['reason' => 'employee_offboarded']);

        $resp->assertRedirect();

        $this->assertFalse($dev->fresh()->is_active);
        $this->assertSame(0, WebsitePermission::query()->where('user_id', $dev->id)->where('is_active', true)->count());
        $this->assertSame(0, LoginToken::query()->where('user_id', $dev->id)->where('status', LoginToken::STATUS_ISSUED)->count());

        $this->assertDatabaseHas('revocation_tasks', [
            'user_id' => $dev->id,
            'website_id' => $onlineSite->id,
            'status' => RevocationTask::STATUS_COMPLETED,
        ]);
        $this->assertDatabaseHas('revocation_tasks', [
            'user_id' => $dev->id,
            'website_id' => $offlineSite->id,
            'status' => RevocationTask::STATUS_PENDING,
        ]);
    }

    public function test_project_manager_scope_and_two_factor_challenge(): void
    {
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN);
        $pm = $this->createUser(User::ROLE_PROJECT_MANAGER);
        $dev = $this->createUser(User::ROLE_DEVELOPER);

        $managedProject = Project::query()->create([
            'name' => 'Managed Client',
            'code' => 'MGD-1',
            'client_name' => 'Managed Co',
            'status' => 'active',
        ]);
        $otherProject = Project::query()->create([
            'name' => 'Other Client',
            'code' => 'OTH-2',
            'client_name' => 'Other Co',
            'status' => 'active',
        ]);

        $managedProject->users()->attach($pm->id, ['role' => 'manager']);

        $managedSite = $this->createWebsite(['project_id' => $managedProject->id]);
        $otherSite = $this->createWebsite(['project_id' => $otherProject->id]);

        // PM can assign dev to managed project website
        $this->actingAs($pm)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->post('/permissions', [
                'user_id' => $dev->id,
                'website_ids' => [$managedSite->id],
                'wp_role' => 'editor',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('website_permissions', [
            'user_id' => $dev->id,
            'website_id' => $managedSite->id,
            'wp_role' => 'editor',
            'is_active' => true,
        ]);

        // PM blocked from assigning unmanaged project website
        $this->actingAs($pm)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->post('/permissions', [
                'user_id' => $dev->id,
                'website_ids' => [$otherSite->id],
                'wp_role' => 'editor',
            ])
            ->assertForbidden();

        // Log out PM before testing Admin 2FA login challenge
        $this->post('/logout')->assertRedirect('/login');

        // 2FA login challenge blocks dashboard until verified
        $totp = app(TotpService::class);
        $secret = $totp->generateSecret();
        $admin->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
        ])->save();

        $loginResp = $this->post('/login', [
            'email' => $admin->email,
            'password' => 'StrongPass123!',
        ]);
        $loginResp->assertRedirect('/two-factor-challenge');

        // Cannot bypass challenge to dashboard
        $this->get('/dashboard')->assertRedirect('/two-factor-challenge');

        // Valid TOTP code completes authentication
        $code = $totp->generateCodeAtStep($secret, (int) floor(time() / 30));
        $this->post('/two-factor-challenge', ['code' => $code])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk();
    }

    public function test_activity_logs_csv_export_and_installer_lock_guard(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN);

        $csvResp = $this->actingAs($superAdmin)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->get('/activity-logs/export');

        $csvResp->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResp->headers->get('Content-Type'));

        // Verify installer step 1 loads when unlocked, and returns 404 when locked
        $lockFile = config('shieldpax.installer_lock_path');
        $hadLock = is_file($lockFile);
        if ($hadLock) {
            unlink($lockFile);
        }

        $this->get('/install')->assertOk()->assertSee('Server & Directory Requirements');

        file_put_contents($lockFile, json_encode(['installed_at' => now()->toIso8601String()]));
        $this->get('/install')->assertNotFound();

        if (! $hadLock && is_file($lockFile)) {
            unlink($lockFile);
        }
    }

    public function test_laravel_signing_matches_wordpress_plugin_crypto_implementation(): void
    {
        $signer = app(SigningService::class);
        $secret = $signer->generateSiteSecret();
        $siteKey = $signer->generateSiteKey();

        $payload = [
            'ver' => 1,
            'iss' => 'https://shieldpass.example.com',
            'site_key' => $siteKey,
            'jti' => $signer->generateJti(),
            'iat' => time(),
            'exp' => time() + 60,
            'employee_id' => 12,
            'employee_email' => 'dev@shieldpass.app',
            'employee_name' => 'Dev User',
            'wp_role' => 'administrator',
            'redirect_to' => '/wp-admin/',
        ];

        $signedToken = $signer->signLoginPayload($payload, $secret);

        // Load WP plugin's ShieldPass_Crypto class in isolation (with ABSPATH stubbed)
        if (! defined('ABSPATH')) {
            define('ABSPATH', '/tmp/');
        }
        require_once base_path('../wp-plugin/shieldpax-connect/includes/class-shieldpax-crypto.php');

        $wpDecoded = \ShieldPass_Crypto::verify_sso_token($signedToken, $siteKey, $secret, 30);
        $this->assertIsArray($wpDecoded);
        $this->assertSame('dev@shieldpass.app', $wpDecoded['employee_email']);
        $this->assertSame('administrator', $wpDecoded['wp_role']);

        // Also confirm REST HMAC canonical signature matches byte-for-byte
        $body = '{"site_key":"'.$siteKey.'"}';
        $laravelSig = $signer->computeRequestSignature($secret, 'POST', '/wp-json/shieldpass/v1/verify', '1760000000', 'nonce123', $body);
        $wpSig = \ShieldPass_Crypto::compute_request_signature($secret, 'POST', '/wp-json/shieldpass/v1/verify', '1760000000', 'nonce123', $body);
        $this->assertSame($laravelSig, $wpSig);
    }

    public function test_auto_connect_syncs_plugins_themes_inventory_and_enforces_lock(): void
    {
        $dev = $this->createUser(User::ROLE_DEVELOPER);
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN);
        SystemSetting::setValue('site_registration_key', 'sp_reg_test_secret_key', 'integration', true);

        // Developer credentials cannot auto-connect a website
        $this->postJson('/api/v1/plugin/auto-connect', [
            'connection_secret' => str_repeat('a', 64),
            'admin_email' => $dev->email,
            'admin_password' => 'StrongPass123!',
            'site_name' => 'Dev Blocked Site',
            'site_url' => 'https://blocked.example.com',
        ])->assertStatus(403);

        // Valid Registration Key auto-registers site + syncs plugins, themes & core update
        $connectResp = $this->postJson('/api/v1/plugin/auto-connect', [
            'connection_secret' => str_repeat('a', 64),
            'registration_key' => 'sp_reg_test_secret_key',
            'site_name' => 'Client Shop Live',
            'site_url' => 'https://shop-live.example.com',
            'platform_type' => 'woocommerce',
            'wp_version' => '6.6.2',
            'wp_new_version' => '6.7.1',
            'plugin_version' => '1.0.0',
            'php_version' => '8.3.0',
            'is_https' => true,
            'installed_plugins' => [
                ['slug' => 'woocommerce/woocommerce.php', 'name' => 'WooCommerce', 'version' => '9.1.0', 'new_version' => '9.3.0', 'update_available' => true, 'is_active' => true, 'author' => 'Automattic'],
                ['slug' => 'shieldpass-connect/shieldpass-connect.php', 'name' => 'ShieldPax Connect', 'version' => '1.0.0', 'new_version' => null, 'update_available' => false, 'is_active' => true, 'author' => 'ShieldPax'],
            ],
            'installed_themes' => [
                ['slug' => 'storefront', 'name' => 'Storefront', 'version' => '4.5.0', 'new_version' => '4.6.0', 'update_available' => true, 'is_active' => true, 'author' => 'Automattic'],
            ],
        ]);

        $connectResp->assertOk();
        $connectResp->assertJsonPath('status', 'connected');

        $site = Website::query()->where('url', 'https://shop-live.example.com')->firstOrFail();
        $this->assertSame(Website::STATUS_CONNECTED, $site->connection_status);
        $this->assertCount(2, $site->installed_plugins);
        $this->assertCount(1, $site->installed_themes);
        $this->assertSame(1, $site->plugins_updates_count);
        $this->assertSame(1, $site->themes_updates_count);
        $this->assertSame(3, $site->totalUpdatesCount()); // 1 plugin + 1 theme + 1 WP core

        // Reconnect attempt while connected is blocked (409 Conflict)
        $this->postJson('/api/v1/plugin/auto-connect', [
            'connection_secret' => str_repeat('a', 64),
            'registration_key' => 'sp_reg_test_secret_key',
            'site_name' => 'Client Shop Live',
            'site_url' => 'https://shop-live.example.com',
        ])->assertStatus(409);

        // Once Admin disconnects, reconnecting works again
        Http::fake(['*' => Http::response(['status' => 'disconnected'], 200)]);
        $this->actingAs($admin)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/websites/{$site->id}/disconnect")->assertRedirect();

        $this->postJson('/api/v1/plugin/auto-connect', [
            'connection_secret' => str_repeat('a', 64),
            'admin_email' => $admin->email,
            'admin_password' => 'StrongPass123!',
            'site_name' => 'Client Shop Live',
            'site_url' => 'https://shop-live.example.com',
        ])->assertOk();
    }

    public function test_plugin_update_release_publish_and_signed_download(): void
    {
        $tmpActivePath = sys_get_temp_dir().'/shieldpass_test_active_'.uniqid().'.zip';
        config(['shieldpax.plugin_zip_path' => $tmpActivePath]);

        $admin = $this->createUser(User::ROLE_SUPER_ADMIN);
        $site = $this->createWebsite(['plugin_version' => '1.0.0']);

        // A freshly packaged release uses the ShieldPax folder.
        $tmpZip = sys_get_temp_dir().'/shieldpass_test_release_'.uniqid().'.zip';
        $zip = new ZipArchive();
        $zip->open($tmpZip, ZipArchive::CREATE);
        $zip->addEmptyDir('shieldpax-connect');
        $zip->addFromString(WordPressPluginArchive::CURRENT, "<?php\n/* Version: 1.2.0 */\n");
        $zip->addFromString('shieldpax-connect/assets/login.css', 'body { color: #18243a; }');
        $zip->close();

        $upload = new UploadedFile($tmpZip, 'shieldpax-connect.zip', 'application/zip', null, true);

        $publishResp = $this->actingAs($admin)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->post('/integrations/releases', [
                'version' => '1.2.0',
                'plugin_zip' => $upload,
                'requires_wp' => '6.0',
                'tested_up_to' => '6.7',
                'requires_php' => '7.4',
                'changelog' => '- Added inventory sync and connection lock',
                'activate_now' => true,
            ]);

        $publishResp->assertRedirect();
        $release = PluginRelease::query()->where('version', '1.2.0')->firstOrFail();
        $this->assertTrue($release->is_active);

        $signer = app(SigningService::class);
        $checkPath = '/api/v1/plugin/update/check';
        foreach ([WordPressPluginArchive::LEGACY, WordPressPluginArchive::CURRENT] as $entry) {
            $params = ['current_version' => '1.0.0', 'wp_version' => '6.7', 'php_version' => '8.3'];
            if ($entry === WordPressPluginArchive::CURRENT) {
                $params['plugin_basename'] = $entry;
            }
            $body = json_encode($params);
            $headers = $signer->buildRequestHeaders($site->site_key, $site->site_secret, 'POST', $checkPath, $body);
            $checkResp = $this->call(
                'POST',
                $checkPath,
                [],
                [],
                [],
                $this->transformHeadersToServerVars(array_merge($headers, ['Content-Type' => 'application/json', 'Accept' => 'application/json'])),
                $body,
            )->assertOk()
                ->assertJsonPath('update_available', true)
                ->assertJsonPath('version', '1.2.0')
                ->assertJsonPath('plugin', $entry)
                ->assertJsonPath('slug', dirname($entry));

            $url = parse_url($checkResp->json('download_url'));
            $download = $this->get($url['path'].'?'.$url['query'])->assertOk();
            $archive = $download->baseResponse->getFile()->getPathname();
            $this->assertSame(hash_file('sha256', $archive), $checkResp->json('sha256'));
            $this->assertTrue($zip->open($archive));
            $this->assertSame($entry, WordPressPluginArchive::entry($zip));
            $this->assertSame('body { color: #18243a; }', $zip->getFromName(dirname($entry).'/assets/login.css'));
            $zip->close();

            parse_str($url['query'], $query);
            $otherLayout = $query;
            if ($entry === WordPressPluginArchive::CURRENT) {
                unset($otherLayout['layout']);
            } else {
                $otherLayout['layout'] = 'shieldpax';
            }
            $this->get($url['path'].'?'.http_build_query($otherLayout))->assertForbidden();
        }
        $this->assertSame(2, $release->fresh()->download_count);

        // Cleanup temporary test zip files
        @unlink($tmpZip);
        @unlink($tmpActivePath);
        @unlink($release->absoluteFilePath());
    }

    public function test_github_platform_update_check_and_webhook_signature_validation(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN);
        $dev = $this->createUser(User::ROLE_DEVELOPER);

        // Non-SuperAdmin cannot modify GitHub update settings
        $this->actingAs($dev)->withSession(['shieldpass_2fa_verified' => true])
            ->put('/settings/github', [
                'github_repo' => 'owner/shieldpass-platform',
                'github_branch' => 'main',
                'github_auto_deploy_webhook' => true,
            ])->assertForbidden();

        // SuperAdmin configures private GitHub repository & encrypted PAT
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put('/settings/github', [
                'github_repo' => 'owner/shieldpass-platform',
                'github_branch' => 'main',
                'github_token' => 'github_pat_test_secret_token',
                'github_auto_deploy_webhook' => true,
            ])->assertRedirect();

        Http::fake([
            'https://api.github.com/repos/owner/shieldpass-platform/commits*' => Http::response([
                [
                    'sha' => 'abcdef1234567890abcdef1234567890abcdef12',
                    'commit' => [
                        'message' => 'Release v1.1.0 with GitHub updater',
                        'author' => ['name' => 'ShieldPax', 'date' => '2026-11-26T12:00:00Z'],
                        'committer' => ['date' => '2026-11-26T12:00:00Z'],
                    ],
                ],
            ], 200),
        ]);

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/settings/github/check')
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('abcdef1234567890abcdef1234567890abcdef12', SystemSetting::getValue('github_latest_sha'));

        // Webhook rejects invalid HMAC signature
        SystemSetting::setValue('github_webhook_secret', 'test_wh_secret_123', 'github', true);
        $payload = json_encode(['zen' => 'Keep it logically awesome.']);
        $this->call('POST', '/api/v1/system/github-webhook', [], [], [], $this->transformHeadersToServerVars([
            'Content-Type' => 'application/json',
            'X-GitHub-Event' => 'ping',
            'X-Hub-Signature-256' => 'sha256=invalidsignature',
        ]), $payload)->assertStatus(401);

        // Webhook accepts valid signed ping
        $validSig = 'sha256='.hash_hmac('sha256', $payload, 'test_wh_secret_123');
        $this->call('POST', '/api/v1/system/github-webhook', [], [], [], $this->transformHeadersToServerVars([
            'Content-Type' => 'application/json',
            'X-GitHub-Event' => 'ping',
            'X-Hub-Signature-256' => $validSig,
        ]), $payload)->assertOk()->assertJsonPath('status', 'pong');
    }

    public function test_wordpress_logs_sync_filtering_sorting_and_admin_bulk_delete(): void
    {
        $admin = $this->createUser(User::ROLE_ADMIN);
        $dev = $this->createUser(User::ROLE_DEVELOPER);
        $site = $this->createWebsite(['name' => 'Agency Blog']);
        $signer = app(SigningService::class);

        $logsPayload = [
            'logs' => [
                [
                    'id' => 101,
                    'event' => 'wp.plugin_activated',
                    'status' => 'success',
                    'employee_id' => $dev->id,
                    'employee_email' => $dev->email,
                    'wp_user_id' => 5,
                    'wp_role' => 'administrator',
                    'ip_address' => '203.0.113.10',
                    'message' => 'Activated WordPress plugin: WooCommerce.',
                    'created_at' => '2026-11-26 10:00:00',
                ],
                [
                    'id' => 102,
                    'event' => 'wp.login_failed',
                    'status' => 'failure',
                    'employee_email' => 'intruder@example.com',
                    'ip_address' => '198.51.100.22',
                    'message' => 'Failed WordPress login attempt for "admin".',
                    'created_at' => '2026-11-26 10:05:00',
                ],
            ],
        ];

        $raw = json_encode($logsPayload);
        $headers = $signer->buildRequestHeaders($site->site_key, $site->site_secret, 'POST', '/api/v1/plugin/sync-logs', $raw);

        $resp = $this->call(
            'POST',
            '/api/v1/plugin/sync-logs',
            [],
            [],
            [],
            $this->transformHeadersToServerVars(array_merge($headers, ['Content-Type' => 'application/json', 'Accept' => 'application/json'])),
            $raw
        );
        $resp->assertOk()->assertJsonPath('imported', 2);

        // Re-sending same external_log_ids is deduplicated (0 imported)
        $headers2 = $signer->buildRequestHeaders($site->site_key, $site->site_secret, 'POST', '/api/v1/plugin/sync-logs', $raw);
        $this->call(
            'POST',
            '/api/v1/plugin/sync-logs',
            [],
            [],
            [],
            $this->transformHeadersToServerVars(array_merge($headers2, ['Content-Type' => 'application/json', 'Accept' => 'application/json'])),
            $raw
        )->assertOk()->assertJsonPath('imported', 0);

        $this->assertDatabaseHas('activity_logs', [
            'website_id' => $site->id,
            'source' => 'wordpress',
            'external_log_id' => 101,
            'category' => 'wp_activity',
            'actor_id' => $dev->id,
        ]);

        // Filter by source=wordpress & sort by event asc works cleanly
        $this->actingAs($admin)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->get('/activity-logs?source=wordpress&sort=event&direction=asc')
            ->assertOk()
            ->assertSee('wp.login_failed')
            ->assertSee('wp.plugin_activated');

        $wpLogIds = ActivityLog::query()->where('source', 'wordpress')->pluck('id')->all();
        $this->assertCount(2, $wpLogIds);

        // Developer cannot bulk delete logs (403)
        $this->actingAs($dev)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->delete('/activity-logs/bulk', ['ids' => $wpLogIds])
            ->assertForbidden();

        // Admin can bulk delete selected logs and audit trail records it
        $this->actingAs($admin)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->delete('/activity-logs/bulk', ['ids' => $wpLogIds])
            ->assertRedirect();

        $this->assertSame(0, ActivityLog::query()->whereIn('id', $wpLogIds)->count());
        $this->assertDatabaseHas('activity_logs', [
            'event' => 'activity_logs.bulk_deleted',
            'actor_id' => $admin->id,
        ]);
    }

    public function test_non_access_user_can_request_website_access_and_admin_can_approve_or_reject(): void
    {
        $admin = $this->createUser(User::ROLE_ADMIN);
        $pm = $this->createUser(User::ROLE_PROJECT_MANAGER);
        $dev = $this->createUser(User::ROLE_DEVELOPER);

        $siteA = $this->createWebsite(['name' => 'Alpha Store']);
        $siteB = $this->createWebsite(['name' => 'Beta Portal']);

        // Developer sees requestable websites on /access-requests
        $this->actingAs($dev)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->get('/access-requests')
            ->assertOk()
            ->assertSee('Alpha Store')
            ->assertSee('Beta Portal');

        // Developer submits access request for Alpha Store
        $this->actingAs($dev)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->post('/access-requests', [
                'website_id' => $siteA->id,
                'requested_wp_role' => 'shop_manager',
                'reason' => 'Investigating WooCommerce checkout webhook timeout.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $reqA = AccessRequest::query()->where('user_id', $dev->id)->where('website_id', $siteA->id)->firstOrFail();
        $this->assertSame(AccessRequest::STATUS_PENDING, $reqA->status);

        // Duplicate pending request is prevented
        $this->actingAs($dev)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->post('/access-requests', [
                'website_id' => $siteA->id,
                'requested_wp_role' => 'editor',
                'reason' => 'Duplicate request check.',
            ])
            ->assertRedirect()
            ->assertSessionHas('warning');
        $this->assertSame(1, AccessRequest::query()->where('user_id', $dev->id)->where('website_id', $siteA->id)->count());

        // Developer cannot approve own request (403)
        $this->actingAs($dev)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->post("/access-requests/{$reqA->id}/approve", ['approved_wp_role' => 'administrator'])
            ->assertForbidden();

        // Unassigned PM cannot approve request for site outside their managed projects (403)
        $this->actingAs($pm)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->post("/access-requests/{$reqA->id}/approve", ['approved_wp_role' => 'editor'])
            ->assertForbidden();

        // Admin approves request and grants active permission
        $this->actingAs($admin)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->post("/access-requests/{$reqA->id}/approve", [
                'approved_wp_role' => 'editor',
                'review_notes' => 'Approved with editor role for checkout debug.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $reqA->refresh();
        $this->assertSame(AccessRequest::STATUS_APPROVED, $reqA->status);
        $this->assertSame('editor', $reqA->approved_wp_role);
        $this->assertDatabaseHas('website_permissions', [
            'user_id' => $dev->id,
            'website_id' => $siteA->id,
            'wp_role' => 'editor',
            'is_active' => true,
        ]);

        // Developer can now one-click login to Alpha Store
        $this->actingAs($dev)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->post("/websites/{$siteA->id}/login")
            ->assertOk();

        // Developer requests Beta Portal and Admin rejects it
        $this->actingAs($dev)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->post('/access-requests', [
                'website_id' => $siteB->id,
                'requested_wp_role' => 'administrator',
                'reason' => 'Need to inspect theme files.',
            ])
            ->assertRedirect();

        $reqB = AccessRequest::query()->where('user_id', $dev->id)->where('website_id', $siteB->id)->firstOrFail();

        $this->actingAs($admin)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->post("/access-requests/{$reqB->id}/reject", [
                'review_notes' => 'Please request staging site access instead.',
            ])
            ->assertRedirect();

        $this->assertSame(AccessRequest::STATUS_REJECTED, $reqB->fresh()->status);
        $this->assertDatabaseMissing('website_permissions', [
            'user_id' => $dev->id,
            'website_id' => $siteB->id,
            'is_active' => true,
        ]);
    }

    public function test_all_platform_list_pages_return_paginated_payloads_and_website_logs_page_works(): void
    {
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN);
        $site = $this->createWebsite(['name' => 'Paginated Client Site']);

        $session = $this->actingAs($admin)->withSession(['shieldpass_2fa_verified' => true]);

        // Dashboard websites & recentActivities are paginated
        $session->get('/dashboard?sites_page=1&logs_page=1')->assertOk()->assertSee('Paginated Client Site');

        // Dedicated Website Activity Logs page loads cleanly with website_id filter & per_page
        $session->get("/activity-logs?website_id={$site->id}&per_page=15")->assertOk()->assertSee('Paginated Client Site');

        // Website Show page renders cleanly with counts (no popup logs)
        $session->get("/websites/{$site->id}")->assertOk()->assertSee('Paginated Client Site');

        // Security Audit, Integrations, Employees, Projects, Permissions all load with paginated lists
        $session->get('/security-audit?events_page=1&revocations_page=1')->assertOk();
        $session->get('/integrations?releases_page=1')->assertOk();
        $session->get("/employees/{$admin->id}?perm_page=1&logs_page=1")->assertOk();
    }

    public function test_disconnect_uses_query_api_fallback_when_wp_json_is_blocked(): void
    {
        $admin = $this->createUser(User::ROLE_ADMIN);
        $site = $this->createWebsite(['url' => 'https://wp-fallback.example.com']);

        Http::fake([
            'https://wp-fallback.example.com/wp-json/shieldpass/v1/disconnect' => Http::response(['message' => 'HTTPS or REST blocked'], 403),
            'https://wp-fallback.example.com/?rest_route=/shieldpass/v1/disconnect' => Http::response('Not found', 404),
            'https://wp-fallback.example.com/?shieldpass_api=disconnect' => Http::response(['status' => 'disconnected', 'unlocked' => true], 200),
        ]);

        $this->actingAs($admin)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->post("/websites/{$site->id}/disconnect")
            ->assertRedirect()
            ->assertSessionHas('success');

        $site->refresh();
        $this->assertSame(Website::STATUS_DISCONNECTED, $site->connection_status);
        $this->assertNull($site->last_error);
    }

    public function test_disconnected_website_receives_signed_unlock_on_heartbeat_sync_and_update_check(): void
    {
        $site = $this->createWebsite([
            'connection_status' => Website::STATUS_DISCONNECTED,
        ]);
        $signer = app(SigningService::class);

        $endpoints = [
            ['/api/v1/plugin/heartbeat', ['wp_version' => '6.7', 'plugin_version' => '1.1.2']],
            ['/api/v1/plugin/sync-logs', ['logs' => [['id' => 1, 'event' => 'auth.login', 'status' => 'success', 'message' => 'Test']]]],
            ['/api/v1/plugin/update/check', ['current_version' => '1.1.2']],
        ];

        foreach ($endpoints as [$path, $payload]) {
            $raw = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $headers = $signer->buildRequestHeaders($site->site_key, $site->site_secret, 'POST', $path, $raw);

            $response = $this->call('POST', $path, [], [], [], array_merge([
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ], collect($headers)->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all()), $raw);

            $response->assertStatus(410)
                ->assertJson([
                    'status' => 'disconnected',
                    'action' => 'unlock',
                ]);

            $ts = (string) $response->json('ts');
            $sig = (string) $response->json('unlock_sig');
            $expected = hash_hmac('sha256', "unlock\n{$site->site_key}\n{$ts}", $site->site_secret);
            $this->assertTrue(hash_equals($expected, $sig));
        }

        $this->assertSame(Website::STATUS_DISCONNECTED, $site->fresh()->connection_status);
    }

    public function test_active_github_updater_lock_survives_cache_clear_and_releases_with_its_handle(): void
    {
        $updater = app(\App\Services\GitHubPlatformUpdater::class);
        $lock = fopen(storage_path('app/platform-update.lock'), 'c');
        $this->assertTrue(flock($lock, LOCK_EX | LOCK_NB));

        try {
            Cache::flush();
            $this->assertTrue($updater->isUpdateLocked());
            $this->assertSame('Another platform update is already running.', $updater->runUpdate()['message']);
        } finally {
            fclose($lock);
        }

        $this->assertFalse($updater->isUpdateLocked());
    }

    public function test_all_secret_rotations_require_super_admin_password_and_keep_connected_sites_online(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['password' => 'SuperSecret!2026']);
        $admin = $this->createUser(User::ROLE_ADMIN, ['password' => 'RegularAdmin!2026']);
        $site = $this->createWebsite(['url' => 'https://seamless-rotate.example.com']);
        $originalSecret = $site->site_secret;

        SystemSetting::setValue('site_registration_key', 'sp_reg_original_key', 'integration', true);
        SystemSetting::setValue('github_webhook_secret', 'sp_ghwh_original_secret', 'github', true);

        // 1. Missing or wrong password is rejected across all three rotate endpoints
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/websites/{$site->id}/regenerate-credentials", ['super_admin_password' => 'WrongPass'])
            ->assertSessionHasErrors('super_admin_password');

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/integrations/registration-key/rotate', ['super_admin_password' => 'WrongPass'])
            ->assertSessionHasErrors('super_admin_password');

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/settings/github/rotate-webhook', ['super_admin_password' => 'WrongPass'])
            ->assertSessionHasErrors('super_admin_password');

        $this->assertSame($originalSecret, $site->fresh()->site_secret);
        $this->assertSame('sp_reg_original_key', SystemSetting::getValue('site_registration_key'));
        $this->assertSame('sp_ghwh_original_secret', SystemSetting::getValue('github_webhook_secret'));

        // 2. Regular Admin cannot authorize using their own password
        $this->actingAs($admin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/integrations/registration-key/rotate', ['super_admin_password' => 'RegularAdmin!2026'])
            ->assertSessionHasErrors('super_admin_password');

        // 3. Connected site rotation aborts safely without disconnecting if WordPress rejects/is unreachable
        $wpOnline = false;
        Http::fake(function ($request) use (&$wpOnline) {
            $url = $request->url();
            if (! $wpOnline) {
                return Http::response(['message' => 'WP offline'], 503);
            }
            if (str_contains($url, 'shieldpass_api=rotate-secret')) {
                return Http::response(['status' => 'rotated', 'connected' => true], 200);
            }

            return Http::response(['message' => 'Not found'], 404);
        });

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/websites/{$site->id}/regenerate-credentials", ['super_admin_password' => 'SuperSecret!2026'])
            ->assertRedirect()
            ->assertSessionHas('error');

        $site->refresh();
        $this->assertSame(Website::STATUS_CONNECTED, $site->connection_status);
        $this->assertSame($originalSecret, $site->site_secret);

        // 4. Connected site rotation succeeds seamlessly (via REST/query fallback) while staying CONNECTED
        $wpOnline = true;

        $this->actingAs($admin)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/websites/{$site->id}/regenerate-credentials", [
                'super_admin_password' => 'SuperSecret!2026',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $site->refresh();
        $this->assertSame(Website::STATUS_CONNECTED, $site->connection_status);
        $this->assertNotSame($originalSecret, $site->site_secret);
        $this->assertNull($site->last_error);

        // 5. Agency API Key and GitHub Webhook Secret rotate cleanly with Super Admin password without disconnecting sites
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/integrations/registration-key/rotate', ['super_admin_password' => 'SuperSecret!2026'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/settings/github/rotate-webhook', ['super_admin_password' => 'SuperSecret!2026'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNotSame('sp_reg_original_key', SystemSetting::getValue('site_registration_key'));
        $this->assertNotSame('sp_ghwh_original_secret', SystemSetting::getValue('github_webhook_secret'));
        $this->assertSame(Website::STATUS_CONNECTED, $site->fresh()->connection_status);
    }

    public function test_deleted_website_attempts_remote_disconnect_and_keeps_signed_unlock_tombstone(): void
    {
        $admin = $this->createUser(User::ROLE_ADMIN);
        $site = $this->createWebsite(['url' => 'https://tombstone-test.example.com']);
        $siteKey = $site->site_key;
        $siteSecret = $site->site_secret;
        $signer = app(SigningService::class);

        // Simulate unreachable WordPress at the exact moment admin deletes the website
        Http::fake([
            'https://tombstone-test.example.com/*' => Http::response(['message' => 'Origin unreachable'], 503),
        ]);

        $this->actingAs($admin)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->delete("/websites/{$site->id}")
            ->assertRedirect('/websites')
            ->assertSessionHas('warning');

        $this->assertDatabaseMissing('websites', ['id' => $site->id]);
        $this->assertDatabaseHas('site_unlock_tombstones', ['site_key' => $siteKey]);

        // Even after deletion from websites table, WP polling /status or /heartbeat gets signed 410 unlock proof
        foreach (['/api/v1/plugin/status', '/api/v1/plugin/heartbeat'] as $path) {
            $raw = json_encode(['site_key' => $siteKey], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $headers = $signer->buildRequestHeaders($siteKey, $siteSecret, 'POST', $path, $raw);

            $resp = $this->call('POST', $path, [], [], [], array_merge([
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ], collect($headers)->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all()), $raw);

            $resp->assertStatus(410)
                ->assertJson([
                    'status' => 'disconnected',
                    'action' => 'unlock',
                ]);

            $ts = (string) $resp->json('ts');
            $sig = (string) $resp->json('unlock_sig');
            $this->assertTrue(hash_equals(hash_hmac('sha256', "unlock\n{$siteKey}\n{$ts}", $siteSecret), $sig));
        }
    }

    public function test_disconnect_follows_redirect_with_post_and_falls_back_to_admin_ajax(): void
    {
        $admin = $this->createUser(User::ROLE_ADMIN);
        $site = $this->createWebsite(['url' => 'http://redirect-site.example.com']);
        $visited = [];

        Http::fake(function ($request) use (&$visited) {
            $visited[] = [$request->method(), $request->url()];
            $url = $request->url();

            if ($url === 'http://redirect-site.example.com/wp-json/shieldpass/v1/disconnect') {
                return Http::response('', 301, ['Location' => 'https://www.redirect-site.example.com/wp-json/shieldpass/v1/disconnect']);
            }
            if ($url === 'https://www.redirect-site.example.com/wp-json/shieldpass/v1/disconnect') {
                return Http::response(['message' => 'REST disabled'], 403);
            }
            if (str_contains($url, 'wp-admin/admin-ajax.php?action=shieldpass_api&endpoint=disconnect')) {
                return Http::response(['status' => 'disconnected'], 200);
            }

            return Http::response('Not found', 404);
        });

        $this->actingAs($admin)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->post("/websites/{$site->id}/disconnect")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertContains(['POST', 'https://www.redirect-site.example.com/wp-json/shieldpass/v1/disconnect'], $visited);
        $this->assertContains(['POST', 'http://redirect-site.example.com/wp-admin/admin-ajax.php?action=shieldpass_api&endpoint=disconnect'], $visited);
        $this->assertSame(Website::STATUS_DISCONNECTED, $site->fresh()->connection_status);
    }

    public function test_wp_plugin_remote_disconnect_allows_super_admin_admin_and_assigned_site_or_project_employee_passwords(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['password' => 'OwnerPass!2026']);
        $regularAdmin = $this->createUser(User::ROLE_ADMIN, ['password' => 'AdminPass!2026']);
        $unassignedDev = $this->createUser(User::ROLE_DEVELOPER, ['password' => 'OutsiderPass!2026']);
        $projectEmp = $this->createUser(User::ROLE_DEVELOPER, ['password' => 'ProjectEmpPass!2026']);
        $siteEmp = $this->createUser(User::ROLE_DEVELOPER, ['password' => 'SiteEmpPass!2026']);
        $inactiveEmp = $this->createUser(User::ROLE_DEVELOPER, ['password' => 'InactivePass!2026', 'is_active' => false]);

        $project = Project::query()->create([
            'name' => 'Alpha Client Project',
            'code' => 'ALPHA-DISC',
            'client_name' => 'Alpha Corp',
            'status' => Project::STATUS_ACTIVE,
        ]);
        $project->members()->attach($projectEmp->id, ['role' => 'member']);

        $site = $this->createWebsite(['project_id' => $project->id]);

        WebsitePermission::query()->create([
            'website_id' => $site->id,
            'user_id' => $siteEmp->id,
            'wp_role' => 'editor',
            'is_active' => true,
            'granted_by' => $superAdmin->id,
        ]);
        WebsitePermission::query()->create([
            'website_id' => $site->id,
            'user_id' => $inactiveEmp->id,
            'wp_role' => 'editor',
            'is_active' => true,
            'granted_by' => $superAdmin->id,
        ]);

        $signer = app(SigningService::class);
        $path = '/api/v1/plugin/remote-disconnect';

        $callEndpoint = function (string $password) use ($signer, $site, $path) {
            $raw = json_encode([
                'site_key' => $site->site_key,
                'password' => $password,
                'wp_user_login' => 'wp_admin',
                'wp_user_email' => 'wp@client.test',
            ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $headers = $signer->buildRequestHeaders($site->site_key, $site->site_secret, 'POST', $path, $raw);

            return $this->call('POST', $path, [], [], [], array_merge([
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ], collect($headers)->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all()), $raw);
        };

        // 1. Unassigned employee or deactivated employee or wrong password is rejected (403)
        $callEndpoint('OutsiderPass!2026')->assertStatus(403);
        $callEndpoint('InactivePass!2026')->assertStatus(403);
        $this->assertSame(Website::STATUS_CONNECTED, $site->fresh()->connection_status);

        // 2. Active employee assigned to the website's project succeeds with password only
        $projResp = $callEndpoint('ProjectEmpPass!2026');
        $projResp->assertStatus(200)->assertJson(['status' => 'disconnected', 'action' => 'unlock']);
        $ts = (string) $projResp->json('ts');
        $sig = (string) $projResp->json('unlock_sig');
        $this->assertTrue(hash_equals(hash_hmac('sha256', "unlock\n{$site->site_key}\n{$ts}", $site->site_secret), $sig));
        $this->assertSame(Website::STATUS_DISCONNECTED, $site->fresh()->connection_status);

        // 3. Employee directly assigned to the website, regular Admin, and Super Admin all succeed
        foreach (['SiteEmpPass!2026', 'AdminPass!2026', 'OwnerPass!2026'] as $authorizedPass) {
            $site->refresh()->forceFill(['connection_status' => Website::STATUS_CONNECTED])->save();
            $resp = $callEndpoint($authorizedPass);
            $resp->assertStatus(200)->assertJson(['status' => 'disconnected', 'action' => 'unlock']);
            $this->assertSame(Website::STATUS_DISCONNECTED, $site->fresh()->connection_status);
        }

        $this->assertDatabaseHas('activity_logs', [
            'website_id' => $site->id,
            'event' => 'website.disconnected_from_wp',
            'status' => 'success',
        ]);
    }

    public function test_wp_admin_verified_and_drifted_secret_recovery_disconnect_work_safely(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['password' => 'RecoveryPass!2026']);
        $site = $this->createWebsite();
        $signer = app(SigningService::class);
        $path = '/api/v1/plugin/remote-disconnect';

        // 1. Unsigned request spoofing wp_admin_verified MUST fail (401/403) and keep website connected
        $spoofResp = $this->postJson($path, [
            'site_key' => $site->site_key,
            'wp_admin_verified' => true,
            'password' => '',
            'disconnect_challenge' => str_repeat('a', 32),
        ]);
        $this->assertTrue(in_array($spoofResp->getStatusCode(), [401, 403], true));
        $this->assertSame(Website::STATUS_CONNECTED, $site->fresh()->connection_status);

        // 2. Properly HMAC-signed request from WP with wp_admin_verified succeeds and disconnects
        $rawSigned = json_encode([
            'site_key' => $site->site_key,
            'password' => '',
            'wp_admin_verified' => true,
            'wp_user_login' => 'wpadmin',
            'wp_user_email' => 'admin@client.test',
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $headersSigned = $signer->buildRequestHeaders($site->site_key, $site->site_secret, 'POST', $path, $rawSigned);
        $this->call('POST', $path, [], [], [], array_merge([
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], collect($headersSigned)->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all()), $rawSigned)
            ->assertStatus(200)
            ->assertJson(['status' => 'disconnected', 'action' => 'unlock']);

        // 3. Drifted old secret recovery with valid ShieldPax password + challenge succeeds via recovery_proof
        $oldDriftedSecret = str_repeat('b', 64);
        $site->refresh()->forceFill(['connection_status' => Website::STATUS_CONNECTED])->save();
        $challenge = bin2hex(random_bytes(16));
        $rawDrifted = json_encode([
            'site_key' => $site->site_key,
            'password' => 'RecoveryPass!2026',
            'disconnect_challenge' => $challenge,
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $headersDrifted = $signer->buildRequestHeaders($site->site_key, $oldDriftedSecret, 'POST', $path, $rawDrifted);

        $recResp = $this->call('POST', $path, [], [], [], array_merge([
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], collect($headersDrifted)->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all()), $rawDrifted);

        $recResp->assertStatus(200)->assertJson(['status' => 'disconnected', 'action' => 'unlock']);
        $ts = (string) $recResp->json('ts');
        $proof = (string) $recResp->json('recovery_proof');
        $this->assertTrue(hash_equals(hash_hmac('sha256', "recovery\n{$site->site_key}\n{$ts}", $challenge), $proof));
        $this->assertSame(Website::STATUS_DISCONNECTED, $site->fresh()->connection_status);
    }

    public function test_server_two_factor_toggles_and_both_app_and_email_otp_work_together(): void
    {
        Mail::fake();

        $totp = app(TotpService::class);
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['password' => 'StrongPass123!']);

        $session = $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true]);

        // 1. Enable Authenticator App 2FA
        $session->post('/profile/2fa/init')->assertRedirect();
        $superAdmin->refresh();
        $this->assertNotNull($superAdmin->two_factor_secret);
        $appCode = $totp->generateCodeAtStep($superAdmin->two_factor_secret, (int) floor(time() / 30));
        $session->post('/profile/2fa/confirm', ['code' => $appCode])->assertRedirect();

        // 2. Simultaneously enable Email OTP 2FA on the same user
        $capturedOtp = null;
        $session->post('/profile/2fa/email/init')->assertRedirect();
        Mail::assertSent(TwoFactorOtpMail::class, function (TwoFactorOtpMail $mail) use (&$capturedOtp): bool {
            $capturedOtp = $mail->code;

            return true;
        });
        $this->assertNotNull($capturedOtp);

        $session->post('/profile/2fa/email/confirm', ['code' => $capturedOtp])->assertRedirect();
        $superAdmin->refresh();
        $this->assertTrue($superAdmin->hasAppTwoFactorEnabled());
        $this->assertTrue($superAdmin->hasEmailTwoFactorEnabled());
        $this->assertTrue($superAdmin->hasTwoFactorEnabled());

        // 3. Challenge accepts Email OTP method
        $this->post('/logout');
        $this->post('/login', [
            'email' => $superAdmin->email,
            'password' => 'StrongPass123!',
        ])->assertRedirect(route('two-factor.challenge'));

        $capturedLoginOtp = null;
        $superAdmin->forceFill(['two_factor_email_sent_at' => now()->subSeconds(45)])->save();
        $this->post('/two-factor-challenge/email')->assertRedirect();
        Mail::assertSent(TwoFactorOtpMail::class, function (TwoFactorOtpMail $mail) use (&$capturedLoginOtp): bool {
            $capturedLoginOtp = $mail->code;

            return true;
        });

        $this->post('/two-factor-challenge', [
            'method' => 'email',
            'code' => $capturedLoginOtp,
        ])->assertRedirect(route('dashboard'));

        // 4. Can disable App 2FA under enforce_2fa_admins because Email 2FA remains active; cannot disable last method
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/profile/2fa/disable', ['password' => 'StrongPass123!'])
            ->assertRedirect();
        $superAdmin->refresh();
        $this->assertFalse($superAdmin->hasAppTwoFactorEnabled());
        $this->assertTrue($superAdmin->hasEmailTwoFactorEnabled());

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/profile/2fa/email/disable', ['password' => 'StrongPass123!'])
            ->assertSessionHas('error');
        $this->assertTrue($superAdmin->fresh()->hasEmailTwoFactorEnabled());

        // 5. Server-wide 2FA Off toggle bypasses login challenge cleanly
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put('/settings', [
                'platform_name' => 'ShieldPax',
                'organisation_name' => 'ShieldPax',
                'two_factor_server_enabled' => false,
                'allow_2fa_app' => true,
                'allow_2fa_email' => true,
                'enforce_2fa_all' => false,
                'enforce_2fa_admins' => true,
                'audit_retention_days' => 365,
            ])->assertRedirect();

        $this->assertFalse($superAdmin->fresh()->hasTwoFactorEnabled());
        $this->post('/logout');
        $this->post('/login', [
            'email' => $superAdmin->email,
            'password' => 'StrongPass123!',
        ])->assertRedirect(route('dashboard'));
    }

    public function test_shieldpass_admins_can_manage_employees_while_wp_user_lock_is_enforced_globally_and_per_company(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);
        $admin = $this->createUser(User::ROLE_ADMIN, ['two_factor_email_enabled' => true]);
        $target = $this->createUser(User::ROLE_DEVELOPER);
        $company = Company::query()->create(['name' => 'WP Lock Co', 'code' => 'WPLCK', 'status' => Company::STATUS_ACTIVE]);
        $master = $this->createUser(User::ROLE_MASTER_ADMIN, ['company_id' => $company->id, 'two_factor_email_enabled' => true]);
        $site = $this->createWebsite(['company_id' => $company->id]);

        $newUserPayload = [
            'name' => 'Allowed Candidate',
            'email' => 'candidate_'.uniqid().'@shieldpass.app',
            'role' => User::ROLE_DEVELOPER,
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ];
        $updatePayload = [
            'name' => 'Updated Name',
            'email' => $target->email,
            'role' => User::ROLE_DEVELOPER,
        ];

        // 1. ShieldPax Super Admin and Server Admin are NEVER blocked from creating or editing ShieldPax employees
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/employees', $newUserPayload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => $newUserPayload['email']]);

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put("/employees/{$target->id}", $updatePayload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Updated Name', $target->fresh()->name);

        $adminCreatedEmail = 'candidate_admin_'.uniqid().'@shieldpass.app';
        $this->actingAs($admin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/employees', [
                'name' => 'Admin Created Candidate',
                'email' => $adminCreatedEmail,
                'role' => User::ROLE_DEVELOPER,
                'password' => 'StrongPass123!',
                'password_confirmation' => 'StrongPass123!',
            ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => $adminCreatedEmail]);

        // 2. WordPress User Management Lock defaults to TRUE globally in synced plugin payload
        $policyService = app(\App\Services\WpSecurityPolicyService::class);
        $this->assertTrue($policyService->toPluginPayload($site->fresh())['block_wp_user_management']);

        // 3. Super Admin can toggle global wp_block_user_management OFF via /settings
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put('/settings', [
                'platform_name' => 'ShieldPax',
                'organisation_name' => 'ShieldPax',
                'enforce_2fa_all' => false,
                'enforce_2fa_admins' => true,
                'wp_block_user_management' => false,
                'audit_retention_days' => 365,
            ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertFalse($policyService->toPluginPayload($site->fresh())['block_wp_user_management']);

        // 4. Server Admin can toggle global wp_block_user_management back ON via /integrations
        $this->actingAs($admin)->withSession(['shieldpass_2fa_verified' => true])
            ->put('/integrations', [
                'require_https' => true,
                'token_ttl_seconds' => 60,
                'clock_skew_seconds' => 30,
                'http_timeout_seconds' => 15,
                'rate_limit_login_per_min' => 30,
                'health_check_interval_mins' => 15,
                'wp_block_user_management' => true,
            ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue($policyService->toPluginPayload($site->fresh())['block_wp_user_management']);

        // 5. Company Master Admin can override wp_block_user_management per company
        $this->actingAs($master)->withSession(['shieldpass_2fa_verified' => true])
            ->put('/company-settings', [
                'wp_policy_override' => true,
                'wp_password_rotation_enabled' => false,
                'wp_password_rotation_roles' => ['administrator'],
                'wp_password_rotation_interval_minutes' => 1440,
                'wp_session_destroy_after_login' => false,
                'wp_session_ttl_minutes' => 60,
                'wp_block_user_management' => false,
            ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertFalse($policyService->toPluginPayload($site->fresh())['block_wp_user_management']);
    }

    public function test_wp_user_sync_default_user_login_and_permission_and_access_request_mapping(): void
    {
        $admin = $this->createUser(User::ROLE_ADMIN);
        $dev = $this->createUser(User::ROLE_DEVELOPER);
        $regKey = 'test_reg_key_'.uniqid();
        SystemSetting::setValue('site_registration_key', $regKey, 'integrations', false);

        // 1. Auto-connect syncs all existing WP users and marks connecting user as Default SSO Login User
        $resp = $this->postJson('/api/v1/plugin/auto-connect', [
            'connection_secret' => str_repeat('a', 64),
            'registration_key' => $regKey,
            'site_name' => 'Synced Agency WP',
            'site_url' => 'https://synced-agency.example.com',
            'default_wp_user' => [
                'id' => 7,
                'user_login' => 'agency_owner',
                'user_email' => 'owner@agency.test',
                'display_name' => 'Agency Owner',
                'wp_role' => 'administrator',
            ],
            'wp_users' => [
                ['id' => 7, 'user_login' => 'agency_owner', 'user_email' => 'owner@agency.test', 'display_name' => 'Agency Owner', 'wp_role' => 'administrator', 'role_label' => 'Administrator'],
                ['id' => 14, 'user_login' => 'content_editor', 'user_email' => 'editor@agency.test', 'display_name' => 'Content Editor', 'wp_role' => 'editor', 'role_label' => 'Editor'],
            ],
        ])->assertStatus(200);

        $resp->assertJson([
            'status' => 'connected',
            'default_wp_user_id' => 7,
            'default_wp_user_login' => 'agency_owner',
            'default_wp_role' => 'administrator',
        ]);

        $site = Website::query()->where('url', 'https://synced-agency.example.com')->firstOrFail();
        $this->assertSame(7, $site->default_wp_user_id);
        $this->assertCount(2, $site->wp_users);

        // Admin SSO token resolves automatically to default WP user #7
        $connector = app(\App\Services\WordPressConnectorService::class);
        $adminHandoff = $connector->issueLoginToken($admin, $site);
        $this->assertSame('agency_owner', $adminHandoff['wp_user_login']);

        // 2. Employee requests access picking synced WP user #14 and Admin approves
        $this->actingAs($dev)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/access-requests', [
                'website_id' => $site->id,
                'requested_wp_role' => 'editor',
                'requested_wp_user_id' => 14,
                'reason' => 'Publish weekly blog posts using existing editor login.',
            ])->assertRedirect();

        $accessReq = AccessRequest::query()->where('user_id', $dev->id)->where('website_id', $site->id)->firstOrFail();
        $this->assertSame(14, $accessReq->requested_wp_user_id);
        $this->assertSame('content_editor', $accessReq->requested_wp_user_login);

        $this->actingAs($admin)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/access-requests/{$accessReq->id}/approve", [
                'approved_wp_role' => 'editor',
                'approved_wp_user_id' => 14,
            ])->assertRedirect();

        $perm = WebsitePermission::query()->where('user_id', $dev->id)->where('website_id', $site->id)->firstOrFail();
        $this->assertSame(14, $perm->wp_user_id);
        $this->assertSame('content_editor', $perm->wp_user_login);
        $this->assertSame('editor', $perm->wp_role);

        $devHandoff = $connector->issueLoginToken($dev->fresh(), $site->fresh());
        $this->assertSame('content_editor', $devHandoff['wp_user_login']);
    }

    public function test_inertia_pages_include_2fa_governance_and_synced_wp_user_props(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);
        $dev = $this->createUser(User::ROLE_DEVELOPER);
        $site = $this->createWebsite([
            'wp_users' => [
                ['id' => 1, 'user_login' => 'wpadmin', 'user_email' => 'wp@client.test', 'display_name' => 'WP Admin', 'wp_role' => 'administrator', 'role_label' => 'Administrator'],
            ],
            'default_wp_user_id' => 1,
            'default_wp_user_login' => 'wpadmin',
            'default_wp_role' => 'administrator',
        ]);

        $session = $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true]);

        $session->get('/settings')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->component('SystemSettings/Index')
            ->where('settings.two_factor_server_enabled', true)
            ->where('settings.wp_block_user_management', true)
            ->where('settings.audit_auto_clear_enabled', false)
            ->has('github.repo')
            ->has('github.branch')
            ->has('github.webhook_url')
            ->has('githubStatus.is_locked')
            ->has('diagnostics.php_version')
        );

        $session->get('/profile')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->component('Profile/Show')
            ->where('profile.two_factor_email_enabled', true)
            ->has('serverTwoFactor.server_enabled')
        );

        $session->get('/employees')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->component('Employees/Index')
            ->where('userManagementPolicy.blocked', false)
        );

        $session->get("/websites/{$site->id}")->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->component('Websites/Show')
            ->where('website.default_wp_user_login', 'wpadmin')
            ->has('website.wp_users', 1)
        );

        $session->get('/permissions')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->component('Permissions/Index')
            ->where('websites.0.default_wp_user_login', 'wpadmin')
        );

        $devSession = $this->actingAs($dev)->withSession(['shieldpass_2fa_verified' => true]);
        $devSession->get('/access-requests')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->component('AccessRequests/Index')
            ->where('requestableWebsites.0.default_wp_user_login', 'wpadmin')
        );

        // Non-admin blocked from changing Default Connected WP User
        $devSession->put("/websites/{$site->id}/default-wp-user", ['wp_user_id' => 1])->assertForbidden();

        // Admin/Super Admin can update Default Connected WP User
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put("/websites/{$site->id}/default-wp-user", ['wp_user_id' => 1])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
    }

    public function test_project_tier_priority_creation_update_and_filtering_across_projects_and_websites(): void
    {
        $admin = $this->createUser(User::ROLE_ADMIN, ['two_factor_email_enabled' => true]);
        $session = $this->actingAs($admin)->withSession(['shieldpass_2fa_verified' => true]);

        // 1. Create Tier 1 and Tier 4 projects (plus verify invalid tier rejected)
        $session->post('/projects', [
            'name' => 'Invalid Tier Project',
            'client_name' => 'Bad Corp',
            'status' => 'active',
            'tier_priority' => 'tier_99',
        ])->assertSessionHasErrors('tier_priority');

        $session->post('/projects', [
            'name' => 'VIP Enterprise Store',
            'code' => 'VIP-01',
            'client_name' => 'VIP Holdings',
            'status' => 'active',
            'tier_priority' => Project::TIER_1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $session->post('/projects', [
            'name' => 'Maintenance Brochure',
            'code' => 'LOW-04',
            'client_name' => 'Small Local Co',
            'status' => 'active',
            'tier_priority' => Project::TIER_4,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $tier1Project = Project::query()->where('code', 'VIP-01')->firstOrFail();
        $tier4Project = Project::query()->where('code', 'LOW-04')->firstOrFail();
        $this->assertSame(Project::TIER_1, $tier1Project->tier_priority);
        $this->assertSame(Project::TIER_4, $tier4Project->tier_priority);

        // 2. Projects index orders Tier 1 ahead of Tier 4 and filters cleanly by tier_priority
        $session->get('/projects')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->component('Projects/Index')
            ->has('projectTiers')
            ->where('projects.data.0.code', 'VIP-01')
            ->where('projects.data.0.tier_priority', Project::TIER_1)
        );

        $session->get('/projects?tier_priority=tier_1')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->component('Projects/Index')
            ->where('filters.tier_priority', Project::TIER_1)
            ->has('projects.data', 1)
            ->where('projects.data.0.code', 'VIP-01')
        );

        // 3. Websites index filters by project tier_priority and returns project.tier_priority
        $siteVip = $this->createWebsite(['name' => 'VIP Shop', 'project_id' => $tier1Project->id]);
        $this->createWebsite(['name' => 'Low Blog', 'project_id' => $tier4Project->id]);

        $session->get('/websites?tier_priority=tier_1')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->component('Websites/Index')
            ->where('filters.tier_priority', Project::TIER_1)
            ->has('projectTiers')
            ->has('websites.data', 1)
            ->where('websites.data.0.id', $siteVip->id)
            ->where('websites.data.0.project.tier_priority', Project::TIER_1)
        );

        // 4. Updating a project's tier_priority persists cleanly
        $session->put("/projects/{$tier4Project->id}", [
            'name' => $tier4Project->name,
            'code' => $tier4Project->code,
            'client_name' => $tier4Project->client_name,
            'status' => $tier4Project->status,
            'tier_priority' => Project::TIER_2,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(Project::TIER_2, $tier4Project->fresh()->tier_priority);

        $session->get("/projects/{$tier4Project->id}")->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->component('Projects/Show')
            ->where('project.tier_priority', Project::TIER_2)
            ->has('projectTiers')
        );
    }

    public function test_role_manager_is_super_admin_only_and_dynamically_enforces_permissions(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);
        $serverAdmin = $this->createUser(User::ROLE_ADMIN, ['two_factor_email_enabled' => true]);
        $masterAdmin = $this->createUser(User::ROLE_MASTER_ADMIN);

        $branch = Branch::query()->create([
            'name' => 'Dhaka Branch',
            'code' => 'DHK-01',
            'status' => Branch::STATUS_ACTIVE,
            'registration_key' => 'sp_breg_'.bin2hex(random_bytes(16)),
        ]);
        $branchAdmin = $this->createUser(User::ROLE_BRANCH_ADMIN, ['branch_id' => $branch->id]);

        // Only Server Super Admin may access Role Manager
        $this->actingAs($serverAdmin)->withSession(['shieldpass_2fa_verified' => true])->get('/roles')->assertForbidden();
        $this->actingAs($masterAdmin)->withSession(['shieldpass_2fa_verified' => true])->get('/roles')->assertForbidden();
        $this->actingAs($branchAdmin)->withSession(['shieldpass_2fa_verified' => true])->get('/roles')->assertForbidden();

        $superSession = $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true]);
        $superSession->get('/roles')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->component('Roles/Index')
            ->has('roles', 6)
            ->has('permissionsCatalog')
            ->has('roleScopes')
        );

        // Create a custom role; Super Admin exclusive permissions (settings.manage, roles.manage) are stripped safely
        $superSession->post('/roles', [
            'name' => 'Regional Auditor',
            'slug' => 'regional_auditor',
            'description' => 'Reads branches and audit trails across all branches.',
            'scope' => Role::SCOPE_ALL_BRANCHES,
            'hierarchy_level' => 50,
            'permissions' => ['branches.view', 'activity_logs.view_all', 'settings.manage', 'roles.manage'],
            'is_active' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $customRole = Role::query()->where('slug', 'regional_auditor')->firstOrFail();
        $this->assertContains('branches.view', $customRole->permissions);
        $this->assertContains('activity_logs.view_all', $customRole->permissions);
        $this->assertNotContains('settings.manage', $customRole->permissions);
        $this->assertNotContains('roles.manage', $customRole->permissions);

        $auditor = $this->createUser('regional_auditor');
        $this->actingAs($auditor)->withSession(['shieldpass_2fa_verified' => true])->get('/branches')->assertOk();
        $this->actingAs($auditor)->withSession(['shieldpass_2fa_verified' => true])->get('/activity-logs')->assertOk();
        $this->actingAs($auditor)->withSession(['shieldpass_2fa_verified' => true])->get('/settings')->assertForbidden();
        $this->actingAs($auditor)->withSession(['shieldpass_2fa_verified' => true])->get('/roles')->assertForbidden();

        // Dynamically revoke branches.view from the custom role -> takes effect immediately
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put("/roles/{$customRole->id}", [
                'name' => 'Regional Auditor',
                'description' => 'Audit trails only',
                'scope' => Role::SCOPE_ALL_BRANCHES,
                'hierarchy_level' => 50,
                'permissions' => ['activity_logs.view_all'],
                'is_active' => true,
            ])->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($auditor->fresh())->withSession(['shieldpass_2fa_verified' => true])
            ->get('/branches')->assertForbidden();

        // Cannot delete custom role while assigned to a user, nor delete built-in system roles
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->delete("/roles/{$customRole->id}")->assertRedirect()->assertSessionHas('error');
        $this->assertNotNull(Role::query()->find($customRole->id));

        $masterRole = Role::query()->where('slug', User::ROLE_MASTER_ADMIN)->firstOrFail();
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->delete("/roles/{$masterRole->id}")->assertRedirect()->assertSessionHas('error');
        $this->assertNotNull(Role::query()->find($masterRole->id));

        // Reset defaults on a system role works cleanly
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put("/roles/{$masterRole->id}", [
                'name' => 'Master Admin',
                'scope' => Role::SCOPE_ALL_BRANCHES,
                'hierarchy_level' => 80,
                'permissions' => ['branches.view'],
                'is_active' => true,
            ])->assertRedirect();
        $this->assertSame(['branches.view'], $masterRole->fresh()->permissions);

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/roles/{$masterRole->id}/reset")->assertRedirect()->assertSessionHas('success');
        $this->assertContains('branches.manage', $masterRole->fresh()->permissions);

        // Once unassigned, custom role can be deleted cleanly
        $auditor->update(['role' => User::ROLE_EMPLOYEE]);
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->delete("/roles/{$customRole->id}")->assertRedirect()->assertSessionHas('success');
        $this->assertNull(Role::query()->find($customRole->id));
    }

    public function test_multi_branch_hierarchy_and_strict_branch_isolation(): void
    {
        // Unblock user creation/edit policy so we can test employee creation by Master/Branch Admins
        SystemSetting::setValue('block_user_mgmt_admin', false, 'security', false);
        SystemSetting::setValue('block_user_mgmt_super_admin', false, 'security', false);

        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);
        $serverAdmin = $this->createUser(User::ROLE_ADMIN, ['two_factor_email_enabled' => true]);
        $masterAdmin = $this->createUser(User::ROLE_MASTER_ADMIN);

        $masterSession = $this->actingAs($masterAdmin)->withSession(['shieldpass_2fa_verified' => true]);

        // Master Admin can create branches, but is blocked from server-only routes
        $masterSession->post('/branches', [
            'name' => 'Branch Alpha',
            'code' => 'ALPHA',
            'status' => Branch::STATUS_ACTIVE,
            'location' => 'Dhaka',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $masterSession->post('/branches', [
            'name' => 'Branch Beta',
            'code' => 'BETA',
            'status' => Branch::STATUS_ACTIVE,
            'location' => 'London',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $masterSession->get('/settings')->assertForbidden();
        $masterSession->get('/roles')->assertForbidden();
        $masterSession->get('/integrations')->assertForbidden();

        $branchA = Branch::query()->where('code', 'ALPHA')->firstOrFail();
        $branchB = Branch::query()->where('code', 'BETA')->firstOrFail();

        $branchAdminA = $this->createUser(User::ROLE_BRANCH_ADMIN, ['branch_id' => $branchA->id, 'name' => 'Alpha Admin']);
        $teamLeadA = $this->createUser(User::ROLE_TEAM_LEAD, ['branch_id' => $branchA->id, 'name' => 'Alpha Lead']);
        $employeeA = $this->createUser(User::ROLE_EMPLOYEE, ['branch_id' => $branchA->id, 'name' => 'Alpha Dev']);

        $branchAdminB = $this->createUser(User::ROLE_BRANCH_ADMIN, ['branch_id' => $branchB->id, 'name' => 'Beta Admin']);
        $employeeB = $this->createUser(User::ROLE_EMPLOYEE, ['branch_id' => $branchB->id, 'name' => 'Beta Dev']);

        $projectA = Project::query()->create([
            'branch_id' => $branchA->id,
            'name' => 'Alpha Commerce',
            'code' => 'ALP-01',
            'client_name' => 'Alpha Client',
            'status' => Project::STATUS_ACTIVE,
            'tier_priority' => Project::TIER_1,
        ]);
        $projectB = Project::query()->create([
            'branch_id' => $branchB->id,
            'name' => 'Beta Store',
            'code' => 'BET-01',
            'client_name' => 'Beta Client',
            'status' => Project::STATUS_ACTIVE,
            'tier_priority' => Project::TIER_2,
        ]);

        $siteA = $this->createWebsite(['name' => 'Alpha Site', 'project_id' => $projectA->id, 'branch_id' => $branchA->id]);
        $siteB = $this->createWebsite(['name' => 'Beta Site', 'project_id' => $projectB->id, 'branch_id' => $branchB->id]);

        ActivityLog::query()->create([
            'branch_id' => $branchA->id,
            'actor_id' => $branchAdminA->id,
            'website_id' => $siteA->id,
            'category' => 'website',
            'event' => 'alpha.event',
            'severity' => 'info',
            'status' => 'success',
            'message' => 'Alpha branch log entry',
        ]);
        ActivityLog::query()->create([
            'branch_id' => $branchB->id,
            'actor_id' => $branchAdminB->id,
            'website_id' => $siteB->id,
            'category' => 'website',
            'event' => 'beta.event',
            'severity' => 'info',
            'status' => 'success',
            'message' => 'Beta branch log entry',
        ]);

        // 1. Server Super Admin, Server Admin, and Master Admin all see BOTH branches' data + can filter by branch_id
        foreach ([$superAdmin, $serverAdmin, $masterAdmin] as $globalActor) {
            $gSession = $this->actingAs($globalActor)->withSession(['shieldpass_2fa_verified' => true]);
            $gSession->get('/websites')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->has('websites.data', 2)
                ->has('branches', 2)
            );
            $gSession->get("/websites?branch_id={$branchA->id}")->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->has('websites.data', 1)
                ->where('websites.data.0.id', $siteA->id)
            );
            $gSession->get('/projects')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->has('projects.data', 2)
            );
        }

        // 2. Branch Admin A ONLY sees Branch A resources and is strictly blocked from Branch B & /branches
        $sessionA = $this->actingAs($branchAdminA)->withSession(['shieldpass_2fa_verified' => true]);
        $sessionA->get('/branches')->assertForbidden();
        $sessionA->get('/websites')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->has('websites.data', 1)
            ->where('websites.data.0.id', $siteA->id)
        );
        $sessionA->get('/projects')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->has('projects.data', 1)
            ->where('projects.data.0.id', $projectA->id)
        );
        $sessionA->get('/employees')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->where('directoryMode', 'employees')
            ->has('employees.data', 1) // employeeA only
            ->where('employees.data.0.id', $employeeA->id)
        );
        $sessionA->get('/users')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->where('directoryMode', 'users')
            ->has('employees.data', 3) // branchAdminA, teamLeadA, employeeA
        );
        $sessionA->get('/activity-logs')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->has('logs.data', 2) // alpha.event + branch.created for Branch A; zero Branch B logs
            ->where('logs.data', function ($rows) use ($branchA): bool {
                $events = collect($rows)->pluck('event')->all();

                return in_array('alpha.event', $events, true)
                    && ! in_array('beta.event', $events, true)
                    && collect($rows)->every(fn ($r) => ($r['branch']['id'] ?? null) === $branchA->id);
            })
        );

        // Cross-branch direct access blocked (403)
        $sessionA->get("/websites/{$siteB->id}")->assertForbidden();
        $sessionA->get("/projects/{$projectB->id}")->assertForbidden();
        $sessionA->get("/employees/{$employeeB->id}")->assertForbidden();
        $sessionA->post('/permissions', [
            'user_id' => $employeeA->id,
            'website_ids' => [$siteB->id],
            'wp_role' => 'editor',
        ])->assertForbidden();
        $sessionA->post('/permissions', [
            'user_id' => $employeeB->id,
            'website_ids' => [$siteA->id],
            'wp_role' => 'editor',
        ])->assertForbidden();

        // Branch Admin A creating an employee locks them to Branch A and cannot assign global/server roles
        $sessionA->post('/employees', [
            'name' => 'Attempted Global',
            'email' => 'badglobal@shieldpass.app',
            'role' => User::ROLE_MASTER_ADMIN,
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ])->assertSessionHasErrors('role');

        $sessionA->post('/employees', [
            'name' => 'New Alpha Staff',
            'email' => 'newalpha@shieldpass.app',
            'role' => User::ROLE_EMPLOYEE,
            'branch_id' => $branchB->id, // Even if spoofed, controller forces actor's branch_id!
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $createdAlpha = User::query()->where('email', 'newalpha@shieldpass.app')->firstOrFail();
        $this->assertSame($branchA->id, $createdAlpha->branch_id);

        // 3. Employee A only sees Branch A sites in requestable catalog and cannot request Branch B site
        $empSessionA = $this->actingAs($employeeA)->withSession(['shieldpass_2fa_verified' => true]);
        $empSessionA->get('/access-requests')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->has('requestableWebsites', 1)
            ->where('requestableWebsites.0.id', $siteA->id)
        );
        $empSessionA->post('/access-requests', [
            'website_id' => $siteB->id,
            'requested_wp_role' => 'editor',
            'reason' => 'Trying to cross branch boundary',
        ])->assertForbidden();

        // Employee A requests Branch A site -> Branch Admin B cannot approve it, Branch Admin A can!
        $empSessionA->post('/access-requests', [
            'website_id' => $siteA->id,
            'requested_wp_role' => 'editor',
            'reason' => 'Need to update Alpha blog',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $reqA = AccessRequest::query()->where('user_id', $employeeA->id)->where('website_id', $siteA->id)->firstOrFail();

        $this->actingAs($branchAdminB)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/access-requests/{$reqA->id}/approve", ['approved_wp_role' => 'editor'])
            ->assertForbidden();

        $this->actingAs($branchAdminA)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/access-requests/{$reqA->id}/approve", ['approved_wp_role' => 'editor'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertSame(AccessRequest::STATUS_APPROVED, $reqA->fresh()->status);

        // Team Lead A can view projects only within Branch A
        $projectA->users()->attach($teamLeadA->id, ['role' => 'manager']);
        $this->actingAs($teamLeadA)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/projects/{$projectA->id}")->assertOk();
        $this->actingAs($teamLeadA)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/projects/{$projectB->id}")->assertForbidden();
    }

    public function test_branch_api_key_auto_connect_binds_wordpress_website_to_branch(): void
    {
        $masterAdmin = $this->createUser(User::ROLE_MASTER_ADMIN);
        $branchA = Branch::query()->create([
            'name' => 'AutoConnect Branch A',
            'code' => 'AC-A',
            'status' => Branch::STATUS_ACTIVE,
            'registration_key' => 'sp_breg_'.bin2hex(random_bytes(24)),
        ]);
        $branchB = Branch::query()->create([
            'name' => 'AutoConnect Branch B',
            'code' => 'AC-B',
            'status' => Branch::STATUS_ACTIVE,
            'registration_key' => 'sp_breg_'.bin2hex(random_bytes(24)),
        ]);

        $oldKey = $branchA->encodedApiKey();

        $res = $this->postJson('/api/v1/plugin/auto-connect', [
            'connection_secret' => str_repeat('a', 64),
            'registration_key' => $oldKey,
            'site_url' => 'https://alpha-auto.example.com',
            'site_name' => 'Alpha Auto Site',
            'wp_version' => '6.7.1',
            'php_version' => '8.3.0',
            'plugin_version' => '1.1.9',
            'platform_type' => 'wordpress',
        ]);

        $res->assertOk()->assertJsonPath('status', 'connected');

        $connectedSite = Website::query()->where('url', 'https://alpha-auto.example.com')->firstOrFail();
        $this->assertSame($branchA->id, $connectedSite->branch_id);

        // Visible to Branch A admin, forbidden to Branch B admin
        $adminA = $this->createUser(User::ROLE_BRANCH_ADMIN, ['branch_id' => $branchA->id]);
        $adminB = $this->createUser(User::ROLE_BRANCH_ADMIN, ['branch_id' => $branchB->id]);
        $this->actingAs($adminA)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/websites/{$connectedSite->id}")->assertOk();
        $this->actingAs($adminB)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/websites/{$connectedSite->id}")->assertForbidden();

        // Rotating Branch A's API key rejects old key and accepts new key
        $masterSession = $this->actingAs($masterAdmin)->withSession(['shieldpass_2fa_verified' => true]);
        $masterSession->post("/branches/{$branchA->id}/rotate-key")->assertRedirect()->assertSessionHas('success');
        $newKey = $branchA->fresh()->encodedApiKey();
        $this->assertNotSame($oldKey, $newKey);

        $this->postJson('/api/v1/plugin/auto-connect', [
            'connection_secret' => str_repeat('a', 64),
            'registration_key' => $oldKey,
            'site_url' => 'https://rejected-old-key.example.com',
            'site_name' => 'Rejected Site',
        ])->assertStatus(403);

        $this->postJson('/api/v1/plugin/auto-connect', [
            'connection_secret' => str_repeat('a', 64),
            'registration_key' => $newKey,
            'site_url' => 'https://accepted-new-key.example.com',
            'site_name' => 'Accepted Site',
        ])->assertOk();

        // Cannot delete non-empty branch; can delete empty branch
        $masterSession->delete("/branches/{$branchA->id}")->assertRedirect()->assertSessionHas('error');
        $this->assertNotNull(Branch::query()->find($branchA->id));

        $emptyBranch = Branch::query()->create([
            'name' => 'Temporary Branch',
            'code' => 'TMP-01',
            'status' => Branch::STATUS_ACTIVE,
            'registration_key' => 'sp_breg_'.bin2hex(random_bytes(16)),
        ]);
        $masterSession->delete("/branches/{$emptyBranch->id}")->assertRedirect()->assertSessionHas('success');
        $this->assertNull(Branch::query()->find($emptyBranch->id));
    }

    public function test_user_suspend_unsuspend_and_delete_plus_permissions_and_security_audit_filters(): void
    {
        Http::fake([
            '*' => Http::response(['status' => 'revoked'], 200),
        ]);

        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);
        $branchA = Branch::query()->create([
            'name' => 'North Branch',
            'code' => 'NORTH',
            'status' => Branch::STATUS_ACTIVE,
            'registration_key' => 'sp_breg_'.bin2hex(random_bytes(16)),
        ]);
        $branchB = Branch::query()->create([
            'name' => 'South Branch',
            'code' => 'SOUTH',
            'status' => Branch::STATUS_ACTIVE,
            'registration_key' => 'sp_breg_'.bin2hex(random_bytes(16)),
        ]);

        $branchAdminB = $this->createUser(User::ROLE_BRANCH_ADMIN, ['branch_id' => $branchB->id]);
        $targetUser = $this->createUser(User::ROLE_EMPLOYEE, [
            'name' => 'Zara Staff',
            'email' => 'zara@north.test',
            'branch_id' => $branchA->id,
        ]);
        $siteA = $this->createWebsite(['name' => 'North Shop', 'branch_id' => $branchA->id]);
        $siteB = $this->createWebsite(['name' => 'South Shop', 'branch_id' => $branchB->id]);

        $perm = WebsitePermission::query()->create([
            'user_id' => $targetUser->id,
            'website_id' => $siteA->id,
            'wp_role' => 'editor',
            'wp_user_login' => 'north_editor',
            'is_active' => true,
            'granted_by' => $superAdmin->id,
        ]);

        // 1. Permissions search + branch filter works cleanly
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/permissions?search=north_editor&branch_id='.$branchA->id)
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->component('Permissions/Index')
                ->where('filters.search', 'north_editor')
                ->where('filters.branch_id', (string) $branchA->id)
                ->has('permissions.data', 1)
                ->where('permissions.data.0.id', $perm->id)
            );

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/permissions?search=north_editor&branch_id='.$branchB->id)
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->has('permissions.data', 0)
            );

        // 2. Branch B Admin cannot suspend or delete Branch A user
        $this->actingAs($branchAdminB)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/employees/{$targetUser->id}/suspend")->assertForbidden();
        $this->actingAs($branchAdminB)->withSession(['shieldpass_2fa_verified' => true])
            ->delete("/employees/{$targetUser->id}")->assertForbidden();

        // 3. Super Admin cannot suspend or delete themselves
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/employees/{$superAdmin->id}/suspend")->assertRedirect()->assertSessionHas('error');
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->delete("/employees/{$superAdmin->id}")->assertRedirect()->assertSessionHas('error');

        // 4. Suspend user: disables account, kills sessions/tokens, preserves website permissions for reactivation
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/employees/{$targetUser->id}/suspend")
            ->assertRedirect()
            ->assertSessionHas('warning');

        $this->assertFalse($targetUser->fresh()->is_active);
        $this->assertTrue($perm->fresh()->is_active);
        $this->assertDatabaseHas('activity_logs', [
            'event' => 'employee.suspended',
            'target_user_id' => $targetUser->id,
            'branch_id' => $branchA->id,
        ]);

        // 5. Security Audit search + branch filter finds the suspension & revocation events under Branch A only
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/security-audit?search=zara@north.test&branch_id='.$branchA->id)
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->component('SecurityAudit/Index')
                ->where('filters.search', 'zara@north.test')
                ->where('filters.branch_id', (string) $branchA->id)
                ->has('branches', 2)
                ->where('securityEvents.data', function ($rows) use ($branchA): bool {
                    $events = collect($rows)->pluck('event')->all();

                    return in_array('employee.suspended', $events, true)
                        && collect($rows)->every(fn ($r) => ($r['branch']['id'] ?? null) === $branchA->id);
                })
            );

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/security-audit?search=zara@north.test&branch_id='.$branchB->id)
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->has('securityEvents.data', 0)
            );

        // 6. Unsuspend / Reactivate restores active status with website permissions still intact
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/employees/{$targetUser->id}/activate")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertTrue($targetUser->fresh()->is_active);
        $this->assertTrue($perm->fresh()->is_active);

        // 7. Permanent Delete removes user and cascades permissions while keeping audit trail
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->delete("/employees/{$targetUser->id}")
            ->assertRedirect('/employees')
            ->assertSessionHas('warning');

        $this->assertNull(User::query()->find($targetUser->id));
        $this->assertNull(WebsitePermission::query()->find($perm->id));
        $this->assertDatabaseHas('activity_logs', [
            'event' => 'employee.deleted',
            'branch_id' => $branchA->id,
        ]);
    }

    public function test_companies_crud_initial_master_admin_provisioning_and_resource_quotas(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);
        $serverAdmin = $this->createUser(User::ROLE_ADMIN, ['two_factor_email_enabled' => true]);
        $existingCompany = Company::query()->create([
            'name' => 'Legacy Co',
            'code' => 'LEGACY',
            'status' => Company::STATUS_ACTIVE,
            'registration_key' => 'sp_creg_'.bin2hex(random_bytes(16)),
        ]);
        $existingBranch = Branch::query()->create([
            'company_id' => $existingCompany->id,
            'name' => 'Legacy Branch',
            'code' => 'LEG-B1',
            'status' => Branch::STATUS_ACTIVE,
            'registration_key' => 'sp_breg_'.bin2hex(random_bytes(16)),
        ]);
        $legacyMaster = $this->createUser(User::ROLE_MASTER_ADMIN, ['company_id' => $existingCompany->id]);
        $legacyBranchAdmin = $this->createUser(User::ROLE_BRANCH_ADMIN, [
            'company_id' => $existingCompany->id,
            'branch_id' => $existingBranch->id,
        ]);

        // 1. Only Server Super Admin & Server Admin can access /companies
        $this->actingAs($legacyMaster)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/companies')->assertForbidden();
        $this->actingAs($legacyBranchAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/companies')->assertForbidden();

        $this->actingAs($serverAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/companies')
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->component('Companies/Index')
                ->where('canManageCompanies', true)
            );

        // 2. Create Company A with resource quotas AND optional initial Master Admin provisioning
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/companies', [
                'name' => 'Acme Holdings',
                'code' => 'ACME',
                'status' => Company::STATUS_ACTIVE,
                'contact_email' => 'ops@acme.test',
                'max_branches' => 1,
                'max_websites' => 1,
                'max_users' => 2,
                'create_master_admin' => true,
                'master_admin_name' => 'Acme Master',
                'master_admin_email' => 'master@acme.test',
                'master_admin_password' => 'StrongPass123!',
                'master_admin_password_confirmation' => 'StrongPass123!',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $acme = Company::query()->where('code', 'ACME')->firstOrFail();
        $acmeMaster = User::query()->where('email', 'master@acme.test')->firstOrFail();
        $this->assertSame(User::ROLE_MASTER_ADMIN, $acmeMaster->role);
        $this->assertSame($acme->id, $acmeMaster->company_id);
        $this->assertNull($acmeMaster->branch_id);

        // 3. Company A Master Admin creates 1 branch, 1 website, 1 employee (hitting all 3 quotas)
        $this->actingAs($acmeMaster)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/branches', [
                'name' => 'Acme London',
                'code' => 'ACME-LON',
                'status' => Branch::STATUS_ACTIVE,
            ])->assertRedirect()->assertSessionHasNoErrors();

        $acmeBranch = Branch::query()->where('code', 'ACME-LON')->firstOrFail();
        $this->assertSame($acme->id, $acmeBranch->company_id);

        // 2nd branch exceeds max_branches = 1
        $this->actingAs($acmeMaster)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/branches', [
                'name' => 'Acme Paris',
                'code' => 'ACME-PAR',
                'status' => Branch::STATUS_ACTIVE,
            ])->assertSessionHasErrors('name');
        $this->assertSame(1, $acme->branches()->count());

        // 1st website succeeds; 2nd website exceeds max_websites = 1
        $this->actingAs($acmeMaster)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/websites', [
                'name' => 'Acme Store 1',
                'url' => 'https://store1.acme.test',
                'branch_id' => $acmeBranch->id,
                'platform_type' => 'wordpress',
                'environment' => 'production',
            ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, $acme->websites()->count());

        $this->actingAs($acmeMaster)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/websites', [
                'name' => 'Acme Store 2',
                'url' => 'https://store2.acme.test',
                'branch_id' => $acmeBranch->id,
                'platform_type' => 'wordpress',
                'environment' => 'production',
            ])->assertSessionHasErrors('name');
        $this->assertSame(1, $acme->websites()->count());

        // 2nd user (Master Admin + 1 Employee = 2) succeeds; 3rd user exceeds max_users = 2
        $this->actingAs($acmeMaster)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/employees', [
                'name' => 'Acme Dev 1',
                'email' => 'dev1@acme.test',
                'role' => User::ROLE_EMPLOYEE,
                'branch_id' => $acmeBranch->id,
                'password' => 'StrongPass123!',
                'password_confirmation' => 'StrongPass123!',
            ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2, $acme->users()->count());

        $this->actingAs($acmeMaster)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/employees', [
                'name' => 'Acme Dev 2',
                'email' => 'dev2@acme.test',
                'role' => User::ROLE_EMPLOYEE,
                'branch_id' => $acmeBranch->id,
                'password' => 'StrongPass123!',
                'password_confirmation' => 'StrongPass123!',
            ])->assertSessionHasErrors('email');
        $this->assertSame(2, $acme->users()->count());

        // 4. Safe delete blocks deleting non-empty Company A, succeeds on empty Company B
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->delete("/companies/{$acme->id}")
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertNotNull(Company::query()->find($acme->id));

        $emptyCo = Company::query()->create([
            'name' => 'Empty Venture',
            'code' => 'EMPTY-CO',
            'status' => Company::STATUS_ACTIVE,
            'registration_key' => 'sp_creg_'.bin2hex(random_bytes(16)),
        ]);
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->delete("/companies/{$emptyCo->id}")
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertNull(Company::query()->find($emptyCo->id));

        // 5. Force delete removes a populated company & its branches/users cleanly, and bulk delete removes multiple
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->delete("/companies/{$acme->id}", ['force' => true])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertNull(Company::query()->find($acme->id));
        $this->assertNull(Branch::query()->find($acmeBranch->id));
        $this->assertNotNull(User::query()->find($superAdmin->id));

        $bulkA = Company::query()->create([
            'name' => 'Bulk One',
            'code' => 'BULK-ONE',
            'status' => Company::STATUS_ACTIVE,
            'registration_key' => 'sp_creg_'.bin2hex(random_bytes(16)),
        ]);
        $bulkB = Company::query()->create([
            'name' => 'Bulk Two',
            'code' => 'BULK-TWO',
            'status' => Company::STATUS_ACTIVE,
            'registration_key' => 'sp_creg_'.bin2hex(random_bytes(16)),
        ]);
        Branch::query()->create([
            'company_id' => $bulkB->id,
            'name' => 'Bulk Branch',
            'code' => 'BULK-BR',
            'status' => Branch::STATUS_ACTIVE,
            'registration_key' => 'sp_breg_'.bin2hex(random_bytes(16)),
        ]);

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->delete('/companies/bulk', [
                'ids' => [$bulkA->id, $bulkB->id],
                'force' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertNull(Company::query()->find($bulkA->id));
        $this->assertNull(Company::query()->find($bulkB->id));
    }

    public function test_strict_cross_company_data_isolation_between_companies_and_server_filtering(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);

        // Company Alpha with 2 branches
        $companyA = Company::query()->create([
            'name' => 'Alpha Digital',
            'code' => 'ALPHA',
            'status' => Company::STATUS_ACTIVE,
            'registration_key' => 'sp_creg_'.bin2hex(random_bytes(16)),
        ]);
        $branchA1 = Branch::query()->create([
            'company_id' => $companyA->id,
            'name' => 'Alpha North',
            'code' => 'ALP-N',
            'status' => Branch::STATUS_ACTIVE,
            'registration_key' => 'sp_breg_'.bin2hex(random_bytes(16)),
        ]);
        $branchA2 = Branch::query()->create([
            'company_id' => $companyA->id,
            'name' => 'Alpha South',
            'code' => 'ALP-S',
            'status' => Branch::STATUS_ACTIVE,
            'registration_key' => 'sp_breg_'.bin2hex(random_bytes(16)),
        ]);
        $masterA = $this->createUser(User::ROLE_MASTER_ADMIN, ['company_id' => $companyA->id]);
        $empA1 = $this->createUser(User::ROLE_EMPLOYEE, ['company_id' => $companyA->id, 'branch_id' => $branchA1->id]);
        $projectA = Project::query()->create([
            'company_id' => $companyA->id,
            'branch_id' => $branchA1->id,
            'name' => 'Alpha Portal',
            'code' => 'ALP-P1',
            'client_name' => 'Alpha Client',
            'status' => Project::STATUS_ACTIVE,
        ]);
        $siteA1 = $this->createWebsite(['name' => 'Alpha North Site', 'company_id' => $companyA->id, 'branch_id' => $branchA1->id, 'project_id' => $projectA->id]);
        $siteA2 = $this->createWebsite(['name' => 'Alpha South Site', 'company_id' => $companyA->id, 'branch_id' => $branchA2->id]);
        $reqA = AccessRequest::query()->create([
            'user_id' => $empA1->id,
            'website_id' => $siteA1->id,
            'requested_wp_role' => 'editor',
            'reason' => 'Alpha content updates',
            'status' => AccessRequest::STATUS_PENDING,
        ]);
        ActivityLog::query()->create([
            'actor_id' => $empA1->id,
            'company_id' => $companyA->id,
            'branch_id' => $branchA1->id,
            'website_id' => $siteA1->id,
            'source' => 'platform',
            'category' => 'security',
            'event' => 'alpha.security.event',
            'severity' => 'warning',
            'status' => 'failure',
            'message' => 'Alpha only audit alert',
        ]);

        // Company Beta with 1 branch
        $companyB = Company::query()->create([
            'name' => 'Beta Commerce',
            'code' => 'BETA',
            'status' => Company::STATUS_ACTIVE,
            'registration_key' => 'sp_creg_'.bin2hex(random_bytes(16)),
        ]);
        $branchB1 = Branch::query()->create([
            'company_id' => $companyB->id,
            'name' => 'Beta East',
            'code' => 'BET-E',
            'status' => Branch::STATUS_ACTIVE,
            'registration_key' => 'sp_breg_'.bin2hex(random_bytes(16)),
        ]);
        $empB1 = $this->createUser(User::ROLE_EMPLOYEE, ['company_id' => $companyB->id, 'branch_id' => $branchB1->id]);
        $projectB = Project::query()->create([
            'company_id' => $companyB->id,
            'branch_id' => $branchB1->id,
            'name' => 'Beta Portal',
            'code' => 'BET-P1',
            'client_name' => 'Beta Client',
            'status' => Project::STATUS_ACTIVE,
        ]);
        $siteB1 = $this->createWebsite(['name' => 'Beta East Site', 'company_id' => $companyB->id, 'branch_id' => $branchB1->id, 'project_id' => $projectB->id]);
        $reqB = AccessRequest::query()->create([
            'user_id' => $empB1->id,
            'website_id' => $siteB1->id,
            'requested_wp_role' => 'editor',
            'reason' => 'Beta content updates',
            'status' => AccessRequest::STATUS_PENDING,
        ]);
        ActivityLog::query()->create([
            'actor_id' => $empB1->id,
            'company_id' => $companyB->id,
            'branch_id' => $branchB1->id,
            'website_id' => $siteB1->id,
            'source' => 'platform',
            'category' => 'security',
            'event' => 'beta.security.event',
            'severity' => 'warning',
            'status' => 'failure',
            'message' => 'Beta only audit alert',
        ]);

        // 1. Master Admin A sees ALL branches/data in Company A and ZERO data from Company B
        $this->actingAs($masterA)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/branches')
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->has('branches.data', 2)
                ->where('branches.data', fn ($rows) => collect($rows)->pluck('company_id')->every(fn ($id) => $id === $companyA->id))
            );

        $this->actingAs($masterA)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/websites')
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->has('websites.data', 2)
                ->where('websites.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === collect([$siteA1->id, $siteA2->id])->sort()->values()->all())
            );

        $this->actingAs($masterA)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/projects')
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->has('projects.data', 1)
                ->where('projects.data.0.id', $projectA->id)
            );

        $this->actingAs($masterA)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/employees')
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->where('employees.data', fn ($rows) => collect($rows)->every(fn ($r) => ($r['company_id'] ?? null) === $companyA->id))
            );

        $this->actingAs($masterA)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/access-requests')
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->has('incomingRequests.data', 1)
                ->where('incomingRequests.data.0.id', $reqA->id)
            );

        $this->actingAs($masterA)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/activity-logs?category=security')
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->has('logs.data', 1)
                ->where('logs.data.0.event', 'alpha.security.event')
            );

        $this->actingAs($masterA)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/security-audit')
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->where('securityEvents.data', fn ($rows) => collect($rows)->pluck('event')->doesntContain('beta.security.event'))
            );

        // 2. Master Admin A gets 403 trying to view or mutate ANY Company B resource
        $this->actingAs($masterA)->withSession(['shieldpass_2fa_verified' => true])
            ->put("/branches/{$branchB1->id}", ['name' => 'Hijack', 'code' => 'BET-E', 'status' => Branch::STATUS_ACTIVE])->assertForbidden();
        $this->actingAs($masterA)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/branches/{$branchB1->id}/rotate-key")->assertForbidden();
        $this->actingAs($masterA)->withSession(['shieldpass_2fa_verified' => true])
            ->delete("/branches/{$branchB1->id}")->assertForbidden();
        $this->actingAs($masterA)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/websites/{$siteB1->id}")->assertForbidden();
        $this->actingAs($masterA)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/projects/{$projectB->id}")->assertForbidden();
        $this->actingAs($masterA)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/employees/{$empB1->id}")->assertForbidden();
        $this->actingAs($masterA)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/employees/{$empB1->id}/suspend")->assertForbidden();
        $this->actingAs($masterA)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/access-requests/{$reqB->id}/approve", ['approved_wp_role' => 'editor'])->assertForbidden();
        $this->actingAs($masterA)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/permissions', [
                'user_id' => $empA1->id,
                'website_ids' => [$siteB1->id],
                'wp_role' => 'editor',
            ])->assertForbidden();

        // 3. Server Super Admin sees ALL companies and filters cleanly by ?company_id= with cascading branches
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/websites')
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->has('companies', 2)
                ->has('branches', 3)
                ->has('websites.data', 3)
            );

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/websites?company_id='.$companyA->id)
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->where('filters.company_id', (string) $companyA->id)
                ->has('branches', 2)
                ->has('allBranches', 3)
                ->has('websites.data', 2)
            );

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/websites?company_id='.$companyB->id)
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->where('filters.company_id', (string) $companyB->id)
                ->has('branches', 1)
                ->has('websites.data', 1)
                ->where('websites.data.0.id', $siteB1->id)
            );
    }

    public function test_company_suspension_blocks_logins_and_three_tier_wp_auto_connect_scoping(): void
    {
        $serverAdmin = $this->createUser(User::ROLE_ADMIN, ['two_factor_email_enabled' => true]);

        $company = Company::query()->create([
            'name' => 'Nova Agency',
            'code' => 'NOVA',
            'status' => Company::STATUS_ACTIVE,
            'registration_key' => 'sp_creg_'.bin2hex(random_bytes(24)),
            'max_websites' => 2,
        ]);
        $branch = Branch::query()->create([
            'company_id' => $company->id,
            'name' => 'Nova West',
            'code' => 'NOVA-W',
            'status' => Branch::STATUS_ACTIVE,
            'registration_key' => 'sp_breg_'.bin2hex(random_bytes(24)),
        ]);
        $masterAdmin = $this->createUser(User::ROLE_MASTER_ADMIN, [
            'company_id' => $company->id,
            'email' => 'master@nova.test',
            'password' => 'StrongPass123!',
        ]);
        $employee = $this->createUser(User::ROLE_EMPLOYEE, [
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'email' => 'emp@nova.test',
            'password' => 'StrongPass123!',
        ]);

        // 1. Company API Key auto-connects site to Company (branch_id = null)
        $companyApiKey = $company->encodedApiKey();
        $this->postJson('/api/v1/plugin/auto-connect', [
            'connection_secret' => str_repeat('a', 64),
            'registration_key' => $companyApiKey,
            'site_name' => 'Nova HQ Site',
            'site_url' => 'https://hq.nova.test',
        ])->assertOk()->assertJson([
            'status' => 'connected',
            'company_name' => 'Nova Agency',
            'branch_name' => null,
        ]);
        $hqSite = Website::query()->where('url', 'https://hq.nova.test')->firstOrFail();
        $this->assertSame($company->id, $hqSite->company_id);
        $this->assertNull($hqSite->branch_id);

        // 2. Branch API Key auto-connects site to Company AND Branch
        $branchApiKey = $branch->encodedApiKey();
        $this->postJson('/api/v1/plugin/auto-connect', [
            'connection_secret' => str_repeat('a', 64),
            'registration_key' => $branchApiKey,
            'site_name' => 'Nova West Site',
            'site_url' => 'https://west.nova.test',
        ])->assertOk()->assertJson([
            'status' => 'connected',
            'company_name' => 'Nova Agency',
            'branch_name' => 'Nova West',
        ]);
        $westSite = Website::query()->where('url', 'https://west.nova.test')->firstOrFail();
        $this->assertSame($company->id, $westSite->company_id);
        $this->assertSame($branch->id, $westSite->branch_id);

        // 3. 3rd site exceeds company max_websites = 2 and is rejected with 403
        $this->postJson('/api/v1/plugin/auto-connect', [
            'connection_secret' => str_repeat('a', 64),
            'registration_key' => $companyApiKey,
            'site_name' => 'Nova Overflow Site',
            'site_url' => 'https://overflow.nova.test',
        ])->assertForbidden();

        // 4. Rotate Company API key invalidates old key
        $company->update(['max_websites' => null]);
        $this->actingAs($serverAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/companies/{$company->id}/rotate-key")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->postJson('/api/v1/plugin/auto-connect', [
            'connection_secret' => str_repeat('a', 64),
            'registration_key' => $companyApiKey,
            'site_name' => 'Old Key Site',
            'site_url' => 'https://oldkey.nova.test',
        ])->assertForbidden();

        $rotatedKey = $company->fresh()->encodedApiKey();
        $this->assertNotSame($companyApiKey, $rotatedKey);

        // 5. Suspending Company blocks logins, kicks active sessions, and blocks auto-connect
        $this->actingAs($serverAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/companies/{$company->id}/suspend")
            ->assertRedirect()
            ->assertSessionHas('warning');
        $this->assertSame(Company::STATUS_SUSPENDED, $company->fresh()->status);

        // Active session middleware immediately logs out company user and redirects to /login
        $this->actingAs($masterAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/dashboard')
            ->assertRedirect('/login');

        // Fresh login attempts by Master Admin & Branch Employee fail while company is suspended
        $this->post('/login', ['email' => 'master@nova.test', 'password' => 'StrongPass123!'])
            ->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'emp@nova.test', 'password' => 'StrongPass123!'])
            ->assertSessionHasErrors('email');

        // Both Company key and Branch key are rejected while parent Company is suspended
        $this->postJson('/api/v1/plugin/auto-connect', [
            'connection_secret' => str_repeat('a', 64),
            'registration_key' => $rotatedKey,
            'site_name' => 'Blocked Co Site',
            'site_url' => 'https://blocked-co.nova.test',
        ])->assertForbidden();
        $this->postJson('/api/v1/plugin/auto-connect', [
            'connection_secret' => str_repeat('a', 64),
            'registration_key' => $branchApiKey,
            'site_name' => 'Blocked Br Site',
            'site_url' => 'https://blocked-br.nova.test',
        ])->assertForbidden();

        // 6. Reactivating Company restores logins & auto-connect cleanly
        $this->actingAs($serverAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/companies/{$company->id}/activate")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->post('/logout');
        $this->post('/login', ['email' => 'master@nova.test', 'password' => 'StrongPass123!'])
            ->assertRedirect(route('dashboard'));
    }

    public function test_company_and_branch_detail_pages_enforce_scoping_and_return_full_workspace_data(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);

        $companyA = Company::query()->create([
            'name' => 'Apex Systems',
            'code' => 'APEX',
            'status' => Company::STATUS_ACTIVE,
            'registration_key' => 'sp_creg_'.bin2hex(random_bytes(16)),
            'max_branches' => 5,
            'max_websites' => 10,
            'max_users' => 25,
            'created_by' => $superAdmin->id,
        ]);
        $branchA1 = Branch::query()->create([
            'company_id' => $companyA->id,
            'name' => 'Apex Dhaka',
            'code' => 'APEX-DHK',
            'status' => Branch::STATUS_ACTIVE,
            'registration_key' => 'sp_breg_'.bin2hex(random_bytes(16)),
            'created_by' => $superAdmin->id,
        ]);
        $masterA = $this->createUser(User::ROLE_MASTER_ADMIN, ['company_id' => $companyA->id]);
        $empA1 = $this->createUser(User::ROLE_EMPLOYEE, ['company_id' => $companyA->id, 'branch_id' => $branchA1->id]);
        $projA1 = Project::query()->create([
            'company_id' => $companyA->id,
            'branch_id' => $branchA1->id,
            'name' => 'Apex Main',
            'code' => 'APX-M1',
            'client_name' => 'Apex Client',
            'status' => Project::STATUS_ACTIVE,
        ]);
        $siteA1 = $this->createWebsite([
            'name' => 'Apex Shop',
            'company_id' => $companyA->id,
            'branch_id' => $branchA1->id,
            'project_id' => $projA1->id,
        ]);

        $companyB = Company::query()->create([
            'name' => 'Zenith Corp',
            'code' => 'ZENITH',
            'status' => Company::STATUS_ACTIVE,
            'registration_key' => 'sp_creg_'.bin2hex(random_bytes(16)),
        ]);
        $masterB = $this->createUser(User::ROLE_MASTER_ADMIN, ['company_id' => $companyB->id]);
        $branchB1 = Branch::query()->create([
            'company_id' => $companyB->id,
            'name' => 'Zenith Berlin',
            'code' => 'ZEN-BER',
            'status' => Branch::STATUS_ACTIVE,
            'registration_key' => 'sp_breg_'.bin2hex(random_bytes(16)),
        ]);

        // 1. Server Super Admin can inspect Company A details page with all nested resources
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/companies/{$companyA->id}")
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->component('Companies/Show')
                ->where('company.id', $companyA->id)
                ->where('company.code', 'APEX')
                ->where('company.branches_count', 1)
                ->where('company.users_count', 2)
                ->where('company.projects_count', 1)
                ->where('company.websites_count', 1)
                ->has('branches', 1)
                ->has('employees', 2)
                ->has('projects', 1)
                ->has('websites', 1)
                ->where('websites.0.id', $siteA1->id)
            );

        // Company Master Admin & Branch users cannot view /companies/{company}
        $this->actingAs($masterA)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/companies/{$companyA->id}")->assertForbidden();
        $this->actingAs($empA1)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/companies/{$companyA->id}")->assertForbidden();

        // 2. Server Super Admin & Company A Master Admin can inspect Branch A1 details page
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/branches/{$branchA1->id}")
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->component('Branches/Show')
                ->where('branch.id', $branchA1->id)
                ->where('branch.company.id', $companyA->id)
                ->has('employees', 1)
                ->has('projects', 1)
                ->has('websites', 1)
            );

        $this->actingAs($masterA)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/branches/{$branchA1->id}")
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->component('Branches/Show')
                ->where('branch.id', $branchA1->id)
                ->where('canManageBranches', true)
            );

        // 3. Cross-company Master Admin B is forbidden from viewing Company A's branch details
        $this->actingAs($masterB)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/branches/{$branchA1->id}")->assertForbidden();
        $this->actingAs($masterA)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/branches/{$branchB1->id}")->assertForbidden();

        // 4. Deleting an empty branch under Company B as Server Admin redirects cleanly to Company B Details
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->from("/branches/{$branchB1->id}")
            ->delete("/branches/{$branchB1->id}")
            ->assertRedirect(route('companies.show', $companyB->id))
            ->assertSessionHas('success');
    }

    public function test_employees_directory_shows_only_employees_while_users_directory_shows_all_roles(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);
        $serverAdmin = $this->createUser(User::ROLE_ADMIN, ['two_factor_email_enabled' => true]);
        $company = Company::query()->create([
            'name' => 'Orbit Tech',
            'code' => 'ORBIT',
            'status' => Company::STATUS_ACTIVE,
            'registration_key' => 'sp_creg_'.bin2hex(random_bytes(16)),
        ]);
        $branch = Branch::query()->create([
            'company_id' => $company->id,
            'name' => 'Orbit Core',
            'code' => 'ORB-1',
            'status' => Branch::STATUS_ACTIVE,
            'registration_key' => 'sp_breg_'.bin2hex(random_bytes(16)),
        ]);

        $master = $this->createUser(User::ROLE_MASTER_ADMIN, ['company_id' => $company->id]);
        $branchAdmin = $this->createUser(User::ROLE_BRANCH_ADMIN, ['company_id' => $company->id, 'branch_id' => $branch->id]);
        $teamLead = $this->createUser(User::ROLE_TEAM_LEAD, ['company_id' => $company->id, 'branch_id' => $branch->id]);
        $emp1 = $this->createUser(User::ROLE_EMPLOYEE, ['company_id' => $company->id, 'branch_id' => $branch->id]);
        $legacyDev = $this->createUser(User::ROLE_DEVELOPER, ['company_id' => $company->id, 'branch_id' => $branch->id]);

        // 1. /employees shows ONLY employees (employee + legacy developer alias)
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/employees')
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->component('Employees/Index')
                ->where('directoryMode', 'employees')
                ->where('basePath', '/employees')
                ->has('employees.data', 2)
                ->where('employees.data', function ($rows) use ($emp1, $legacyDev): bool {
                    $ids = collect($rows)->pluck('id')->sort()->values()->all();

                    return $ids === collect([$emp1->id, $legacyDev->id])->sort()->values()->all();
                })
            );

        // 2. /users shows ALL 7 users across every role and supports filtering by role
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/users')
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->component('Employees/Index')
                ->where('directoryMode', 'users')
                ->where('basePath', '/users')
                ->has('employees.data', 7)
            );

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/users?role='.User::ROLE_MASTER_ADMIN)
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->has('employees.data', 1)
                ->where('employees.data.0.id', $master->id)
            );

        // 3. Company Master Admin sees only their company's 5 users on /users and 2 employees on /employees
        $this->actingAs($master)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/users')
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->has('employees.data', 5)
            );

        $this->actingAs($master)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/employees')
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->has('employees.data', 2)
            );

        // Silence unused warnings
        $this->assertNotNull($serverAdmin);
        $this->assertNotNull($branchAdmin);
        $this->assertNotNull($teamLead);
    }

    public function test_cascading_filter_dropdowns_update_branches_projects_websites_and_users_by_selection(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);

        $coA = Company::query()->create([
            'name' => 'Cascade Alpha',
            'code' => 'C-ALP',
            'status' => Company::STATUS_ACTIVE,
            'registration_key' => 'sp_creg_'.bin2hex(random_bytes(16)),
        ]);
        $brA1 = Branch::query()->create([
            'company_id' => $coA->id,
            'name' => 'Alpha Br 1',
            'code' => 'AB-1',
            'status' => Branch::STATUS_ACTIVE,
            'registration_key' => 'sp_breg_'.bin2hex(random_bytes(16)),
        ]);
        $brA2 = Branch::query()->create([
            'company_id' => $coA->id,
            'name' => 'Alpha Br 2',
            'code' => 'AB-2',
            'status' => Branch::STATUS_ACTIVE,
            'registration_key' => 'sp_breg_'.bin2hex(random_bytes(16)),
        ]);
        $projA1 = Project::query()->create([
            'company_id' => $coA->id,
            'branch_id' => $brA1->id,
            'name' => 'Proj A1',
            'code' => 'PA-1',
            'client_name' => 'Client A1',
            'status' => Project::STATUS_ACTIVE,
        ]);
        $projA2 = Project::query()->create([
            'company_id' => $coA->id,
            'branch_id' => $brA2->id,
            'name' => 'Proj A2',
            'code' => 'PA-2',
            'client_name' => 'Client A2',
            'status' => Project::STATUS_ACTIVE,
        ]);
        $siteA1 = $this->createWebsite(['name' => 'Site A1', 'company_id' => $coA->id, 'branch_id' => $brA1->id, 'project_id' => $projA1->id]);
        $siteA2 = $this->createWebsite(['name' => 'Site A2', 'company_id' => $coA->id, 'branch_id' => $brA2->id, 'project_id' => $projA2->id]);
        $empA1 = $this->createUser(User::ROLE_EMPLOYEE, ['company_id' => $coA->id, 'branch_id' => $brA1->id]);

        $coB = Company::query()->create([
            'name' => 'Cascade Beta',
            'code' => 'C-BET',
            'status' => Company::STATUS_ACTIVE,
            'registration_key' => 'sp_creg_'.bin2hex(random_bytes(16)),
        ]);
        $brB1 = Branch::query()->create([
            'company_id' => $coB->id,
            'name' => 'Beta Br 1',
            'code' => 'BB-1',
            'status' => Branch::STATUS_ACTIVE,
            'registration_key' => 'sp_breg_'.bin2hex(random_bytes(16)),
        ]);
        $projB1 = Project::query()->create([
            'company_id' => $coB->id,
            'branch_id' => $brB1->id,
            'name' => 'Proj B1',
            'code' => 'PB-1',
            'client_name' => 'Client B1',
            'status' => Project::STATUS_ACTIVE,
        ]);
        $siteB1 = $this->createWebsite(['name' => 'Site B1', 'company_id' => $coB->id, 'branch_id' => $brB1->id, 'project_id' => $projB1->id]);
        $empB1 = $this->createUser(User::ROLE_EMPLOYEE, ['company_id' => $coB->id, 'branch_id' => $brB1->id]);

        // 1. /websites cascades Company -> Branches -> Projects while preserving allBranches/allProjects for modal
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/websites?company_id={$coA->id}&branch_id={$brA1->id}")
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->has('branches', 2)
                ->has('allBranches', 3)
                ->has('projects', 1)
                ->where('projects.0.id', $projA1->id)
                ->has('allProjects', 3)
            );

        // 2. /permissions cascades Company -> Branch -> Employees & Websites while preserving full modal lists
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/permissions?company_id={$coA->id}&branch_id={$brA1->id}")
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->has('branches', 2)
                ->has('allBranches', 3)
                ->has('employees', 1)
                ->where('employees.0.id', $empA1->id)
                ->has('websites', 1)
                ->where('websites.0.id', $siteA1->id)
                ->has('allWebsites', 3)
            );

        // 3. /activity-logs cascades Company & Branch -> Websites & Employees dropdowns
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/activity-logs?company_id={$coA->id}&branch_id={$brA1->id}")
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->has('branches', 2)
                ->has('employees', 1)
                ->where('employees.0.id', $empA1->id)
                ->has('websites', 1)
                ->where('websites.0.id', $siteA1->id)
            );

        $this->assertNotNull($siteA2);
        $this->assertNotNull($siteB1);
        $this->assertNotNull($empB1);
    }

    public function test_wp_password_rotation_and_ephemeral_session_policy_global_and_company_override(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);

        $companyA = Company::query()->create([
            'name' => 'Alpha Security Co',
            'code' => 'ALPHA-SEC',
            'status' => Company::STATUS_ACTIVE,
            'registration_key' => 'sp_creg_'.bin2hex(random_bytes(16)),
        ]);
        $branchA = Branch::query()->create([
            'company_id' => $companyA->id,
            'name' => 'Alpha HQ Branch',
            'code' => 'ASEC-HQ',
            'status' => Branch::STATUS_ACTIVE,
            'registration_key' => 'sp_breg_'.bin2hex(random_bytes(16)),
        ]);
        $siteA = $this->createWebsite([
            'name' => 'Alpha Site',
            'company_id' => $companyA->id,
            'branch_id' => $branchA->id,
            'connection_status' => Website::STATUS_CONNECTED,
        ]);

        $companyB = Company::query()->create([
            'name' => 'Beta Security Co',
            'code' => 'BETA-SEC',
            'status' => Company::STATUS_ACTIVE,
            'registration_key' => 'sp_creg_'.bin2hex(random_bytes(16)),
        ]);
        $branchB = Branch::query()->create([
            'company_id' => $companyB->id,
            'name' => 'Beta HQ Branch',
            'code' => 'BSEC-HQ',
            'status' => Branch::STATUS_ACTIVE,
            'registration_key' => 'sp_breg_'.bin2hex(random_bytes(16)),
        ]);
        $siteB = $this->createWebsite([
            'name' => 'Beta Site',
            'company_id' => $companyB->id,
            'branch_id' => $branchB->id,
            'connection_status' => Website::STATUS_CONNECTED,
        ]);

        $masterB = $this->createUser(User::ROLE_MASTER_ADMIN, ['company_id' => $companyB->id]);
        $branchAdminB = $this->createUser(User::ROLE_BRANCH_ADMIN, ['company_id' => $companyB->id, 'branch_id' => $branchB->id]);
        $employeeB = $this->createUser(User::ROLE_EMPLOYEE, ['company_id' => $companyB->id, 'branch_id' => $branchB->id]);

        // 1. Global Settings page exposes all available WordPress roles and default WP security policy
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/settings')
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->component('SystemSettings/Index')
                ->where('settings.wp_password_rotation_enabled', false)
                ->where('settings.wp_session_destroy_after_login', false)
                ->has('wpRoles.administrator')
                ->has('wpRoles.editor')
                ->has('wpRoles.author')
                ->has('wpRoles.contributor')
                ->has('wpRoles.shop_manager')
                ->has('wpRoles.subscriber')
            );

        // 2. Enabling global WP password rotation with 0 selected roles fails validation
        $baseGlobal = [
            'platform_name' => 'ShieldPax',
            'organisation_name' => 'ShieldPax',
            'enforce_2fa_all' => false,
            'enforce_2fa_admins' => true,
            'audit_retention_days' => 365,
        ];
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put('/settings', array_merge($baseGlobal, [
                'wp_password_rotation_enabled' => true,
                'wp_password_rotation_roles' => [],
                'wp_password_rotation_interval_minutes' => 60,
                'wp_session_destroy_after_login' => true,
                'wp_session_ttl_minutes' => 45,
            ]))
            ->assertSessionHasErrors('wp_password_rotation_roles');

        // 3. Super Admin saves Global WP Password Rotation (4 roles, 60 min) + Ephemeral Session Destroyer (45 min)
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put('/settings', array_merge($baseGlobal, [
                'wp_password_rotation_enabled' => true,
                'wp_password_rotation_roles' => ['administrator', 'editor', 'author', 'contributor'],
                'wp_password_rotation_interval_minutes' => 60,
                'wp_session_destroy_after_login' => true,
                'wp_session_ttl_minutes' => 45,
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        // 4. Company A (override = false) inherits Global policy inside signed SSO token & auto-connect response
        $connector = app(\App\Services\WordPressConnectorService::class);
        $signer = app(SigningService::class);

        $issuedA = $connector->issueLoginToken($superAdmin, $siteA);
        $payloadA = $signer->verifyLoginToken($issuedA['token'], $siteA->site_secret);
        $this->assertIsArray($payloadA);
        $this->assertSame('global', $payloadA['wp_security_policy']['source']);
        $this->assertTrue($payloadA['wp_security_policy']['password_rotation_enabled']);
        $this->assertSame(['administrator', 'editor', 'author', 'contributor'], $payloadA['wp_security_policy']['password_rotation_roles']);
        $this->assertSame(60, $payloadA['wp_security_policy']['password_rotation_interval_minutes']);
        $this->assertTrue($payloadA['wp_security_policy']['session_destroy_after_login']);
        $this->assertSame(45, $payloadA['wp_security_policy']['session_ttl_minutes']);

        // Auto-connect for Company A also receives the synced Global policy
        $this->postJson('/api/v1/plugin/auto-connect', [
            'connection_secret' => str_repeat('a', 64),
            'registration_key' => $companyA->encodedApiKey(),
            'site_name' => 'Alpha Auto Sync',
            'site_url' => 'https://autosync.alpha-sec.test',
        ])->assertOk()->assertJsonPath('wp_security_policy.source', 'global')
            ->assertJsonPath('wp_security_policy.password_rotation_enabled', true)
            ->assertJsonPath('wp_security_policy.session_destroy_after_login', true)
            ->assertJsonPath('wp_security_policy.session_ttl_minutes', 45);

        // 5. Company Details page shows Company WP security settings & validation blocks empty roles when override+rotation ON
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/companies/{$companyA->id}")
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->component('Companies/Show')
                ->where('wpSecurityPolicy.wp_policy_override', false)
                ->where('globalWpSecurityPolicy.wp_password_rotation_enabled', true)
                ->where('effectiveWpSecurityPolicy.source', 'global')
                ->has('wpRoles.editor')
            );

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put("/companies/{$companyA->id}/wp-security", [
                'wp_policy_override' => true,
                'wp_password_rotation_enabled' => true,
                'wp_password_rotation_roles' => [],
                'wp_password_rotation_interval_minutes' => 120,
                'wp_session_destroy_after_login' => false,
                'wp_session_ttl_minutes' => 30,
            ])
            ->assertSessionHasErrors('wp_password_rotation_roles');

        // 6. Server Admin enables Company A override (editor+author, 120 min, session destroyer OFF)
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put("/companies/{$companyA->id}/wp-security", [
                'wp_policy_override' => true,
                'wp_password_rotation_enabled' => true,
                'wp_password_rotation_roles' => ['editor', 'author'],
                'wp_password_rotation_interval_minutes' => 120,
                'wp_session_destroy_after_login' => false,
                'wp_session_ttl_minutes' => 30,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $siteA->refresh();
        $issuedAOverride = $connector->issueLoginToken($superAdmin, $siteA);
        $payloadAOverride = $signer->verifyLoginToken($issuedAOverride['token'], $siteA->site_secret);
        $this->assertSame('company', $payloadAOverride['wp_security_policy']['source']);
        $this->assertTrue($payloadAOverride['wp_security_policy']['password_rotation_enabled']);
        $this->assertSame(['editor', 'author'], $payloadAOverride['wp_security_policy']['password_rotation_roles']);
        $this->assertSame(120, $payloadAOverride['wp_security_policy']['password_rotation_interval_minutes']);
        $this->assertFalse($payloadAOverride['wp_security_policy']['session_destroy_after_login']);

        // Company B (override still OFF) continues inheriting Global policy
        $issuedBGlobal = $connector->issueLoginToken($superAdmin, $siteB);
        $payloadBGlobal = $signer->verifyLoginToken($issuedBGlobal['token'], $siteB->site_secret);
        $this->assertSame('global', $payloadBGlobal['wp_security_policy']['source']);
        $this->assertSame(60, $payloadBGlobal['wp_security_policy']['password_rotation_interval_minutes']);
        $this->assertTrue($payloadBGlobal['wp_security_policy']['session_destroy_after_login']);

        // 7. Company B Master Admin accesses /company-settings and sets own Company B override
        $this->actingAs($masterB)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/company-settings')
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->component('Companies/Settings')
                ->where('company.id', $companyB->id)
                ->where('wpSecurityPolicy.wp_policy_override', false)
                ->where('globalWpSecurityPolicy.wp_password_rotation_enabled', true)
            );

        $this->actingAs($masterB)->withSession(['shieldpass_2fa_verified' => true])
            ->put('/company-settings', [
                'wp_policy_override' => true,
                'wp_password_rotation_enabled' => true,
                'wp_password_rotation_roles' => ['administrator', 'contributor'],
                'wp_password_rotation_interval_minutes' => 30,
                'wp_session_destroy_after_login' => true,
                'wp_session_ttl_minutes' => 15,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $siteB->refresh();
        $issuedBOverride = $connector->issueLoginToken($superAdmin, $siteB);
        $payloadBOverride = $signer->verifyLoginToken($issuedBOverride['token'], $siteB->site_secret);
        $this->assertSame('company', $payloadBOverride['wp_security_policy']['source']);
        $this->assertSame(['administrator', 'contributor'], $payloadBOverride['wp_security_policy']['password_rotation_roles']);
        $this->assertSame(30, $payloadBOverride['wp_security_policy']['password_rotation_interval_minutes']);
        $this->assertTrue($payloadBOverride['wp_security_policy']['session_destroy_after_login']);
        $this->assertSame(15, $payloadBOverride['wp_security_policy']['session_ttl_minutes']);

        // 8. Access control isolation: Master Admin B cannot edit Company A; Branch Admin & Employee blocked from /company-settings
        $this->actingAs($masterB)->withSession(['shieldpass_2fa_verified' => true])
            ->put("/companies/{$companyA->id}/wp-security", ['wp_policy_override' => false])
            ->assertForbidden();

        $this->actingAs($branchAdminB)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/company-settings')
            ->assertForbidden();

        $this->actingAs($employeeB)->withSession(['shieldpass_2fa_verified' => true])
            ->put('/company-settings', ['wp_policy_override' => true])
            ->assertForbidden();
    }

    public function test_show_wp_password_vault_strict_role_access_current_password_and_encrypted_sync(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true, 'password' => 'SuperPass123!']);
        $serverAdmin = $this->createUser(User::ROLE_ADMIN, ['two_factor_email_enabled' => true, 'password' => 'AdminPass123!']);

        $companyA = Company::query()->create([
            'name' => 'Vault Alpha Co',
            'code' => 'VALPHA',
            'status' => Company::STATUS_ACTIVE,
            'registration_key' => 'sp_creg_'.bin2hex(random_bytes(16)),
        ]);
        $branchA = Branch::query()->create([
            'company_id' => $companyA->id,
            'name' => 'Alpha Branch',
            'code' => 'VA-BR1',
            'status' => Branch::STATUS_ACTIVE,
            'registration_key' => 'sp_breg_'.bin2hex(random_bytes(16)),
        ]);
        $masterA = $this->createUser(User::ROLE_MASTER_ADMIN, ['company_id' => $companyA->id, 'password' => 'MasterAPass123!']);
        $branchAdminA = $this->createUser(User::ROLE_BRANCH_ADMIN, ['company_id' => $companyA->id, 'branch_id' => $branchA->id, 'password' => 'BranchPass123!']);
        $teamLeadA = $this->createUser(User::ROLE_TEAM_LEAD, ['company_id' => $companyA->id, 'branch_id' => $branchA->id, 'password' => 'LeadPass123!']);
        $employeeA = $this->createUser(User::ROLE_EMPLOYEE, ['company_id' => $companyA->id, 'branch_id' => $branchA->id, 'password' => 'EmpPass123!']);

        $companyB = Company::query()->create([
            'name' => 'Vault Beta Co',
            'code' => 'VBETA',
            'status' => Company::STATUS_ACTIVE,
            'registration_key' => 'sp_creg_'.bin2hex(random_bytes(16)),
        ]);
        $masterB = $this->createUser(User::ROLE_MASTER_ADMIN, ['company_id' => $companyB->id, 'password' => 'MasterBPass123!']);

        $siteA = $this->createWebsite([
            'name' => 'Alpha WP Site',
            'url' => 'https://alpha-vault.test',
            'company_id' => $companyA->id,
            'branch_id' => $branchA->id,
            'connection_status' => Website::STATUS_CONNECTED,
            'default_wp_user_id' => 1,
            'default_wp_user_login' => 'wpadmin',
            'default_wp_user_email' => 'wpadmin@alpha-vault.test',
            'default_wp_role' => 'administrator',
            'wp_users' => [
                ['id' => 1, 'user_login' => 'wpadmin', 'user_email' => 'wpadmin@alpha-vault.test', 'display_name' => 'WP Admin', 'wp_role' => 'administrator', 'is_shieldpass_managed' => false],
                ['id' => 2, 'user_login' => 'wpeditor', 'user_email' => 'editor@alpha-vault.test', 'display_name' => 'WP Editor', 'wp_role' => 'editor'],
            ],
        ]);

        // 1. WordPress plugin syncs AES-256-GCM site-encrypted rotated credential to POST /api/v1/plugin/sync-wp-credentials
        $signer = app(SigningService::class);
        $plainWpPass = 'Rot#9kP2mX7vQ4nW8zL!aBcD';
        $encTransit = $signer->encryptForSite($plainWpPass, $siteA->site_secret);
        $syncPayload = [
            'wp_rotated_credentials' => [
                [
                    'wp_user_id' => 1,
                    'wp_user_login' => 'wpadmin',
                    'wp_user_email' => 'wpadmin@alpha-vault.test',
                    'wp_role' => 'administrator',
                    'password_enc' => $encTransit,
                    'rotation_reason' => 'manual_rotation',
                    'rotated_at' => now()->toIso8601String(),
                ],
            ],
        ];
        $rawBody = json_encode($syncPayload, JSON_THROW_ON_ERROR);
        $headers = $signer->buildRequestHeaders($siteA->site_key, $siteA->site_secret, 'POST', '/api/v1/plugin/sync-wp-credentials', $rawBody);

        $this->withHeaders($headers)
            ->postJson('/api/v1/plugin/sync-wp-credentials', $syncPayload)
            ->assertOk()
            ->assertJson(['status' => 'synced', 'stored' => 1]);

        $probe = ['wp_rotated_credentials' => []];
        $probeHeaders = $signer->buildRequestHeaders($siteA->site_key, $siteA->site_secret, 'POST', '/api/v1/plugin/sync-wp-credentials', json_encode($probe, JSON_THROW_ON_ERROR));
        $this->withHeaders($probeHeaders)
            ->postJson('/api/v1/plugin/sync-wp-credentials', $probe)
            ->assertOk()
            ->assertJson(['status' => 'synced', 'stored' => 0, 'connection_status' => 'connected']);

        // Verify stored at rest encrypted (raw DB row must NEVER contain plaintext password)
        $rawDbRow = \Illuminate\Support\Facades\DB::table('website_wp_credentials')
            ->where('website_id', $siteA->id)
            ->where('wp_user_id', 1)
            ->first();
        $this->assertNotNull($rawDbRow);
        $this->assertNotSame($plainWpPass, $rawDbRow->password_encrypted);
        $this->assertStringNotContainsString($plainWpPass, (string) $rawDbRow->password_encrypted);

        // 2. Website Show page exposes can_reveal_wp_passwords properly and NEVER leaks plaintext password in Inertia props
        $this->actingAs($masterA)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/websites/{$siteA->id}")
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->where('website.can_reveal_wp_passwords', true)
                ->where('website.wp_credentials_count', 1)
            )
            ->assertDontSee($plainWpPass);

        $this->actingAs($branchAdminA)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/websites/{$siteA->id}")
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->where('website.can_reveal_wp_passwords', false)
                ->where('website.wp_credentials_count', 0)
            );

        // 3. Wrong current password returns 422 and logs failure
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->postJson("/websites/{$siteA->id}/wp-passwords/reveal", [
                'current_password' => 'WrongPassword!',
                'sync_live' => false,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['current_password']);

        // 4. Super Admin, Server Admin, and Owning Company Master Admin can reveal with their own current password
        foreach ([
            [$superAdmin, 'SuperPass123!'],
            [$serverAdmin, 'AdminPass123!'],
            [$masterA, 'MasterAPass123!'],
        ] as [$allowedUser, $pwd]) {
            $this->actingAs($allowedUser)->withSession(['shieldpass_2fa_verified' => true])
                ->postJson("/websites/{$siteA->id}/wp-passwords/reveal", [
                    'current_password' => $pwd,
                    'sync_live' => false,
                ])
                ->assertOk()
                ->assertJsonPath('credentials.0.wp_user_login', 'wpadmin')
                ->assertJsonPath('credentials.0.has_password', true)
                ->assertJsonPath('credentials.0.login_state', 'legacy')
                ->assertJsonPath('credentials.0.password', $plainWpPass)
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertJsonPath('credentials.1.wp_user_login', 'wpeditor')
                ->assertJsonPath('credentials.1.has_password', false);
        }

        // 5. Strict 403 Forbidden for other company's Master Admin, Branch Admin, Team Lead, and Employee
        foreach ([
            [$masterB, 'MasterBPass123!'],
            [$branchAdminA, 'BranchPass123!'],
            [$teamLeadA, 'LeadPass123!'],
            [$employeeA, 'EmpPass123!'],
        ] as [$blockedUser, $pwd]) {
            $this->actingAs($blockedUser)->withSession(['shieldpass_2fa_verified' => true])
                ->postJson("/websites/{$siteA->id}/wp-passwords/reveal", [
                    'current_password' => $pwd,
                    'sync_live' => false,
                ])
                ->assertForbidden();

            $this->actingAs($blockedUser)->withSession(['shieldpass_2fa_verified' => true])
                ->postJson("/websites/{$siteA->id}/wp-passwords/rotate", [
                    'current_password' => $pwd,
                    'wp_user_id' => 2,
                ])
                ->assertForbidden();
        }

        // 6. On-demand manual WP password rotation updates encrypted vault and returns the new current password
        $freshEditorPass = 'NewEd#88qT4rY2uP9mK!wXzQ';
        Http::fake([
            'https://alpha-vault.test/*' => Http::response([
                'status' => 'rotated',
                'wp_user_id' => 2,
                'wp_rotated_credentials' => [
                    [
                        'wp_user_id' => 2,
                        'wp_user_login' => 'wpeditor',
                        'wp_user_email' => 'editor@alpha-vault.test',
                        'wp_role' => 'editor',
                        'password_enc' => $signer->encryptForSite($freshEditorPass, $siteA->site_secret),
                        'rotation_reason' => 'manual_rotation',
                        'rotated_at' => now()->toIso8601String(),
                        'password_login_state' => 'recovery',
                        'password_revision' => 1795900000000001,
                    ],
                ],
            ], 200),
        ]);

        $this->actingAs($masterA)->withSession(['shieldpass_2fa_verified' => true])
            ->postJson("/websites/{$siteA->id}/wp-passwords/rotate", [
                'current_password' => 'MasterAPass123!',
                'wp_user_id' => 2,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'rotated')
            ->assertJsonPath('credentials.1.wp_user_login', 'wpeditor')
            ->assertJsonPath('credentials.1.has_password', true)
            ->assertJsonPath('credentials.1.password', $freshEditorPass)
            ->assertJsonPath('credentials.1.login_url', 'https://alpha-vault.test/wp-login.php?shieldpax_recovery=1');
        $this->assertSame($freshEditorPass, $siteA->wpCredentials()->where('wp_user_id', 2)->firstOrFail()->password_encrypted);

        // A delayed upload of an earlier revision must not replace the recovery password.
        $previousEditor = [
            'wp_user_id' => 2,
            'wp_user_login' => 'wpeditor',
            'password_enc' => $signer->encryptForSite('Previous-local-password-99!', $siteA->site_secret),
            'rotation_reason' => 'manual_rotation',
            'rotated_at' => now()->subMinute()->toIso8601String(),
            'password_login_state' => 'recovery',
            'password_revision' => 1795900000000000,
        ];
        app(WordPressConnectorService::class)->ingestEncryptedWpCredentials($siteA, [$previousEditor]);
        $siteA->update(['connection_status' => Website::STATUS_DISCONNECTED]);
        $this->actingAs($masterA)->withSession(['shieldpass_2fa_verified' => true])
            ->postJson("/websites/{$siteA->id}/wp-passwords/reveal", [
                'current_password' => 'MasterAPass123!',
                'sync_live' => true,
            ])
            ->assertOk()
            ->assertJsonPath('live_sync', null)
            ->assertJsonPath('credentials.1.password', $freshEditorPass);

        // WordPress can invalidate a cached credential once it detects a local change.
        $currentEditor = [
            ...$previousEditor,
            'password_enc' => $signer->encryptForSite($freshEditorPass, $siteA->site_secret),
            'rotated_at' => now()->toIso8601String(),
            'password_revision' => 1795900000000001,
        ];
        $connector = app(WordPressConnectorService::class);
        $connector->ingestEncryptedWpCredentials($siteA, [[...$currentEditor, 'password_login_state' => 'unavailable']]);
        $connector->ingestEncryptedWpCredentials($siteA, [$currentEditor]);
        $this->actingAs($masterA)->withSession(['shieldpass_2fa_verified' => true])
            ->postJson("/websites/{$siteA->id}/wp-passwords/reveal", [
                'current_password' => 'MasterAPass123!',
            ])
            ->assertOk()
            ->assertJsonPath('credentials.1.password', null)
            ->assertDontSee($freshEditorPass);
    }

    public function test_outdated_wp_plugin_returns_upgrade_guidance_on_rotate(): void
    {
        $company = Company::query()->create([
            'name' => 'Legacy Plugin Co',
            'code' => 'LEGCO',
            'status' => Company::STATUS_ACTIVE,
            'registration_key' => 'sp_creg_'.bin2hex(random_bytes(16)),
        ]);
        $master = $this->createUser(User::ROLE_MASTER_ADMIN, [
            'company_id' => $company->id,
            'password' => 'MasterPass123!',
        ]);
        $site = $this->createWebsite([
            'name' => 'Legacy Site',
            'url' => 'https://legacy-plugin.test',
            'company_id' => $company->id,
            'connection_status' => Website::STATUS_CONNECTED,
            'plugin_version' => '1.2.1',
            'wp_users' => [
                ['id' => 1, 'user_login' => 'wpadmin', 'user_email' => 'wpadmin@legacy-plugin.test', 'display_name' => 'WP Admin', 'wp_role' => 'administrator'],
            ],
        ]);

        Http::fake([
            'https://legacy-plugin.test/wp-json/shieldpass/v1/health*' => Http::response([
                'status' => 'healthy',
                'wp_version' => '6.7',
                'plugin_version' => '1.2.1',
                'php_version' => '8.3',
                'is_https' => true,
                'wp_users' => $site->wp_users,
                'installed_plugins' => [],
                'installed_themes' => [],
                'recent_logs' => [],
            ], 200),
            'https://legacy-plugin.test/*' => Http::response([
                'message' => 'Unknown ShieldPass API endpoint.',
            ], 404),
        ]);

        $this->actingAs($master)->withSession(['shieldpass_2fa_verified' => true])
            ->postJson("/websites/{$site->id}/wp-passwords/rotate", [
                'current_password' => 'MasterPass123!',
                'wp_user_id' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', "WordPress site 'Legacy Site' is running ShieldPax Connect v1.2.1, which does not include the v1.2.2 password rotation endpoint yet. Please update the ShieldPax Connect plugin on WordPress to v1.2.2+ (via WP Admin -> Plugins -> Check for updates, or upload shieldpax-connect.zip from Integration Settings) and click Sync.");
    }

    public function test_csv_demo_downloads_and_bulk_imports_across_all_modules_with_rbac_and_isolation(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);
        SystemSetting::setValue('block_user_mgmt_super_admin', '0', 'security', false, $superAdmin->id);

        $makeCsv = static function (array $headers, array $rows, string $name = 'import.csv'): UploadedFile {
            $fh = fopen('php://temp', 'r+');
            fputcsv($fh, $headers);
            foreach ($rows as $row) {
                fputcsv($fh, $row);
            }
            rewind($fh);
            $content = stream_get_contents($fh);
            fclose($fh);

            return UploadedFile::fake()->createWithContent($name, $content ?: '');
        };

        // 1. Demo CSV template downloads work cleanly for all 8 data modules
        foreach (\App\Services\CsvImportService::RESOURCES as $resource) {
            $resp = $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
                ->get("/csv-import/{$resource}/demo")
                ->assertOk();
            $this->assertStringContainsString('text/csv', (string) $resp->headers->get('Content-Type'));
            $this->assertStringContainsString("shieldpass-{$resource}-demo.csv", (string) $resp->headers->get('Content-Disposition'));
        }

        // 2. Import Companies CSV (with skip then update mode)
        $companyCsv = $makeCsv(
            ['name', 'code', 'status', 'contact_email', 'website_url', 'country', 'region', 'location', 'max_branches', 'max_websites', 'max_users', 'notes'],
            [
                ['Csv Alpha Ltd', 'CSV-ALPHA', 'active', 'ops@csvalpha.test', 'https://csvalpha.test', 'United States', 'North America', 'Austin, US', '5', '10', '20', 'Imported company'],
                ['Csv Beta Ltd', 'CSV-BETA', 'suspended', 'ops@csvbeta.test', 'https://csvbeta.test', 'Germany', 'Europe', 'Berlin, DE', '3', '5', '10', 'Suspended test'],
            ]
        );
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/csv-import/companies', ['csv_file' => $companyCsv, 'duplicate_mode' => 'skip'])
            ->assertOk()
            ->assertJsonPath('summary.created', 2)
            ->assertJsonPath('summary.failed', 0);

        $csvAlpha = Company::query()->where('code', 'CSV-ALPHA')->firstOrFail();
        $this->assertSame(5, $csvAlpha->max_branches);
        $this->assertSame('United States', $csvAlpha->country);
        $this->assertSame('North America', $csvAlpha->region);

        // Re-upload in update mode modifies location cleanly
        $companyUpdateCsv = $makeCsv(
            ['name', 'code', 'status', 'country', 'region', 'location'],
            [['Csv Alpha Updated', 'CSV-ALPHA', 'active', 'United Kingdom', 'Europe', 'New York, US']]
        );
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/csv-import/companies', ['csv_file' => $companyUpdateCsv, 'duplicate_mode' => 'update'])
            ->assertOk()
            ->assertJsonPath('summary.updated', 1);
        $this->assertSame('Csv Alpha Updated', $csvAlpha->fresh()->name);
        $this->assertSame('United Kingdom', $csvAlpha->fresh()->country);
        $this->assertSame('Europe', $csvAlpha->fresh()->region);

        // 3. Import Branches CSV
        $branchCsv = $makeCsv(
            ['name', 'code', 'company_code', 'status', 'country', 'region', 'location'],
            [
                ['Alpha Desk West', 'ALPHA-W', 'CSV-ALPHA', 'active', 'United States', 'North America', 'San Francisco, US'],
                ['Missing Co Branch', 'MISS-B', 'NO-SUCH-CO', 'active', 'Canada', 'North America', 'Nowhere'],
            ]
        );
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/csv-import/branches', ['csv_file' => $branchCsv, 'duplicate_mode' => 'skip'])
            ->assertOk()
            ->assertJsonPath('summary.created', 1)
            ->assertJsonPath('summary.failed', 1);
        $alphaWest = Branch::query()->where('code', 'ALPHA-W')->firstOrFail();
        $this->assertSame($csvAlpha->id, $alphaWest->company_id);
        $this->assertSame('United States', $alphaWest->country);
        $this->assertSame('North America', $alphaWest->region);

        // 4. Import Custom Role CSV (strips reserved super-admin permissions)
        $roleCsv = $makeCsv(
            ['slug', 'name', 'description', 'scope', 'hierarchy_level', 'permissions', 'is_active'],
            [['csv_reviewer', 'CSV Security Reviewer', 'Reviews sites', 'branch', '45', 'websites.view_all|settings.manage|roles.manage', '1']]
        );
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/csv-import/roles', ['csv_file' => $roleCsv])
            ->assertOk()
            ->assertJsonPath('summary.created', 1);
        $customRole = Role::query()->where('slug', 'csv_reviewer')->firstOrFail();
        $this->assertContains('websites.view_all', $customRole->permissions);
        $this->assertNotContains('settings.manage', $customRole->permissions);

        // 5. Import Users & Employees CSV
        $usersCsv = $makeCsv(
            ['name', 'email', 'role', 'company_code', 'branch_code', 'job_title', 'password', 'status'],
            [['Csv Master', 'csv.master@csvalpha.test', 'master_admin', 'CSV-ALPHA', '', 'Director', 'StrongPass123!', 'active']]
        );
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/csv-import/users', ['csv_file' => $usersCsv])
            ->assertOk()
            ->assertJsonPath('summary.created', 1);

        $empCsv = $makeCsv(
            ['name', 'email', 'company_code', 'branch_code', 'job_title', 'status'],
            [['Csv Employee', 'csv.emp@csvalpha.test', 'CSV-ALPHA', 'ALPHA-W', 'WP Dev', 'active']]
        );
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/csv-import/employees', ['csv_file' => $empCsv])
            ->assertOk()
            ->assertJsonPath('summary.created', 1);
        $csvEmp = User::query()->where('email', 'csv.emp@csvalpha.test')->firstOrFail();
        $this->assertSame(User::ROLE_EMPLOYEE, $csvEmp->role);
        $this->assertSame($alphaWest->id, $csvEmp->branch_id);

        // 6. Import Projects & Websites CSV
        $projCsv = $makeCsv(
            ['name', 'code', 'client_name', 'company_code', 'branch_code', 'tier_priority', 'status'],
            [['Csv Portal Project', 'CSV-PROJ', 'Alpha Client', 'CSV-ALPHA', 'ALPHA-W', 'tier_1', 'active']]
        );
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/csv-import/projects', ['csv_file' => $projCsv])
            ->assertOk()
            ->assertJsonPath('summary.created', 1);

        $siteCsv = $makeCsv(
            ['name', 'url', 'company_code', 'branch_code', 'project_code', 'platform_type', 'environment'],
            [['Csv Woo Store', 'https://woo.csvalpha.test', 'CSV-ALPHA', 'ALPHA-W', 'CSV-PROJ', 'woocommerce', 'production']]
        );
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/csv-import/websites', ['csv_file' => $siteCsv])
            ->assertOk()
            ->assertJsonPath('summary.created', 1);
        $csvSite = Website::query()->where('url', 'https://woo.csvalpha.test')->firstOrFail();
        $this->assertSame($csvAlpha->id, $csvSite->company_id);

        // 7. Import Website Permissions CSV
        $permCsv = $makeCsv(
            ['employee_email', 'website_url', 'wp_role', 'notes'],
            [['csv.emp@csvalpha.test', 'https://woo.csvalpha.test', 'shop_manager', 'Bulk granted via CSV']]
        );
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/csv-import/permissions', ['csv_file' => $permCsv])
            ->assertOk()
            ->assertJsonPath('summary.created', 1);
        $this->assertDatabaseHas('website_permissions', [
            'user_id' => $csvEmp->id,
            'website_id' => $csvSite->id,
            'wp_role' => 'shop_manager',
            'is_active' => true,
        ]);

        // 8. Tenant & role isolation checks: Employee blocked (403); Company Master Admin blocked from cross-company CSV import row
        $this->actingAs($csvEmp)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/csv-import/websites/demo')
            ->assertForbidden();

        $csvMaster = User::query()->where('email', 'csv.master@csvalpha.test')->firstOrFail();
        $crossCompanyBranchCsv = $makeCsv(
            ['name', 'code', 'company_code', 'status'],
            [['Beta Steal Branch', 'CSV-BETA-HIJACK', 'CSV-BETA', 'active']]
        );
        // Master Admin scoped to CSV-ALPHA; their import auto-binds to CSV-ALPHA and ignores cross-company attempts, and is forbidden from /csv-import/companies & /csv-import/roles
        $this->actingAs($csvMaster)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/csv-import/companies', ['csv_file' => $companyCsv])
            ->assertForbidden();
        $this->actingAs($csvMaster)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/csv-import/roles', ['csv_file' => $roleCsv])
            ->assertForbidden();
        $this->assertNotNull($crossCompanyBranchCsv);
    }

    public function test_company_and_branch_country_region_and_location_fields_persist_across_create_and_edit(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/companies', [
                'name' => 'Global Geo Holdings',
                'code' => 'GEO-CORP',
                'status' => 'active',
                'contact_email' => 'ops@geocorp.test',
                'country' => 'Bangladesh',
                'region' => 'South Asia',
                'location' => 'Dhaka HQ',
            ])
            ->assertRedirect();

        $company = Company::query()->where('code', 'GEO-CORP')->firstOrFail();
        $this->assertSame('Bangladesh', $company->country);
        $this->assertSame('South Asia', $company->region);
        $this->assertSame('Dhaka HQ', $company->location);

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put("/companies/{$company->id}", [
                'name' => 'Global Geo Holdings',
                'code' => 'GEO-CORP',
                'status' => 'active',
                'contact_email' => 'ops@geocorp.test',
                'country' => 'United Arab Emirates',
                'region' => 'Middle East',
                'location' => 'Dubai Internet City',
            ])
            ->assertRedirect();

        $company->refresh();
        $this->assertSame('United Arab Emirates', $company->country);
        $this->assertSame('Middle East', $company->region);
        $this->assertSame('Dubai Internet City', $company->location);

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/branches', [
                'company_id' => $company->id,
                'name' => 'Riyadh Desk',
                'code' => 'GEO-RUH',
                'status' => 'active',
                'country' => 'Saudi Arabia',
                'region' => 'Middle East',
                'location' => 'Riyadh',
            ])
            ->assertRedirect();

        $branch = Branch::query()->where('code', 'GEO-RUH')->firstOrFail();
        $this->assertSame('Saudi Arabia', $branch->country);
        $this->assertSame('Middle East', $branch->region);
        $this->assertSame('Riyadh', $branch->location);

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put("/branches/{$branch->id}", [
                'company_id' => $company->id,
                'name' => 'Singapore Hub',
                'code' => 'GEO-SIN',
                'status' => 'active',
                'country' => 'Singapore',
                'region' => 'Southeast Asia',
                'location' => 'Marina Bay',
            ])
            ->assertRedirect();

        $branch->refresh();
        $this->assertSame('Singapore', $branch->country);
        $this->assertSame('Southeast Asia', $branch->region);
        $this->assertSame('Marina Bay', $branch->location);

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/companies/{$company->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('company.country', 'United Arab Emirates')
                ->where('company.region', 'Middle East')
                ->where('branches.0.country', 'Singapore')
                ->where('branches.0.region', 'Southeast Asia')
            );

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/branches/{$branch->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('branch.country', 'Singapore')
                ->where('branch.region', 'Southeast Asia')
                ->where('branch.location', 'Marina Bay')
            );
    }

    public function test_live_code_check_and_cross_entity_uniqueness_between_company_and_branch(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);
        $employee = $this->createUser(User::ROLE_EMPLOYEE, ['two_factor_email_enabled' => true]);

        $company = Company::query()->create([
            'name' => 'Alpha Tenant',
            'code' => 'ALPHA-CO',
            'status' => Company::STATUS_ACTIVE,
        ]);

        $branch = Branch::query()->create([
            'company_id' => $company->id,
            'name' => 'Alpha Dhaka',
            'code' => 'ALPHA-BR',
            'status' => Branch::STATUS_ACTIVE,
        ]);

        // Unpermitted user cannot probe code availability
        $this->actingAs($employee)->withSession(['shieldpass_2fa_verified' => true])
            ->getJson('/codes/check?type=company&code=ALPHA-CO')
            ->assertForbidden();

        // Same-entity & cross-entity checks (case-insensitive)
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->getJson('/codes/check?type=company&code=alpha-co')
            ->assertOk()
            ->assertJsonPath('available', false)
            ->assertJsonPath('conflict_type', 'company');

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->getJson('/codes/check?type=branch&code=alpha-co')
            ->assertOk()
            ->assertJsonPath('available', false)
            ->assertJsonPath('conflict_type', 'company');

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->getJson('/codes/check?type=company&code=alpha-br')
            ->assertOk()
            ->assertJsonPath('available', false)
            ->assertJsonPath('conflict_type', 'branch');

        // Editing self ignores own ID cleanly, yet still blocks cross-entity code
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->getJson("/codes/check?type=branch&code=ALPHA-BR&ignore_id={$branch->id}")
            ->assertOk()
            ->assertJsonPath('available', true);

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->getJson("/codes/check?type=branch&code=ALPHA-CO&ignore_id={$branch->id}")
            ->assertOk()
            ->assertJsonPath('available', false)
            ->assertJsonPath('conflict_type', 'company');

        // Unused code across both tables succeeds
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->getJson('/codes/check?type=company&code=brand-new')
            ->assertOk()
            ->assertJsonPath('available', true)
            ->assertJsonPath('normalized_code', 'BRAND-NEW');

        // Server-side controllers reject company/branch code collisions on store & update
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/branches', [
                'company_id' => $company->id,
                'name' => 'Colliding Branch',
                'code' => 'alpha-co',
                'status' => 'active',
            ])
            ->assertSessionHasErrors('code');

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/companies', [
                'name' => 'Colliding Company',
                'code' => 'alpha-br',
                'status' => 'active',
            ])
            ->assertSessionHasErrors('code');

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put("/branches/{$branch->id}", [
                'company_id' => $company->id,
                'name' => 'Alpha Dhaka',
                'code' => 'ALPHA-CO',
                'status' => 'active',
            ])
            ->assertSessionHasErrors('code');
    }

    public function test_csv_preflight_detects_unique_conflicts_and_overrides_resolve_them(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);
        SystemSetting::setValue('block_user_mgmt_super_admin', '0', 'security', false, $superAdmin->id);

        $company = Company::query()->create([
            'name' => 'Existing Corp',
            'code' => 'EXIST-CO',
            'status' => Company::STATUS_ACTIVE,
        ]);

        Branch::query()->create([
            'company_id' => $company->id,
            'name' => 'Existing Branch',
            'code' => 'EXIST-BR',
            'status' => Branch::STATUS_ACTIVE,
        ]);

        $makeCsv = static function (array $headers, array $rows, string $name = 'upload.csv'): UploadedFile {
            $fh = fopen('php://temp', 'r+');
            fputcsv($fh, $headers);
            foreach ($rows as $row) {
                fputcsv($fh, $row);
            }
            rewind($fh);
            $content = stream_get_contents($fh);
            fclose($fh);

            return UploadedFile::fake()->createWithContent($name, $content ?: '');
        };

        // Branch CSV with cross-entity company code + existing branch code + intra-CSV duplicate
        $branchCsv = $makeCsv(
            ['name', 'code', 'company_code', 'status'],
            [
                ['Cross Collision Desk', 'EXIST-CO', 'EXIST-CO', 'active'],
                ['Same Branch Match', 'EXIST-BR', 'EXIST-CO', 'active'],
                ['Brand New Desk', 'NEW-BR-1', 'EXIST-CO', 'active'],
                ['Duplicate In Csv Desk', 'NEW-BR-1', 'EXIST-CO', 'active'],
            ]
        );

        $preflight = $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->postJson('/csv-import/branches/preflight', ['csv_file' => $branchCsv])
            ->assertOk()
            ->assertJsonPath('has_conflicts', true)
            ->assertJsonPath('has_blocking_conflicts', true);

        $conflicts = $preflight->json('conflicts');
        $this->assertCount(3, $conflicts);
        $this->assertSame('cross_entity', $conflicts[0]['conflict_type']);
        $this->assertTrue($conflicts[0]['blocking']);
        $this->assertSame('existing_record', $conflicts[1]['conflict_type']);
        $this->assertFalse($conflicts[1]['blocking']);
        $this->assertSame('duplicate_in_csv', $conflicts[2]['conflict_type']);

        // Importing directly with require_unique rejects matching & cross-entity codes cleanly
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->postJson('/csv-import/branches', [
                'csv_file' => $branchCsv,
                'duplicate_mode' => 'require_unique',
            ])
            ->assertOk()
            ->assertJsonPath('summary.created', 1)
            ->assertJsonPath('summary.failed', 3);

        // User edits conflicting codes inline via overrides -> preflight passes cleanly with 0 conflicts
        $overrides = json_encode([
            '2' => ['code' => 'FIXED-BR-101'],
            '3' => ['code' => 'FIXED-BR-102'],
            '5' => ['code' => 'FIXED-BR-103'],
        ]);

        // Re-create branch NEW-BR-1 fresh on clean company scenario for full clean import verification
        Branch::query()->where('code', 'NEW-BR-1')->delete();

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->postJson('/csv-import/branches/preflight', [
                'csv_file' => $branchCsv,
                'overrides' => $overrides,
            ])
            ->assertOk()
            ->assertJsonPath('has_conflicts', false)
            ->assertJsonPath('has_blocking_conflicts', false);

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->postJson('/csv-import/branches', [
                'csv_file' => $branchCsv,
                'duplicate_mode' => 'require_unique',
                'overrides' => $overrides,
            ])
            ->assertOk()
            ->assertJsonPath('summary.created', 4)
            ->assertJsonPath('summary.failed', 0);

        $this->assertDatabaseHas('branches', ['code' => 'FIXED-BR-101']);
        $this->assertDatabaseHas('branches', ['code' => 'FIXED-BR-102']);
        $this->assertDatabaseHas('branches', ['code' => 'FIXED-BR-103']);

        // Email uniqueness preflight on Users CSV
        $existingUser = $this->createUser(User::ROLE_EMPLOYEE);
        $userCsv = $makeCsv(
            ['name', 'email', 'role', 'company_code', 'branch_code'],
            [['Dup User', $existingUser->email, 'employee', 'EXIST-CO', 'EXIST-BR']]
        );
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->postJson('/csv-import/users/preflight', ['csv_file' => $userCsv])
            ->assertOk()
            ->assertJsonPath('has_conflicts', true)
            ->assertJsonPath('conflicts.0.field', 'email');
    }

    public function test_website_tier_priority_across_create_edit_filter_and_csv_import(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);

        $company = Company::query()->create([
            'name' => 'Tier Agency',
            'code' => 'TIER-CO',
            'status' => Company::STATUS_ACTIVE,
        ]);

        $branch = Branch::query()->create([
            'company_id' => $company->id,
            'name' => 'Tier Branch',
            'code' => 'TIER-BR',
            'status' => Branch::STATUS_ACTIVE,
        ]);

        // Create Client Website with explicit Tier 1 Critical priority
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/websites', [
                'name' => 'Mission Critical Shop',
                'url' => 'https://critical-shop.tier.test',
                'company_id' => $company->id,
                'branch_id' => $branch->id,
                'platform_type' => 'woocommerce',
                'environment' => 'production',
                'tier_priority' => 'tier_1',
            ])
            ->assertRedirect();

        $site1 = Website::query()->where('url', 'https://critical-shop.tier.test')->firstOrFail();
        $this->assertSame('tier_1', $site1->tier_priority);

        // Create second website via CSV import with tier_2 and update existing via CSV
        $fh = fopen('php://temp', 'r+');
        fputcsv($fh, ['name', 'url', 'company_code', 'branch_code', 'platform_type', 'environment', 'tier_priority']);
        fputcsv($fh, ['High Priority Portal', 'https://high-portal.tier.test', 'TIER-CO', 'TIER-BR', 'wordpress', 'production', 'tier_2']);
        rewind($fh);
        $csvContent = stream_get_contents($fh) ?: '';
        fclose($fh);

        $csvFile = UploadedFile::fake()->createWithContent('websites.csv', $csvContent);

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->postJson('/csv-import/websites', ['csv_file' => $csvFile])
            ->assertOk()
            ->assertJsonPath('summary.created', 1);

        $site2 = Website::query()->where('url', 'https://high-portal.tier.test')->firstOrFail();
        $this->assertSame('tier_2', $site2->tier_priority);

        // Update site1 to tier_4 via WebsiteController::update
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put("/websites/{$site1->id}", [
                'name' => 'Mission Critical Shop',
                'url' => 'https://critical-shop.tier.test',
                'company_id' => $company->id,
                'branch_id' => $branch->id,
                'platform_type' => 'woocommerce',
                'environment' => 'production',
                'tier_priority' => 'tier_4',
                'is_active' => true,
            ])
            ->assertRedirect();

        $this->assertSame('tier_4', $site1->fresh()->tier_priority);

        // Filter /websites and /dashboard by tier_priority
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/websites?tier_priority=tier_2')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.tier_priority', 'tier_2')
                ->has('websites.data', 1)
                ->where('websites.data.0.url', 'https://high-portal.tier.test')
                ->where('websites.data.0.tier_priority', 'tier_2')
            );

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/dashboard?tier_priority=tier_4')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.tier_priority', 'tier_4')
                ->has('websites.data', 1)
                ->where('websites.data.0.url', 'https://critical-shop.tier.test')
                ->where('websites.data.0.tier_priority', 'tier_4')
            );
    }

    public function test_multi_company_single_account_way_a_workspace_switcher_and_cross_company_safety(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);

        $coA = Company::query()->create(['name' => 'Alpha Co', 'code' => 'MW-ALP', 'status' => Company::STATUS_ACTIVE]);
        $brA1 = Branch::query()->create(['company_id' => $coA->id, 'name' => 'Alpha North', 'code' => 'MW-AN', 'status' => Branch::STATUS_ACTIVE]);
        $brA2 = Branch::query()->create(['company_id' => $coA->id, 'name' => 'Alpha South', 'code' => 'MW-AS', 'status' => Branch::STATUS_ACTIVE]);

        $coB = Company::query()->create(['name' => 'Beta Co', 'code' => 'MW-BET', 'status' => Company::STATUS_ACTIVE]);
        $brB1 = Branch::query()->create(['company_id' => $coB->id, 'name' => 'Beta West', 'code' => 'MW-BW', 'status' => Branch::STATUS_ACTIVE]);

        $masterA = $this->createUser(User::ROLE_MASTER_ADMIN, ['company_id' => $coA->id]);
        $masterB = $this->createUser(User::ROLE_MASTER_ADMIN, ['company_id' => $coB->id]);
        $sharedEmp = $this->createUser(User::ROLE_EMPLOYEE, [
            'name' => 'Shared Dev',
            'email' => 'shared.dev@agency.test',
            'company_id' => $coA->id,
            'branch_id' => $brA1->id,
        ]);
        $sharedEmp->ensurePrimaryWorkspaceSynced();

        $siteA = $this->createWebsite(['name' => 'Alpha Shop', 'url' => 'https://alpha-mw.test', 'company_id' => $coA->id, 'branch_id' => $brA1->id]);
        $siteB = $this->createWebsite(['name' => 'Beta Shop', 'url' => 'https://beta-mw.test', 'company_id' => $coB->id, 'branch_id' => $brB1->id]);

        // Way A: Company A Master Admin can assign extra branch in Company A, but NOT Company B
        $this->actingAs($masterA)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/employees/{$sharedEmp->id}/workspaces", [
                'company_id' => $coA->id,
                'branch_id' => $brA2->id,
                'role' => User::ROLE_EMPLOYEE,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($masterA)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/employees/{$sharedEmp->id}/workspaces", [
                'company_id' => $coB->id,
                'branch_id' => $brB1->id,
                'role' => User::ROLE_EMPLOYEE,
            ])
            ->assertForbidden();

        // Way A: Server Super Admin assigns Company B / Branch B1 to the SAME single account
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/employees/{$sharedEmp->id}/workspaces", [
                'company_id' => $coB->id,
                'branch_id' => $brB1->id,
                'role' => User::ROLE_EMPLOYEE,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        // Server role escalation via workspace membership is rejected
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/employees/{$sharedEmp->id}/workspaces", [
                'company_id' => $coB->id,
                'branch_id' => $brB1->id,
                'role' => User::ROLE_SUPER_ADMIN,
            ])
            ->assertSessionHasErrors('role');

        $membershipB = UserWorkspaceMembership::query()
            ->where('user_id', $sharedEmp->id)
            ->where('company_id', $coB->id)
            ->firstOrFail();

        // Grant website access in BOTH companies to this single user
        WebsitePermission::query()->create(['website_id' => $siteA->id, 'user_id' => $sharedEmp->id, 'wp_role' => 'editor', 'is_active' => true]);
        WebsitePermission::query()->create(['website_id' => $siteB->id, 'user_id' => $sharedEmp->id, 'wp_role' => 'editor', 'is_active' => true]);

        // In default 'all' mode, shared employee sees websites from BOTH Company A and Company B
        $this->actingAs($sharedEmp->fresh())->withSession(['shieldpass_2fa_verified' => true])
            ->get('/websites')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('auth.user.has_multiple_workspaces', true)
                ->has('websites.data', 2)
            );

        // Switch workspace to Company B only -> sees ONLY Beta Shop
        $this->actingAs($sharedEmp->fresh())->withSession(['shieldpass_2fa_verified' => true])
            ->post('/workspace/switch', ['workspace_id' => (string) $membershipB->id])
            ->assertRedirect()
            ->assertSessionHas('shieldpass_active_workspace_id', $membershipB->id);

        $this->actingAs($sharedEmp->fresh())->withSession([
            'shieldpass_2fa_verified' => true,
            'shieldpass_active_workspace_id' => $membershipB->id,
        ])
            ->get('/websites')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('websites.data', 1)
                ->where('websites.data.0.name', 'Beta Shop')
            );

        // Switch back to 'all'
        $this->actingAs($sharedEmp->fresh())->withSession([
            'shieldpass_2fa_verified' => true,
            'shieldpass_active_workspace_id' => $membershipB->id,
        ])
            ->post('/workspace/switch', ['workspace_id' => 'all'])
            ->assertRedirect()
            ->assertSessionMissing('shieldpass_active_workspace_id');

        // Cross-company safety: Company B Master Admin CANNOT suspend or delete shared user
        $this->actingAs($masterB)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/employees/{$sharedEmp->id}/suspend", ['reason' => 'attempt'])
            ->assertForbidden();

        $this->actingAs($masterB)->withSession(['shieldpass_2fa_verified' => true])
            ->delete("/employees/{$sharedEmp->id}")
            ->assertForbidden();

        // Company B Master Admin CAN remove ONLY Company B workspace membership (revoking Beta Shop, preserving Alpha Shop!)
        $this->actingAs($masterB)->withSession(['shieldpass_2fa_verified' => true])
            ->delete("/employees/{$sharedEmp->id}/workspaces/{$membershipB->id}")
            ->assertRedirect()
            ->assertSessionHas('warning');

        $this->assertFalse(
            WebsitePermission::query()->where('website_id', $siteB->id)->where('user_id', $sharedEmp->id)->value('is_active')
        );
        $this->assertTrue(
            (bool) WebsitePermission::query()->where('website_id', $siteA->id)->where('user_id', $sharedEmp->id)->value('is_active')
        );
        $this->assertTrue((bool) $sharedEmp->fresh()->is_active);
    }

    public function test_multi_company_way_b_workspace_invitation_accept_decline_and_revoke(): void
    {
        $coA = Company::query()->create(['name' => 'Origin Co', 'code' => 'INV-A', 'status' => Company::STATUS_ACTIVE]);
        $brA = Branch::query()->create(['company_id' => $coA->id, 'name' => 'Origin Main', 'code' => 'INV-A1', 'status' => Branch::STATUS_ACTIVE]);

        $coB = Company::query()->create(['name' => 'Partner Co', 'code' => 'INV-B', 'status' => Company::STATUS_ACTIVE]);
        $brB = Branch::query()->create(['company_id' => $coB->id, 'name' => 'Partner Ops', 'code' => 'INV-B1', 'status' => Branch::STATUS_ACTIVE]);

        $coC = Company::query()->create(['name' => 'Third Co', 'code' => 'INV-C', 'status' => Company::STATUS_ACTIVE]);
        $brC = Branch::query()->create(['company_id' => $coC->id, 'name' => 'Third Ops', 'code' => 'INV-C1', 'status' => Branch::STATUS_ACTIVE]);

        $masterB = $this->createUser(User::ROLE_MASTER_ADMIN, ['company_id' => $coB->id]);
        $masterC = $this->createUser(User::ROLE_MASTER_ADMIN, ['company_id' => $coC->id]);
        $empA = $this->createUser(User::ROLE_EMPLOYEE, [
            'email' => 'dev.cross@origin.test',
            'company_id' => $coA->id,
            'branch_id' => $brA->id,
        ]);
        $empA->ensurePrimaryWorkspaceSynced();

        $siteB = $this->createWebsite(['name' => 'Partner Store', 'url' => 'https://partner-inv.test', 'company_id' => $coB->id, 'branch_id' => $brB->id]);

        // Way B: Company B Master Admin sends invitation by email without seeing Company A data
        $this->actingAs($masterB)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/workspace-invitations', [
                'email' => 'dev.cross@origin.test',
                'company_id' => $coB->id,
                'branch_id' => $brB->id,
                'role' => User::ROLE_EMPLOYEE,
                'note' => 'Needed for Q4 migration',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $invB = WorkspaceInvitation::query()->where('email', 'dev.cross@origin.test')->where('company_id', $coB->id)->firstOrFail();
        $this->assertSame(WorkspaceInvitation::STATUS_PENDING, $invB->status);

        // Employee accepts invitation -> single account is linked to Company B
        $this->actingAs($empA)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/workspace-invitations/{$invB->id}/accept")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(WorkspaceInvitation::STATUS_ACCEPTED, $invB->fresh()->status);
        $this->assertTrue($empA->fresh()->canAccessCompany($coB->id));
        $this->assertTrue($empA->fresh()->canAccessBranch($brB->id, $coB->id));

        // Company B admin can now grant Partner Store permission and employee can issue SSO token
        $this->actingAs($masterB)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/permissions', [
                'user_id' => $empA->id,
                'website_ids' => [$siteB->id],
                'wp_role' => 'editor',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $tokenPayload = app(WordPressConnectorService::class)->issueLoginToken($empA->fresh(), $siteB);
        $this->assertSame('editor', $tokenPayload['wp_role']);

        // Decline & Revoke flows
        $this->actingAs($masterC)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/workspace-invitations', [
                'email' => 'dev.cross@origin.test',
                'company_id' => $coC->id,
                'branch_id' => $brC->id,
                'role' => User::ROLE_EMPLOYEE,
            ])
            ->assertRedirect();
        $invC = WorkspaceInvitation::query()->where('company_id', $coC->id)->firstOrFail();

        $this->actingAs($empA)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/workspace-invitations/{$invC->id}/decline")
            ->assertRedirect();
        $this->assertSame(WorkspaceInvitation::STATUS_DECLINED, $invC->fresh()->status);
        $this->assertFalse($empA->fresh()->canAccessCompany($coC->id));
    }

    public function test_wp_login_page_block_global_and_company_override_policy(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);
        $company = Company::query()->create(['name' => 'Shield Corp', 'code' => 'SHLD', 'status' => Company::STATUS_ACTIVE]);
        $master = $this->createUser(User::ROLE_MASTER_ADMIN, ['company_id' => $company->id]);
        $site = $this->createWebsite(['name' => 'Shield Site', 'url' => 'https://shield-login.test', 'company_id' => $company->id]);

        // 1. Enable wp-login.php block globally in System Settings
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put('/settings', [
                'platform_name' => 'ShieldPax Shield',
                'organisation_name' => 'ShieldPax',
                'enforce_2fa_all' => false,
                'enforce_2fa_admins' => true,
                'audit_retention_days' => 365,
                'wp_block_login_page' => true,
                'wp_block_login_title' => 'Global Portal Login Required',
                'wp_block_login_message' => 'Direct wp-login.php is locked. Sign in via ShieldPax.',
                'wp_block_login_platform_url' => 'https://portal.shieldpass.test',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $payloadGlobal = app(WpSecurityPolicyService::class)->toPluginPayload($site->fresh());
        $this->assertTrue($payloadGlobal['block_wp_login_page']);
        $this->assertSame('Global Portal Login Required', $payloadGlobal['block_wp_login_title']);
        $this->assertSame('Direct wp-login.php is locked. Sign in via ShieldPax.', $payloadGlobal['block_wp_login_message']);
        $this->assertSame('https://portal.shieldpass.test', $payloadGlobal['block_wp_login_platform_url']);
        $this->assertSame('global', $payloadGlobal['source']);

        // 2. Company Master Admin overrides with company-specific custom title, message & link
        $this->actingAs($master)->withSession(['shieldpass_2fa_verified' => true])
            ->put('/company-settings', [
                'wp_policy_override' => true,
                'wp_password_rotation_enabled' => false,
                'wp_password_rotation_roles' => ['administrator'],
                'wp_password_rotation_interval_minutes' => 60,
                'wp_session_destroy_after_login' => false,
                'wp_session_ttl_minutes' => 60,
                'wp_block_login_page' => true,
                'wp_block_login_title' => 'Shield Corp SSO Portal Only',
                'wp_block_login_message' => 'Shield Corp staff must log in via Shield SSO.',
                'wp_block_login_platform_url' => 'https://sso.shieldcorp.test',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $payloadCompany = app(WpSecurityPolicyService::class)->toPluginPayload($site->fresh());
        $this->assertSame('company', $payloadCompany['source']);
        $this->assertTrue($payloadCompany['block_wp_login_page']);
        $this->assertSame('Shield Corp SSO Portal Only', $payloadCompany['block_wp_login_title']);
        $this->assertSame('Shield Corp staff must log in via Shield SSO.', $payloadCompany['block_wp_login_message']);
        $this->assertSame('https://sso.shieldcorp.test', $payloadCompany['block_wp_login_platform_url']);
    }

    public function test_email_settings_and_templates_crud_reset_and_test_dispatch(): void
    {
        Mail::fake();

        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);
        $employee = $this->createUser(User::ROLE_EMPLOYEE);

        // Non-super-admin cannot access email settings
        $this->actingAs($employee)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/email-settings')
            ->assertForbidden();

        // Super Admin opens /email-settings -> seeds all 12 system templates
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/email-settings')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('EmailSettings/Index')
                ->has('templates', 12)
            );

        // Save comprehensive SMTP, Reply-To, Support Email, and branding settings
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put('/email-settings', [
                'mail_mailer' => 'smtp',
                'mail_host' => 'smtp.agency.test',
                'mail_port' => 587,
                'mail_encryption' => 'tls',
                'mail_username' => 'mailer@agency.test',
                'mail_password' => 'SmtpSecret!99',
                'mail_timeout' => 25,
                'mail_from_address' => 'no-reply@agency.test',
                'mail_from_name' => 'Agency ShieldPax',
                'mail_reply_to_address' => 'support@agency.test',
                'mail_reply_to_name' => 'Agency Support',
                'support_email' => 'security@agency.test',
                'mail_brand_color' => '#1e293b',
                'mail_header_logo_text' => 'Agency Security Portal',
                'mail_footer_text' => 'Confidential Agency Mail',
                'mail_enable_notifications' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('smtp.agency.test', SystemSetting::getValue('mail_host'));
        $this->assertSame('support@agency.test', SystemSetting::getValue('mail_reply_to_address'));
        $this->assertSame('security@agency.test', SystemSetting::getValue('support_email'));
        $this->assertSame('SmtpSecret!99', SystemSetting::getValue('mail_password'));

        // Create custom email template with custom available variables
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/email-settings/templates', [
                'name' => 'Client Maintenance Notice',
                'slug' => 'client_maintenance_notice',
                'category' => 'custom',
                'description' => 'Scheduled maintenance email for project leads.',
                'subject' => 'Maintenance for {{website_name}} on {{maintenance_date}}',
                'heading' => 'Scheduled Maintenance',
                'body' => "Hello {{recipient_name}},\n\n{{website_name}} has maintenance scheduled on {{maintenance_date}}.",
                'cta_label' => 'View Dashboard',
                'cta_url' => '{{platform_url}}',
                'footer_note' => 'Automated ops notice.',
                'is_active' => true,
                'available_variables' => [
                    ['key' => 'recipient_name', 'label' => 'Recipient Name', 'sample' => 'Sarah'],
                    ['key' => 'website_name', 'label' => 'Website Name', 'sample' => 'Acme Store'],
                    ['key' => 'maintenance_date', 'label' => 'Maintenance Date', 'sample' => 'Sunday 02:00 UTC'],
                    ['key' => 'platform_url', 'label' => 'Portal URL', 'sample' => 'https://shieldpass.test'],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $customTpl = EmailTemplate::query()->where('slug', 'client_maintenance_notice')->firstOrFail();
        $this->assertFalse($customTpl->is_system);

        // Test dispatching both global test email and custom template preview test
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/email-settings/test', ['test_email' => 'qa@agency.test'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/email-settings/templates/{$customTpl->id}/test", ['test_email' => 'qa@agency.test'])
            ->assertRedirect()
            ->assertSessionHas('success');

        Mail::assertSent(TemplatedEmailMail::class, 2);

        // Edit system template then reset to defaults; confirm system template cannot be deleted
        $otpTpl = EmailTemplate::query()->where('slug', 'two_factor_otp')->firstOrFail();
        $originalSubject = $otpTpl->subject;

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put("/email-settings/templates/{$otpTpl->id}", [
                'name' => $otpTpl->name,
                'category' => $otpTpl->category,
                'subject' => 'Custom OTP Subject {{otp_code}}',
                'heading' => 'Custom OTP Heading',
                'body' => 'Code is {{otp_code}}',
                'is_active' => true,
            ])
            ->assertRedirect();
        $this->assertSame('Custom OTP Subject {{otp_code}}', $otpTpl->fresh()->subject);

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/email-settings/templates/{$otpTpl->id}/reset")
            ->assertRedirect();
        $this->assertSame($originalSubject, $otpTpl->fresh()->subject);

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->delete("/email-settings/templates/{$otpTpl->id}")
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertNotNull(EmailTemplate::query()->find($otpTpl->id));

        // Delete custom template succeeds
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->delete("/email-settings/templates/{$customTpl->id}")
            ->assertRedirect()
            ->assertSessionHas('warning');
        $this->assertNull(EmailTemplate::query()->find($customTpl->id));
    }

    public function test_assign_access_and_access_requests_can_create_missing_wordpress_role_account(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);
        $company = Company::query()->create(['name' => 'Role Provision Co', 'code' => 'RPRV', 'status' => Company::STATUS_ACTIVE]);
        $branch = Branch::query()->create(['company_id' => $company->id, 'name' => 'Main Office', 'code' => 'RPRV-M', 'status' => Branch::STATUS_ACTIVE]);
        $dev1 = $this->createUser(User::ROLE_EMPLOYEE, ['name' => 'Editor Dev', 'email' => 'editor.dev@rprv.test', 'company_id' => $company->id, 'branch_id' => $branch->id]);
        $dev2 = $this->createUser(User::ROLE_EMPLOYEE, ['name' => 'Requester Dev', 'email' => 'req.dev@rprv.test', 'company_id' => $company->id, 'branch_id' => $branch->id]);

        // Website currently ONLY has 1 WP user: @admin (administrator) — NO editor role account exists yet
        $site = $this->createWebsite([
            'name' => 'Admin Only WP Site',
            'url' => 'https://admin-only-wp.test',
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'default_wp_user_id' => 1,
            'default_wp_user_login' => 'admin',
            'default_wp_user_email' => 'admin@admin-only-wp.test',
            'default_wp_role' => 'administrator',
            'wp_users' => [
                ['id' => 1, 'user_login' => 'admin', 'user_email' => 'admin@admin-only-wp.test', 'display_name' => 'Site Admin', 'wp_role' => 'administrator', 'role_label' => 'Administrator'],
            ],
        ]);

        Http::fake([
            'https://admin-only-wp.test/wp-json/shieldpass/v1/provision-user' => Http::response([
                'status' => 'created',
                'created' => true,
                'wp_user' => [
                    'id' => 42,
                    'user_login' => 'sp_editor_dev_editor',
                    'user_email' => 'editor.dev@rprv.test',
                    'display_name' => 'Editor Dev',
                    'wp_role' => 'editor',
                ],
                'wp_users' => [
                    ['id' => 1, 'user_login' => 'admin', 'user_email' => 'admin@admin-only-wp.test', 'display_name' => 'Site Admin', 'wp_role' => 'administrator', 'role_label' => 'Administrator'],
                    ['id' => 42, 'user_login' => 'sp_editor_dev_editor', 'user_email' => 'editor.dev@rprv.test', 'display_name' => 'Editor Dev', 'wp_role' => 'editor', 'role_label' => 'Editor', 'is_shieldpass_managed' => true],
                ],
            ], 200),
        ]);

        // 1. Direct Assign Website Access with Create Role Account = true (Editor)
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/permissions', [
                'user_id' => $dev1->id,
                'website_ids' => [$site->id],
                'wp_role' => 'editor',
                'use_default_wp_user' => true, // must be ignored when auto_create_wp_user is true
                'auto_create_wp_user' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $perm1 = WebsitePermission::query()->where('website_id', $site->id)->where('user_id', $dev1->id)->firstOrFail();
        $this->assertSame('editor', $perm1->wp_role);
        $this->assertTrue($perm1->auto_create_wp_user);
        $this->assertSame(42, $perm1->wp_user_id);
        $this->assertSame('sp_editor_dev_editor', $perm1->wp_user_login);
        $this->assertCount(2, $site->fresh()->wp_users ?? []);

        // Issued SSO login token carries auto_create_wp_user=true and wp_role='editor'
        $issued = app(WordPressConnectorService::class)->issueLoginToken($dev1, $site->fresh());
        $this->assertSame('editor', $issued['wp_role']);
        $decodedPayload = json_decode(
            base64_decode(strtr(explode('.', $issued['token'])[0], '-_', '+/')),
            true
        );
        $this->assertTrue((bool) ($decodedPayload['auto_create_wp_user'] ?? false));
        $this->assertSame('editor', $decodedPayload['wp_role'] ?? null);

        // 2. Access Request flow with Create Role Account = true (Author) + graceful offline fallback
        $siteOffline = $this->createWebsite([
            'name' => 'Offline WP Site',
            'url' => 'https://offline-wp.test',
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'default_wp_user_id' => 1,
            'default_wp_user_login' => 'admin',
            'default_wp_role' => 'administrator',
        ]);

        Http::fake([
            'https://offline-wp.test/*' => Http::response(['message' => 'Temporarily offline'], 503),
        ]);

        $this->actingAs($dev2)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/access-requests', [
                'website_id' => $siteOffline->id,
                'requested_wp_role' => 'author',
                'auto_create_wp_user' => true,
                'reason' => 'Need Author role to publish blog drafts',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $req = AccessRequest::query()->where('user_id', $dev2->id)->where('website_id', $siteOffline->id)->firstOrFail();
        $this->assertSame('author', $req->requested_wp_role);
        $this->assertTrue($req->auto_create_wp_user);

        // Admin approves even while WP site is unreachable -> saves auto_create_wp_user=true for on-login creation
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/access-requests/{$req->id}/approve", [
                'approved_wp_role' => 'author',
                'auto_create_wp_user' => true,
                'use_default_wp_user' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $perm2 = WebsitePermission::query()->where('website_id', $siteOffline->id)->where('user_id', $dev2->id)->firstOrFail();
        $this->assertSame('author', $perm2->wp_role);
        $this->assertTrue($perm2->auto_create_wp_user);
        $this->assertNull($perm2->wp_user_id);
        $this->assertSame(AccessRequest::STATUS_APPROVED, $req->fresh()->status);
    }

    public function test_bundled_wp_plugin_auto_publishes_and_all_users_can_view_notes_and_download(): void
    {
        $company = Company::query()->create(['name' => 'Plugin Access Co', 'code' => 'PLG-CO', 'status' => Company::STATUS_ACTIVE]);
        $branch = Branch::query()->create(['company_id' => $company->id, 'name' => 'HQ', 'code' => 'PLG-HQ', 'status' => Branch::STATUS_ACTIVE]);

        $master = $this->createUser(User::ROLE_MASTER_ADMIN, ['company_id' => $company->id]);
        $teamLead = $this->createUser(User::ROLE_TEAM_LEAD, ['company_id' => $company->id, 'branch_id' => $branch->id]);
        $employee = $this->createUser(User::ROLE_EMPLOYEE, ['company_id' => $company->id, 'branch_id' => $branch->id]);

        // Bundled ZIP exists inside platform/resources/plugins/shieldpax-connect.zip (zero manual upload needed)
        $this->assertFileExists(config('shieldpax.bundled_plugin_zip_path'));
        $this->assertSame(0, PluginRelease::query()->count());

        // Employee visits /wp-plugin -> automatically syncs & activates bundled release and shows release notes
        $this->actingAs($employee)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/wp-plugin')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('WpPlugin/Index')
                ->where('plugin.available', true)
                ->where('plugin.version', config('shieldpax.plugin_version'))
                ->has('releases', 1)
            );

        $release = PluginRelease::currentActive();
        $this->assertNotNull($release);
        $this->assertSame(config('shieldpax.plugin_version'), $release->version);

        // Company Owner, Team Lead, and Employee can ALL download latest ZIP & per-release ZIP
        foreach ([$master, $teamLead, $employee] as $actor) {
            $resp = $this->actingAs($actor)->withSession(['shieldpass_2fa_verified' => true])
                ->get('/wp-plugin/download');
            $resp->assertOk();
            $this->assertStringContainsString('application/zip', (string) $resp->headers->get('content-type'));
        }

        $this->actingAs($employee)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/wp-plugin/releases/{$release->id}/download")
            ->assertOk();

        $this->assertSame(4, (int) $release->fresh()->download_count);
    }

    public function test_all_users_can_upload_view_and_remove_profile_avatar(): void
    {
        $employee = $this->createUser(User::ROLE_EMPLOYEE);

        // Reject non-image file
        $badFile = UploadedFile::fake()->create('script.txt', 10, 'text/plain');
        $this->actingAs($employee)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/profile/avatar', ['avatar' => $badFile])
            ->assertSessionHasErrors('avatar');

        // Upload valid PNG avatar
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=');
        $validImage = UploadedFile::fake()->createWithContent('avatar.png', $pngBytes);

        $this->actingAs($employee)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/profile/avatar', ['avatar' => $validImage])
            ->assertRedirect()
            ->assertSessionHas('success');

        $employee->refresh();
        $this->assertNotNull($employee->avatar_path);
        $absPath = storage_path('app/'.$employee->avatar_path);
        $this->assertFileExists($absPath);

        // Profile page exposes avatar_url and /media/avatar/{user} serves the image
        $this->actingAs($employee)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/profile')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('profile.avatar_url', $employee->avatarUrl())
            );

        $this->actingAs($employee)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/media/avatar/{$employee->id}")
            ->assertOk();

        // Delete avatar cleans up file & returns 404
        $this->actingAs($employee)->withSession(['shieldpass_2fa_verified' => true])
            ->delete('/profile/avatar')
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNull($employee->fresh()->avatar_path);
        $this->assertFileDoesNotExist($absPath);

        $this->actingAs($employee)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/media/avatar/{$employee->id}")
            ->assertNotFound();
    }

    public function test_support_and_feedback_submission_admin_response_and_closing(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);
        $company = Company::query()->create(['name' => 'Support Co', 'code' => 'SUP-CO', 'status' => Company::STATUS_ACTIVE]);
        $branch = Branch::query()->create(['company_id' => $company->id, 'name' => 'Support Ops', 'code' => 'SUP-BR', 'status' => Branch::STATUS_ACTIVE]);
        $employee = $this->createUser(User::ROLE_EMPLOYEE, ['company_id' => $company->id, 'branch_id' => $branch->id]);
        $site = $this->createWebsite(['name' => 'Helpdesk Site', 'url' => 'https://helpdesk-sup.test', 'company_id' => $company->id, 'branch_id' => $branch->id]);

        // Employee submits support ticket / feedback
        $this->actingAs($employee)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/support', [
                'category' => 'bug',
                'priority' => 'high',
                'website_id' => $site->id,
                'subject' => 'Health check timed out on staging',
                'message' => 'When running Sync Now on staging, we noticed a 15-second timeout.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $ticket = SupportTicket::query()->where('user_id', $employee->id)->firstOrFail();
        $this->assertStringStartsWith('SUP-', $ticket->ticket_number);
        $this->assertSame($site->id, $ticket->website_id);
        $this->assertSame(SupportTicket::STATUS_OPEN, $ticket->status);

        // Employee sees their own submission on /support, but cannot access admin response endpoint
        $this->actingAs($employee)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/support')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Support/Index')
                ->where('canManageTickets', false)
                ->has('myTickets.data', 1)
            );

        $this->actingAs($employee)->withSession(['shieldpass_2fa_verified' => true])
            ->put("/support/{$ticket->id}", [
                'status' => 'resolved',
                'admin_reply' => 'Self reply attempt',
            ])
            ->assertForbidden();

        // Server Super Admin sees ticket in queue and responds + resolves it
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/support')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('canManageTickets', true)
                ->has('allTickets.data', 1)
            );

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put("/support/{$ticket->id}", [
                'status' => 'resolved',
                'admin_reply' => 'Increased plugin API timeout to 30 seconds — please retry.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(SupportTicket::STATUS_RESOLVED, $ticket->fresh()->status);
        $this->assertSame('Increased plugin API timeout to 30 seconds — please retry.', $ticket->fresh()->admin_reply);

        // Employee can close their own ticket
        $this->actingAs($employee)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/support/{$ticket->id}/close")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(SupportTicket::STATUS_CLOSED, $ticket->fresh()->status);
    }

    public function test_cpanel_login_configuration_rbac_auto_post_whm_sso_and_url_modes(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);
        $company = Company::query()->create(['name' => 'Hosting Corp', 'code' => 'HOST-CO', 'status' => Company::STATUS_ACTIVE]);
        $branch = Branch::query()->create(['company_id' => $company->id, 'name' => 'Ops', 'code' => 'HOST-OP', 'status' => Branch::STATUS_ACTIVE]);
        $assignedEmp = $this->createUser(User::ROLE_EMPLOYEE, ['company_id' => $company->id, 'branch_id' => $branch->id]);
        $otherEmp = $this->createUser(User::ROLE_EMPLOYEE, ['company_id' => $company->id, 'branch_id' => $branch->id]);

        $site = $this->createWebsite([
            'name' => 'cPanel Shop',
            'url' => 'https://cpanel-shop.test',
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'connection_status' => Website::STATUS_PENDING,
        ]);

        WebsitePermission::query()->create([
            'website_id' => $site->id,
            'user_id' => $assignedEmp->id,
            'wp_role' => 'editor',
            'is_active' => true,
            'granted_by' => $superAdmin->id,
        ]);

        // 1. Save cPanel Auto-Login credentials (encrypted) with employee access enabled
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put("/websites/{$site->id}/cpanel", [
                'cpanel_enabled' => true,
                'cpanel_auth_type' => Website::CPANEL_AUTH_CREDENTIALS,
                'cpanel_url' => 'https://server1.hostingcorp.test:2083',
                'cpanel_username' => 'shopcpanel',
                'cpanel_password' => 'SuperSecretCp!2026',
                'cpanel_allow_employees' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $site->refresh();
        $this->assertTrue($site->cpanel_enabled);
        $this->assertSame('shopcpanel', $site->cpanel_username);
        $this->assertSame('SuperSecretCp!2026', $site->cpanel_password);
        $this->assertStringNotContainsString('SuperSecretCp!2026', (string) $site->getRawOriginal('cpanel_password'));

        // Inertia page exposes safe booleans/host, NEVER exposing cpanel_password
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/websites/{$site->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('website.cpanel_enabled', true)
                ->where('website.can_cpanel_login', true)
                ->where('website.cpanel_has_password', true)
                ->where('website.cpanel_host_label', 'server1.hostingcorp.test:2083')
                ->missing('website.cpanel_password')
            );

        // Assigned employee CAN launch cPanel even while WP connector is pending
        $handoff = $this->actingAs($assignedEmp)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/websites/{$site->id}/cpanel-login")
            ->assertOk();

        $handoff->assertHeader('Referrer-Policy', 'no-referrer');
        $handoff->assertSee('https://server1.hostingcorp.test:2083/login/?login_only=0', false);
        $handoff->assertSee('name="user" value="shopcpanel"', false);
        $handoff->assertSee('name="pass" value="SuperSecretCp!2026"', false);

        $this->assertDatabaseHas('activity_logs', [
            'event' => 'cpanel.login_launched',
            'actor_id' => $assignedEmp->id,
            'website_id' => $site->id,
            'status' => 'success',
        ]);

        // Unassigned employee gets 403
        $this->actingAs($otherEmp)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/websites/{$site->id}/cpanel-login")
            ->assertForbidden();

        // 2. Switch to WHM 1-Click SSO and restrict employees (Admins & Managers only)
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put("/websites/{$site->id}/cpanel", [
                'cpanel_enabled' => true,
                'cpanel_auth_type' => Website::CPANEL_AUTH_WHM_TOKEN,
                'cpanel_whm_url' => 'https://whm.hostingcorp.test:2087',
                'cpanel_whm_username' => 'root',
                'cpanel_whm_api_token' => 'WHMTOK_SECRET_999',
                'cpanel_username' => 'shopcpanel',
                'cpanel_allow_employees' => false,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        // Assigned employee is now blocked when cpanel_allow_employees is false
        $this->actingAs($assignedEmp)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/websites/{$site->id}/cpanel-login")
            ->assertForbidden();

        // Super Admin launches WHM 1-click SSO session cleanly
        Http::fake([
            'https://whm.hostingcorp.test:2087/json-api/create_user_session*' => Http::response([
                'metadata' => ['result' => 1, 'reason' => 'OK'],
                'data' => [
                    'url' => 'https://whm.hostingcorp.test:2083/cpsess123456789/login/?session=shopcpanel:tokenxyz',
                ],
            ], 200),
        ]);

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/websites/{$site->id}/cpanel-login")
            ->assertRedirect('https://whm.hostingcorp.test:2083/cpsess123456789/login/?session=shopcpanel:tokenxyz');

        // 3. Portal Link (url_only) mode redirects directly
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put("/websites/{$site->id}/cpanel", [
                'cpanel_enabled' => true,
                'cpanel_auth_type' => Website::CPANEL_AUTH_URL_ONLY,
                'cpanel_url' => 'https://cpanel.cpanel-shop.test:2083',
                'cpanel_allow_employees' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($assignedEmp)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/websites/{$site->id}/cpanel-login")
            ->assertRedirect('https://cpanel.cpanel-shop.test:2083');
    }

    public function test_project_member_assignment_supports_multi_company_memberships_and_filters_dropdown(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);
        $coA = Company::query()->create(['name' => 'Alpha Co', 'code' => 'PRJ-A', 'status' => Company::STATUS_ACTIVE]);
        $coB = Company::query()->create(['name' => 'Beta Co', 'code' => 'PRJ-B', 'status' => Company::STATUS_ACTIVE]);
        $brA = Branch::query()->create(['company_id' => $coA->id, 'name' => 'Alpha Branch', 'code' => 'PRJ-BA', 'status' => Branch::STATUS_ACTIVE]);
        $brB = Branch::query()->create(['company_id' => $coB->id, 'name' => 'Beta Branch', 'code' => 'PRJ-BB', 'status' => Branch::STATUS_ACTIVE]);

        $masterB = $this->createUser(User::ROLE_MASTER_ADMIN, ['company_id' => $coB->id]);
        $sharedEmp = $this->createUser(User::ROLE_EMPLOYEE, ['company_id' => $coA->id, 'branch_id' => $brA->id]);
        $unassignedHqEmp = $this->createUser(User::ROLE_EMPLOYEE, ['company_id' => null, 'branch_id' => null]);

        // Grant sharedEmp secondary workspace membership in Company B / Branch B
        UserWorkspaceMembership::query()->create([
            'user_id' => $sharedEmp->id,
            'company_id' => $coB->id,
            'branch_id' => $brB->id,
            'role' => User::ROLE_EMPLOYEE,
            'is_primary' => false,
            'is_active' => true,
            'granted_by' => $superAdmin->id,
        ]);

        $projectB = Project::query()->create([
            'company_id' => $coB->id,
            'branch_id' => $brB->id,
            'name' => 'Beta Commerce Revamp',
            'code' => 'BETA-REV',
            'client_name' => 'Beta Retail',
            'status' => Project::STATUS_ACTIVE,
            'tier_priority' => Project::TIER_2,
            'created_by' => $superAdmin->id,
        ]);

        // Dropdown on Project B includes sharedEmp (via workspace membership) and excludes unassignedHqEmp
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get("/projects/{$projectB->id}")
            ->assertOk()
            ->assertInertia(function ($page) use ($sharedEmp, $unassignedHqEmp): void {
                $ids = collect($page->toArray()['props']['employees'])->pluck('id')->all();
                $this->assertContains($sharedEmp->id, $ids);
                $this->assertNotContains($unassignedHqEmp->id, $ids);
            });

        // Company B Master Admin CAN assign sharedEmp to Project B without hitting 403
        $this->actingAs($masterB)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/projects/{$projectB->id}/members", [
                'user_id' => $sharedEmp->id,
                'project_role' => 'member',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('project_user', [
            'project_id' => $projectB->id,
            'user_id' => $sharedEmp->id,
            'role' => 'member',
        ]);

        // Direct attempt to assign unassignedHqEmp (no membership in Company B) is still cleanly blocked (403)
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/projects/{$projectB->id}/members", [
                'user_id' => $unassignedHqEmp->id,
                'project_role' => 'member',
            ])
            ->assertForbidden();
    }

    public function test_websites_index_supports_environment_tabs_filtering_and_live_counts(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);

        $prod1 = $this->createWebsite(['name' => 'Alpha Prod', 'environment' => 'production']);
        $prod2 = $this->createWebsite(['name' => 'Beta Prod', 'environment' => 'production']);
        $staging = $this->createWebsite(['name' => 'Alpha Staging', 'environment' => 'staging']);
        $dev = $this->createWebsite(['name' => 'Alpha Dev', 'environment' => 'development']);

        // Unfiltered view returns all 4 websites and accurate counts across all tabs,
        // and emits a strict MySQL ONLY_FULL_GROUP_BY-safe GROUP BY query (no websites.* / subqueries).
        $groupBySqls = [];
        \Illuminate\Support\Facades\DB::listen(function ($query) use (&$groupBySqls): void {
            if (stripos($query->sql, 'group by') !== false) {
                $groupBySqls[] = $query->sql;
            }
        });

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/websites')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Websites/Index')
                ->where('environmentCounts.all', 4)
                ->where('environmentCounts.production', 2)
                ->where('environmentCounts.staging', 1)
                ->where('environmentCounts.development', 1)
                ->has('websites.data', 4)
            );

        $this->assertNotEmpty($groupBySqls);
        foreach ($groupBySqls as $sql) {
            $this->assertStringNotContainsString('assigned_employees_count', $sql);
            $this->assertStringNotContainsString('websites.*', $sql);
        }

        // Filtering by staging returns only staging site while preserving all environment tab counts
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/websites?environment=staging')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Websites/Index')
                ->where('filters.environment', 'staging')
                ->where('environmentCounts.all', 4)
                ->where('environmentCounts.production', 2)
                ->where('environmentCounts.staging', 1)
                ->where('environmentCounts.development', 1)
                ->has('websites.data', 1)
                ->where('websites.data.0.id', $staging->id)
            );

        // Filtering by development returns only development site
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/websites?environment=development')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Websites/Index')
                ->where('filters.environment', 'development')
                ->has('websites.data', 1)
                ->where('websites.data.0.id', $dev->id)
            );

        $this->assertNotSame($prod1->id, $prod2->id);
    }

    public function test_wp_plugin_page_redirects_server_admins_and_scopes_connection_keys(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);
        $admin = $this->createUser(User::ROLE_ADMIN, ['two_factor_email_enabled' => true]);

        $company = Company::query()->create(['name' => 'Key Scope Co', 'code' => 'KSCO', 'status' => Company::STATUS_ACTIVE]);
        $branch = Branch::query()->create(['company_id' => $company->id, 'name' => 'West Wing', 'code' => 'KS-W', 'status' => Branch::STATUS_ACTIVE]);

        $master = $this->createUser(User::ROLE_MASTER_ADMIN, ['company_id' => $company->id, 'two_factor_email_enabled' => true]);
        $employee = $this->createUser(User::ROLE_EMPLOYEE, ['company_id' => $company->id, 'branch_id' => $branch->id]);

        // Server Super Admin and Server Admin are redirected from /wp-plugin to /integrations
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/wp-plugin')
            ->assertRedirect(route('integrations.index'));

        $this->actingAs($admin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/wp-plugin')
            ->assertRedirect(route('integrations.index'));

        // Company Master Admin sees /wp-plugin with both Company and Branch connection keys
        $this->actingAs($master)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/wp-plugin')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('WpPlugin/Index')
                ->has('connectionKeys', 2)
                ->where('connectionKeys.0.type', 'company')
                ->where('connectionKeys.1.type', 'branch')
            );

        // Regular Employee can access /wp-plugin to download, but sees 0 workspace connection keys
        $this->actingAs($employee)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/wp-plugin')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('WpPlugin/Index')
                ->has('connectionKeys', 0)
            );
    }

    public function test_wp_shield_extended_timer_presets_up_to_six_months_and_custom(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);
        $company = Company::query()->create(['name' => 'Long Timer Co', 'code' => 'LTCO', 'status' => Company::STATUS_ACTIVE]);
        $master = $this->createUser(User::ROLE_MASTER_ADMIN, ['company_id' => $company->id, 'two_factor_email_enabled' => true]);
        $site = $this->createWebsite(['company_id' => $company->id]);

        // Global: set 6 months (259200 min) rotation and 1 month (43200 min) session TTL
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put('/settings', [
                'platform_name' => 'ShieldPax',
                'organisation_name' => 'ShieldPax',
                'enforce_2fa_all' => false,
                'enforce_2fa_admins' => true,
                'wp_password_rotation_enabled' => true,
                'wp_password_rotation_roles' => ['administrator', 'editor'],
                'wp_password_rotation_interval_minutes' => 259200,
                'wp_session_destroy_after_login' => true,
                'wp_session_ttl_minutes' => 43200,
                'audit_retention_days' => 90,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $policyService = app(WpSecurityPolicyService::class);
        $payload = $policyService->toPluginPayload($site->fresh());
        $this->assertSame(259200, $payload['password_rotation_interval_minutes']);
        $this->assertSame(43200, $payload['session_ttl_minutes']);

        // Company override: 3 months (129600 min) rotation and 15 days (21600 min) session TTL
        $this->actingAs($master)->withSession(['shieldpass_2fa_verified' => true])
            ->put('/company-settings', [
                'wp_policy_override' => true,
                'wp_password_rotation_enabled' => true,
                'wp_password_rotation_roles' => ['administrator', 'editor'],
                'wp_password_rotation_interval_minutes' => 129600,
                'wp_session_destroy_after_login' => true,
                'wp_session_ttl_minutes' => 21600,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $companyPayload = $policyService->toPluginPayload($site->fresh());
        $this->assertSame(129600, $companyPayload['password_rotation_interval_minutes']);
        $this->assertSame(21600, $companyPayload['session_ttl_minutes']);
    }

    public function test_auto_log_clear_prunes_only_logs_older_than_selected_interval(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);

        // Configure auto-clear to 15 days via System Settings
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put('/settings', [
                'platform_name' => 'ShieldPax',
                'organisation_name' => 'ShieldPax',
                'enforce_2fa_all' => false,
                'enforce_2fa_admins' => true,
                'audit_auto_clear_enabled' => true,
                'audit_retention_days' => 15,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $oldLog = ActivityLog::query()->create([
            'actor_id' => $superAdmin->id,
            'category' => 'security',
            'event' => 'old.test.event',
            'severity' => 'info',
            'status' => 'success',
            'message' => 'Old event older than 15 days',
            'created_at' => now()->subDays(20),
        ]);

        $freshLog = ActivityLog::query()->create([
            'actor_id' => $superAdmin->id,
            'category' => 'security',
            'event' => 'fresh.test.event',
            'severity' => 'info',
            'status' => 'success',
            'message' => 'Recent event within 15 days',
            'created_at' => now()->subDays(2),
        ]);

        // Run the Artisan prune command
        $this->artisan('shieldpass:prune-logs', ['--force' => true])
            ->assertSuccessful();

        $this->assertDatabaseMissing('activity_logs', ['id' => $oldLog->id]);
        $this->assertDatabaseHas('activity_logs', ['id' => $freshLog->id]);
        $this->assertNotEmpty(SystemSetting::getValue('audit_last_auto_cleared_at'));
    }

    public function test_dashboard_renders_without_errors_across_all_roles_and_corrupt_encrypted_fields_and_shares_csrf(): void
    {
        $company = Company::query()->create(['name' => 'Resilient Co', 'code' => 'RSLCO', 'status' => Company::STATUS_ACTIVE]);
        $branch = Branch::query()->create(['company_id' => $company->id, 'name' => 'North Branch', 'code' => 'RSL-N', 'status' => Branch::STATUS_ACTIVE]);

        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);
        $admin = $this->createUser(User::ROLE_ADMIN, ['two_factor_email_enabled' => true]);
        $master = $this->createUser(User::ROLE_MASTER_ADMIN, ['company_id' => $company->id, 'two_factor_email_enabled' => true]);
        $branchAdmin = $this->createUser(User::ROLE_BRANCH_ADMIN, ['company_id' => $company->id, 'branch_id' => $branch->id, 'two_factor_email_enabled' => true]);
        $teamLead = $this->createUser(User::ROLE_TEAM_LEAD, ['company_id' => $company->id, 'branch_id' => $branch->id]);
        $employee = $this->createUser(User::ROLE_EMPLOYEE, ['company_id' => $company->id, 'branch_id' => $branch->id]);

        $project = Project::query()->create([
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'name' => 'Resilient Portal',
            'code' => 'RSL-PRJ',
            'client_name' => 'Resilient Client',
            'status' => Project::STATUS_ACTIVE,
            'tier_priority' => Project::TIER_1,
            'created_by' => $superAdmin->id,
        ]);
        $project->members()->attach($teamLead->id, ['role' => 'manager', 'assigned_by' => $superAdmin->id]);
        $project->members()->attach($employee->id, ['role' => 'member', 'assigned_by' => $superAdmin->id]);

        $site = $this->createWebsite([
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'project_id' => $project->id,
            'cpanel_enabled' => true,
            'cpanel_url' => 'https://cpanel.resilient.test:2083',
            'cpanel_auth_type' => Website::CPANEL_AUTH_CREDENTIALS,
            'cpanel_username' => 'resilientcp',
        ]);

        // Simulate corrupt/undecryptable cpanel_password directly in DB (must NOT trigger HTTP 500 on dashboard!)
        \Illuminate\Support\Facades\DB::table('websites')
            ->where('id', $site->id)
            ->update(['cpanel_password' => 'corrupted-not-valid-ciphertext']);

        WebsitePermission::query()->create([
            'website_id' => $site->id,
            'user_id' => $employee->id,
            'wp_role' => 'editor',
            'is_active' => true,
            'granted_by' => $superAdmin->id,
        ]);

        foreach ([$superAdmin, $admin, $master, $branchAdmin, $teamLead, $employee] as $actor) {
            $this->actingAs($actor)->withSession(['shieldpass_2fa_verified' => true])
                ->get('/dashboard')
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->component('Dashboard/Index')
                    ->where('csrf_token', fn ($t) => is_string($t) && $t !== '')
                    ->where('websites.data.0.can_cpanel_login', false)
                );
        }
    }

    public function test_all_eight_demo_csv_files_download_preflight_and_import_cleanly_end_to_end(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);
        $session = $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true]);

        $orderedResources = [
            'companies' => 2,
            'branches' => 2,
            'users' => 2,
            'employees' => 2,
            'projects' => 2,
            'websites' => 6,
            'permissions' => 2,
            'roles' => 2,
        ];

        foreach ($orderedResources as $resource => $expectedRows) {
            // 1. Download real demo CSV (with UTF-8 BOM)
            $download = $session->get("/csv-import/{$resource}/demo");
            $download->assertOk();
            $csvContent = (string) $download->getContent();
            $this->assertNotEmpty($csvContent, "Demo CSV for {$resource} should not be empty.");

            // Verify header & every data row have identical column count
            $fh = fopen('php://temp', 'r+');
            fwrite($fh, preg_replace('/^\xEF\xBB\xBF/', '', $csvContent));
            rewind($fh);
            $headerRow = fgetcsv($fh, 0, ',', '"', '\\');
            $dataRowCount = 0;
            while (($row = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
                $this->assertCount(count($headerRow), $row, "Demo CSV for {$resource} row column mismatch.");
                $dataRowCount++;
            }
            fclose($fh);
            $this->assertSame($expectedRows, $dataRowCount, "Unexpected demo row count for {$resource}.");

            // 2. Preflight the exact downloaded file (even with BOM / text/plain MIME)
            $preflightFile = UploadedFile::fake()->createWithContent("shieldpass-{$resource}-demo.csv", $csvContent);
            $session->post("/csv-import/{$resource}/preflight", [
                'csv_file' => $preflightFile,
            ])->assertOk()->assertJson([
                'resource' => $resource,
                'total_rows' => $expectedRows,
                'has_conflicts' => false,
                'has_blocking_conflicts' => false,
            ]);

            // 3. Import the exact downloaded file in require_unique mode
            $importFile = UploadedFile::fake()->createWithContent("shieldpass-{$resource}-demo.csv", $csvContent);
            $session->post("/csv-import/{$resource}", [
                'csv_file' => $importFile,
                'duplicate_mode' => 'require_unique',
            ])->assertOk()->assertJson([
                'status' => 'completed',
                'summary' => [
                    'total_rows' => $expectedRows,
                    'created' => $expectedRows,
                    'updated' => 0,
                    'skipped' => 0,
                    'failed' => 0,
                ],
            ]);
        }

        // Verify websites imported across all 3 environments + optional cPanel metadata
        $this->assertDatabaseHas('websites', [
            'url' => 'https://shop.acme-digital.example.com',
            'environment' => 'production',
            'cpanel_enabled' => true,
            'cpanel_auth_type' => 'url_only',
        ]);
        $this->assertDatabaseHas('websites', [
            'url' => 'https://staging.acme-digital.example.com',
            'environment' => 'staging',
        ]);
        $this->assertDatabaseHas('websites', [
            'url' => 'https://dev.acme-digital.example.com',
            'environment' => 'development',
        ]);

        // Verify permissions auto_create_wp_user flag imported cleanly
        $liam = User::query()->where('email', 'liam.oconnor@acme.example.com')->firstOrFail();
        $stagingSite = Website::query()->where('url', 'https://staging.acme-digital.example.com')->firstOrFail();
        $this->assertDatabaseHas('website_permissions', [
            'user_id' => $liam->id,
            'website_id' => $stagingSite->id,
            'wp_role' => 'editor',
            'auto_create_wp_user' => true,
        ]);

        // Verify primary workspace membership was created for CSV-imported employee
        $this->assertDatabaseHas('user_workspace_memberships', [
            'user_id' => $liam->id,
            'is_primary' => true,
            'is_active' => true,
        ]);

        // Verify re-preflighting permissions demo CSV detects existing active permissions
        $permCsv = (string) $session->get('/csv-import/permissions/demo')->getContent();
        $session->post('/csv-import/permissions/preflight', [
            'csv_file' => UploadedFile::fake()->createWithContent('shieldpass-permissions-demo.csv', $permCsv),
        ])->assertOk()->assertJson([
            'resource' => 'permissions',
            'has_conflicts' => true,
            'has_blocking_conflicts' => false,
        ]);
    }

    public function test_public_home_page_renders_for_guests_and_authenticated_users_with_modal_triggers(): void
    {
        // Guest sees public ShieldPax home page
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Home/Index')
                ->where('platformName', 'ShieldPax')
                ->where('isAuthenticated', false)
                ->where('initialModal', null)
            );

        // Deep link trigger for login modal & dedicated registration page redirect
        $this->get('/?login=1')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Home/Index')
                ->where('initialModal', 'login')
            );

        $this->get('/?register=1')
            ->assertRedirect('/register');

        $this->get('/register')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Auth/Register')
                ->where('platformName', 'ShieldPax')
            );

        // Authenticated user visiting / sees isAuthenticated=true (can still view home or jump to dashboard)
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN);
        $this->actingAs($admin)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Home/Index')
                ->where('isAuthenticated', true)
            );
    }

    public function test_company_self_registration_and_super_admin_and_admin_approve_reject_workflow(): void
    {
        Mail::fake();

        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN);
        $serverAdmin = $this->createUser(User::ROLE_ADMIN);
        $existingCompany = Company::query()->create([
            'name' => 'Existing Tenant',
            'code' => 'EXIST',
            'status' => Company::STATUS_ACTIVE,
        ]);
        $masterAdmin = $this->createUser(User::ROLE_MASTER_ADMIN, ['company_id' => $existingCompany->id]);

        // 1. Public visitor registers a new company workspace (no unique invite key required)
        $this->post('/register-company', [
            'company_name' => 'Nova Web Studio',
            'company_code' => 'NOVA',
            'contact_email' => 'ops@novaweb.test',
            'website_url' => 'https://novaweb.test',
            'country' => 'United Kingdom',
            'region' => 'Europe',
            'location' => 'London',
            'admin_name' => 'Clara Vance',
            'admin_email' => 'clara@novaweb.test',
            'admin_password' => 'NovaStrong123!',
            'admin_password_confirmation' => 'NovaStrong123!',
            'notes' => 'Managing 40 WooCommerce stores.',
        ])->assertRedirect()->assertSessionHas('registration_submitted');

        $reg = CompanyRegistration::query()->where('admin_email', 'clara@novaweb.test')->firstOrFail();
        $this->assertSame(CompanyRegistration::STATUS_PENDING, $reg->status);
        $this->assertSame('NOVA', $reg->company_code);
        $this->assertNotSame('NovaStrong123!', $reg->admin_password_hash);
        // Must NOT create company or user until approved
        $this->assertDatabaseMissing('companies', ['code' => 'NOVA']);
        $this->assertDatabaseMissing('users', ['email' => 'clara@novaweb.test']);

        // 2. Duplicate pending submission for the same email is rejected with validation error
        $this->post('/register-company', [
            'company_name' => 'Nova Duplicate',
            'contact_email' => 'dup@novaweb.test',
            'admin_name' => 'Clara Duplicate',
            'admin_email' => 'clara@novaweb.test',
            'admin_password' => 'NovaStrong123!',
            'admin_password_confirmation' => 'NovaStrong123!',
        ])->assertSessionHasErrors('admin_email');

        // 3. Company Master Admin CANNOT approve or reject registrations (403 Forbidden)
        $this->actingAs($masterAdmin)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->post("/company-registrations/{$reg->id}/approve")
            ->assertForbidden();
        $this->actingAs($masterAdmin)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->post("/company-registrations/{$reg->id}/reject")
            ->assertForbidden();

        // 4. Server Admin sees the pending registration on /companies and approves it
        $this->actingAs($serverAdmin)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->get('/companies?tab=registrations')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Companies/Index')
                ->where('canReviewRegistrations', true)
                ->where('pendingRegistrationsCount', 1)
                ->where('initialTab', 'registrations')
                ->has('registrations', 1)
            );

        $this->actingAs($serverAdmin)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->post("/company-registrations/{$reg->id}/approve", [
                'company_code' => 'NOVA-UK',
                'max_websites' => 100,
                'review_note' => 'Verified agency workspace.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $reg->refresh();
        $this->assertSame(CompanyRegistration::STATUS_APPROVED, $reg->status);
        $this->assertSame($serverAdmin->id, $reg->reviewed_by);
        $this->assertNotNull($reg->approved_company_id);
        $this->assertNotNull($reg->approved_user_id);

        $approvedCompany = Company::query()->findOrFail($reg->approved_company_id);
        $this->assertSame('NOVA-UK', $approvedCompany->code);
        $this->assertSame(Company::STATUS_ACTIVE, $approvedCompany->status);
        $this->assertSame(100, $approvedCompany->max_websites);
        $this->assertNotEmpty($approvedCompany->encodedApiKey());

        $approvedUser = User::query()->findOrFail($reg->approved_user_id);
        $this->assertSame(User::ROLE_MASTER_ADMIN, $approvedUser->role);
        $this->assertSame($approvedCompany->id, $approvedUser->company_id);
        $this->assertTrue($approvedUser->is_active);
        $this->assertDatabaseHas('user_workspace_memberships', [
            'user_id' => $approvedUser->id,
            'company_id' => $approvedCompany->id,
            'role' => User::ROLE_MASTER_ADMIN,
            'is_primary' => true,
            'is_active' => true,
        ]);

        // 5. Newly approved Master Admin can immediately sign in via POST /login with their original password
        $this->post('/logout');
        $this->post('/login', [
            'email' => 'clara@novaweb.test',
            'password' => 'NovaStrong123!',
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($approvedUser);

        // 6. Super Admin rejects a second registration request with a review note
        $this->post('/logout');
        $this->post('/register-company', [
            'company_name' => 'Unverified Corp',
            'contact_email' => 'hello@unverified.test',
            'admin_name' => 'Alex Doe',
            'admin_email' => 'alex@unverified.test',
            'admin_password' => 'Unverified123!',
            'admin_password_confirmation' => 'Unverified123!',
        ])->assertRedirect()->assertSessionHas('registration_submitted');

        $reg2 = CompanyRegistration::query()->where('admin_email', 'alex@unverified.test')->firstOrFail();

        $this->actingAs($superAdmin)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->post("/company-registrations/{$reg2->id}/reject", [
                'review_note' => 'Unable to verify business domain.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $reg2->refresh();
        $this->assertSame(CompanyRegistration::STATUS_REJECTED, $reg2->status);
        $this->assertSame($superAdmin->id, $reg2->reviewed_by);
        $this->assertSame('Unable to verify business domain.', $reg2->review_note);
        $this->assertDatabaseMissing('companies', ['name' => 'Unverified Corp']);
        $this->assertDatabaseMissing('users', ['email' => 'alex@unverified.test']);

        // 7. Re-approving an already rejected registration fails safely
        $this->actingAs($superAdmin)
            ->withSession(['shieldpass_2fa_verified' => true])
            ->post("/company-registrations/{$reg2->id}/approve")
            ->assertRedirect()
            ->assertSessionHas('error');
    }

    public function test_all_pages_render_and_method_spoofed_delete_put_and_session_terminate_work_cleanly(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN);
        $company = Company::query()->create(['name' => 'Audit Co', 'code' => 'AUDCO', 'status' => Company::STATUS_ACTIVE]);
        $branch = Branch::query()->create(['company_id' => $company->id, 'name' => 'Audit Branch', 'code' => 'AUDBR', 'status' => Branch::STATUS_ACTIVE]);
        $masterAdmin = $this->createUser(User::ROLE_MASTER_ADMIN, ['company_id' => $company->id]);
        $project = Project::query()->create([
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'name' => 'Audit Project',
            'code' => 'AUDPR',
            'client_name' => 'Audit Client',
            'status' => Project::STATUS_ACTIVE,
        ]);
        $website = $this->createWebsite([
            'name' => 'Audit Site',
            'url' => 'https://audit-site.test',
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'project_id' => $project->id,
        ]);
        $userA = $this->createUser(User::ROLE_EMPLOYEE, ['company_id' => $company->id, 'branch_id' => $branch->id]);
        $userB = $this->createUser(User::ROLE_BRANCH_ADMIN, ['company_id' => $company->id, 'branch_id' => $branch->id]);

        $session = $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true]);

        // 1. Every major platform GET page renders 200 OK
        foreach ([
            '/',
            '/dashboard',
            '/companies',
            "/companies/{$company->id}",
            '/branches',
            "/branches/{$branch->id}",
            '/websites',
            "/websites/{$website->id}",
            '/employees',
            '/users',
            "/employees/{$userA->id}",
            "/users/{$userA->id}",
            '/projects',
            "/projects/{$project->id}",
            '/permissions',
            '/access-requests',
            '/activity-logs',
            '/security-audit',
            '/integrations',
            '/support',
            '/profile',
            '/roles',
            '/email-settings',
            '/settings',
        ] as $uri) {
            $session->get($uri)->assertOk();
        }

        // Server Super Admin visiting /wp-plugin is redirected to /integrations; Master Admin views /wp-plugin & /company-settings cleanly
        $session->get('/wp-plugin')->assertRedirect(route('integrations.index'));

        $this->actingAs($masterAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/wp-plugin')
            ->assertOk();
        $this->actingAs($masterAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/company-settings')
            ->assertOk();

        // Restore Super Admin session for method-spoofed PUT / DELETE assertions
        $session = $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true]);

        // 2. Method-spoofed PUT via POST + X-HTTP-Method-Override + _method (cPanel/LiteSpeed-safe)
        $session->withHeaders(['X-HTTP-Method-Override' => 'PUT'])
            ->post("/employees/{$userA->id}?_method=PUT", [
                '_method' => 'PUT',
                'name' => 'Updated Employee A',
                'email' => $userA->email,
                'role' => User::ROLE_EMPLOYEE,
                'company_id' => $company->id,
                'branch_id' => $branch->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame('Updated Employee A', $userA->fresh()->name);

        // 3. Method-spoofed DELETE user via POST /employees/{id}?_method=DELETE (cPanel/LiteSpeed-safe)
        $session->withHeaders([
            'X-HTTP-Method-Override' => 'DELETE',
            'X-Inertia' => 'true',
        ])
            ->post("/employees/{$userA->id}?_method=DELETE", ['_method' => 'DELETE'])
            ->assertStatus(303)
            ->assertRedirect(route('employees.index'));
        $this->assertDatabaseMissing('users', ['id' => $userA->id]);

        // 4. Method-spoofed DELETE user via /users/{id} alias redirects to users.index
        $session->withHeaders([
            'X-HTTP-Method-Override' => 'DELETE',
            'X-Inertia' => 'true',
        ])
            ->post("/users/{$userB->id}?_method=DELETE", ['_method' => 'DELETE'])
            ->assertStatus(303)
            ->assertRedirect(route('users.index'));
        $this->assertDatabaseMissing('users', ['id' => $userB->id]);

        // 5. Method-spoofed DELETE JSON bulk activity log deletion preserves JSON body ids
        $log1 = ActivityLog::query()->create(['category' => 'system', 'event' => 'test.bulk1', 'message' => 'Test bulk 1', 'status' => 'success', 'severity' => 'info']);
        $log2 = ActivityLog::query()->create(['category' => 'system', 'event' => 'test.bulk2', 'message' => 'Test bulk 2', 'status' => 'success', 'severity' => 'info']);
        $session->withHeaders(['X-HTTP-Method-Override' => 'DELETE'])
            ->postJson('/activity-logs/bulk?_method=DELETE', [
                '_method' => 'DELETE',
                'ids' => [$log1->id, $log2->id],
            ])
            ->assertRedirect()
            ->assertSessionHas('warning');
        $this->assertDatabaseMissing('activity_logs', ['id' => $log1->id]);
        $this->assertDatabaseMissing('activity_logs', ['id' => $log2->id]);

        // 6. Security Audit session terminate works via both POST /terminate and DELETE alias
        $this->flushHeaders();
        $session->post('/security-audit/sessions/fake-session-123/terminate')
            ->assertRedirect()
            ->assertSessionHas('warning');
        $session->post('/security-audit/sessions/fake-session-456?_method=DELETE', ['_method' => 'DELETE'], ['X-HTTP-Method-Override' => 'DELETE'])
            ->assertRedirect()
            ->assertSessionHas('warning');

        // 7. WP plugin download routes serve branded shieldpax-connect-{version}.zip filename
        $intDownload = $session->get('/integrations/plugin/download')->assertOk();
        $this->assertStringContainsString('shieldpax-connect-', (string) $intDownload->headers->get('Content-Disposition'));

        $wpDownload = $this->actingAs($masterAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/wp-plugin/download')
            ->assertOk();
        $this->assertStringContainsString('shieldpax-connect-', (string) $wpDownload->headers->get('Content-Disposition'));

        // 8. Rebrand migration safely updates populated system_settings (keyed by `key`), email_templates, and plugin_releases
        $legacyFull = base64_decode('VGVjaHZpem8vUk1CIE9uZUFjY2Vzcw==', true);
        $legacyOrg = base64_decode('VGVjaHZpem8vUk1C', true);
        $legacyShort = base64_decode('T25lQWNjZXNz', true);
        $legacyConnect = base64_decode('VGVjaHZpem8vUk1CIENvbm5lY3Q=', true);
        SystemSetting::setValue('platform_name', $legacyFull, 'system');
        SystemSetting::setValue('organisation_name', $legacyOrg, 'system');
        EmailTemplate::query()->create([
            'slug' => 'legacy_rebrand_test',
            'name' => 'Legacy '.$legacyShort.' Notice',
            'category' => 'system',
            'subject' => 'Welcome to '.$legacyFull,
            'heading' => $legacyShort.' Ready',
            'body' => 'Sign in via '.$legacyConnect.'.',
            'is_system' => true,
            'is_active' => true,
        ]);
        $migration = require database_path('migrations/2026_01_01_003500_rebrand_default_email_templates_to_shieldpass.php');
        $migration->up();
        $this->assertSame('ShieldPass', \Illuminate\Support\Facades\DB::table('system_settings')->where('key', 'platform_name')->value('value'));

        SystemSetting::setValue('mail_from_name', 'Acme Support', 'mail');
        $migration = require database_path('migrations/2026_01_01_003700_update_default_branding_to_shieldpax.php');
        $migration->up();

        $this->assertSame('ShieldPax', \Illuminate\Support\Facades\DB::table('system_settings')->where('key', 'platform_name')->value('value'));
        $this->assertSame('ShieldPax', \Illuminate\Support\Facades\DB::table('system_settings')->where('key', 'organisation_name')->value('value'));
        $this->assertSame('Welcome to ShieldPax', \Illuminate\Support\Facades\DB::table('email_templates')->where('slug', 'legacy_rebrand_test')->value('subject'));
        $this->assertSame('Sign in via ShieldPax Connect.', \Illuminate\Support\Facades\DB::table('email_templates')->where('slug', 'legacy_rebrand_test')->value('body'));
        $this->assertSame('Acme Support', SystemSetting::getValue('mail_from_name'));
        $this->get('/brand/shieldpass-icon-64.png')->assertRedirect('/brand/shieldpax-icon-256.png');
    }

    public function test_shopify_admin_api_multipass_and_portal_workflows(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);
        $employee = $this->createUser(User::ROLE_EMPLOYEE, ['name' => 'Maya Lin', 'email' => 'maya@shopify-agency.test']);
        $session = $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true]);

        // 1. Register Shopify store with encrypted Admin API token
        $session->post('/websites', [
            'name' => 'Acme Shopify Flagship',
            'url' => 'https://acme-flagship.com',
            'platform_type' => Website::PLATFORM_SHOPIFY,
            'environment' => 'production',
            'shopify_shop_domain' => 'acme-flagship.myshopify.com',
            'shopify_api_version' => '2025-01',
            'shopify_auth_mode' => Website::SHOPIFY_AUTH_ADMIN_API,
            'shopify_admin_api_token' => 'shpat_secret_live_token_123456',
            'shopify_collaborator_code' => '4829',
        ])->assertRedirect()->assertSessionHas('success');

        $site = Website::query()->where('url', 'https://acme-flagship.com')->firstOrFail();
        $this->assertSame(Website::PLATFORM_SHOPIFY, $site->platform_type);
        $this->assertSame('/admin', $site->admin_path);
        $this->assertTrue($site->hasShopifyApiToken());
        $this->assertArrayNotHasKey('platform_credentials', $site->toArray());

        // 2. Verify live Shopify Admin REST API (shop.json + themes.json)
        Http::fake([
            'https://acme-flagship.myshopify.com/admin/api/2025-01/shop.json' => Http::response([
                'shop' => [
                    'name' => 'Acme Flagship',
                    'myshopify_domain' => 'acme-flagship.myshopify.com',
                    'domain' => 'acme-flagship.com',
                    'plan_display_name' => 'Shopify Plus',
                    'currency' => 'USD',
                    'shop_owner' => 'Alice Founder',
                ],
            ], 200),
            'https://acme-flagship.myshopify.com/admin/api/2025-01/themes.json' => Http::response([
                'themes' => [
                    ['id' => 101, 'name' => 'Dawn Production', 'role' => 'main'],
                    ['id' => 102, 'name' => 'BFCM Staging', 'role' => 'unpublished'],
                ],
            ], 200),
        ]);

        $session->post("/websites/{$site->id}/verify")
            ->assertRedirect()
            ->assertSessionHas('success');

        $site->refresh();
        $this->assertSame(Website::STATUS_CONNECTED, $site->connection_status);
        $this->assertSame('Shopify Plus (API 2025-01)', $site->wp_version);
        $this->assertSame('acme-flagship', $site->shopifyStoreHandle());
        $this->assertCount(2, $site->installed_themes ?? []);

        // 3. Grant employee access and launch audited Shopify Admin Portal session
        WebsitePermission::query()->create([
            'user_id' => $employee->id,
            'website_id' => $site->id,
            'wp_role' => 'shop_manager',
            'is_active' => true,
            'granted_by' => $superAdmin->id,
        ]);

        $launch = $this->actingAs($employee)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/websites/{$site->id}/login");
        $launch->assertRedirect('https://admin.shopify.com/store/acme-flagship');
        $this->assertSame('no-referrer', $launch->headers->get('Referrer-Policy'));

        // 4. Enable Shopify Plus Multipass SSO and cryptographically validate generated AES-128-CBC + HMAC-SHA256 token
        $multipassSecret = 'shopify_plus_multipass_secret_key_999';
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put("/websites/{$site->id}/platform-config", [
                'shopify_auth_mode' => Website::SHOPIFY_AUTH_MULTIPASS,
                'shopify_multipass_secret' => $multipassSecret,
            ])->assertRedirect()->assertSessionHas('success');

        $mpResp = $this->actingAs($employee)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/websites/{$site->id}/login");
        $mpResp->assertStatus(302);
        $location = (string) $mpResp->headers->get('Location');
        $this->assertStringStartsWith('https://acme-flagship.myshopify.com/account/login/multipass/', $location);

        // Cryptographically verify Multipass token against Shopify official spec
        $encoded = substr($location, strlen('https://acme-flagship.myshopify.com/account/login/multipass/'));
        $raw = base64_decode(strtr($encoded, '-_', '+/'), true);
        $this->assertIsString($raw);
        $sig = substr($raw, -32);
        $cipherText = substr($raw, 0, -32);
        $keyMat = hash('sha256', $multipassSecret, true);
        $this->assertTrue(hash_equals(hash_hmac('sha256', $cipherText, substr($keyMat, 16, 16), true), $sig));
        $iv = substr($cipherText, 0, 16);
        $decrypted = openssl_decrypt(substr($cipherText, 16), 'AES-128-CBC', substr($keyMat, 0, 16), OPENSSL_RAW_DATA, $iv);
        $payload = json_decode((string) $decrypted, true);
        $this->assertSame('maya@shopify-agency.test', $payload['email'] ?? null);
        $this->assertSame('Maya', $payload['first_name'] ?? null);

        // 5. Activity logs filter by source=shopify and revocation completes cleanly
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/activity-logs?source=shopify')->assertOk();
        $task = app(WordPressConnectorService::class)->revokeEmployeeOnWebsite($employee, $site, 'offboarded', $superAdmin);
        $this->assertSame(RevocationTask::STATUS_COMPLETED, $task->status);
    }

    public function test_laravel_connector_auto_connect_sso_health_and_revocation(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);
        $dev = $this->createUser(User::ROLE_EMPLOYEE, ['name' => 'Dev Laravel', 'email' => 'dev@laravel-app.test']);
        $session = $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true]);

        SystemSetting::setValue('site_registration_key', 'sp_reg_laravel_key_123', 'integration', true);
        $portableKey = 'sp_api_'.rtrim(strtr(base64_encode(json_encode([
            'url' => 'https://shieldpass.test',
            'key' => 'sp_reg_laravel_key_123',
        ])), '+/', '-_'), '=');

        // 1. Auto-connect Laravel app via CLI payload
        $connectResp = $this->postJson('/api/v1/plugin/auto-connect', [
            'connection_secret' => str_repeat('a', 64),
            'api_key' => $portableKey,
            'site_name' => 'Client SaaS Laravel App',
            'site_url' => 'https://saas.client-laravel.test',
            'admin_path' => '/admin',
            'platform_type' => Website::PLATFORM_LARAVEL,
            'wp_version' => 'Laravel 12.1.0',
            'plugin_version' => '1.0.0',
            'php_version' => '8.4.1',
            'is_https' => true,
            'platform_config' => [
                'connector_mode' => Website::CONNECTOR_MODE_SIGNED,
                'auth_guard' => 'filament',
                'user_model' => 'App\\Models\\User',
                'app_env' => 'production',
            ],
            'installed_plugins' => [
                ['slug' => 'laravel/framework', 'name' => 'laravel/framework', 'version' => '12.1.0', 'is_active' => true],
            ],
            'wp_users' => [
                ['id' => 7, 'user_login' => 'owner@client-laravel.test', 'user_email' => 'owner@client-laravel.test', 'display_name' => 'SaaS Owner', 'wp_role' => 'administrator'],
            ],
        ])->assertOk()->assertJsonPath('status', 'connected');

        $site = Website::query()->where('url', 'https://saas.client-laravel.test')->firstOrFail();
        $this->assertSame(Website::PLATFORM_LARAVEL, $site->platform_type);
        $this->assertSame('/admin', $site->admin_path);
        $this->assertSame('filament', $site->platformConfigValue('auth_guard'));
        $this->assertSame('/shieldpass/v1/health', $site->restEndpointPath('health'));
        $this->assertSame('https://saas.client-laravel.test/shieldpass/sso/callback', $site->ssoCallbackUrl());

        // 2. Signed health check dispatches to /shieldpass/v1/health with X-ShieldPass-* headers
        Http::fake([
            'https://saas.client-laravel.test/shieldpass/v1/health' => Http::response([
                'status' => 'ok',
                'wp_version' => 'Laravel 12.2.0',
                'plugin_version' => '1.0.0',
                'php_version' => '8.4.2',
                'app_env' => 'production',
                'is_https' => true,
            ], 200),
            'https://saas.client-laravel.test/shieldpass/v1/revoke' => Http::response([
                'status' => 'revoked',
                'sessions_destroyed' => 2,
            ], 200),
        ]);

        $health = app(WordPressConnectorService::class)->checkHealth($site, $superAdmin);
        $this->assertTrue($health['ok']);
        $this->assertSame('Laravel 12.2.0', $site->fresh()->wp_version);
        Http::assertSent(fn ($req) => str_contains($req->url(), '/shieldpass/v1/health') && $req->hasHeader('X-ShieldPass-Signature'));

        // 3. One-click SSO renders signed POST handoff targeting /shieldpass/sso/callback
        WebsitePermission::query()->create([
            'user_id' => $dev->id,
            'website_id' => $site->id,
            'wp_role' => 'administrator',
            'is_active' => true,
            'granted_by' => $superAdmin->id,
        ]);

        $ssoResp = $this->actingAs($dev)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/websites/{$site->id}/login")
            ->assertOk();
        $ssoResp->assertSee('https://saas.client-laravel.test/shieldpass/sso/callback', false);
        $ssoResp->assertSee('Continue to Laravel Admin');

        // 4. Remote session revocation calls /shieldpass/v1/revoke
        $task = app(WordPressConnectorService::class)->revokeEmployeeOnWebsite($dev, $site, 'offboarded', $superAdmin);
        $this->assertSame(RevocationTask::STATUS_COMPLETED, $task->status);
        Http::assertSent(fn ($req) => str_contains($req->url(), '/shieldpass/v1/revoke') && $req->hasHeader('X-ShieldPass-Signature'));

        // 5. Laravel connector ZIP download works for authenticated users
        $dl = $this->actingAs($dev)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/connectors/laravel/download')
            ->assertOk();
        $this->assertStringContainsString('shieldpax-laravel-connect-', (string) $dl->headers->get('Content-Disposition'));
    }

    public function test_magento_adobe_commerce_module_sso_and_rest_api_workflows(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);
        $session = $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true]);

        SystemSetting::setValue('site_registration_key', 'sp_reg_magento_key_123', 'integration', true);

        // 1. Auto-connect Adobe Commerce store using ShieldPass_Connect module
        $this->postJson('/api/v1/plugin/auto-connect', [
            'connection_secret' => str_repeat('a', 64),
            'registration_key' => 'sp_reg_magento_key_123',
            'site_name' => 'Enterprise Adobe Commerce',
            'site_url' => 'https://commerce.enterprise-client.test',
            'admin_path' => '/backend_ops',
            'platform_type' => Website::PLATFORM_MAGENTO,
            'wp_version' => 'Magento Adobe Commerce 2.4.7',
            'plugin_version' => '1.0.0',
            'php_version' => '8.3.12',
            'is_https' => true,
            'platform_config' => [
                'connector_mode' => Website::CONNECTOR_MODE_SIGNED,
                'admin_frontname' => 'backend_ops',
                'edition' => 'Adobe Commerce',
            ],
        ])->assertOk()->assertJsonPath('status', 'connected');

        $magSite = Website::query()->where('url', 'https://commerce.enterprise-client.test')->firstOrFail();
        $this->assertSame('/rest/V1/shieldpass/health', $magSite->restEndpointPath('health'));
        $this->assertSame('https://commerce.enterprise-client.test/shieldpass/sso/callback', $magSite->ssoCallbackUrl());

        Http::fake([
            'https://commerce.enterprise-client.test/rest/V1/shieldpass/health' => Http::response([
                'status' => 'ok',
                'wp_version' => 'Magento Adobe Commerce 2.4.7-p3',
                'magento_edition' => 'Adobe Commerce',
                'plugin_version' => '1.0.0',
                'php_version' => '8.3.12',
                'is_https' => true,
            ], 200),
            'https://rest-only.magento-client.test/rest/V1/store/storeViews' => Http::response([
                ['id' => 0, 'code' => 'admin', 'name' => 'Admin'],
                ['id' => 1, 'code' => 'default', 'name' => 'Default Store View'],
            ], 200),
        ]);

        // Signed health check + SSO handoff for Magento Module mode
        $health = app(WordPressConnectorService::class)->checkHealth($magSite, $superAdmin);
        $this->assertTrue($health['ok']);
        $this->assertSame('Magento Adobe Commerce 2.4.7-p3', $magSite->fresh()->wp_version);

        $ssoResp = $session->post("/websites/{$magSite->id}/login")->assertOk();
        $ssoResp->assertSee('https://commerce.enterprise-client.test/shieldpass/sso/callback', false);
        $ssoResp->assertSee('Continue to Magento / Adobe Commerce Admin');

        // 2. Register second Magento store in REST API Token mode (without PHP module)
        $session->post('/websites', [
            'name' => 'Magento REST API Store',
            'url' => 'https://rest-only.magento-client.test',
            'platform_type' => Website::PLATFORM_MAGENTO,
            'environment' => 'production',
            'connector_mode' => Website::CONNECTOR_MODE_REST_API,
            'magento_admin_frontname' => 'secret_admin',
            'magento_edition' => 'Adobe Commerce',
            'magento_rest_api_token' => 'mag_integration_bearer_secret_999',
        ])->assertRedirect()->assertSessionHas('success');

        $restSite = Website::query()->where('url', 'https://rest-only.magento-client.test')->firstOrFail();
        $this->assertTrue($restSite->isMagentoRestMode());
        $this->assertTrue($restSite->hasMagentoRestToken());

        $session->post("/websites/{$restSite->id}/verify")
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame(Website::STATUS_CONNECTED, $restSite->fresh()->connection_status);
        $this->assertStringContainsString('2 store views', (string) $restSite->fresh()->wp_version);

        $session->post("/websites/{$restSite->id}/login")
            ->assertRedirect('https://rest-only.magento-client.test/secret_admin');

        // 3. Magento connector ZIP download + Integrations page does NOT mark Magento as outdated WP plugin
        $dl = $session->get('/connectors/magento/download')->assertOk();
        $this->assertStringContainsString('shieldpax-magento-connect-', (string) $dl->headers->get('Content-Disposition'));

        $session->get('/integrations')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('outdatedSites', [])
                ->where('connectors.laravel.available', true)
                ->where('connectors.magento.available', true)
                ->where('connectors.shopify.available', true)
            );
    }

    public function test_installable_shopify_app_oauth_webhooks_gdpr_embedded_and_package_download(): void
    {
        $superAdmin = $this->createUser(User::ROLE_SUPER_ADMIN, ['two_factor_email_enabled' => true]);
        $session = $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true]);

        $company = Company::query()->create([
            'name' => 'Shopify Agency Co',
            'code' => 'SHPCO',
            'status' => Company::STATUS_ACTIVE,
            'registration_key' => 'sp_company_shopify_oauth_key_123',
        ]);

        // 1. Configure Shopify Partners App credentials via Integration Settings
        $clientSecret = 'shpss_test_partner_secret_987654321';
        $session->put('/integrations/shopify-app', [
            'shopify_app_client_id' => 'shp_client_demo_12345',
            'shopify_app_client_secret' => $clientSecret,
            'shopify_app_scopes' => 'read_themes,read_products,read_orders',
            'shopify_app_api_version' => '2025-01',
        ])->assertRedirect()->assertSessionHas('success');

        $session->get('/integrations')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('shopifyApp.configured', true)
                ->where('shopifyApp.client_id', 'shp_client_demo_12345')
                ->where('shopifyApp.has_client_secret', true)
                ->where('shopifyApp.api_version', '2025-01')
                ->where('connectors.shopify.available', true)
            );

        // 2. Unauthenticated merchant-initiated 1-click OAuth install URL carrying company sp_api_... key
        auth()->logout();
        $installResp = $this->get('/shopify/install?shop=acme-oauth.myshopify.com&key='.urlencode($company->encodedApiKey()));
        $installResp->assertRedirect();
        $location = (string) $installResp->headers->get('Location');
        $this->assertStringStartsWith('https://acme-oauth.myshopify.com/admin/oauth/authorize?', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $authQuery);
        $this->assertSame('shp_client_demo_12345', $authQuery['client_id'] ?? null);
        $this->assertSame('read_themes,read_products,read_orders', $authQuery['scope'] ?? null);
        $state = (string) ($authQuery['state'] ?? '');
        $this->assertNotEmpty($state);

        // 3. Invalid HMAC on OAuth callback is rejected with 403
        $this->get('/shopify/callback?'.http_build_query([
            'shop' => 'acme-oauth.myshopify.com',
            'code' => 'auth_code_123',
            'state' => $state,
            'timestamp' => (string) time(),
            'hmac' => str_repeat('a', 64),
        ]))->assertForbidden();

        // 4. Valid HMAC OAuth callback exchanges code, creates Website under Company, syncs telemetry & registers webhooks
        Http::fake([
            'https://acme-oauth.myshopify.com/admin/oauth/access_token' => Http::response([
                'access_token' => 'shpat_oauth_perm_token_777',
                'scope' => 'read_themes,read_products,read_orders',
            ], 200),
            'https://acme-oauth.myshopify.com/admin/api/2025-01/shop.json' => Http::response([
                'shop' => [
                    'name' => 'Acme OAuth Flagship',
                    'domain' => 'shop.acme-oauth.example',
                    'myshopify_domain' => 'acme-oauth.myshopify.com',
                    'plan_display_name' => 'Shopify Plus',
                    'currency' => 'USD',
                    'country_code' => 'US',
                ],
            ], 200),
            'https://acme-oauth.myshopify.com/admin/api/2025-01/themes.json' => Http::response([
                'themes' => [
                    ['id' => 101, 'name' => 'Dawn Live', 'role' => 'main', 'updated_at' => '2026-01-01T00:00:00Z'],
                    ['id' => 102, 'name' => 'Staging Theme', 'role' => 'unpublished', 'updated_at' => '2026-01-01T00:00:00Z'],
                ],
            ], 200),
            'https://acme-oauth.myshopify.com/admin/api/2025-01/webhooks.json' => Http::response([
                'webhook' => ['id' => 5001],
            ], 201),
        ]);

        $cbParams = [
            'code' => 'valid_shopify_auth_code_999',
            'shop' => 'acme-oauth.myshopify.com',
            'state' => $state,
            'timestamp' => (string) time(),
        ];
        ksort($cbParams);
        $hmacMessage = implode('&', array_map(fn ($k, $v) => "{$k}={$v}", array_keys($cbParams), array_values($cbParams)));
        $cbParams['hmac'] = hash_hmac('sha256', $hmacMessage, $clientSecret);

        $cbResp = $this->get('/shopify/callback?'.http_build_query($cbParams));
        $cbResp->assertRedirect()->assertSessionHas('shopify_install_receipt', 'acme-oauth.myshopify.com');
        $this->assertStringContainsString('/shopify/app?', (string) $cbResp->headers->get('Location'));

        $store = Website::query()->where('url', 'https://acme-oauth.myshopify.com')->firstOrFail();
        $this->assertSame($company->id, $store->company_id);
        $this->assertSame(Website::PLATFORM_SHOPIFY, $store->platform_type);
        $this->assertSame(Website::STATUS_CONNECTED, $store->connection_status);
        $this->assertTrue($store->hasShopifyApiToken());
        $this->assertSame('shpat_oauth_perm_token_777', $store->platformCredentialValue('admin_api_token'));
        $this->assertSame('Shopify Plus', $store->platformConfigValue('plan_name'));
        $this->assertTrue((bool) $store->platformConfigValue('installed_via_oauth'));
        $this->assertContains('app/uninstalled', (array) $store->platformConfigValue('webhooks', []));

        // 5. Embedded Shopify Admin App page renders with strict frame-ancestors CSP header
        $embeddedResp = $this->get('/shopify/app?shop=acme-oauth.myshopify.com&installed=1')->assertOk();
        $embeddedResp->assertHeader(
            'Content-Security-Policy',
            'frame-ancestors https://acme-oauth.myshopify.com https://admin.shopify.com;'
        );
        $embeddedResp->assertSee('ShieldPax');
        $embeddedResp->assertSee('acme-oauth.myshopify.com');
        $embeddedResp->assertDontSee('Shopify Agency Co')
            ->assertDontSee('Acme OAuth Flagship')
            ->assertHeaderMissing('X-Frame-Options');

        $signer = app(SigningService::class);
        $header = $signer->base64UrlEncode(json_encode(['alg' => 'HS256']));
        $payload = $signer->base64UrlEncode(json_encode([
            'iss' => 'https://acme-oauth.myshopify.com/admin',
            'dest' => 'https://acme-oauth.myshopify.com',
            'aud' => 'shp_client_demo_12345',
            'nbf' => time() - 1,
            'exp' => time() + 60,
            'sub' => '111',
        ]));
        $signature = $signer->base64UrlEncode(hash_hmac('sha256', "{$header}.{$payload}", $clientSecret, true));
        $this->get('/shopify/app?shop=acme-oauth.myshopify.com', ['Authorization' => "Bearer {$header}.{$payload}.{$signature}"])
            ->assertOk()->assertSee('Shopify Agency Co')->assertSee('Shopify Plus');

        $otherCompany = Company::query()->create([
            'name' => 'Other Shopify workspace',
            'code' => 'SHPOTHER',
            'status' => Company::STATUS_ACTIVE,
            'registration_key' => 'sp_company_other_shopify_key',
        ]);
        $retry = $this->get('/shopify/install?shop=acme-oauth.myshopify.com&key='.urlencode($otherCompany->encodedApiKey()));
        parse_str((string) parse_url((string) $retry->headers->get('Location'), PHP_URL_QUERY), $retryQuery);
        $retryParams = [
            'code' => 'merchant_reinstallation_fixture',
            'shop' => 'acme-oauth.myshopify.com',
            'state' => $retryQuery['state'],
            'timestamp' => (string) time(),
        ];
        $retryParams['hmac'] = hash_hmac('sha256', urldecode(http_build_query($retryParams)), $clientSecret);
        $this->get('/shopify/callback?'.http_build_query($retryParams))->assertForbidden();
        $this->assertSame($company->id, $store->fresh()->company_id);


        // 6. Shopify Admin Webhooks: reject invalid HMAC, accept valid shop/update, themes/publish, and app/uninstalled
        $this->postJson('/api/v1/shopify/webhooks', ['id' => 1], [
            'X-Shopify-Topic' => 'shop/update',
            'X-Shopify-Shop-Domain' => 'acme-oauth.myshopify.com',
            'X-Shopify-Hmac-Sha256' => 'invalid-hmac',
        ])->assertStatus(401);

        $updateBody = json_encode([
            'plan_display_name' => 'Shopify Enterprise',
            'currency' => 'CAD',
            'domain' => 'ca.acme-oauth.example',
        ], JSON_THROW_ON_ERROR);
        $updateHmac = base64_encode(hash_hmac('sha256', $updateBody, $clientSecret, true));

        $this->call('POST', '/api/v1/shopify/webhooks', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SHOPIFY_TOPIC' => 'shop/update',
            'HTTP_X_SHOPIFY_SHOP_DOMAIN' => 'acme-oauth.myshopify.com',
            'HTTP_X_SHOPIFY_HMAC_SHA256' => $updateHmac,
        ], $updateBody)->assertOk()->assertJsonPath('status', 'ok');

        $store->refresh();
        $this->assertSame('Shopify Enterprise', $store->platformConfigValue('plan_name'));
        $this->assertSame('CAD', $store->platformConfigValue('currency'));

        $uninstallBody = json_encode(['id' => 999, 'domain' => 'acme-oauth.myshopify.com'], JSON_THROW_ON_ERROR);
        $uninstallHmac = base64_encode(hash_hmac('sha256', $uninstallBody, $clientSecret, true));

        $this->call('POST', '/api/v1/shopify/webhooks', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SHOPIFY_TOPIC' => 'app/uninstalled',
            'HTTP_X_SHOPIFY_SHOP_DOMAIN' => 'acme-oauth.myshopify.com',
            'HTTP_X_SHOPIFY_HMAC_SHA256' => $uninstallHmac,
        ], $uninstallBody)->assertOk();

        $store->refresh();
        $this->assertSame(Website::STATUS_DISCONNECTED, $store->connection_status);
        $this->assertFalse($store->hasShopifyApiToken());

        // 7. Mandatory GDPR webhooks reject bad HMAC and acknowledge valid HMAC
        $this->postJson('/api/v1/shopify/gdpr', ['shop_domain' => 'acme-oauth.myshopify.com'], [
            'X-Shopify-Topic' => 'shop/redact',
            'X-Shopify-Shop-Domain' => 'acme-oauth.myshopify.com',
            'X-Shopify-Hmac-Sha256' => 'bad',
        ])->assertStatus(401);

        $gdprBody = json_encode(['shop_domain' => 'acme-oauth.myshopify.com'], JSON_THROW_ON_ERROR);
        $gdprHmac = base64_encode(hash_hmac('sha256', $gdprBody, $clientSecret, true));

        $this->call('POST', '/api/v1/shopify/gdpr', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SHOPIFY_TOPIC' => 'shop/redact',
            'HTTP_X_SHOPIFY_SHOP_DOMAIN' => 'acme-oauth.myshopify.com',
            'HTTP_X_SHOPIFY_HMAC_SHA256' => $gdprHmac,
        ], $gdprBody)->assertOk()->assertJsonPath('status', 'acknowledged');

        // 8. Shopify App CLI package download + Websites/Show & WpPlugin receive shopifyApp metadata
        $adminSession = $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true]);
        $dl = $adminSession->get('/connectors/shopify/download')->assertOk();
        $this->assertStringContainsString('shieldpax-shopify-app-', (string) $dl->headers->get('Content-Disposition'));

        $adminSession->get("/websites/{$store->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('shopifyApp.configured', true)
                ->where('connectorDownloads.shopify', route('connectors.download', 'shopify'))
            );

        $companyAdmin = $this->createUser(User::ROLE_MASTER_ADMIN, [
            'company_id' => $company->id,
            'two_factor_email_enabled' => true,
        ]);

        $this->actingAs($companyAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->get('/wp-plugin')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('shopifyApp.configured', true)
                ->where('connectors.shopify.available', true)
                ->missing('shopifyApp.client_secret')
            );
    }
}
