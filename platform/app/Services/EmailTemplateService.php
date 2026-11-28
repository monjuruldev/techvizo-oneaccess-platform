<?php

namespace App\Services;

use App\Mail\TemplatedEmailMail;
use App\Models\EmailTemplate;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Support\Testing\Fakes\MailFake;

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
                    ['key' => 'platform_name', 'label' => 'Platform Name', 'sample' => 'ShieldPax'],
                    ['key' => 'heading', 'label' => 'Challenge Heading', 'sample' => 'Sign-In Verification Code'],
                    ['key' => 'otp_code', 'label' => '6-Digit OTP Code', 'sample' => '482910'],
                    ['key' => 'expires_minutes', 'label' => 'Expiry (Minutes)', 'sample' => '10'],
                    ['key' => 'ip_address', 'label' => 'Client IP Address', 'sample' => '203.0.113.42'],
                    ['key' => 'support_email', 'label' => 'Support Email', 'sample' => 'security@shieldpass.app'],
                ],
            ],
            'workspace_invitation' => [
                'name' => 'Multi-Company / Branch Workspace Invitation',
                'category' => 'workspace',
                'description' => 'Sent when an administrator invites an existing account to join an additional company or branch workspace.',
                'subject' => 'Workspace Invitation: Join {{company_name}} on {{platform_name}}',
                'heading' => 'You Have Been Invited to {{company_name}}',
                'body' => "Hello {{user_name}},\n\n{{inviter_name}} has invited your {{platform_name}} account to join {{company_name}} ({{branch_name}}) with the role {{role_name}}.\n\nNote: {{note}}\n\nSign in to your existing account and click Accept to switch between workspaces without creating a second account. This invitation expires on {{expires_at}}.",
                'cta_label' => 'Review & Accept Invitation',
                'cta_url' => '{{action_url}}',
                'footer_note' => 'If you were not expecting this workspace invitation, you can safely decline it inside {{platform_name}}.',
                'available_variables' => [
                    ['key' => 'user_name', 'label' => 'Invited User Name', 'sample' => 'Marcus Vance'],
                    ['key' => 'company_name', 'label' => 'Inviting Company', 'sample' => 'Acme Digital Holdings'],
                    ['key' => 'branch_name', 'label' => 'Target Branch', 'sample' => 'London Engineering Desk'],
                    ['key' => 'role_name', 'label' => 'Assigned Role', 'sample' => 'Employee'],
                    ['key' => 'inviter_name', 'label' => 'Inviting Admin Name', 'sample' => 'Sarah Jenkins'],
                    ['key' => 'note', 'label' => 'Admin Note', 'sample' => 'Q4 WooCommerce maintenance coverage'],
                    ['key' => 'action_url', 'label' => 'Portal Dashboard URL', 'sample' => 'https://shieldpass.example.com/dashboard'],
                    ['key' => 'expires_at', 'label' => 'Expiration Timestamp', 'sample' => '14 days'],
                    ['key' => 'platform_name', 'label' => 'Platform Name', 'sample' => 'ShieldPax'],
                ],
            ],
            'employee_welcome' => [
                'name' => 'New Employee / User Welcome',
                'category' => 'onboarding',
                'description' => 'Welcome message delivered when a new user or employee account is provisioned.',
                'subject' => 'Welcome to {{platform_name}} — Your Account Is Ready',
                'heading' => 'Welcome aboard, {{user_name}}',
                'body' => "Hello {{user_name}},\n\nYour account ({{user_email}}) has been created on {{platform_name}}.\n\nRole: {{role_name}}\nCompany: {{company_name}}\nBranch: {{branch_name}}\n\nSign in using the portal button below and set up Two-Factor Authentication on your first login.",
                'cta_label' => 'Sign In to {{platform_name}}',
                'cta_url' => '{{login_url}}',
                'footer_note' => 'Keep your credentials confidential and never share single-use login links.',
                'available_variables' => [
                    ['key' => 'user_name', 'label' => 'Employee Name', 'sample' => 'Liam OConnor'],
                    ['key' => 'user_email', 'label' => 'Employee Email', 'sample' => 'liam@acme.example.com'],
                    ['key' => 'role_name', 'label' => 'Assigned Role', 'sample' => 'Employee'],
                    ['key' => 'company_name', 'label' => 'Company Name', 'sample' => 'Acme Digital Holdings'],
                    ['key' => 'branch_name', 'label' => 'Branch Name', 'sample' => 'Dhaka Operations'],
                    ['key' => 'login_url', 'label' => 'Login URL', 'sample' => 'https://shieldpass.example.com/login'],
                    ['key' => 'platform_name', 'label' => 'Platform Name', 'sample' => 'ShieldPax'],
                ],
            ],
            'access_request_submitted' => [
                'name' => 'Website Access Request Submitted',
                'category' => 'access',
                'description' => 'Notifies reviewers when an employee requests one-click WordPress access to a client website.',
                'subject' => 'Access Request: {{requester_name}} requested {{website_name}}',
                'heading' => 'New Website Access Request',
                'body' => "Hello {{reviewer_name}},\n\n{{requester_name}} ({{requester_email}}) requested {{wp_role}} access to {{website_name}} ({{website_url}}).\n\nReason: {{reason}}\n\nReview and approve or reject this request directly from {{platform_name}}.",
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
                    ['key' => 'action_url', 'label' => 'Access Requests URL', 'sample' => 'https://shieldpass.example.com/access-requests'],
                    ['key' => 'platform_name', 'label' => 'Platform Name', 'sample' => 'ShieldPax'],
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
                    ['key' => 'action_url', 'label' => 'Websites Portal URL', 'sample' => 'https://shieldpass.example.com/websites'],
                    ['key' => 'platform_name', 'label' => 'Platform Name', 'sample' => 'ShieldPax'],
                ],
            ],
            'wp_password_rotated' => [
                'name' => 'WordPress Password Rotated Notification',
                'category' => 'security',
                'description' => 'Optional security notice when a managed WordPress user password is rotated and synced to the vault.',
                'subject' => 'WP Password Rotated: {{wp_user_login}} on {{website_name}}',
                'heading' => 'WordPress Credentials Rotated',
                'body' => "Hello {{admin_name}},\n\nThe WordPress account @{{wp_user_login}} ({{wp_role}}) on {{website_name}} ({{website_url}}) had its password rotated.\n\nReason: {{rotation_reason}}\nTimestamp: {{rotated_at}}\n\nAuthorized Super Admins, Server Admins, and Company Admins can view the encrypted credential in {{platform_name}}.",
                'cta_label' => 'View Website in {{platform_name}}',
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
                    ['key' => 'action_url', 'label' => 'Website Details URL', 'sample' => 'https://shieldpass.example.com/websites/1'],
                    ['key' => 'platform_name', 'label' => 'Platform Name', 'sample' => 'ShieldPax'],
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
                    ['key' => 'action_url', 'label' => 'Security Audit URL', 'sample' => 'https://shieldpass.example.com/security-audit'],
                    ['key' => 'platform_name', 'label' => 'Platform Name', 'sample' => 'ShieldPax'],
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
                'footer_note' => 'Sent from {{platform_name}} Email & Templates Settings.',
                'available_variables' => [
                    ['key' => 'recipient_email', 'label' => 'Recipient Email', 'sample' => 'admin@shieldpass.app'],
                    ['key' => 'platform_name', 'label' => 'Platform Name', 'sample' => 'ShieldPax'],
                    ['key' => 'mailer', 'label' => 'Active Mail Driver', 'sample' => 'SMTP'],
                    ['key' => 'sent_at', 'label' => 'Sent Timestamp', 'sample' => '2026-11-27 15:30 UTC'],
                    ['key' => 'ip_address', 'label' => 'Client IP Address', 'sample' => '127.0.0.1'],
                    ['key' => 'action_url', 'label' => 'Email Settings URL', 'sample' => 'https://shieldpass.example.com/email-settings'],
                ],
            ],
            'company_registration_received' => [
                'name' => 'Company Registration Received (Applicant)',
                'category' => 'onboarding',
                'description' => 'Confirmation sent to the applicant immediately after submitting a new company workspace registration.',
                'subject' => '{{platform_name}} — Registration Received for {{company_name}}',
                'heading' => 'We Received Your Company Registration',
                'body' => "Hello {{admin_name}},\n\nThank you for registering {{company_name}} on {{platform_name}}.\n\nYour workspace registration ({{admin_email}}) is currently pending administrator review. As soon as your workspace is approved, we will send you a confirmation email with your sign-in link.",
                'cta_label' => 'Visit {{platform_name}} Portal',
                'cta_url' => '{{login_url}}',
                'footer_note' => 'Questions? Contact {{support_email}}.',
                'available_variables' => [
                    ['key' => 'admin_name', 'label' => 'Applicant Name', 'sample' => 'Alex Rivera'],
                    ['key' => 'admin_email', 'label' => 'Applicant Email', 'sample' => 'alex@northstar.agency'],
                    ['key' => 'company_name', 'label' => 'Company Name', 'sample' => 'Northstar Digital Agency'],
                    ['key' => 'login_url', 'label' => 'Portal URL', 'sample' => 'https://shieldpass.example.com/login'],
                    ['key' => 'support_email', 'label' => 'Support Email', 'sample' => 'support@shieldpass.app'],
                    ['key' => 'platform_name', 'label' => 'Platform Name', 'sample' => 'ShieldPax'],
                ],
            ],
            'company_registration_admin_alert' => [
                'name' => 'New Company Registration Alert (Admins)',
                'category' => 'onboarding',
                'description' => 'Notifies Server Administrators when a new company applies to register a workspace.',
                'subject' => '[Action Required] New Company Registration: {{company_name}}',
                'heading' => 'New Company Registration Pending Review',
                'body' => "Hello {{reviewer_name}},\n\nA new company workspace registration has been submitted on {{platform_name}}:\n\nCompany: {{company_name}}\nApplicant: {{admin_name}} ({{admin_email}})\nContact Email: {{contact_email}}\nWebsite: {{website_url}}\nNotes: {{notes}}\n\nReview and approve or reject this registration from the Companies dashboard.",
                'cta_label' => 'Review Registration Queue',
                'cta_url' => '{{action_url}}',
                'footer_note' => 'Automated onboarding alert from {{platform_name}}.',
                'available_variables' => [
                    ['key' => 'reviewer_name', 'label' => 'Admin Name', 'sample' => 'Super Administrator'],
                    ['key' => 'company_name', 'label' => 'Company Name', 'sample' => 'Northstar Digital Agency'],
                    ['key' => 'admin_name', 'label' => 'Applicant Name', 'sample' => 'Alex Rivera'],
                    ['key' => 'admin_email', 'label' => 'Applicant Email', 'sample' => 'alex@northstar.agency'],
                    ['key' => 'contact_email', 'label' => 'Company Contact Email', 'sample' => 'hello@northstar.agency'],
                    ['key' => 'website_url', 'label' => 'Company Website', 'sample' => 'https://northstar.agency'],
                    ['key' => 'notes', 'label' => 'Applicant Notes', 'sample' => 'Managing 40 WooCommerce & Shopify stores'],
                    ['key' => 'action_url', 'label' => 'Registration Queue URL', 'sample' => 'https://shieldpass.example.com/companies?tab=registrations'],
                    ['key' => 'platform_name', 'label' => 'Platform Name', 'sample' => 'ShieldPax'],
                ],
            ],
            'company_registration_decision' => [
                'name' => 'Company Registration Approved / Rejected',
                'category' => 'onboarding',
                'description' => 'Branded decision email delivered to the applicant when their company registration is approved or rejected.',
                'subject' => '{{platform_name}} — Your Company Workspace {{company_name}} Was {{decision}}',
                'heading' => 'Company Registration {{decision}}',
                'body' => "Hello {{admin_name}},\n\nYour registration request for {{company_name}} ({{company_code}}) on {{platform_name}} has been {{decision}}.\n\n{{decision_details}}\n\nAdministrator Note: {{review_note}}",
                'cta_label' => '{{cta_label_text}}',
                'cta_url' => '{{login_url}}',
                'footer_note' => 'Need assistance? Reach us at {{support_email}}.',
                'available_variables' => [
                    ['key' => 'admin_name', 'label' => 'Applicant Name', 'sample' => 'Alex Rivera'],
                    ['key' => 'admin_email', 'label' => 'Applicant Email', 'sample' => 'alex@northstar.agency'],
                    ['key' => 'company_name', 'label' => 'Company Name', 'sample' => 'Northstar Digital Agency'],
                    ['key' => 'company_code', 'label' => 'Company Code', 'sample' => 'NORTHSTAR'],
                    ['key' => 'decision', 'label' => 'Decision', 'sample' => 'Approved'],
                    ['key' => 'decision_details', 'label' => 'Next Steps / Details', 'sample' => 'Your Master Admin account is active. You can now sign in and configure your websites.'],
                    ['key' => 'review_note', 'label' => 'Administrator Note', 'sample' => 'Welcome aboard!'],
                    ['key' => 'cta_label_text', 'label' => 'Button Label', 'sample' => 'Sign In to ShieldPax'],
                    ['key' => 'login_url', 'label' => 'Sign-In URL', 'sample' => 'https://shieldpass.example.com/?login=1'],
                    ['key' => 'support_email', 'label' => 'Support Email', 'sample' => 'support@shieldpass.app'],
                    ['key' => 'platform_name', 'label' => 'Platform Name', 'sample' => 'ShieldPax'],
                ],
            ],
            'support_ticket_update' => [
                'name' => 'Support Ticket Confirmation & Reply',
                'category' => 'system',
                'description' => 'Sent when a user submits a support ticket and whenever the platform team updates or replies to the ticket.',
                'subject' => '[{{ticket_number}}] {{event_title}} — {{subject_line}}',
                'heading' => '{{event_title}} ({{ticket_number}})',
                'body' => "Hello {{recipient_name}},\n\nTicket: {{ticket_number}}\nSubject: {{subject_line}}\nStatus: {{ticket_status}} • Priority: {{ticket_priority}}\n\n{{message_body}}",
                'cta_label' => 'View Support Ticket',
                'cta_url' => '{{action_url}}',
                'footer_note' => 'Reply or track progress directly inside {{platform_name}} Support.',
                'available_variables' => [
                    ['key' => 'recipient_name', 'label' => 'Recipient Name', 'sample' => 'Elena Rostova'],
                    ['key' => 'ticket_number', 'label' => 'Ticket Number', 'sample' => 'SUP-2026-0001'],
                    ['key' => 'event_title', 'label' => 'Update Title', 'sample' => 'Support Team Replied'],
                    ['key' => 'subject_line', 'label' => 'Ticket Subject', 'sample' => 'Shopify webhook verification question'],
                    ['key' => 'ticket_status', 'label' => 'Ticket Status', 'sample' => 'In Progress'],
                    ['key' => 'ticket_priority', 'label' => 'Priority', 'sample' => 'Normal'],
                    ['key' => 'message_body', 'label' => 'Message / Reply', 'sample' => 'We verified your webhook URL and everything is synced.'],
                    ['key' => 'action_url', 'label' => 'Support Portal URL', 'sample' => 'https://shieldpass.example.com/support'],
                    ['key' => 'platform_name', 'label' => 'Platform Name', 'sample' => 'ShieldPax'],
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
        $platformName = (string) SystemSetting::getValue('platform_name', config('shieldpax.platform_name', 'ShieldPax'));
        $mailHost = (string) SystemSetting::getValue('mail_host', '');
        $envHost = (string) config('mail.mailers.smtp.host', '127.0.0.1');
        $effectiveFrom = $this->resolveSenderAddress();

        return [
            'mail_mailer' => (string) SystemSetting::getValue('mail_mailer', 'env'),
            'mail_provider' => (string) SystemSetting::getValue('mail_provider', 'custom'),
            'mail_host' => $mailHost,
            'mail_port' => SystemSetting::getInt('mail_port', 587),
            'mail_encryption' => (string) SystemSetting::getValue('mail_encryption', 'tls'),
            'mail_username' => (string) SystemSetting::getValue('mail_username', ''),
            'mail_password_set' => SystemSetting::getValue('mail_password', '') !== '',
            'mail_timeout' => max(5, min(120, SystemSetting::getInt('mail_timeout', 15))),
            'mail_verify_peer' => SystemSetting::getBool('mail_verify_peer', ! SmtpProviderCatalog::isLoopbackHost($mailHost !== '' ? $mailHost : $envHost)),
            'mail_failover_enabled' => SystemSetting::getBool('mail_failover_enabled', true),
            'mail_from_address' => (string) SystemSetting::getValue('mail_from_address', ''),
            'effective_from_address' => $effectiveFrom,
            'from_address_is_placeholder' => $this->isPlaceholderFromAddress($effectiveFrom),
            'mail_from_name' => (string) SystemSetting::getValue('mail_from_name', $platformName),
            'mail_reply_to_address' => (string) SystemSetting::getValue('mail_reply_to_address', ''),
            'mail_reply_to_name' => (string) SystemSetting::getValue('mail_reply_to_name', ''),
            'support_email' => (string) SystemSetting::getValue('support_email', ''),
            'mail_brand_color' => (string) SystemSetting::getValue('mail_brand_color', '#09090b'),
            'mail_header_logo_text' => (string) SystemSetting::getValue('mail_header_logo_text', $platformName),
            'mail_footer_text' => (string) SystemSetting::getValue('mail_footer_text', "Sent securely by {$platformName}. Please do not forward security emails."),
            'mail_enable_notifications' => SystemSetting::getBool('mail_enable_notifications', true),
            'env_mail_mailer' => (string) config('mail.default', 'smtp'),
            'env_mail_host' => $envHost,
            'env_mail_port' => (int) config('mail.mailers.smtp.port', 587),
            'env_is_loopback' => SmtpProviderCatalog::isLoopbackHost($envHost),
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function saveSettings(array $validated, ?int $actorId = null): void
    {
        $plainKeys = [
            'mail_mailer',
            'mail_provider',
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

        foreach (['mail_enable_notifications', 'mail_verify_peer', 'mail_failover_enabled'] as $boolKey) {
            if (array_key_exists($boolKey, $validated)) {
                SystemSetting::setValue(
                    $boolKey,
                    (bool) $validated[$boolKey] ? '1' : '0',
                    'mail',
                    false,
                    $actorId
                );
            }
        }

        if (! empty($validated['clear_mail_password'])) {
            SystemSetting::setValue('mail_password', '', 'mail', false, $actorId);
        } elseif (! empty($validated['mail_password'])) {
            SystemSetting::setValue('mail_password', (string) $validated['mail_password'], 'mail', true, $actorId);
        }
    }

    /**
     * Retrieve all stored SMTP profiles (decrypted in memory — NEVER return directly to UI).
     *
     * @return list<array<string, mixed>>
     */
    public function rawSmtpProfiles(): array
    {
        $raw = (string) SystemSetting::getValue('mail_smtp_profiles', '');
        if ($raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return [];
        }

        $profiles = [];
        foreach ($decoded as $item) {
            if (! is_array($item) || empty($item['id']) || empty($item['host'])) {
                continue;
            }
            $host = trim((string) $item['host']);
            $provider = (string) ($item['provider'] ?? 'custom');
            $providerMeta = SmtpProviderCatalog::get($provider);
            $profiles[] = [
                'id' => (string) $item['id'],
                'name' => trim((string) ($item['name'] ?? $providerMeta['name'])),
                'provider' => $providerMeta['id'],
                'region' => trim((string) ($item['region'] ?? '')),
                'host' => $host,
                'port' => max(1, min(65535, (int) ($item['port'] ?? 587))),
                'encryption' => in_array((string) ($item['encryption'] ?? 'tls'), ['tls', 'ssl', 'none'], true)
                    ? (string) $item['encryption']
                    : 'tls',
                'username' => (string) ($item['username'] ?? ''),
                'password' => (string) ($item['password'] ?? ''),
                'from_address' => trim((string) ($item['from_address'] ?? '')),
                'from_name' => trim((string) ($item['from_name'] ?? '')),
                'timeout' => max(5, min(120, (int) ($item['timeout'] ?? 15))),
                'verify_peer' => array_key_exists('verify_peer', $item)
                    ? (bool) $item['verify_peer']
                    : ! SmtpProviderCatalog::isLoopbackHost($host),
                'priority' => max(1, min(999, (int) ($item['priority'] ?? 10))),
                'is_active' => array_key_exists('is_active', $item) ? (bool) $item['is_active'] : true,
                'is_default' => (bool) ($item['is_default'] ?? false),
                'last_tested_at' => $item['last_tested_at'] ?? null,
                'last_test_status' => $item['last_test_status'] ?? null,
                'last_test_error' => $item['last_test_error'] ?? null,
            ];
        }

        usort($profiles, static function (array $a, array $b): int {
            if ($a['is_default'] !== $b['is_default']) {
                return $a['is_default'] ? -1 : 1;
            }
            if ($a['priority'] !== $b['priority']) {
                return $a['priority'] <=> $b['priority'];
            }

            return strcasecmp($a['name'], $b['name']);
        });

        return $profiles;
    }

    /**
     * Safe UI representation of all saved SMTP connections (never exposes plaintext passwords).
     *
     * @return list<array<string, mixed>>
     */
    public function smtpProfilesForUi(): array
    {
        return array_map(static function (array $profile): array {
            $meta = SmtpProviderCatalog::get((string) $profile['provider']);

            return [
                'id' => $profile['id'],
                'name' => $profile['name'],
                'provider' => $profile['provider'],
                'provider_label' => $meta['short_name'],
                'provider_name' => $meta['name'],
                'badge_color' => $meta['badge_color'],
                'region' => $profile['region'],
                'host' => $profile['host'],
                'port' => $profile['port'],
                'encryption' => $profile['encryption'],
                'username' => $profile['username'],
                'password_set' => $profile['password'] !== '',
                'from_address' => $profile['from_address'],
                'from_name' => $profile['from_name'],
                'timeout' => $profile['timeout'],
                'verify_peer' => $profile['verify_peer'],
                'is_loopback' => SmtpProviderCatalog::isLoopbackHost($profile['host']),
                'priority' => $profile['priority'],
                'is_active' => $profile['is_active'],
                'is_default' => $profile['is_default'],
                'last_tested_at' => $profile['last_tested_at'],
                'last_test_status' => $profile['last_test_status'],
                'last_test_error' => $profile['last_test_error'],
            ];
        }, $this->rawSmtpProfiles());
    }

    /**
     * Active SMTP profiles ordered by Primary first, then ascending failover priority.
     *
     * @return list<array<string, mixed>>
     */
    public function orderedActiveSmtpProfiles(): array
    {
        return array_values(array_filter(
            $this->rawSmtpProfiles(),
            static fn (array $p): bool => (bool) $p['is_active'] && trim((string) $p['host']) !== ''
        ));
    }

    /**
     * Find a single decrypted SMTP profile by ID.
     *
     * @return array<string, mixed>|null
     */
    public function findSmtpProfile(string $profileId): ?array
    {
        foreach ($this->rawSmtpProfiles() as $profile) {
            if ($profile['id'] === $profileId) {
                return $profile;
            }
        }

        return null;
    }

    /**
     * Create or update a named SMTP connection profile (stored encrypted at rest).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function upsertSmtpProfile(array $data, ?string $profileId = null, ?int $actorId = null): array
    {
        $profiles = $this->rawSmtpProfiles();
        $existingIndex = null;
        $existing = null;

        if ($profileId !== null) {
            foreach ($profiles as $idx => $p) {
                if ($p['id'] === $profileId) {
                    $existingIndex = $idx;
                    $existing = $p;
                    break;
                }
            }
        }

        $provider = (string) ($data['provider'] ?? $existing['provider'] ?? 'custom');
        $providerMeta = SmtpProviderCatalog::get($provider);
        $host = trim((string) ($data['host'] ?? $existing['host'] ?? $providerMeta['host']));
        $isLoopback = SmtpProviderCatalog::isLoopbackHost($host);

        $password = $existing['password'] ?? '';
        if (! empty($data['clear_password'])) {
            $password = '';
        } elseif (isset($data['password']) && (string) $data['password'] !== '') {
            $password = (string) $data['password'];
        }

        $isActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : ($existing['is_active'] ?? true);
        $makeDefault = array_key_exists('is_default', $data)
            ? (bool) $data['is_default']
            : ($existing['is_default'] ?? ($profiles === []));

        $saved = [
            'id' => $existing['id'] ?? ('smtp_'.Str::lower(Str::random(10))),
            'name' => trim((string) ($data['name'] ?? $existing['name'] ?? $providerMeta['name'])),
            'provider' => $providerMeta['id'],
            'region' => trim((string) ($data['region'] ?? $existing['region'] ?? '')),
            'host' => $host,
            'port' => max(1, min(65535, (int) ($data['port'] ?? $existing['port'] ?? $providerMeta['port']))),
            'encryption' => in_array((string) ($data['encryption'] ?? $existing['encryption'] ?? $providerMeta['encryption']), ['tls', 'ssl', 'none'], true)
                ? (string) ($data['encryption'] ?? $existing['encryption'] ?? $providerMeta['encryption'])
                : 'tls',
            'username' => trim((string) ($data['username'] ?? $existing['username'] ?? '')),
            'password' => $password,
            'from_address' => trim((string) ($data['from_address'] ?? $existing['from_address'] ?? '')),
            'from_name' => trim((string) ($data['from_name'] ?? $existing['from_name'] ?? '')),
            'timeout' => max(5, min(120, (int) ($data['timeout'] ?? $existing['timeout'] ?? 15))),
            'verify_peer' => array_key_exists('verify_peer', $data)
                ? (bool) $data['verify_peer']
                : ($existing['verify_peer'] ?? (! $isLoopback && (bool) $providerMeta['verify_peer'])),
            'priority' => max(1, min(999, (int) ($data['priority'] ?? $existing['priority'] ?? (count($profiles) + 1)))),
            'is_active' => $isActive,
            'is_default' => $makeDefault && $isActive,
            'last_tested_at' => $existing['last_tested_at'] ?? null,
            'last_test_status' => $existing['last_test_status'] ?? null,
            'last_test_error' => $existing['last_test_error'] ?? null,
        ];

        if ($saved['is_default']) {
            foreach ($profiles as &$p) {
                $p['is_default'] = false;
            }
            unset($p);
        }

        if ($existingIndex !== null) {
            $profiles[$existingIndex] = $saved;
        } else {
            $profiles[] = $saved;
        }

        $this->persistSmtpProfiles($profiles, $actorId, promoteMailerToSmtp: $isActive);

        return $saved;
    }

    /**
     * Promote a stored SMTP profile to Primary (Default) and activate SMTP mode.
     *
     * @return array<string, mixed>|null
     */
    public function setDefaultSmtpProfile(string $profileId, ?int $actorId = null): ?array
    {
        $profiles = $this->rawSmtpProfiles();
        $found = null;

        foreach ($profiles as &$p) {
            if ($p['id'] === $profileId) {
                $p['is_default'] = true;
                $p['is_active'] = true;
                $found = $p;
            } else {
                $p['is_default'] = false;
            }
        }
        unset($p);

        if ($found === null) {
            return null;
        }

        $this->persistSmtpProfiles($profiles, $actorId, promoteMailerToSmtp: true);

        return $found;
    }

    public function deleteSmtpProfile(string $profileId, ?int $actorId = null): bool
    {
        $profiles = $this->rawSmtpProfiles();
        $filtered = array_values(array_filter($profiles, static fn (array $p): bool => $p['id'] !== $profileId));

        if (count($filtered) === count($profiles)) {
            return false;
        }

        $this->persistSmtpProfiles($filtered, $actorId, promoteMailerToSmtp: false);

        return true;
    }

    public function recordSmtpProfileTestResult(string $profileId, bool $ok, ?string $error = null): void
    {
        $profiles = $this->rawSmtpProfiles();
        $updated = false;
        foreach ($profiles as &$p) {
            if ($p['id'] === $profileId) {
                $p['last_tested_at'] = now()->toIso8601String();
                $p['last_test_status'] = $ok ? 'ok' : 'failed';
                $p['last_test_error'] = $ok ? null : Str::limit((string) $error, 300);
                $updated = true;
                break;
            }
        }
        unset($p);

        if ($updated) {
            SystemSetting::setValue('mail_smtp_profiles', json_encode(array_values($profiles), JSON_UNESCAPED_SLASHES), 'mail', true);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $profiles
     */
    private function persistSmtpProfiles(array $profiles, ?int $actorId, bool $promoteMailerToSmtp): void
    {
        // Ensure at least one active profile is marked default
        $hasDefault = false;
        foreach ($profiles as $p) {
            if (! empty($p['is_default']) && ! empty($p['is_active'])) {
                $hasDefault = true;
                break;
            }
        }
        if (! $hasDefault) {
            foreach ($profiles as &$p) {
                if (! empty($p['is_active'])) {
                    $p['is_default'] = true;
                    break;
                }
            }
            unset($p);
        }

        SystemSetting::setValue('mail_smtp_profiles', json_encode(array_values($profiles), JSON_UNESCAPED_SLASHES), 'mail', true, $actorId);

        $currentMode = (string) SystemSetting::getValue('mail_mailer', 'env');
        if ($promoteMailerToSmtp && in_array($currentMode, ['', 'env', 'log'], true)) {
            SystemSetting::setValue('mail_mailer', 'smtp', 'mail', false, $actorId);
        }

        // Keep legacy summary settings synced to the Primary active profile for seamless backward compatibility
        $primary = null;
        foreach ($profiles as $p) {
            if (! empty($p['is_default']) && ! empty($p['is_active'])) {
                $primary = $p;
                break;
            }
        }
        if ($primary !== null) {
            SystemSetting::setValue('mail_provider', (string) $primary['provider'], 'mail', false, $actorId);
            SystemSetting::setValue('mail_host', (string) $primary['host'], 'mail', false, $actorId);
            SystemSetting::setValue('mail_port', (string) $primary['port'], 'mail', false, $actorId);
            SystemSetting::setValue('mail_encryption', (string) $primary['encryption'], 'mail', false, $actorId);
            SystemSetting::setValue('mail_username', (string) $primary['username'], 'mail', false, $actorId);
            SystemSetting::setValue('mail_timeout', (string) $primary['timeout'], 'mail', false, $actorId);
            SystemSetting::setValue('mail_verify_peer', $primary['verify_peer'] ? '1' : '0', 'mail', false, $actorId);
            if ($primary['password'] !== '') {
                SystemSetting::setValue('mail_password', (string) $primary['password'], 'mail', true, $actorId);
            }
        }
    }

    /**
     * Build a complete Laravel/Symfony SMTP mailer config array with safe STARTTLS, auto_tls, and verify_peer handling.
     * Prevents Symfony Mailer's "Peer certificate subjectAltName did not match expected name '127.0.0.1'" crash
     * on loopback/cPanel Exim relays and stops forced opportunistic STARTTLS when encryption is set to 'none'.
     *
     * @param  array<string, mixed>  $profile
     * @return array<string, mixed>
     */
    public function buildSmtpMailerConfig(array $profile): array
    {
        $host = trim((string) ($profile['host'] ?? ''));
        $port = max(1, min(65535, (int) ($profile['port'] ?? 587)));
        $enc = strtolower(trim((string) ($profile['encryption'] ?? 'tls')));
        $timeout = max(5, min(120, (int) ($profile['timeout'] ?? 15)));
        $isLoopback = SmtpProviderCatalog::isLoopbackHost($host);
        $verifyPeer = array_key_exists('verify_peer', $profile) ? (bool) $profile['verify_peer'] : ! $isLoopback;

        $scheme = $enc === 'ssl' ? 'smtps' : 'smtp';
        $autoTls = $enc !== 'none';

        $username = trim((string) ($profile['username'] ?? ''));
        $password = (string) ($profile['password'] ?? '');

        return [
            'transport' => 'smtp',
            'scheme' => $scheme,
            'url' => null,
            'host' => $host,
            'port' => $port,
            'username' => $username !== '' ? $username : null,
            'password' => $password !== '' ? $password : null,
            'timeout' => $timeout,
            'auto_tls' => $autoTls,
            'verify_peer' => $isLoopback ? false : $verifyPeer,
            'local_domain' => config('mail.mailers.smtp.local_domain')
                ?: (parse_url((string) config('app.url', 'http://localhost'), PHP_URL_HOST) ?: 'localhost'),
        ];
    }

    public function isPlaceholderFromAddress(?string $address): bool
    {
        $clean = strtolower(trim((string) $address));
        if ($clean === '' || ! filter_var($clean, FILTER_VALIDATE_EMAIL)) {
            return true;
        }

        $domain = substr($clean, strpos($clean, '@') + 1);

        return in_array($domain, ['example.com', 'example.org', 'example.net', 'shieldpass.local', 'shieldpax.local', 'localhost'], true);
    }

    /**
     * Resolve the safest non-placeholder From email address so cPanel/SMTP relays do not reject no-reply@example.com.
     *
     * @param  array<string, mixed>|null  $overrideProfile
     */
    public function resolveSenderAddress(?array $overrideProfile = null): string
    {
        if ($overrideProfile !== null) {
            $profileFrom = trim((string) ($overrideProfile['from_address'] ?? ''));
            if ($profileFrom !== '' && filter_var($profileFrom, FILTER_VALIDATE_EMAIL)) {
                return $profileFrom;
            }
        }

        $settingFrom = trim((string) SystemSetting::getValue('mail_from_address', ''));
        if ($settingFrom !== '' && filter_var($settingFrom, FILTER_VALIDATE_EMAIL)) {
            return $settingFrom;
        }

        $configFrom = trim((string) config('mail.from.address', ''));
        if (! $this->isPlaceholderFromAddress($configFrom)) {
            return $configFrom;
        }

        if ($overrideProfile !== null) {
            $profileUser = trim((string) ($overrideProfile['username'] ?? ''));
            if ($profileUser !== '' && filter_var($profileUser, FILTER_VALIDATE_EMAIL)) {
                return $profileUser;
            }
        }

        $settingUser = trim((string) SystemSetting::getValue('mail_username', ''));
        if ($settingUser !== '' && filter_var($settingUser, FILTER_VALIDATE_EMAIL)) {
            return $settingUser;
        }

        $envUser = trim((string) config('mail.mailers.smtp.username', ''));
        if ($envUser !== '' && filter_var($envUser, FILTER_VALIDATE_EMAIL)) {
            return $envUser;
        }

        $supportEmail = trim((string) SystemSetting::getValue('support_email', ''));
        if (! $this->isPlaceholderFromAddress($supportEmail)) {
            return $supportEmail;
        }

        return $configFrom;
    }

    /**
     * Apply configured SMTP / mail settings in runtime (skipping Mail::purge during Mail::fake() tests).
     *
     * @param  array<string, mixed>|null  $overrideProfile
     */
    public function applyServerMailConfig(?array $overrideProfile = null): void
    {
        if (app()->runningUnitTests() && $overrideProfile === null && Mail::getFacadeRoot() instanceof MailFake) {
            return;
        }

        $fromAddr = $this->resolveSenderAddress($overrideProfile);
        $fromName = trim((string) SystemSetting::getValue('mail_from_name', ''));

        if ($overrideProfile !== null && trim((string) ($overrideProfile['host'] ?? '')) !== '') {
            Config::set('mail.default', 'smtp');
            Config::set('mail.mailers.smtp', $this->buildSmtpMailerConfig($overrideProfile));

            $profileFromName = trim((string) ($overrideProfile['from_name'] ?? ''));
            if ($profileFromName !== '') {
                $fromName = $profileFromName;
            }

            if ($fromAddr !== '') {
                Config::set('mail.from.address', $fromAddr);
            }
            if ($fromName !== '') {
                Config::set('mail.from.name', $fromName);
            }

            $this->purgeResolvedMailers();

            return;
        }

        $mode = (string) SystemSetting::getValue('mail_mailer', 'env');
        if ($mode !== '' && $mode !== 'env') {
            Config::set('mail.default', $mode);
        }

        if ($mode === 'smtp') {
            $activeProfiles = $this->orderedActiveSmtpProfiles();
            if ($activeProfiles !== []) {
                $this->applyServerMailConfig($activeProfiles[0]);

                return;
            }

            $host = trim((string) SystemSetting::getValue('mail_host', ''));
            if ($host !== '') {
                $smtpConfig = $this->buildSmtpMailerConfig([
                    'host' => $host,
                    'port' => SystemSetting::getInt('mail_port', 587),
                    'encryption' => trim((string) SystemSetting::getValue('mail_encryption', 'tls')),
                    'username' => (string) SystemSetting::getValue('mail_username', ''),
                    'password' => (string) SystemSetting::getValue('mail_password', ''),
                    'timeout' => SystemSetting::getInt('mail_timeout', 15),
                    'verify_peer' => SystemSetting::getBool('mail_verify_peer', ! SmtpProviderCatalog::isLoopbackHost($host)),
                ]);
                Config::set('mail.mailers.smtp', $smtpConfig);
            }
        } elseif ($mode === 'env' && (string) config('mail.default') === 'smtp') {
            // Protect fresh cPanel .env setups (MAIL_HOST=127.0.0.1 / localhost) from STARTTLS SAN mismatch crashes
            $envHost = trim((string) config('mail.mailers.smtp.host', '127.0.0.1'));
            $isLoopback = SmtpProviderCatalog::isLoopbackHost($envHost);
            $verifyPeer = SystemSetting::getBool('mail_verify_peer', ! $isLoopback);
            if ($isLoopback || ! $verifyPeer) {
                Config::set('mail.mailers.smtp.verify_peer', false);
            }
            if ($isLoopback && (int) config('mail.mailers.smtp.port', 587) === 25 && config('mail.mailers.smtp.scheme') === null) {
                Config::set('mail.mailers.smtp.auto_tls', false);
            }
        }

        if ($fromAddr !== '') {
            Config::set('mail.from.address', $fromAddr);
        }
        if ($fromName !== '') {
            Config::set('mail.from.name', $fromName);
        }

        $this->purgeResolvedMailers();
    }

    /**
     * Dispatch any mail closure through configured SMTP profile(s) with automatic failover across active profiles.
     *
     * @param  callable(?array<string, mixed>): void  $sendCallback
     * @return array{ok: bool, provider_name: ?string, failover_used: bool, error: ?string}
     */
    public function dispatchWithFailover(callable $sendCallback, ?string $forceProfileId = null): array
    {
        if ($forceProfileId !== null) {
            $profile = $this->findSmtpProfile($forceProfileId);
            if ($profile === null) {
                return [
                    'ok' => false,
                    'provider_name' => null,
                    'failover_used' => false,
                    'error' => 'Selected SMTP connection profile was not found.',
                ];
            }

            try {
                $this->applyServerMailConfig($profile);
                $sendCallback($profile);
                $this->recordSmtpProfileTestResult($profile['id'], true);

                return [
                    'ok' => true,
                    'provider_name' => $profile['name'],
                    'failover_used' => false,
                    'error' => null,
                ];
            } catch (\Throwable $e) {
                $friendly = $this->formatMailError($e->getMessage(), $profile);
                $this->recordSmtpProfileTestResult($profile['id'], false, $friendly);

                return [
                    'ok' => false,
                    'provider_name' => $profile['name'],
                    'failover_used' => false,
                    'error' => $friendly,
                ];
            }
        }

        $mode = (string) SystemSetting::getValue('mail_mailer', 'env');
        $activeProfiles = in_array($mode, ['', 'smtp', 'env'], true) ? $this->orderedActiveSmtpProfiles() : [];

        if ($activeProfiles !== []) {
            $failoverEnabled = SystemSetting::getBool('mail_failover_enabled', true);
            $candidates = $failoverEnabled ? $activeProfiles : [$activeProfiles[0]];
            $failures = [];

            foreach ($candidates as $index => $profile) {
                try {
                    $this->applyServerMailConfig($profile);
                    $sendCallback($profile);

                    return [
                        'ok' => true,
                        'provider_name' => $profile['name'],
                        'failover_used' => $index > 0,
                        'error' => null,
                    ];
                } catch (\Throwable $e) {
                    $failures[] = "{$profile['name']} ({$profile['host']}): ".$this->formatMailError($e->getMessage(), $profile);
                }
            }

            return [
                'ok' => false,
                'provider_name' => $candidates[0]['name'] ?? null,
                'failover_used' => count($candidates) > 1,
                'error' => implode(' | ', $failures),
            ];
        }

        try {
            $this->applyServerMailConfig();
            $sendCallback(null);

            return [
                'ok' => true,
                'provider_name' => null,
                'failover_used' => false,
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'provider_name' => null,
                'failover_used' => false,
                'error' => $this->formatMailError($e->getMessage()),
            ];
        }
    }

    private function purgeResolvedMailers(): void
    {
        if (Mail::getFacadeRoot() instanceof MailFake) {
            return;
        }

        try {
            Mail::purge('smtp');
            Mail::purge();
        } catch (\Throwable) {
            // Safe no-op if mail manager is not yet resolved
        }
    }

    /**
     * Append actionable hints for common SMTP failures (STARTTLS cert mismatch, auth, ports).
     *
     * @param  array<string, mixed>|null  $profile
     */
    private function formatMailError(string $rawMessage, ?array $profile = null): string
    {
        $lower = strtolower($rawMessage);
        if (str_contains($lower, 'subjectaltname') || str_contains($lower, 'peer certificate') || str_contains($lower, 'certificate verify failed')) {
            return $rawMessage.' — Tip: If using cPanel/local SMTP with a shared-host certificate, disable "Verify TLS Certificate" on that SMTP connection or switch to a cloud SMTP provider (Google, AWS SES, Brevo, SendGrid).';
        }
        if (str_contains($lower, '535') || str_contains($lower, 'authentication') || str_contains($lower, 'username and password not accepted')) {
            $provider = (string) ($profile['provider'] ?? '');
            if ($provider === 'google') {
                return $rawMessage.' — Tip: Google requires a 16-character App Password (with 2-Step Verification enabled), not your regular Gmail password.';
            }
            if ($provider === 'aws_ses') {
                return $rawMessage.' — Tip: AWS SES requires IAM SMTP Credentials generated inside the SES console (not raw AWS API keys) and a verified From domain/address.';
            }
            if ($provider === 'brevo') {
                return $rawMessage.' — Tip: Brevo requires your Brevo SMTP Key (xsmtpsib-...) from SMTP & API → SMTP tab.';
            }
        }

        if (str_contains($lower, '550') || str_contains($lower, '553') || str_contains($lower, 'sender verify') || str_contains($lower, 'unroutable address')) {
            return $rawMessage.' — Tip: Your SMTP server rejected the From Email Address. Open Email & Templates → Sender & Branding and set From Email Address to a verified mailbox on your domain (not no-reply@example.com).';
        }
        if (str_contains($lower, 'connection could not be established') || str_contains($lower, 'timed out') || str_contains($lower, 'connection refused')) {
            return $rawMessage.' — Tip: Could not connect to the SMTP host/port. If .env points to 127.0.0.1:587 without SMTP credentials, add an SMTP connection in Email & Templates (cPanel Mail, Google, Brevo, AWS SES, or SendGrid).';
        }

        return $rawMessage;
    }

    /**
     * Render all fields of an EmailTemplate with placeholder substitution.
     *
     * @param  array<string, string|int|null>  $variables
     * @return array{subject: string, heading: string, body: string, cta_label: string, cta_url: string, footer_note: string}
     */
    public function render(EmailTemplate $template, array $variables = []): array
    {
        $platformName = (string) SystemSetting::getValue('platform_name', config('shieldpax.platform_name', 'ShieldPax'));
        $defaults = [
            'platform_name' => $platformName,
            'support_email' => (string) SystemSetting::getValue('support_email', 'support@shieldpass.local'),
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
     * Dispatch a templated email by slug or EmailTemplate instance (automatically uses multi-SMTP failover when configured).
     *
     * @param  array<string, string|int|null>  $variables
     * @return array{ok: bool, skipped?: bool, message: string}
     */
    public function send(
        string|EmailTemplate $templateOrSlug,
        string $recipientEmail,
        array $variables = [],
        bool $ignoreMasterToggle = false,
        ?string $forceProfileId = null
    ): array {
        $this->ensureDefaultTemplates();

        $template = $templateOrSlug instanceof EmailTemplate
            ? $templateOrSlug
            : EmailTemplate::query()->where('slug', $templateOrSlug)->first();

        if (! $template) {
            return ['ok' => false, 'skipped' => false, 'message' => 'Email template not found.'];
        }

        if (! $ignoreMasterToggle && ! $template->is_active) {
            return ['ok' => true, 'skipped' => true, 'message' => "Template '{$template->name}' is disabled; email skipped."];
        }

        if (! $ignoreMasterToggle && ! SystemSetting::getBool('mail_enable_notifications', true) && $template->slug !== 'two_factor_otp') {
            return ['ok' => true, 'skipped' => true, 'message' => 'Global email notifications are disabled; email skipped.'];
        }

        $rendered = $this->render($template, $variables);
        $mailSettings = $this->settingsForUi();

        $dispatch = $this->dispatchWithFailover(function () use ($recipientEmail, $rendered, $mailSettings): void {
            Mail::to($recipientEmail)->send(new TemplatedEmailMail(
                renderedSubject: $rendered['subject'],
                renderedHeading: $rendered['heading'],
                renderedBody: $rendered['body'],
                ctaLabel: $rendered['cta_label'],
                ctaUrl: $rendered['cta_url'],
                footerNote: $rendered['footer_note'],
                brandName: $mailSettings['mail_header_logo_text'] ?: (string) SystemSetting::getValue('platform_name', 'ShieldPax'),
                brandColor: $mailSettings['mail_brand_color'] ?: '#09090b',
                globalFooter: $mailSettings['mail_footer_text'] ?: '',
                replyToAddress: $mailSettings['mail_reply_to_address'] ?: null,
                replyToName: $mailSettings['mail_reply_to_name'] ?: null,
            ));
        }, $forceProfileId);

        if ($dispatch['ok']) {
            $via = $dispatch['provider_name'] ? " via {$dispatch['provider_name']}" : '';
            $failoverNote = $dispatch['failover_used'] ? ' (automatic failover)' : '';

            return ['ok' => true, 'skipped' => false, 'message' => "Email '{$template->name}' dispatched to {$recipientEmail}{$via}{$failoverNote}."];
        }

        $errorMessage = 'Failed to dispatch email: '.($dispatch['error'] ?: 'Unknown mail transport error.');

        // Record email delivery failures in Activity Logs so admins can diagnose SMTP issues immediately
        try {
            app(AuditLogger::class)->log(
                'system',
                'email.delivery_failed',
                "Email '{$template->slug}' to {$recipientEmail} failed: ".Str::limit((string) ($dispatch['error'] ?: 'Unknown error'), 260),
                [
                    'metadata' => [
                        'template_slug' => $template->slug,
                        'recipient' => $recipientEmail,
                        'provider' => $dispatch['provider_name'],
                    ],
                ],
                'warning',
                'failure'
            );
        } catch (\Throwable) {
            // Audit logging must never interrupt primary actions
        }

        return ['ok' => false, 'skipped' => false, 'message' => $errorMessage];
    }

    /**
     * Send the standardized 'employee_welcome' email whenever a user or employee account is created.
     *
     * @return array{ok: bool, skipped?: bool, message: string}
     */
    public function sendWelcomeEmail(User $user): array
    {
        try {
            $user->loadMissing(['company:id,name', 'branch:id,name']);

            return $this->send('employee_welcome', $user->email, [
                'user_name' => $user->name,
                'user_email' => $user->email,
                'role_name' => $user->roleLabel(),
                'company_name' => $user->company?->name ?? 'Global / Server Administration',
                'branch_name' => $user->branch?->name ?? ($user->company_id ? 'All Branches' : 'Global'),
                'login_url' => rtrim((string) config('app.url'), '/').'/login',
            ]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'skipped' => false, 'message' => 'Failed to dispatch welcome email: '.$e->getMessage()];
        }
    }
}
