<?php

namespace App\Services;

use App\Mail\TemplatedEmailMail;
use App\Models\EmailTemplate;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

class EmailTemplateService
{
    public const CATEGORIES = [
        'security' => 'Security & Auth',
        'workspace' => 'Workspaces & Teams',
        'access' => 'Access Requests',
        'onboarding' => 'User Onboarding',
        'system' => 'System & Testing',
        'custom' => 'Custom Templates',
    ];

    /**
     * Built-in system email template definitions with all available placeholder fields.
     *
     * @return array<string, array<string, mixed>>
     */
    public function defaultDefinitions(): array
    {
        return [
            'two_factor_otp' => [
                'name' => '2FA Email Verification Code (OTP)',
                'category' => 'security',
                'description' => 'Sent when a user enables Email 2FA or completes a login verification challenge.',
                'subject' => '{{platform_name}} — Your Verification Code ({{otp_code}})',
                'heading' => '{{heading}}',
                'body' => "Hello {{user_name}},\n\nUse the single-use 6-digit verification code below to complete your sign-in to {{platform_name}}:\n\nVerification Code: {{otp_code}}\n\nThis code expires in {{expires_minutes}} minutes. Request IP: {{ip_address}}.",
                'cta_label' => '',
                'cta_url' => '',
                'footer_note' => 'If you did not request this code, contact {{support_email}} immediately and change your password.',
                'available_variables' => [
                    ['key' => 'user_name', 'label' => 'Recipient Name', 'sample' => 'Elena Rostova'],
                    ['key' => 'platform_name', 'label' => 'Platform Name', 'sample' => 'Techvizo/RMB OneAccess'],
                    ['key' => 'heading', 'label' => 'Challenge Heading', 'sample' => 'Sign-In Verification Code'],
                    ['key' => 'otp_code', 'label' => '6-Digit OTP Code', 'sample' => '482910'],
                    ['key' => 'expires_minutes', 'label' => 'Expiry (Minutes)', 'sample' => '10'],
                    ['key' => 'ip_address', 'label' => 'Client IP Address', 'sample' => '203.0.113.42'],
                    ['key' => 'support_email', 'label' => 'Support Email', 'sample' => 'security@techvizo.com'],
                ],
            ],
            'workspace_invitation' => [
                'name' => 'Multi-Company / Branch Workspace Invitation',
                'category' => 'workspace',
                'description' => 'Sent when an administrator invites an existing account to join an additional company or branch workspace.',
                'subject' => 'Workspace Invitation: Join {{company_name}} on {{platform_name}}',
                'heading' => 'You Have Been Invited to {{company_name}}',
                'body' => "Hello {{user_name}},\n\n{{inviter_name}} has invited your OneAccess account to join {{company_name}} ({{branch_name}}) with the role {{role_name}}.\n\nNote: {{note}}\n\nSign in to your existing account and click Accept to switch between workspaces without creating a second account. This invitation expires on {{expires_at}}.",
                'cta_label' => 'Review & Accept Invitation',
                'cta_url' => '{{action_url}}',
                'footer_note' => 'If you were not expecting this workspace invitation, you can safely decline it inside OneAccess.',
                'available_variables' => [
                    ['key' => 'user_name', 'label' => 'Invited User Name', 'sample' => 'Marcus Vance'],
                    ['key' => 'company_name', 'label' => 'Inviting Company', 'sample' => 'Acme Digital Holdings'],
                    ['key' => 'branch_name', 'label' => 'Target Branch', 'sample' => 'London Engineering Desk'],
                    ['key' => 'role_name', 'label' => 'Assigned Role', 'sample' => 'Employee'],
                    ['key' => 'inviter_name', 'label' => 'Inviting Admin Name', 'sample' => 'Sarah Jenkins'],
                    ['key' => 'note', 'label' => 'Admin Note', 'sample' => 'Q4 WooCommerce maintenance coverage'],
                    ['key' => 'action_url', 'label' => 'Portal Dashboard URL', 'sample' => 'https://oneaccess.example.com/dashboard'],
                    ['key' => 'expires_at', 'label' => 'Expiration Timestamp', 'sample' => '14 days'],
                    ['key' => 'platform_name', 'label' => 'Platform Name', 'sample' => 'Techvizo/RMB OneAccess'],
                ],
            ],
            'employee_welcome' => [
                'name' => 'New Employee / User Welcome',
                'category' => 'onboarding',
                'description' => 'Welcome message delivered when a new user or employee account is provisioned.',
                'subject' => 'Welcome to {{platform_name}} — Your Account Is Ready',
                'heading' => 'Welcome aboard, {{user_name}}',
                'body' => "Hello {{user_name}},\n\nYour account ({{user_email}}) has been created on {{platform_name}}.\n\nRole: {{role_name}}\nCompany: {{company_name}}\nBranch: {{branch_name}}\n\nSign in using the portal button below and set up Two-Factor Authentication on your first login.",
                'cta_label' => 'Sign In to OneAccess',
                'cta_url' => '{{login_url}}',
                'footer_note' => 'Keep your credentials confidential and never share single-use login links.',
                'available_variables' => [
                    ['key' => 'user_name', 'label' => 'Employee Name', 'sample' => 'Liam OConnor'],
                    ['key' => 'user_email', 'label' => 'Employee Email', 'sample' => 'liam@acme.example.com'],
                    ['key' => 'role_name', 'label' => 'Assigned Role', 'sample' => 'Employee'],
                    ['key' => 'company_name', 'label' => 'Company Name', 'sample' => 'Acme Digital Holdings'],
                    ['key' => 'branch_name', 'label' => 'Branch Name', 'sample' => 'Dhaka Operations'],
                    ['key' => 'login_url', 'label' => 'Login URL', 'sample' => 'https://oneaccess.example.com/login'],
                    ['key' => 'platform_name', 'label' => 'Platform Name', 'sample' => 'Techvizo/RMB OneAccess'],
                ],
            ],
            'access_request_submitted' => [
                'name' => 'Website Access Request Submitted',
                'category' => 'access',
                'description' => 'Notifies reviewers when an employee requests one-click WordPress access to a client website.',
                'subject' => 'Access Request: {{requester_name}} requested {{website_name}}',
                'heading' => 'New Website Access Request',
                'body' => "Hello {{reviewer_name}},\n\n{{requester_name}} ({{requester_email}}) requested {{wp_role}} access to {{website_name}} ({{website_url}}).\n\nReason: {{reason}}\n\nReview and approve or reject this request directly from OneAccess.",
                'cta_label' => 'Review Access Request',
                'cta_url' => '{{action_url}}',
                'footer_note' => 'All approvals and rejections are permanently recorded in the central audit log.',
                'available_variables' => [
                    ['key' => 'reviewer_name', 'label' => 'Reviewer Name', 'sample' => 'Sarah Jenkins'],
                    ['key' => 'requester_name', 'label' => 'Requester Name', 'sample' => 'Elena Rostova'],
                    ['key' => 'requester_email', 'label' => 'Requester Email', 'sample' => 'elena@acme.example.com'],
                    ['key' => 'website_name', 'label' => 'Website Name', 'sample' => 'Acme Flagship Store'],
                    ['key' => 'website_url', 'label' => 'Website URL', 'sample' => 'https://shop.acme.example.com'],
                    ['key' => 'wp_role', 'label' => 'Requested WP Role', 'sample' => 'editor'],
                    ['key' => 'reason', 'label' => 'Request Justification', 'sample' => 'Urgent checkout hotfix'],
                    ['key' => 'action_url', 'label' => 'Access Requests URL', 'sample' => 'https://oneaccess.example.com/access-requests'],
                    ['key' => 'platform_name', 'label' => 'Platform Name', 'sample' => 'Techvizo/RMB OneAccess'],
                ],
            ],
            'access_request_decision' => [
                'name' => 'Website Access Request Approved / Rejected',
                'category' => 'access',
                'description' => 'Informs an employee when their website access request has been approved or rejected.',
                'subject' => 'Access Request {{decision}}: {{website_name}}',
                'heading' => 'Your Access Request Was {{decision}}',
                'body' => "Hello {{user_name}},\n\nYour request for {{wp_role}} access to {{website_name}} ({{website_url}}) was {{decision}} by {{reviewer_name}}.\n\nReviewer Notes: {{review_notes}}",
                'cta_label' => 'Open Client Websites',
                'cta_url' => '{{action_url}}',
                'footer_note' => 'One-click WordPress access is governed by your company security policy.',
                'available_variables' => [
                    ['key' => 'user_name', 'label' => 'Employee Name', 'sample' => 'Elena Rostova'],
                    ['key' => 'website_name', 'label' => 'Website Name', 'sample' => 'Acme Flagship Store'],
                    ['key' => 'website_url', 'label' => 'Website URL', 'sample' => 'https://shop.acme.example.com'],
                    ['key' => 'decision', 'label' => 'Decision Status', 'sample' => 'Approved'],
                    ['key' => 'wp_role', 'label' => 'WordPress Role', 'sample' => 'editor'],
                    ['key' => 'reviewer_name', 'label' => 'Reviewer Name', 'sample' => 'Sarah Jenkins'],
                    ['key' => 'review_notes', 'label' => 'Reviewer Notes', 'sample' => 'Approved for 7-day maintenance window'],
                    ['key' => 'action_url', 'label' => 'Websites Portal URL', 'sample' => 'https://oneaccess.example.com/websites'],
                    ['key' => 'platform_name', 'label' => 'Platform Name', 'sample' => 'Techvizo/RMB OneAccess'],
                ],
            ],
            'wp_password_rotated' => [
                'name' => 'WordPress Password Rotated Notification',
                'category' => 'security',
                'description' => 'Optional security notice when a managed WordPress user password is rotated and synced to the vault.',
                'subject' => 'WP Password Rotated: {{wp_user_login}} on {{website_name}}',
                'heading' => 'WordPress Credentials Rotated',
                'body' => "Hello {{admin_name}},\n\nThe WordPress account @{{wp_user_login}} ({{wp_role}}) on {{website_name}} ({{website_url}}) had its password rotated.\n\nReason: {{rotation_reason}}\nTimestamp: {{rotated_at}}\n\nAuthorized Super Admins, Server Admins, and Company Admins can view the encrypted credential in OneAccess.",
                'cta_label' => 'View Website in OneAccess',
                'cta_url' => '{{action_url}}',
                'footer_note' => 'Passwords are never sent in plaintext via email.',
                'available_variables' => [
                    ['key' => 'admin_name', 'label' => 'Admin Name', 'sample' => 'System Administrator'],
                    ['key' => 'website_name', 'label' => 'Website Name', 'sample' => 'Acme Flagship Store'],
                    ['key' => 'website_url', 'label' => 'Website URL', 'sample' => 'https://shop.acme.example.com'],
                    ['key' => 'wp_user_login', 'label' => 'WP Username', 'sample' => 'wpadmin'],
                    ['key' => 'wp_role', 'label' => 'WP Role', 'sample' => 'administrator'],
                    ['key' => 'rotation_reason', 'label' => 'Rotation Trigger', 'sample' => 'scheduled_rotation'],
                    ['key' => 'rotated_at', 'label' => 'Rotation Timestamp', 'sample' => '2026-11-27 15:00 UTC'],
                    ['key' => 'action_url', 'label' => 'Website Details URL', 'sample' => 'https://oneaccess.example.com/websites/1'],
                    ['key' => 'platform_name', 'label' => 'Platform Name', 'sample' => 'Techvizo/RMB OneAccess'],
                ],
            ],
            'security_alert' => [
                'name' => 'Security & Offboarding Alert',
                'category' => 'security',
                'description' => 'Alert sent for critical security events such as offboarding revocations, secret rotations, or blocked logins.',
                'subject' => '[Security Alert] {{event_title}} — {{platform_name}}',
                'heading' => '{{event_title}}',
                'body' => "Hello {{recipient_name}},\n\nA security event was recorded on {{platform_name}}:\n\nSummary: {{event_summary}}\nActor: {{actor_name}}\nIP Address: {{ip_address}}\nTime: {{occurred_at}}",
                'cta_label' => 'Inspect Security Audit',
                'cta_url' => '{{action_url}}',
                'footer_note' => 'Automated security notification from {{platform_name}}.',
                'available_variables' => [
                    ['key' => 'recipient_name', 'label' => 'Recipient Name', 'sample' => 'Security Lead'],
                    ['key' => 'event_title', 'label' => 'Event Title', 'sample' => 'Employee Offboarded & Revoked'],
                    ['key' => 'event_summary', 'label' => 'Event Details', 'sample' => 'All active WordPress sessions terminated across 4 websites.'],
                    ['key' => 'actor_name', 'label' => 'Triggered By', 'sample' => 'Super Administrator'],
                    ['key' => 'ip_address', 'label' => 'Source IP', 'sample' => '198.51.100.10'],
                    ['key' => 'occurred_at', 'label' => 'Occurred At', 'sample' => '2026-11-27 15:10 UTC'],
                    ['key' => 'action_url', 'label' => 'Security Audit URL', 'sample' => 'https://oneaccess.example.com/security-audit'],
                    ['key' => 'platform_name', 'label' => 'Platform Name', 'sample' => 'Techvizo/RMB OneAccess'],
                ],
            ],
            'test_email' => [
                'name' => 'SMTP & Email Delivery Test',
                'category' => 'system',
                'description' => 'Dispatched when testing your SMTP or server mail configuration from Email Settings.',
                'subject' => '{{platform_name}} — Email Configuration Test Successful',
                'heading' => 'Outbound Email Delivery Verified',
                'body' => "Hello,\n\nThis is a live test email from {{platform_name}} confirming that your outbound mail transport ({{mailer}}) is configured correctly.\n\nRecipient: {{recipient_email}}\nDispatched At: {{sent_at}}\nRequest IP: {{ip_address}}",
                'cta_label' => 'Open Email Settings',
                'cta_url' => '{{action_url}}',
                'footer_note' => 'Sent from OneAccess Email & Templates Settings.',
                'available_variables' => [
                    ['key' => 'recipient_email', 'label' => 'Recipient Email', 'sample' => 'admin@techvizo.com'],
                    ['key' => 'platform_name', 'label' => 'Platform Name', 'sample' => 'Techvizo/RMB OneAccess'],
                    ['key' => 'mailer', 'label' => 'Active Mail Driver', 'sample' => 'SMTP'],
                    ['key' => 'sent_at', 'label' => 'Sent Timestamp', 'sample' => '2026-11-27 15:30 UTC'],
                    ['key' => 'ip_address', 'label' => 'Client IP Address', 'sample' => '127.0.0.1'],
                    ['key' => 'action_url', 'label' => 'Email Settings URL', 'sample' => 'https://oneaccess.example.com/email-settings'],
                ],
            ],
        ];
    }

    public function ensureDefaultTemplates(): void
    {
        if (! Schema::hasTable('email_templates')) {
            return;
        }

        foreach ($this->defaultDefinitions() as $slug => $def) {
            if (EmailTemplate::query()->where('slug', $slug)->exists()) {
                continue;
            }

            EmailTemplate::query()->create([
                'slug' => $slug,
                'name' => $def['name'],
                'category' => $def['category'],
                'description' => $def['description'],
                'subject' => $def['subject'],
                'heading' => $def['heading'],
                'body' => $def['body'],
                'cta_label' => $def['cta_label'] ?: null,
                'cta_url' => $def['cta_url'] ?: null,
                'footer_note' => $def['footer_note'] ?: null,
                'available_variables' => $def['available_variables'],
                'is_system' => true,
                'is_active' => true,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function settingsForUi(): array
    {
        $platformName = (string) SystemSetting::getValue('platform_name', config('oneaccess.platform_name', 'Techvizo/RMB OneAccess'));

        return [
            'mail_mailer' => (string) SystemSetting::getValue('mail_mailer', 'env'),
            'mail_host' => (string) SystemSetting::getValue('mail_host', ''),
            'mail_port' => SystemSetting::getInt('mail_port', 587),
            'mail_encryption' => (string) SystemSetting::getValue('mail_encryption', 'tls'),
            'mail_username' => (string) SystemSetting::getValue('mail_username', ''),
            'mail_password_set' => SystemSetting::getValue('mail_password', '') !== '',
            'mail_timeout' => max(5, min(120, SystemSetting::getInt('mail_timeout', 15))),
            'mail_from_address' => (string) SystemSetting::getValue('mail_from_address', ''),
            'mail_from_name' => (string) SystemSetting::getValue('mail_from_name', $platformName),
            'mail_reply_to_address' => (string) SystemSetting::getValue('mail_reply_to_address', ''),
            'mail_reply_to_name' => (string) SystemSetting::getValue('mail_reply_to_name', ''),
            'support_email' => (string) SystemSetting::getValue('support_email', ''),
            'mail_brand_color' => (string) SystemSetting::getValue('mail_brand_color', '#09090b'),
            'mail_header_logo_text' => (string) SystemSetting::getValue('mail_header_logo_text', $platformName),
            'mail_footer_text' => (string) SystemSetting::getValue('mail_footer_text', "Sent securely by {$platformName}. Please do not forward security emails."),
            'mail_enable_notifications' => SystemSetting::getBool('mail_enable_notifications', true),
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function saveSettings(array $validated, ?int $actorId = null): void
    {
        $plainKeys = [
            'mail_mailer',
            'mail_host',
            'mail_port',
            'mail_encryption',
            'mail_username',
            'mail_timeout',
            'mail_from_address',
            'mail_from_name',
            'mail_reply_to_address',
            'mail_reply_to_name',
            'support_email',
            'mail_brand_color',
            'mail_header_logo_text',
            'mail_footer_text',
        ];

        foreach ($plainKeys as $key) {
            if (array_key_exists($key, $validated)) {
                SystemSetting::setValue($key, (string) ($validated[$key] ?? ''), 'mail', false, $actorId);
            }
        }

        if (array_key_exists('mail_enable_notifications', $validated)) {
            SystemSetting::setValue(
                'mail_enable_notifications',
                (bool) $validated['mail_enable_notifications'] ? '1' : '0',
                'mail',
                false,
                $actorId
            );
        }

        if (! empty($validated['clear_mail_password'])) {
            SystemSetting::setValue('mail_password', '', 'mail', false, $actorId);
        } elseif (! empty($validated['mail_password'])) {
            SystemSetting::setValue('mail_password', (string) $validated['mail_password'], 'mail', true, $actorId);
        }
    }

    /**
     * Apply configured SMTP / mail settings in runtime (skipping unit tests to preserve Mail::fake()).
     */
    public function applyServerMailConfig(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        $mode = (string) SystemSetting::getValue('mail_mailer', 'env');
        if ($mode !== '' && $mode !== 'env') {
            Config::set('mail.default', $mode);
        }

        if ($mode === 'smtp') {
            $host = trim((string) SystemSetting::getValue('mail_host', ''));
            $port = SystemSetting::getInt('mail_port', 587);
            $enc = trim((string) SystemSetting::getValue('mail_encryption', 'tls'));
            $timeout = max(5, min(120, SystemSetting::getInt('mail_timeout', 15)));
            if ($host !== '') {
                Config::set('mail.mailers.smtp.host', $host);
                Config::set('mail.mailers.smtp.port', $port > 0 ? $port : 587);
                Config::set('mail.mailers.smtp.scheme', $enc === 'ssl' ? 'smtps' : ($enc === 'none' ? null : 'smtp'));
                Config::set('mail.mailers.smtp.username', SystemSetting::getValue('mail_username') ?: null);
                Config::set('mail.mailers.smtp.password', SystemSetting::getValue('mail_password') ?: null);
                Config::set('mail.mailers.smtp.timeout', $timeout);
            }
        }

        $fromAddr = trim((string) SystemSetting::getValue('mail_from_address', ''));
        $fromName = trim((string) SystemSetting::getValue('mail_from_name', ''));
        if ($fromAddr !== '') {
            Config::set('mail.from.address', $fromAddr);
        }
        if ($fromName !== '') {
            Config::set('mail.from.name', $fromName);
        }
    }

    /**
     * Render all fields of an EmailTemplate with placeholder substitution.
     *
     * @param  array<string, string|int|null>  $variables
     * @return array{subject: string, heading: string, body: string, cta_label: string, cta_url: string, footer_note: string}
     */
    public function render(EmailTemplate $template, array $variables = []): array
    {
        $platformName = (string) SystemSetting::getValue('platform_name', config('oneaccess.platform_name', 'Techvizo/RMB OneAccess'));
        $defaults = [
            'platform_name' => $platformName,
            'support_email' => (string) SystemSetting::getValue('support_email', 'support@oneaccess.local'),
            'action_url' => rtrim((string) config('app.url'), '/'),
            'login_url' => rtrim((string) config('app.url'), '/').'/login',
        ];
        $merged = array_merge($defaults, $variables);

        $replace = static function (?string $text) use ($merged): string {
            $str = (string) ($text ?? '');
            foreach ($merged as $key => $val) {
                $str = str_replace('{{'.$key.'}}', (string) ($val ?? ''), $str);
            }

            return $str;
        };

        return [
            'subject' => $replace($template->subject),
            'heading' => $replace($template->heading),
            'body' => $replace($template->body),
            'cta_label' => $replace($template->cta_label),
            'cta_url' => $replace($template->cta_url),
            'footer_note' => $replace($template->footer_note),
        ];
    }

    /**
     * Dispatch a templated email by slug or EmailTemplate instance.
     *
     * @param  array<string, string|int|null>  $variables
     * @return array{ok: bool, message: string}
     */
    public function send(string|EmailTemplate $templateOrSlug, string $recipientEmail, array $variables = [], bool $ignoreMasterToggle = false): array
    {
        $this->ensureDefaultTemplates();

        $template = $templateOrSlug instanceof EmailTemplate
            ? $templateOrSlug
            : EmailTemplate::query()->where('slug', $templateOrSlug)->first();

        if (! $template) {
            return ['ok' => false, 'message' => 'Email template not found.'];
        }

        if (! $ignoreMasterToggle && ! $template->is_active) {
            return ['ok' => true, 'message' => "Template '{$template->name}' is disabled; email skipped."];
        }

        if (! $ignoreMasterToggle && ! SystemSetting::getBool('mail_enable_notifications', true) && $template->slug !== 'two_factor_otp') {
            return ['ok' => true, 'message' => 'Global email notifications are disabled; email skipped.'];
        }

        $rendered = $this->render($template, $variables);
        $mailSettings = $this->settingsForUi();

        try {
            $this->applyServerMailConfig();
            Mail::to($recipientEmail)->send(new TemplatedEmailMail(
                renderedSubject: $rendered['subject'],
                renderedHeading: $rendered['heading'],
                renderedBody: $rendered['body'],
                ctaLabel: $rendered['cta_label'],
                ctaUrl: $rendered['cta_url'],
                footerNote: $rendered['footer_note'],
                brandName: $mailSettings['mail_header_logo_text'] ?: (string) SystemSetting::getValue('platform_name', 'OneAccess'),
                brandColor: $mailSettings['mail_brand_color'] ?: '#09090b',
                globalFooter: $mailSettings['mail_footer_text'] ?: '',
                replyToAddress: $mailSettings['mail_reply_to_address'] ?: null,
                replyToName: $mailSettings['mail_reply_to_name'] ?: null,
            ));

            return ['ok' => true, 'message' => "Email '{$template->name}' dispatched to {$recipientEmail}."];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Failed to dispatch email: '.$e->getMessage()];
        }
    }
}
