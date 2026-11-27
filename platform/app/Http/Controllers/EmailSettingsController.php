<?php

namespace App\Http\Controllers;

use App\Models\EmailTemplate;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\EmailTemplateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class EmailSettingsController extends Controller
{
    public function __construct(
        private readonly EmailTemplateService $emailService,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $this->emailService->ensureDefaultTemplates();

        $templates = EmailTemplate::query()
            ->with('updater:id,name')
            ->orderByDesc('is_system')
            ->orderBy('category')
            ->orderBy('name')
            ->get()
            ->map(fn (EmailTemplate $t) => [
                'id' => $t->id,
                'slug' => $t->slug,
                'name' => $t->name,
                'category' => $t->category,
                'description' => $t->description,
                'subject' => $t->subject,
                'heading' => $t->heading ?? '',
                'body' => $t->body,
                'cta_label' => $t->cta_label ?? '',
                'cta_url' => $t->cta_url ?? '',
                'footer_note' => $t->footer_note ?? '',
                'available_variables' => is_array($t->available_variables) ? $t->available_variables : [],
                'is_system' => (bool) $t->is_system,
                'is_active' => (bool) $t->is_active,
                'updated_by_name' => $t->updater?->name,
                'updated_at' => $t->updated_at?->toIso8601String(),
            ]);

        return Inertia::render('EmailSettings/Index', [
            'mailSettings' => $this->emailService->settingsForUi(),
            'templates' => $templates,
            'categories' => EmailTemplateService::CATEGORIES,
            'initialTab' => in_array((string) $request->query('tab', 'settings'), ['settings', 'templates'], true)
                ? (string) $request->query('tab', 'settings')
                : 'settings',
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $validated = $request->validate([
            'mail_mailer' => ['required', 'in:env,smtp,sendmail,log'],
            'mail_host' => ['nullable', 'string', 'max:190'],
            'mail_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'mail_encryption' => ['nullable', 'in:tls,ssl,none'],
            'mail_username' => ['nullable', 'string', 'max:190'],
            'mail_password' => ['nullable', 'string', 'max:255'],
            'clear_mail_password' => ['sometimes', 'boolean'],
            'mail_timeout' => ['nullable', 'integer', 'min:5', 'max:120'],
            'mail_from_address' => ['nullable', 'email', 'max:190'],
            'mail_from_name' => ['nullable', 'string', 'max:120'],
            'mail_reply_to_address' => ['nullable', 'email', 'max:190'],
            'mail_reply_to_name' => ['nullable', 'string', 'max:120'],
            'support_email' => ['nullable', 'email', 'max:190'],
            'mail_brand_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'mail_header_logo_text' => ['nullable', 'string', 'max:120'],
            'mail_footer_text' => ['nullable', 'string', 'max:400'],
            'mail_enable_notifications' => ['sometimes', 'boolean'],
        ]);

        $this->emailService->saveSettings($validated, $actor->id);

        $this->audit->log('system', 'email.settings_updated', 'Super Administrator updated centralized email delivery & branding settings.', [
            'actor_id' => $actor->id,
            'metadata' => [
                'mail_mailer' => $validated['mail_mailer'],
                'mail_host' => $validated['mail_host'] ?? null,
                'password_changed' => ! empty($validated['mail_password']) || ! empty($validated['clear_mail_password']),
            ],
        ], 'warning', 'success', $request);

        return back()->with('success', 'Email delivery & branding settings saved.');
    }

    public function sendTest(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $validated = $request->validate([
            'test_email' => ['nullable', 'email', 'max:190'],
        ]);

        $recipient = ! empty($validated['test_email']) ? (string) $validated['test_email'] : $actor->email;
        $mailSettings = $this->emailService->settingsForUi();

        $result = $this->emailService->send('test_email', $recipient, [
            'recipient_email' => $recipient,
            'mailer' => strtoupper((string) ($mailSettings['mail_mailer'] ?: 'env')),
            'sent_at' => now()->toDayDateTimeString(),
            'ip_address' => (string) $request->ip(),
            'action_url' => rtrim((string) config('app.url'), '/').'/email-settings',
        ], true);

        $this->audit->log(
            'system',
            'email.test_sent',
            $result['message'],
            ['actor_id' => $actor->id, 'metadata' => ['recipient' => $recipient]],
            $result['ok'] ? 'info' : 'warning',
            $result['ok'] ? 'success' : 'failure',
            $request
        );

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'slug' => ['nullable', 'string', 'max:80'],
            'category' => ['required', Rule::in(array_keys(EmailTemplateService::CATEGORIES))],
            'description' => ['nullable', 'string', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'heading' => ['nullable', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:10000'],
            'cta_label' => ['nullable', 'string', 'max:120'],
            'cta_url' => ['nullable', 'string', 'max:255'],
            'footer_note' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'available_variables' => ['nullable', 'array', 'max:25'],
            'available_variables.*.key' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9_]+$/'],
            'available_variables.*.label' => ['required', 'string', 'max:100'],
            'available_variables.*.sample' => ['nullable', 'string', 'max:180'],
        ]);

        $slug = ! empty($validated['slug'])
            ? Str::slug((string) $validated['slug'], '_')
            : Str::slug((string) $validated['name'], '_');

        if ($slug === '' || EmailTemplate::query()->where('slug', $slug)->exists()) {
            return back()->withErrors([
                'slug' => "Template slug '{$slug}' is invalid or already exists. Choose a unique slug.",
            ]);
        }

        $variables = $validated['available_variables'] ?? [
            ['key' => 'user_name', 'label' => 'Recipient Name', 'sample' => 'Alex Rivera'],
            ['key' => 'platform_name', 'label' => 'Platform Name', 'sample' => 'Techvizo/RMB OneAccess'],
            ['key' => 'action_url', 'label' => 'Action Link URL', 'sample' => rtrim((string) config('app.url'), '/')],
        ];

        $template = EmailTemplate::query()->create([
            'slug' => $slug,
            'name' => trim($validated['name']),
            'category' => $validated['category'],
            'description' => ! empty($validated['description']) ? trim((string) $validated['description']) : null,
            'subject' => trim($validated['subject']),
            'heading' => ! empty($validated['heading']) ? trim((string) $validated['heading']) : null,
            'body' => (string) $validated['body'],
            'cta_label' => ! empty($validated['cta_label']) ? trim((string) $validated['cta_label']) : null,
            'cta_url' => ! empty($validated['cta_url']) ? trim((string) $validated['cta_url']) : null,
            'footer_note' => ! empty($validated['footer_note']) ? trim((string) $validated['footer_note']) : null,
            'available_variables' => array_values($variables),
            'is_system' => false,
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
            'updated_by' => $actor->id,
        ]);

        $this->audit->log('system', 'email.template_created', "Created custom email template '{$template->name}' ({$template->slug}).", [
            'actor_id' => $actor->id,
            'metadata' => ['template_id' => $template->id, 'slug' => $template->slug],
        ], 'info', 'success', $request);

        return back()->with('success', "Custom email template '{$template->name}' created.");
    }

    public function updateTemplate(Request $request, EmailTemplate $emailTemplate): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'category' => ['required', Rule::in(array_keys(EmailTemplateService::CATEGORIES))],
            'description' => ['nullable', 'string', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'heading' => ['nullable', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:10000'],
            'cta_label' => ['nullable', 'string', 'max:120'],
            'cta_url' => ['nullable', 'string', 'max:255'],
            'footer_note' => ['nullable', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
            'available_variables' => ['sometimes', 'array', 'max:25'],
            'available_variables.*.key' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9_]+$/'],
            'available_variables.*.label' => ['required', 'string', 'max:100'],
            'available_variables.*.sample' => ['nullable', 'string', 'max:180'],
        ]);

        $updatePayload = [
            'name' => trim($validated['name']),
            'category' => $emailTemplate->is_system ? $emailTemplate->category : $validated['category'],
            'description' => ! empty($validated['description']) ? trim((string) $validated['description']) : null,
            'subject' => trim($validated['subject']),
            'heading' => ! empty($validated['heading']) ? trim((string) $validated['heading']) : null,
            'body' => (string) $validated['body'],
            'cta_label' => ! empty($validated['cta_label']) ? trim((string) $validated['cta_label']) : null,
            'cta_url' => ! empty($validated['cta_url']) ? trim((string) $validated['cta_url']) : null,
            'footer_note' => ! empty($validated['footer_note']) ? trim((string) $validated['footer_note']) : null,
            'is_active' => $emailTemplate->slug === 'two_factor_otp' ? true : (bool) $validated['is_active'],
            'updated_by' => $actor->id,
        ];

        if (! $emailTemplate->is_system && array_key_exists('available_variables', $validated)) {
            $updatePayload['available_variables'] = array_values($validated['available_variables']);
        }

        $emailTemplate->update($updatePayload);

        $this->audit->log('system', 'email.template_updated', "Updated email template '{$emailTemplate->name}' ({$emailTemplate->slug}).", [
            'actor_id' => $actor->id,
            'metadata' => ['template_id' => $emailTemplate->id, 'slug' => $emailTemplate->slug],
        ], 'info', 'success', $request);

        return back()->with('success', "Email template '{$emailTemplate->name}' saved.");
    }

    public function resetTemplate(Request $request, EmailTemplate $emailTemplate): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $defs = $this->emailService->defaultDefinitions();
        if (! isset($defs[$emailTemplate->slug])) {
            return back()->with('error', 'Only built-in system templates can be reset to defaults.');
        }

        $def = $defs[$emailTemplate->slug];
        $emailTemplate->update([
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
            'is_active' => true,
            'updated_by' => $actor->id,
        ]);

        return back()->with('success', "Reset '{$emailTemplate->name}' to factory default content.");
    }

    public function sendTemplateTest(Request $request, EmailTemplate $emailTemplate): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        $validated = $request->validate([
            'test_email' => ['nullable', 'email', 'max:190'],
        ]);

        $recipient = ! empty($validated['test_email']) ? (string) $validated['test_email'] : $actor->email;
        $samples = [];
        foreach (($emailTemplate->available_variables ?? []) as $var) {
            if (is_array($var) && ! empty($var['key'])) {
                $samples[(string) $var['key']] = (string) ($var['sample'] ?? $var['label'] ?? '');
            }
        }
        $samples['recipient_email'] = $recipient;

        $result = $this->emailService->send($emailTemplate, $recipient, $samples, true);

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function destroyTemplate(Request $request, EmailTemplate $emailTemplate): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isSuperAdmin(), 403);

        if ($emailTemplate->is_system) {
            return back()->with('error', 'Built-in system templates cannot be deleted (you can disable or reset them instead).');
        }

        $name = $emailTemplate->name;
        $emailTemplate->delete();

        $this->audit->log('system', 'email.template_deleted', "Deleted custom email template '{$name}'.", [
            'actor_id' => $actor->id,
        ], 'warning', 'success', $request);

        return back()->with('warning', "Deleted custom template '{$name}'.");
    }
}
