<?php

namespace App\Services;

class SmtpProviderCatalog
{
    /**
     * Built-in SMTP provider presets (Google, AWS SES, Brevo, Mailgun, SendGrid, Postmark, Resend, Microsoft 365, Zoho, cPanel, Custom).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function providers(): array
    {
        return [
            'google' => [
                'id' => 'google',
                'name' => 'Google / Gmail',
                'short_name' => 'Google',
                'badge_color' => 'red',
                'host' => 'smtp.gmail.com',
                'port' => 587,
                'encryption' => 'tls',
                'verify_peer' => true,
                'username_label' => 'Gmail / Google Workspace Email',
                'username_placeholder' => 'notifications@yourdomain.com',
                'password_label' => 'Google 16-Char App Password',
                'password_placeholder' => 'xxxx xxxx xxxx xxxx',
                'default_username' => '',
                'regions' => [
                    ['value' => 'gmail', 'label' => 'Gmail / Workspace SMTP (smtp.gmail.com)', 'host' => 'smtp.gmail.com'],
                    ['value' => 'relay', 'label' => 'Workspace SMTP Relay (smtp-relay.gmail.com)', 'host' => 'smtp-relay.gmail.com'],
                ],
                'help' => 'Enable 2-Step Verification on your Google account, then generate a 16-character App Password under Google Account → Security → App Passwords. Use port 587 (STARTTLS) or 465 (SSL).',
            ],
            'aws_ses' => [
                'id' => 'aws_ses',
                'name' => 'Amazon AWS SES',
                'short_name' => 'AWS SES',
                'badge_color' => 'amber',
                'host' => 'email-smtp.us-east-1.amazonaws.com',
                'port' => 587,
                'encryption' => 'tls',
                'verify_peer' => true,
                'username_label' => 'SES SMTP Username (IAM SMTP Access Key)',
                'username_placeholder' => 'AKIAIOSFODNN7EXAMPLE',
                'password_label' => 'SES SMTP Password',
                'password_placeholder' => 'Derived SES SMTP password',
                'default_username' => '',
                'regions' => [
                    ['value' => 'us-east-1', 'label' => 'US East (N. Virginia — us-east-1)', 'host' => 'email-smtp.us-east-1.amazonaws.com'],
                    ['value' => 'us-east-2', 'label' => 'US East (Ohio — us-east-2)', 'host' => 'email-smtp.us-east-2.amazonaws.com'],
                    ['value' => 'us-west-2', 'label' => 'US West (Oregon — us-west-2)', 'host' => 'email-smtp.us-west-2.amazonaws.com'],
                    ['value' => 'eu-west-1', 'label' => 'Europe (Ireland — eu-west-1)', 'host' => 'email-smtp.eu-west-1.amazonaws.com'],
                    ['value' => 'eu-central-1', 'label' => 'Europe (Frankfurt — eu-central-1)', 'host' => 'email-smtp.eu-central-1.amazonaws.com'],
                    ['value' => 'eu-west-2', 'label' => 'Europe (London — eu-west-2)', 'host' => 'email-smtp.eu-west-2.amazonaws.com'],
                    ['value' => 'ap-south-1', 'label' => 'Asia Pacific (Mumbai — ap-south-1)', 'host' => 'email-smtp.ap-south-1.amazonaws.com'],
                    ['value' => 'ap-southeast-1', 'label' => 'Asia Pacific (Singapore — ap-southeast-1)', 'host' => 'email-smtp.ap-southeast-1.amazonaws.com'],
                    ['value' => 'ap-southeast-2', 'label' => 'Asia Pacific (Sydney — ap-southeast-2)', 'host' => 'email-smtp.ap-southeast-2.amazonaws.com'],
                    ['value' => 'ap-northeast-1', 'label' => 'Asia Pacific (Tokyo — ap-northeast-1)', 'host' => 'email-smtp.ap-northeast-1.amazonaws.com'],
                    ['value' => 'ca-central-1', 'label' => 'Canada (Central — ca-central-1)', 'host' => 'email-smtp.ca-central-1.amazonaws.com'],
                    ['value' => 'sa-east-1', 'label' => 'South America (São Paulo — sa-east-1)', 'host' => 'email-smtp.sa-east-1.amazonaws.com'],
                ],
                'help' => 'In AWS SES Console → SMTP Settings, create SMTP credentials (not raw AWS secret keys) and verify your sending domain/email. Port 587 (STARTTLS) or 465 (SSL).',
            ],
            'brevo' => [
                'id' => 'brevo',
                'name' => 'Brevo (Sendinblue)',
                'short_name' => 'Brevo',
                'badge_color' => 'emerald',
                'host' => 'smtp-relay.brevo.com',
                'port' => 587,
                'encryption' => 'tls',
                'verify_peer' => true,
                'username_label' => 'Brevo SMTP Login',
                'username_placeholder' => '7a1b2c001@smtp-brevo.com',
                'password_label' => 'Brevo SMTP Key',
                'password_placeholder' => 'xsmtpsib-...',
                'default_username' => '',
                'regions' => [],
                'help' => 'Find your SMTP Login and generate an SMTP Key in Brevo → SMTP & API → SMTP tab. Ensure your From email/domain is authenticated in Brevo Senders.',
            ],
            'mailgun' => [
                'id' => 'mailgun',
                'name' => 'Mailgun',
                'short_name' => 'Mailgun',
                'badge_color' => 'rose',
                'host' => 'smtp.mailgun.org',
                'port' => 587,
                'encryption' => 'tls',
                'verify_peer' => true,
                'username_label' => 'Mailgun SMTP Login',
                'username_placeholder' => 'postmaster@mg.yourdomain.com',
                'password_label' => 'Mailgun SMTP Password',
                'password_placeholder' => 'Enter Mailgun SMTP credential password',
                'default_username' => '',
                'regions' => [
                    ['value' => 'us', 'label' => 'US Region (smtp.mailgun.org)', 'host' => 'smtp.mailgun.org'],
                    ['value' => 'eu', 'label' => 'EU Region (smtp.eu.mailgun.org)', 'host' => 'smtp.eu.mailgun.org'],
                ],
                'help' => 'Use your verified Mailgun domain SMTP credentials under Sending → Domain Settings → SMTP credentials.',
            ],
            'sendgrid' => [
                'id' => 'sendgrid',
                'name' => 'SendGrid',
                'short_name' => 'SendGrid',
                'badge_color' => 'sky',
                'host' => 'smtp.sendgrid.net',
                'port' => 587,
                'encryption' => 'tls',
                'verify_peer' => true,
                'username_label' => 'SMTP Username (always "apikey")',
                'username_placeholder' => 'apikey',
                'password_label' => 'SendGrid API Key',
                'password_placeholder' => 'SG.xxxxxxxx...',
                'default_username' => 'apikey',
                'regions' => [],
                'help' => 'Keep Username set literally to "apikey" and paste a SendGrid API Key with Mail Send permission as the password.',
            ],
            'postmark' => [
                'id' => 'postmark',
                'name' => 'Postmark',
                'short_name' => 'Postmark',
                'badge_color' => 'yellow',
                'host' => 'smtp.postmarkapp.com',
                'port' => 587,
                'encryption' => 'tls',
                'verify_peer' => true,
                'username_label' => 'Postmark Server API Token',
                'username_placeholder' => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx',
                'password_label' => 'Postmark Server API Token (same as username)',
                'password_placeholder' => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx',
                'default_username' => '',
                'regions' => [],
                'help' => 'Use your Postmark Server API Token for both Username and Password. Port 587 (STARTTLS).',
            ],
            'resend' => [
                'id' => 'resend',
                'name' => 'Resend',
                'short_name' => 'Resend',
                'badge_color' => 'zinc',
                'host' => 'smtp.resend.com',
                'port' => 465,
                'encryption' => 'ssl',
                'verify_peer' => true,
                'username_label' => 'SMTP Username (always "resend")',
                'username_placeholder' => 'resend',
                'password_label' => 'Resend API Key',
                'password_placeholder' => 're_xxxxxxxx...',
                'default_username' => 'resend',
                'regions' => [],
                'help' => 'Keep Username set literally to "resend" and paste your Resend API Key (re_...) as Password. Supports SSL 465 or STARTTLS 587.',
            ],
            'microsoft365' => [
                'id' => 'microsoft365',
                'name' => 'Microsoft 365 / Outlook',
                'short_name' => 'Microsoft 365',
                'badge_color' => 'blue',
                'host' => 'smtp.office365.com',
                'port' => 587,
                'encryption' => 'tls',
                'verify_peer' => true,
                'username_label' => 'Microsoft 365 Email Address',
                'username_placeholder' => 'no-reply@yourdomain.com',
                'password_label' => 'Password / App Password',
                'password_placeholder' => 'Enter password or app password',
                'default_username' => '',
                'regions' => [],
                'help' => 'Ensure Authenticated SMTP (SMTP AUTH) is enabled for the mailbox in Microsoft 365 Admin Center. From Address must match the mailbox or an authorized alias.',
            ],
            'zoho' => [
                'id' => 'zoho',
                'name' => 'Zoho Mail',
                'short_name' => 'Zoho',
                'badge_color' => 'indigo',
                'host' => 'smtp.zoho.com',
                'port' => 465,
                'encryption' => 'ssl',
                'verify_peer' => true,
                'username_label' => 'Zoho Email Address',
                'username_placeholder' => 'no-reply@yourdomain.com',
                'password_label' => 'Zoho App-Specific Password',
                'password_placeholder' => 'Enter Zoho password / app password',
                'default_username' => '',
                'regions' => [
                    ['value' => 'us', 'label' => 'Global / US (smtp.zoho.com)', 'host' => 'smtp.zoho.com'],
                    ['value' => 'pro', 'label' => 'Zoho Paid Org (smtppro.zoho.com)', 'host' => 'smtppro.zoho.com'],
                    ['value' => 'eu', 'label' => 'Europe (smtp.zoho.eu)', 'host' => 'smtp.zoho.eu'],
                    ['value' => 'in', 'label' => 'India (smtp.zoho.in)', 'host' => 'smtp.zoho.in'],
                    ['value' => 'au', 'label' => 'Australia (smtp.zoho.com.au)', 'host' => 'smtp.zoho.com.au'],
                ],
                'help' => 'Enable SMTP access in Zoho Mail settings and use an App-Specific Password if 2FA is active. From Address must match your Zoho account.',
            ],
            'cpanel' => [
                'id' => 'cpanel',
                'name' => 'cPanel / Shared Host SMTP',
                'short_name' => 'cPanel SMTP',
                'badge_color' => 'orange',
                'host' => '127.0.0.1',
                'port' => 587,
                'encryption' => 'tls',
                'verify_peer' => false,
                'username_label' => 'cPanel Email Account (optional for local Exim)',
                'username_placeholder' => 'no-reply@yourdomain.com',
                'password_label' => 'Mailbox Password',
                'password_placeholder' => 'Enter cPanel email password',
                'default_username' => '',
                'regions' => [],
                'help' => 'For cPanel local MTA (127.0.0.1 / localhost) or shared-host certs where the server hostname differs from mail.yourdomain.com, leave "Verify TLS Certificate" disabled to prevent STARTTLS certificate mismatch errors.',
            ],
            'custom' => [
                'id' => 'custom',
                'name' => 'Custom SMTP Server',
                'short_name' => 'Custom SMTP',
                'badge_color' => 'zinc',
                'host' => '',
                'port' => 587,
                'encryption' => 'tls',
                'verify_peer' => true,
                'username_label' => 'SMTP Username',
                'username_placeholder' => 'smtp-user',
                'password_label' => 'SMTP Password',
                'password_placeholder' => 'Enter SMTP password',
                'default_username' => '',
                'regions' => [],
                'help' => 'Connect to any standard RFC-5321 SMTP relay (STARTTLS 587, SSL/TLS 465, or unencrypted port 25).',
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function providerIds(): array
    {
        return array_keys(self::providers());
    }

    /**
     * @return array<string, mixed>
     */
    public static function get(string $providerId): array
    {
        $all = self::providers();

        return $all[$providerId] ?? $all['custom'];
    }

    public static function isLoopbackHost(string $host): bool
    {
        $normalized = strtolower(trim($host));
        $normalized = trim($normalized, '[]');

        return in_array($normalized, ['127.0.0.1', 'localhost', '::1', '0.0.0.0'], true)
            || str_ends_with($normalized, '.localhost');
    }
}
