<?php

namespace Tests\Feature;

use App\Mail\TemplatedEmailMail;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\EmailTemplateService;
use App\Services\SmtpProviderCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Tests\TestCase;

class MultiSmtpDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private function createSuperAdmin(): User
    {
        return User::query()->create([
            'name' => 'Super Admin',
            'email' => 'superadmin@shieldpass.test',
            'password' => 'SuperSecret#2026',
            'role' => User::ROLE_SUPER_ADMIN,
            'is_active' => true,
            'two_factor_email_enabled' => true,
        ]);
    }

    public function test_symfony_smtp_transport_fixes_loopback_starttls_san_mismatch_and_plain_auto_tls(): void
    {
        $service = app(EmailTemplateService::class);
        $manager = new MailManager(app());

        // 1. Loopback 127.0.0.1 with STARTTLS must disable peer cert/SAN verification so cPanel Exim succeeds
        $loopbackConfig = $service->buildSmtpMailerConfig([
            'host' => '127.0.0.1',
            'port' => 587,
            'encryption' => 'tls',
            'verify_peer' => true, // even if true, loopback auto-relaxes SAN check
        ]);
        $this->assertFalse($loopbackConfig['verify_peer']);
        $this->assertTrue($loopbackConfig['auto_tls']);
        $this->assertNull($loopbackConfig['url']);

        /** @var EsmtpTransport $loopbackTransport */
        $loopbackTransport = $manager->createSymfonyTransport($loopbackConfig);
        /** @var SocketStream $loopbackStream */
        $loopbackStream = $loopbackTransport->getStream();
        $loopbackSsl = $loopbackStream->getStreamOptions()['ssl'] ?? [];
        $this->assertFalse($loopbackSsl['verify_peer'] ?? true);
        $this->assertFalse($loopbackSsl['verify_peer_name'] ?? true);

        // 2. Encryption = 'none' must disable Symfony's opportunistic auto_tls (stops forced STARTTLS)
        $plainConfig = $service->buildSmtpMailerConfig([
            'host' => '127.0.0.1',
            'port' => 25,
            'encryption' => 'none',
            'verify_peer' => false,
        ]);
        $this->assertFalse($plainConfig['auto_tls']);

        /** @var EsmtpTransport $plainTransport */
        $plainTransport = $manager->createSymfonyTransport($plainConfig);
        $this->assertFalse($plainTransport->isAutoTls());

        // 3. Cloud SMTP (Google / AWS SES / Brevo) with default verify_peer=true keeps strict TLS verification enabled
        $gmailConfig = $service->buildSmtpMailerConfig([
            'host' => 'smtp.gmail.com',
            'port' => 587,
            'encryption' => 'tls',
            'username' => 'alerts@agency.test',
            'password' => 'app-password-16ch',
            'verify_peer' => true,
        ]);
        $this->assertTrue($gmailConfig['verify_peer']);
        $this->assertTrue($gmailConfig['auto_tls']);

        /** @var EsmtpTransport $gmailTransport */
        $gmailTransport = $manager->createSymfonyTransport($gmailConfig);
        /** @var SocketStream $gmailStream */
        $gmailStream = $gmailTransport->getStream();
        $gmailSsl = $gmailStream->getStreamOptions()['ssl'] ?? [];
        $this->assertArrayNotHasKey('verify_peer', $gmailSsl);
        $this->assertTrue($gmailTransport->isAutoTls());

        // 4. Shared-host cPanel domain with verify_peer=false disables peer & SAN check cleanly
        $cpanelConfig = $service->buildSmtpMailerConfig([
            'host' => 'mail.client-domain.test',
            'port' => 465,
            'encryption' => 'ssl',
            'verify_peer' => false,
        ]);
        $this->assertSame('smtps', $cpanelConfig['scheme']);
        $this->assertFalse($cpanelConfig['verify_peer']);

        /** @var EsmtpTransport $cpanelTransport */
        $cpanelTransport = $manager->createSymfonyTransport($cpanelConfig);
        /** @var SocketStream $cpanelStream */
        $cpanelStream = $cpanelTransport->getStream();
        $cpanelSsl = $cpanelStream->getStreamOptions()['ssl'] ?? [];
        $this->assertFalse($cpanelSsl['verify_peer'] ?? true);
        $this->assertFalse($cpanelSsl['verify_peer_name'] ?? true);
    }

    public function test_multi_smtp_profiles_crud_provider_presets_encryption_and_rbac(): void
    {
        Mail::fake();

        $superAdmin = $this->createSuperAdmin();
        $employee = User::query()->create([
            'name' => 'Staff User',
            'email' => 'staff@shieldpass.test',
            'password' => 'StaffPass#2026',
            'role' => User::ROLE_EMPLOYEE,
            'is_active' => true,
            'two_factor_email_enabled' => true,
        ]);

        // Non-Super Admin is blocked from SMTP profile management
        $this->actingAs($employee)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/email-settings/smtp-profiles', [
                'name' => 'Unauthorized',
                'provider' => 'google',
                'host' => 'smtp.gmail.com',
                'port' => 587,
                'encryption' => 'tls',
            ])->assertForbidden();

        $session = $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true]);

        // 1. Create Primary AWS SES connection
        $session->post('/email-settings/smtp-profiles', [
            'name' => 'AWS SES Production',
            'provider' => 'aws_ses',
            'region' => 'us-east-1',
            'host' => 'email-smtp.us-east-1.amazonaws.com',
            'port' => 587,
            'encryption' => 'tls',
            'username' => 'AKIA_SES_USER',
            'password' => 'ses-super-secret-pass',
            'from_address' => 'no-reply@ses.agency.test',
            'from_name' => 'ShieldPass SES',
            'verify_peer' => true,
            'priority' => 1,
            'is_active' => true,
            'is_default' => true,
        ])->assertRedirect()->assertSessionHas('success');

        // 2. Create Backup Brevo connection
        $session->post('/email-settings/smtp-profiles', [
            'name' => 'Brevo Backup',
            'provider' => 'brevo',
            'host' => 'smtp-relay.brevo.com',
            'port' => 587,
            'encryption' => 'tls',
            'username' => '7a1b2c@smtp-brevo.com',
            'password' => 'xsmtpsib-secret-key',
            'verify_peer' => true,
            'priority' => 2,
            'is_active' => true,
            'is_default' => false,
        ])->assertRedirect()->assertSessionHas('success');

        // 3. Create Secondary Google Workspace connection
        $session->post('/email-settings/smtp-profiles', [
            'name' => 'Google Workspace',
            'provider' => 'google',
            'region' => 'gmail',
            'host' => 'smtp.gmail.com',
            'port' => 587,
            'encryption' => 'tls',
            'username' => 'alerts@agency.test',
            'password' => 'abcd efgh ijkl mnop',
            'verify_peer' => true,
            'priority' => 3,
            'is_active' => true,
            'is_default' => false,
        ])->assertRedirect()->assertSessionHas('success');

        // Verify encrypted storage in DB (never plaintext in raw column)
        $rawRow = SystemSetting::query()->where('key', 'mail_smtp_profiles')->firstOrFail();
        $this->assertTrue((bool) $rawRow->is_encrypted);
        $this->assertStringNotContainsString('ses-super-secret-pass', (string) $rawRow->value);
        $this->assertStringNotContainsString('xsmtpsib-secret-key', (string) $rawRow->value);

        // Verify EmailSettings Inertia props include all provider presets & 3 profiles without raw passwords
        $session->get('/email-settings')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('EmailSettings/Index')
                ->where('mailSettings.mail_mailer', 'smtp')
                ->has('smtpProviders.google')
                ->has('smtpProviders.aws_ses')
                ->has('smtpProviders.brevo')
                ->has('smtpProviders.mailgun')
                ->has('smtpProviders.sendgrid')
                ->has('smtpProviders.cpanel')
                ->has('smtpProfiles', 3)
                ->where('smtpProfiles.0.name', 'AWS SES Production')
                ->where('smtpProfiles.0.is_default', true)
                ->where('smtpProfiles.0.password_set', true)
                ->missing('smtpProfiles.0.password')
            );

        $service = app(EmailTemplateService::class);
        $profiles = $service->rawSmtpProfiles();
        $awsId = $profiles[0]['id'];
        $brevoId = $profiles[1]['id'];

        // 4. Update AWS SES without sending password -> encrypted password preserved
        $session->put("/email-settings/smtp-profiles/{$awsId}", [
            'name' => 'AWS SES EU-West',
            'provider' => 'aws_ses',
            'region' => 'eu-west-1',
            'host' => 'email-smtp.eu-west-1.amazonaws.com',
            'port' => 587,
            'encryption' => 'tls',
            'username' => 'AKIA_SES_USER',
            'password' => '',
            'verify_peer' => true,
            'priority' => 1,
            'is_active' => true,
            'is_default' => true,
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('ses-super-secret-pass', $service->findSmtpProfile($awsId)['password']);

        // 5. Test individual Brevo SMTP profile directly
        $session->post("/email-settings/smtp-profiles/{$brevoId}/test", [
            'test_email' => 'qa@agency.test',
        ])->assertRedirect()->assertSessionHas('success');

        Mail::assertSent(TemplatedEmailMail::class, 1);
        $this->assertSame('ok', $service->findSmtpProfile($brevoId)['last_test_status']);

        // 6. Promote Brevo to Primary
        $session->post("/email-settings/smtp-profiles/{$brevoId}/default")
            ->assertRedirect()
            ->assertSessionHas('success');

        $reordered = $service->rawSmtpProfiles();
        $this->assertSame($brevoId, $reordered[0]['id']);
        $this->assertTrue($reordered[0]['is_default']);
        $this->assertSame('smtp-relay.brevo.com', SystemSetting::getValue('mail_host'));

        // 7. Delete Primary (Brevo) -> automatically promotes next active connection
        $session->delete("/email-settings/smtp-profiles/{$brevoId}")
            ->assertRedirect()
            ->assertSessionHas('warning');

        $remaining = $service->rawSmtpProfiles();
        $this->assertCount(2, $remaining);
        $this->assertTrue($remaining[0]['is_default']);
    }

    public function test_multi_smtp_automatic_failover_and_opt_out(): void
    {
        $service = app(EmailTemplateService::class);
        SystemSetting::setValue('mail_mailer', 'smtp', 'mail');
        SystemSetting::setValue('mail_failover_enabled', '1', 'mail');

        $service->upsertSmtpProfile([
            'name' => 'AWS SES Primary',
            'provider' => 'aws_ses',
            'host' => 'email-smtp.us-east-1.amazonaws.com',
            'port' => 587,
            'encryption' => 'tls',
            'username' => 'AKIA_PRIMARY',
            'password' => 'secret-1',
            'priority' => 1,
            'is_active' => true,
            'is_default' => true,
        ]);

        $service->upsertSmtpProfile([
            'name' => 'Brevo Failover',
            'provider' => 'brevo',
            'host' => 'smtp-relay.brevo.com',
            'port' => 587,
            'encryption' => 'tls',
            'username' => 'user@smtp-brevo.com',
            'password' => 'xsmtpsib-2',
            'priority' => 2,
            'is_active' => true,
            'is_default' => false,
        ]);

        // 1. Primary fails -> automatically fails over to Brevo and succeeds
        $attemptedHosts = [];
        $result = $service->dispatchWithFailover(function (?array $profile) use (&$attemptedHosts): void {
            $attemptedHosts[] = Config::get('mail.mailers.smtp.host');
            if (($profile['provider'] ?? '') === 'aws_ses') {
                throw new RuntimeException('Simulated AWS SES throttle');
            }
        });

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['failover_used']);
        $this->assertSame('Brevo Failover', $result['provider_name']);
        $this->assertSame([
            'email-smtp.us-east-1.amazonaws.com',
            'smtp-relay.brevo.com',
        ], $attemptedHosts);

        // 2. When failover is disabled, stops after Primary fails
        SystemSetting::setValue('mail_failover_enabled', '0', 'mail');
        $attemptedNoFailover = [];
        $failedResult = $service->dispatchWithFailover(function () use (&$attemptedNoFailover): void {
            $attemptedNoFailover[] = Config::get('mail.mailers.smtp.host');
            throw new RuntimeException('Peer certificate subjectAltName did not match expected name');
        });

        $this->assertFalse($failedResult['ok']);
        $this->assertSame(['email-smtp.us-east-1.amazonaws.com'], $attemptedNoFailover);
        $this->assertStringContainsString('Verify TLS Certificate', (string) $failedResult['error']);
        $this->assertTrue(SmtpProviderCatalog::isLoopbackHost('127.0.0.1'));
        $this->assertTrue(SmtpProviderCatalog::isLoopbackHost('localhost'));
        $this->assertFalse(SmtpProviderCatalog::isLoopbackHost('smtp.gmail.com'));
    }
}
