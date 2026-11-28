<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\BrandingService;
use App\Services\EmailTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BrandingSettingsTest extends TestCase
{
    use RefreshDatabase;

    private string $tinyPng;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tinyPng = (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
        );
    }

    protected function tearDown(): void
    {
        // Clean up any files written to storage/app/brand during tests
        foreach (BrandingService::SLOTS as $slot) {
            app(BrandingService::class)->deleteAsset($slot);
        }
        $brandDir = storage_path('app/brand');
        if (is_dir($brandDir)) {
            File::cleanDirectory($brandDir);
        }

        parent::tearDown();
    }

    private function createSuperAdmin(): User
    {
        return User::query()->create([
            'name' => 'Super Admin',
            'email' => 'superadmin@example.test',
            'password' => 'SuperSecret#2026',
            'role' => User::ROLE_SUPER_ADMIN,
            'is_active' => true,
        ]);
    }

    private function createServerAdmin(): User
    {
        return User::query()->create([
            'name' => 'Server Admin',
            'email' => 'serveradmin@example.test',
            'password' => 'SecretPass#2026',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }

    public function test_default_branding_is_shared_to_inertia_and_blade_views(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Auth/Login')
            ->where('appName', 'ShieldPax')
            ->where('organisationName', 'ShieldPax')
            ->where('branding.platform_name', 'ShieldPax')
            ->where('branding.organisation_name', 'ShieldPax')
            ->where('branding.has_custom_icon', false)
            ->where('branding.has_custom_logo_light', false)
            ->where('branding.has_custom_logo_dark', false)
            ->where('branding.icon_url', '/brand/shieldpax-icon.svg')
            ->where('branding.logo_light_url', '/brand/shieldpax-logo-light.svg')
            ->where('branding.logo_dark_url', '/brand/shieldpax-logo-dark.svg')
        );
    }

    public function test_non_super_admin_cannot_upload_or_delete_brand_assets(): void
    {
        $admin = $this->createServerAdmin();

        $file = UploadedFile::fake()->createWithContent('icon.png', $this->tinyPng);

        $this->actingAs($admin)
            ->post('/settings/brand-asset', [
                'slot' => BrandingService::SLOT_ICON,
                'file' => $file,
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->delete('/settings/brand-asset/icon')
            ->assertForbidden();
    }

    public function test_super_admin_can_upload_serve_and_reset_custom_logos_and_icon(): void
    {
        $superAdmin = $this->createSuperAdmin();

        $logoLight = UploadedFile::fake()->createWithContent('logo-light.png', $this->tinyPng);
        $iconSvg = UploadedFile::fake()->createWithContent(
            'brand-icon.svg',
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><rect width="24" height="24" rx="6" fill="#0ea5e9"/></svg>'
        );

        $this->actingAs($superAdmin)
            ->post('/settings/brand-asset', [
                'slot' => BrandingService::SLOT_LOGO_LIGHT,
                'file' => $logoLight,
            ])
            ->assertRedirect();

        $this->actingAs($superAdmin)
            ->post('/settings/brand-asset', [
                'slot' => BrandingService::SLOT_ICON,
                'file' => $iconSvg,
            ])
            ->assertRedirect();

        $resolved = app(BrandingService::class)->resolve();
        $this->assertTrue($resolved['has_custom_logo_light']);
        $this->assertFalse($resolved['has_custom_logo_dark']);
        $this->assertTrue($resolved['has_custom_icon']);
        $this->assertStringStartsWith('/brand/asset/logo_light?v=', $resolved['logo_light_url']);
        // Dark logo falls back to uploaded light logo when no dark-specific logo is uploaded
        $this->assertSame($resolved['logo_light_url'], $resolved['logo_dark_url']);
        $this->assertStringStartsWith('/brand/asset/icon?v=', $resolved['icon_url']);
        $this->assertSame('image/svg+xml', $resolved['favicon_mime']);

        // Public serving route works without authentication (for login/register/emails) and includes nosniff + SVG CSP sandbox
        $this->get($resolved['logo_light_url'])
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $svgResponse = $this->get($resolved['icon_url']);
        $svgResponse->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('sandbox', (string) $svgResponse->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('img-src data:', (string) $svgResponse->headers->get('Content-Security-Policy'));

        // Authenticated dashboard/settings page + unauthenticated login page reflect uploaded branding & favicon
        $this->actingAs($superAdmin)
            ->get('/settings')
            ->assertOk()
            ->assertSee($resolved['icon_url'], false)
            ->assertInertia(fn (Assert $page) => $page
                ->where('branding.has_custom_icon', true)
                ->where('branding.has_custom_logo_light', true)
                ->where('branding.icon_url', $resolved['icon_url'])
                ->where('branding.logo_light_url', $resolved['logo_light_url'])
            );

        $this->post('/logout')->assertRedirect();

        $this->get('/login')
            ->assertOk()
            ->assertSee($resolved['icon_url'], false)
            ->assertInertia(fn (Assert $page) => $page
                ->where('branding.has_custom_icon', true)
                ->where('branding.has_custom_logo_light', true)
                ->where('branding.icon_url', $resolved['icon_url'])
                ->where('branding.logo_light_url', $resolved['logo_light_url'])
            );

        // Reset light logo & verify it restores default and returns 404 on /brand/asset/logo_light
        $this->actingAs($superAdmin)
            ->delete('/settings/brand-asset/logo_light')
            ->assertRedirect();

        $this->get('/brand/asset/logo_light')->assertNotFound();

        $afterReset = app(BrandingService::class)->resolve();
        $this->assertFalse($afterReset['has_custom_logo_light']);
        $this->assertSame('/brand/shieldpax-logo-light.svg', $afterReset['logo_light_url']);
    }

    public function test_malicious_svg_upload_with_script_is_rejected(): void
    {
        $superAdmin = $this->createSuperAdmin();

        $evilSvg = UploadedFile::fake()->createWithContent(
            'evil.svg',
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><circle cx="10" cy="10" r="8"/></svg>'
        );

        $this->actingAs($superAdmin)
            ->post('/settings/brand-asset', [
                'slot' => BrandingService::SLOT_ICON,
                'file' => $evilSvg,
            ])
            ->assertSessionHasErrors('file');

        $this->assertFalse(app(BrandingService::class)->resolve()['has_custom_icon']);
    }

    public function test_updating_platform_organisation_and_tagline_propagates_globally(): void
    {
        $superAdmin = $this->createSuperAdmin();

        $this->actingAs($superAdmin)
            ->put('/settings', [
                'platform_name' => 'NovaGate SSO',
                'organisation_name' => 'NovaGate Digital Ltd',
                'brand_tagline' => 'Enterprise Agency Access Hub',
                'enforce_2fa_all' => false,
                'enforce_2fa_admins' => false,
                'audit_retention_days' => 90,
            ])
            ->assertRedirect();

        $this->assertSame('NovaGate SSO', SystemSetting::getValue('platform_name'));
        $this->assertSame('NovaGate Digital Ltd', SystemSetting::getValue('organisation_name'));
        $this->assertSame('Enterprise Agency Access Hub', SystemSetting::getValue('brand_tagline'));

        // Guest Login, Register, and Home pages reflect custom branding globally
        $this->post('/logout')->assertRedirect();

        $this->get('/login')
            ->assertOk()
            ->assertSee('<title inertia>NovaGate SSO</title>', false)
            ->assertInertia(fn (Assert $page) => $page
                ->where('appName', 'NovaGate SSO')
                ->where('organisationName', 'NovaGate Digital Ltd')
                ->where('platformName', 'NovaGate SSO')
                ->where('branding.platform_name', 'NovaGate SSO')
                ->where('branding.organisation_name', 'NovaGate Digital Ltd')
                ->where('branding.tagline', 'Enterprise Agency Access Hub')
            );

        $this->get('/register')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('appName', 'NovaGate SSO')
                ->where('organisationName', 'NovaGate Digital Ltd')
                ->where('platformName', 'NovaGate SSO')
                ->where('branding.tagline', 'Enterprise Agency Access Hub')
            );

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('platformName', 'NovaGate SSO')
                ->where('appName', 'NovaGate SSO')
                ->where('branding.tagline', 'Enterprise Agency Access Hub')
            );

        // Blade SSO handoff view reflects global branding
        $handoffHtml = view('sso.handoff', [
            'websiteName' => 'Client WP',
            'websiteUrl' => 'https://client.example.test',
            'callbackUrl' => 'https://client.example.test/wp-login.php',
            'wpRole' => 'administrator',
            'wpUserLogin' => 'wpadmin',
            'ttl' => 60,
            'siteKey' => 'sp_site_123',
            'token' => 'tok_123',
        ])->render();
        $this->assertStringContainsString('NovaGate SSO', $handoffHtml);

        // WebsiteController validation error uses dynamic platform name
        $website = \App\Models\Website::query()->create([
            'name' => 'Test WP',
            'url' => 'https://existing-site.example.test',
            'platform' => 'wordpress',
            'connection_status' => 'connected',
            'site_key' => 'sp_site_test_1',
            'site_secret' => 'secret123',
        ]);
        $this->actingAs($superAdmin)
            ->post('/websites', [
                'name' => 'Duplicate WP',
                'url' => $website->url,
                'platform' => 'wordpress',
            ])
            ->assertSessionHasErrors([
                'url' => 'This website URL is already registered in NovaGate SSO.',
            ]);

        // EmailTemplateService substitutes configured platform_name across default templates
        $templateService = app(EmailTemplateService::class);
        $templateService->ensureDefaultTemplates();
        $welcomeTemplate = \App\Models\EmailTemplate::query()->where('slug', 'employee_welcome')->firstOrFail();
        $renderedEmail = $templateService->render($welcomeTemplate, [
            'user_name' => 'Alex',
            'user_email' => 'alex@example.test',
            'role_name' => 'Employee',
            'company_name' => 'Client Co',
            'branch_name' => 'Main',
            'login_url' => 'https://portal.example.test/login',
        ]);
        $this->assertStringContainsString('NovaGate SSO', $renderedEmail['subject']);
        $this->assertStringContainsString('Sign In to NovaGate SSO', $renderedEmail['cta_label']);
        $this->assertStringNotContainsString('ShieldPax', $renderedEmail['subject']);
    }

    public function test_png_icon_updates_favicon_mime_and_plain_svg_without_xml_prolog_uploads_cleanly(): void
    {
        $superAdmin = $this->createSuperAdmin();

        $pngIcon = UploadedFile::fake()->createWithContent('icon.png', $this->tinyPng);
        $this->actingAs($superAdmin)
            ->post('/settings/brand-asset', [
                'slot' => BrandingService::SLOT_ICON,
                'file' => $pngIcon,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $resolvedPng = app(BrandingService::class)->resolve();
        $this->assertSame('image/png', $resolvedPng['favicon_mime']);

        $this->get('/settings')
            ->assertOk()
            ->assertSee('type="image/png"', false)
            ->assertSee($resolvedPng['favicon_url'], false);

        // SVG without XML prolog (detected as text/plain by finfo) uploads cleanly for logo_dark
        $plainSvg = UploadedFile::fake()->createWithContent(
            'brand-dark.svg',
            '<svg viewBox="0 0 120 32" xmlns="http://www.w3.org/2000/svg"><text x="4" y="22">Brand</text></svg>'
        );
        $this->actingAs($superAdmin)
            ->post('/settings/brand-asset', [
                'slot' => BrandingService::SLOT_LOGO_DARK,
                'file' => $plainSvg,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $resolvedBoth = app(BrandingService::class)->resolve();
        $this->assertTrue($resolvedBoth['has_custom_logo_dark']);
        $this->get($resolvedBoth['logo_dark_url'])
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml; charset=utf-8');

        // Connector branding payload used by WP plugin & connectors reflects uploaded branding dynamically
        $this->actingAs($superAdmin)->put('/settings', [
            'platform_name' => 'ShieldPax',
            'organisation_name' => 'ShieldPax Security',
            'brand_tagline' => 'One Click. Every Website. Securely',
            'enforce_2fa_all' => false,
            'enforce_2fa_admins' => false,
            'audit_retention_days' => 90,
        ])->assertRedirect();

        $connectorBrand = app(BrandingService::class)->connectorBranding();
        $this->assertSame('ShieldPax', $connectorBrand['platform_name']);
        $this->assertSame('One Click. Every Website. Securely', $connectorBrand['brand_tagline']);
        $this->assertStringContainsString('/brand/asset/logo_dark', $connectorBrand['platform_logo_url']);
        $this->assertStringContainsString('/brand/asset/icon', $connectorBrand['platform_icon_url']);
    }

    public function test_shieldpax_platform_name_automatically_resolves_builtin_svg_and_png_logos_without_manual_upload(): void
    {
        $superAdmin = $this->createSuperAdmin();

        $this->actingAs($superAdmin)->put('/settings', [
            'platform_name' => 'ShieldPax',
            'organisation_name' => 'ShieldPax Security',
            'brand_tagline' => 'One Click. Every Website. Securely',
            'enforce_2fa_all' => false,
            'enforce_2fa_admins' => false,
            'audit_retention_days' => 90,
        ])->assertRedirect();

        $resolved = app(BrandingService::class)->resolve();
        $this->assertTrue($resolved['has_builtin_lockup']);
        $this->assertSame('/brand/shieldpax-logo-light.svg', $resolved['logo_light_url']);
        $this->assertSame('/brand/shieldpax-logo-dark.svg', $resolved['logo_dark_url']);
        $this->assertSame('/brand/shieldpax-icon.svg', $resolved['icon_url']);
        $this->assertStringEndsWith('/brand/shieldpax-logo-dark.png', $resolved['email_logo_dark_url']);

        $connectorBrand = app(BrandingService::class)->connectorBranding();
        $this->assertSame('ShieldPax', $connectorBrand['platform_name']);
        $this->assertStringContainsString('/brand/shieldpax-logo-light.svg', $connectorBrand['platform_logo_url']);
        $this->assertStringContainsString('/brand/shieldpax-icon.svg', $connectorBrand['platform_icon_url']);

        $this->post('/logout')->assertRedirect();

        $this->get('/login')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->where('branding.has_builtin_lockup', true)
            ->where('branding.logo_light_url', '/brand/shieldpax-logo-light.svg')
            ->where('branding.logo_dark_url', '/brand/shieldpax-logo-dark.svg')
            ->where('branding.icon_url', '/brand/shieldpax-icon.svg')
        );
        $this->get('/register')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->where('branding.has_builtin_lockup', true)
            ->where('branding.logo_light_url', '/brand/shieldpax-logo-light.svg')
        );
    }

    public function test_use_text_logo_toggle_switches_between_full_logo_and_styled_two_tone_text_lockup(): void
    {
        $superAdmin = $this->createSuperAdmin();

        $this->actingAs($superAdmin)->put('/settings', [
            'platform_name' => 'ShieldPax',
            'organisation_name' => 'ShieldPax Security',
            'brand_tagline' => 'One Click. Every Website. Securely',
            'use_text_logo' => true,
            'enforce_2fa_all' => false,
            'enforce_2fa_admins' => false,
            'audit_retention_days' => 90,
        ])->assertRedirect();

        $resolved = app(BrandingService::class)->resolve();
        $this->assertTrue($resolved['use_text_logo']);
        $this->assertFalse($resolved['has_builtin_lockup']);
        $this->assertSame('Shield', $resolved['wordmark_primary']);
        $this->assertSame('Pax', $resolved['wordmark_accent']);

        $connectorBrand = app(BrandingService::class)->connectorBranding();
        $this->assertSame('1', $connectorBrand['use_text_logo']);
        $this->assertSame('', $connectorBrand['platform_logo_url']);
        $this->assertStringContainsString('/brand/shieldpax-icon.svg', $connectorBrand['platform_icon_url']);

        // Blade views render icon + two-tone wordmark + tagline when use_text_logo is enabled
        $handoffHtml = view('sso.handoff', [
            'websiteName' => 'Client WP',
            'websiteUrl' => 'https://client.example.test',
            'callbackUrl' => 'https://client.example.test/wp-login.php',
            'wpRole' => 'administrator',
            'wpUserLogin' => 'wpadmin',
            'ttl' => 60,
            'siteKey' => 'sp_site_123',
            'token' => 'tok_123',
        ])->render();
        $this->assertStringContainsString('>Shield<', $handoffHtml);
        $this->assertStringContainsString('>Pax<', $handoffHtml);
        $this->assertStringContainsString('One Click. Every Website. Securely', $handoffHtml);

        $this->post('/logout')->assertRedirect();

        $this->get('/login')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->where('branding.use_text_logo', true)
            ->where('branding.wordmark_primary', 'Shield')
            ->where('branding.wordmark_accent', 'Pax')
        );

        // Toggle back OFF restores full logo lockup
        $this->actingAs($superAdmin)->put('/settings', [
            'platform_name' => 'ShieldPax',
            'organisation_name' => 'ShieldPax Security',
            'brand_tagline' => 'One Click. Every Website. Securely',
            'use_text_logo' => false,
            'enforce_2fa_all' => false,
            'enforce_2fa_admins' => false,
            'audit_retention_days' => 90,
        ])->assertRedirect();

        $restored = app(BrandingService::class)->resolve();
        $this->assertFalse($restored['use_text_logo']);
        $this->assertTrue($restored['has_builtin_lockup']);
        $this->assertStringContainsString('/brand/shieldpax-icon-email.png?v=', $restored['email_icon_url']);

        // Even when a custom SVG icon is uploaded, email_icon_url serves a full raster PNG icon for email clients
        $svgIcon = UploadedFile::fake()->createWithContent(
            'custom-icon.svg',
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64"><circle cx="32" cy="32" r="28" fill="#09090b"/></svg>'
        );
        $this->actingAs($superAdmin)->post('/settings/brand-asset', [
            'slot' => BrandingService::SLOT_ICON,
            'file' => $svgIcon,
        ])->assertRedirect();

        $withSvgIcon = app(BrandingService::class)->resolve();
        $this->assertTrue($withSvgIcon['has_custom_icon']);
        $this->assertStringContainsString('/brand/shieldpax-icon-email.png?v=', $withSvgIcon['email_icon_url']);
    }
}
