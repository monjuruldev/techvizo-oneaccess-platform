<?php

namespace Tests\Feature;

use App\Mail\TemplatedEmailMail;
use App\Models\AccessRequest;
use App\Models\Branch;
use App\Models\Company;
use App\Models\CompanyRegistration;
use App\Models\SupportTicket;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Website;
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
            'from_name' => 'ShieldPax SES',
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

    public function test_all_lifecycle_emails_dispatch_on_register_add_account_access_requests_support_and_security_events(): void
    {
        Mail::fake();

        $superAdmin = $this->createSuperAdmin();
        SystemSetting::setValue('support_email', 'support-desk@shieldpass.test', 'mail');

        $company = Company::query()->create([
            'name' => 'Alpha Agency',
            'code' => 'ALPHA',
            'status' => Company::STATUS_ACTIVE,
            'registration_key' => 'sp_creg_alpha_email_test',
        ]);
        $branch = Branch::query()->create([
            'company_id' => $company->id,
            'name' => 'Dhaka Office',
            'code' => 'DHK',
            'status' => Branch::STATUS_ACTIVE,
            'registration_key' => 'sp_breg_dhk_email_test',
        ]);

        // 1. Admin adds a new employee account -> sends employee_welcome email
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/employees', [
                'name' => 'Nadia Hasan',
                'email' => 'nadia@alpha.test',
                'role' => User::ROLE_EMPLOYEE,
                'company_id' => $company->id,
                'branch_id' => $branch->id,
                'password' => 'NadiaPass#2026',
                'password_confirmation' => 'NadiaPass#2026',
            ])->assertRedirect()->assertSessionHas('success');

        Mail::assertSent(TemplatedEmailMail::class, fn (TemplatedEmailMail $mail) => $mail->hasTo('nadia@alpha.test')
            && str_contains($mail->renderedSubject, 'Welcome to')
            && str_contains($mail->renderedBody, 'nadia@alpha.test')
        );

        // 2. Admin creates a new company WITH Master Admin -> sends employee_welcome to Master Admin
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/companies', [
                'name' => 'Beta Digital',
                'code' => 'BETA',
                'status' => Company::STATUS_ACTIVE,
                'create_master_admin' => true,
                'master_admin_name' => 'Omar Faruk',
                'master_admin_email' => 'omar@beta.test',
                'master_admin_password' => 'BetaMaster#2026',
                'master_admin_password_confirmation' => 'BetaMaster#2026',
            ])->assertRedirect()->assertSessionHas('success');

        Mail::assertSent(TemplatedEmailMail::class, fn (TemplatedEmailMail $mail) => $mail->hasTo('omar@beta.test')
            && str_contains($mail->renderedSubject, 'Welcome to')
        );

        // 3. Public self-service Company Registration page renders Auth/Register + submission emails applicant & Super Admin
        auth()->logout();
        $this->get('/register')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Auth/Register')
                ->where('platformName', 'ShieldPax')
            );
        $this->get('/register-company')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Auth/Register'));
        $this->get('/?register=1')->assertRedirect('/register');

        $this->post('/register-company', [
            'company_name' => 'Gamma Studios',
            'company_code' => 'GAMMA',
            'contact_email' => 'hello@gamma.test',
            'admin_name' => 'Tania Roy',
            'admin_email' => 'tania@gamma.test',
            'admin_password' => 'GammaAdmin#2026',
            'admin_password_confirmation' => 'GammaAdmin#2026',
            'notes' => '15 WordPress & Shopify stores',
        ])->assertRedirect()->assertSessionHas('registration_submitted');

        Mail::assertSent(TemplatedEmailMail::class, fn (TemplatedEmailMail $mail) => $mail->hasTo('tania@gamma.test')
            && str_contains($mail->renderedSubject, 'Registration Received for Gamma Studios')
        );
        Mail::assertSent(TemplatedEmailMail::class, fn (TemplatedEmailMail $mail) => $mail->hasTo($superAdmin->email)
            && str_contains($mail->renderedSubject, 'New Company Registration: Gamma Studios')
        );

        // 4. Super Admin approves Company Registration -> sends branded Approved email to applicant
        $reg = CompanyRegistration::query()->where('admin_email', 'tania@gamma.test')->firstOrFail();
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/company-registrations/{$reg->id}/approve", [
                'review_note' => 'Approved immediately!',
            ])->assertRedirect()->assertSessionHas('success');

        Mail::assertSent(TemplatedEmailMail::class, fn (TemplatedEmailMail $mail) => $mail->hasTo('tania@gamma.test')
            && str_contains($mail->renderedSubject, 'Approved')
            && str_contains($mail->renderedBody, 'Approved immediately!')
        );

        // 5. Direct Workspace Assignment -> sends workspace_invitation notification to user
        $nadia = User::query()->where('email', 'nadia@alpha.test')->firstOrFail();
        $nadia->forceFill(['two_factor_email_enabled' => true])->save();
        $beta = Company::query()->where('code', 'BETA')->firstOrFail();
        $betaBranch = Branch::query()->create([
            'company_id' => $beta->id,
            'name' => 'Beta HQ',
            'code' => 'BHQ',
            'status' => Branch::STATUS_ACTIVE,
            'registration_key' => 'sp_breg_bhq_test',
        ]);

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/employees/{$nadia->id}/workspaces", [
                'company_id' => $beta->id,
                'branch_id' => $betaBranch->id,
                'role' => User::ROLE_EMPLOYEE,
            ])->assertRedirect()->assertSessionHas('success');

        Mail::assertSent(TemplatedEmailMail::class, fn (TemplatedEmailMail $mail) => $mail->hasTo('nadia@alpha.test')
            && str_contains($mail->renderedSubject, 'Beta Digital')
        );

        // 6. Access Request Submitted -> emails reviewer; Approved -> emails employee
        $site = Website::query()->create([
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'name' => 'Alpha Store',
            'url' => 'https://store.alpha.test',
            'platform_type' => Website::PLATFORM_WORDPRESS,
            'environment' => 'production',
            'site_key' => 'sp_site_alpha_email',
            'site_secret' => 'secret_alpha_email_123456',
            'connection_status' => Website::STATUS_CONNECTED,
            'is_active' => true,
        ]);

        $this->actingAs($nadia)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/access-requests', [
                'website_id' => $site->id,
                'requested_wp_role' => 'editor',
                'reason' => 'Need to publish campaign landing page',
            ])->assertRedirect()->assertSessionHas('success');

        Mail::assertSent(TemplatedEmailMail::class, fn (TemplatedEmailMail $mail) => $mail->hasTo($superAdmin->email)
            && str_contains($mail->renderedSubject, 'Access Request: Nadia Hasan requested Alpha Store')
        );

        $accessReq = AccessRequest::query()->where('user_id', $nadia->id)->firstOrFail();
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/access-requests/{$accessReq->id}/approve", [
                'approved_wp_role' => 'editor',
                'review_notes' => 'Approved for launch day',
            ])->assertRedirect()->assertSessionHas('success');

        Mail::assertSent(TemplatedEmailMail::class, fn (TemplatedEmailMail $mail) => $mail->hasTo('nadia@alpha.test')
            && str_contains($mail->renderedSubject, 'Access Request Approved: Alpha Store')
        );

        // 7. Support Ticket Submitted -> emails submitter & support desk; Admin Reply -> emails submitter
        $this->actingAs($nadia)->withSession(['shieldpass_2fa_verified' => true])
            ->post('/support', [
                'category' => 'support',
                'priority' => 'high',
                'subject' => 'Need help with staging sync',
                'message' => 'Staging plugin sync timed out after firewall update.',
            ])->assertRedirect()->assertSessionHas('success');

        $ticket = SupportTicket::query()->where('user_id', $nadia->id)->firstOrFail();
        Mail::assertSent(TemplatedEmailMail::class, fn (TemplatedEmailMail $mail) => $mail->hasTo('nadia@alpha.test')
            && str_contains($mail->renderedSubject, $ticket->ticket_number)
            && str_contains($mail->renderedSubject, 'Support Request Received')
        );
        Mail::assertSent(TemplatedEmailMail::class, fn (TemplatedEmailMail $mail) => $mail->hasTo('support-desk@shieldpass.test')
            && str_contains($mail->renderedSubject, $ticket->ticket_number)
        );

        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->put("/support/{$ticket->id}", [
                'status' => SupportTicket::STATUS_RESOLVED,
                'admin_reply' => 'Whitelist rule applied and sync confirmed working.',
            ])->assertRedirect()->assertSessionHas('success');

        Mail::assertSent(TemplatedEmailMail::class, fn (TemplatedEmailMail $mail) => $mail->hasTo('nadia@alpha.test')
            && str_contains($mail->renderedSubject, 'Support Team Updated Your Ticket')
            && str_contains($mail->renderedBody, 'Whitelist rule applied')
        );

        // 8. Employee Deactivation / Offboarding -> dispatches security_alert to support_email
        $this->actingAs($superAdmin)->withSession(['shieldpass_2fa_verified' => true])
            ->post("/employees/{$nadia->id}/deactivate", [
                'reason' => 'contractor_finished',
            ])->assertRedirect()->assertSessionHas('warning');

        Mail::assertSent(TemplatedEmailMail::class, fn (TemplatedEmailMail $mail) => $mail->hasTo('support-desk@shieldpass.test')
            && str_contains($mail->renderedSubject, '[Security Alert] Employee Offboarded & Revoked')
        );
    }

    public function test_sender_fallback_promotes_log_driver_to_smtp_and_surfaces_delivery_status(): void
    {
        $service = app(EmailTemplateService::class);
        Config::set('mail.from.address', 'no-reply@example.com');

        // 1. Placeholder From Address falls back cleanly to authenticated SMTP username email
        SystemSetting::setValue('mail_mailer', 'log', 'mail');
        $service->upsertSmtpProfile([
            'name' => 'wmihosting Mail',
            'provider' => 'cpanel',
            'host' => 'mail.wmihosting.com',
            'port' => 465,
            'encryption' => 'ssl',
            'username' => 'noreply@wmihosting.com',
            'password' => 'secret-pass',
            'verify_peer' => false,
            'is_active' => true,
            'is_default' => true,
        ]);

        // Creating an active SMTP profile promotes mail_mailer out of 'log'/'env' to 'smtp'
        $this->assertSame('smtp', SystemSetting::getValue('mail_mailer'));

        $profile = $service->rawSmtpProfiles()[0];
        $this->assertSame('noreply@wmihosting.com', $service->resolveSenderAddress($profile));

        // 2. When mailer is left on 'env', dispatchWithFailover still uses active SMTP profiles
        SystemSetting::setValue('mail_mailer', 'env', 'mail');
        $usedHost = null;
        $envFallbackDispatch = $service->dispatchWithFailover(function (?array $active) use (&$usedHost): void {
            $usedHost = $active['host'] ?? null;
        });
        $this->assertTrue($envFallbackDispatch['ok']);
        $this->assertSame('mail.wmihosting.com', $usedHost);

        // 3. When notifications are disabled, registration does not falsely claim confirmation email dispatched
        SystemSetting::setValue('mail_enable_notifications', '0', 'mail');
        $res = $this->post('/register-company', [
            'company_name' => 'Delta Cloud',
            'company_code' => 'DELTA',
            'contact_email' => 'hello@delta.test',
            'admin_name' => 'Samir Roy',
            'admin_email' => 'samir@delta.test',
            'admin_password' => 'DeltaPass#2026',
            'admin_password_confirmation' => 'DeltaPass#2026',
        ]);
        $res->assertRedirect();
        $flash = (string) session('registration_submitted');
        $this->assertStringContainsString('pending', $flash);
        $this->assertStringNotContainsString('confirmation email has been dispatched', $flash);
    }
}
