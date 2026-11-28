<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\CompanyRegistration;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserWorkspaceMembership;
use App\Services\AuditLogger;
use App\Services\CodeUniquenessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class CompanyRegistrationController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CodeUniquenessService $codes,
    ) {}

    /**
     * Render the dedicated self-service Company Registration page (matching the Sign-In layout).
     */
    public function create(Request $request): InertiaResponse|RedirectResponse
    {
        if ($request->user()) {
            return redirect()->route('dashboard');
        }

        $platformName = SystemSetting::getValue('platform_name', config('shieldpax.platform_name', 'ShieldPax')) ?: 'ShieldPax';

        return Inertia::render('Auth/Register', [
            'platformName' => $platformName,
        ]);
    }

    /**
     * Public self-service company workspace registration (awaits Super Admin / Admin approval).
     */
    public function store(Request $request): RedirectResponse
    {
        // Silent honeypot protection against automated form bots
        if (trim((string) $request->input('website_confirm', '')) !== '') {
            return back()->with('registration_submitted', 'Your company registration request has been submitted for administrator review.');
        }

        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:150'],
            'company_code' => ['nullable', 'string', 'max:50'],
            'contact_email' => ['required', 'string', 'email', 'max:190'],
            'website_url' => ['nullable', 'url', 'max:255'],
            'location' => ['nullable', 'string', 'max:150'],
            'country' => ['nullable', 'string', 'max:120'],
            'region' => ['nullable', 'string', 'max:120'],
            'admin_name' => ['required', 'string', 'max:150'],
            'admin_email' => ['required', 'string', 'email', 'max:190'],
            'admin_password' => ['required', 'confirmed', Password::min(10)->letters()->mixedCase()->numbers()],
            'notes' => ['nullable', 'string', 'max:1500'],
        ]);

        $adminEmail = Str::lower(trim($validated['admin_email']));
        $contactEmail = Str::lower(trim($validated['contact_email']));

        if (User::query()->whereRaw('LOWER(email) = ?', [$adminEmail])->exists()) {
            return back()
                ->withErrors(['admin_email' => 'An account with this work email already exists. Please sign in instead.'])
                ->withInput($request->except(['admin_password', 'admin_password_confirmation']));
        }

        $alreadyPending = CompanyRegistration::query()
            ->where('status', CompanyRegistration::STATUS_PENDING)
            ->whereRaw('LOWER(admin_email) = ?', [$adminEmail])
            ->exists();

        if ($alreadyPending) {
            return back()
                ->withErrors(['admin_email' => 'A company registration request for this email is already pending administrator approval.'])
                ->withInput($request->except(['admin_password', 'admin_password_confirmation']));
        }

        $normalizedCode = null;
        if (! empty($validated['company_code'])) {
            $check = $this->codes->check(CodeUniquenessService::ENTITY_COMPANY, (string) $validated['company_code']);
            if (! $check['valid'] || ! $check['available']) {
                return back()
                    ->withErrors(['company_code' => $check['message']])
                    ->withInput($request->except(['admin_password', 'admin_password_confirmation']));
            }

            $pendingCodeConflict = CompanyRegistration::query()
                ->where('status', CompanyRegistration::STATUS_PENDING)
                ->whereRaw('UPPER(company_code) = ?', [$check['normalized_code']])
                ->exists();

            if ($pendingCodeConflict) {
                return back()
                    ->withErrors(['company_code' => "Company code '{$check['normalized_code']}' is already reserved by a pending registration."])
                    ->withInput($request->except(['admin_password', 'admin_password_confirmation']));
            }

            $normalizedCode = $check['normalized_code'];
        }

        $registration = CompanyRegistration::query()->create([
            'company_name' => trim($validated['company_name']),
            'company_code' => $normalizedCode,
            'contact_email' => $contactEmail,
            'website_url' => ($validated['website_url'] ?? '') !== '' ? trim((string) $validated['website_url']) : null,
            'location' => ($validated['location'] ?? '') !== '' ? trim((string) $validated['location']) : null,
            'country' => ($validated['country'] ?? '') !== '' ? trim((string) $validated['country']) : null,
            'region' => ($validated['region'] ?? '') !== '' ? trim((string) $validated['region']) : null,
            'admin_name' => trim($validated['admin_name']),
            'admin_email' => $adminEmail,
            'admin_password_hash' => Hash::make($validated['admin_password']),
            'notes' => ($validated['notes'] ?? '') !== '' ? trim((string) $validated['notes']) : null,
            'status' => CompanyRegistration::STATUS_PENDING,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
        ]);

        $this->audit->log(
            'company',
            'company.registration_submitted',
            "New company registration submitted for '{$registration->company_name}' ({$registration->admin_email}).",
            [
                'metadata' => [
                    'registration_id' => $registration->id,
                    'company_name' => $registration->company_name,
                    'company_code' => $registration->company_code,
                    'admin_email' => $registration->admin_email,
                ],
            ],
            'info',
            'success',
            $request
        );

        $mailOutcome = $this->notifyRegistrationSubmitted($registration);
        $brandName = app(\App\Services\BrandingService::class)->platformName();

        $confirmation = (! empty($mailOutcome['ok']) && empty($mailOutcome['skipped']))
            ? "Registration received for {$registration->company_name}. A confirmation email has been dispatched to {$registration->admin_email}, and a {$brandName} Administrator will review your workspace shortly."
            : "Registration received for {$registration->company_name}. Your request is pending {$brandName} Administrator review.";

        return back()->with('registration_submitted', $confirmation);
    }

    /**
     * Approve a pending company registration (Super Admin & Server Admin only).
     */
    public function approve(Request $request, CompanyRegistration $registration): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless(
            $actor->isServerAdmin() || ($actor->hasPermission('companies.manage') && $actor->hasGlobalCompanyScope()),
            403
        );

        if (! $registration->isPending()) {
            return back()->with('error', "This company registration request has already been {$registration->status}.");
        }

        $validated = $request->validate([
            'company_code' => ['nullable', 'string', 'max:50'],
            'max_branches' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'max_websites' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'max_users' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'review_note' => ['nullable', 'string', 'max:1000'],
        ]);

        if (User::query()->whereRaw('LOWER(email) = ?', [Str::lower($registration->admin_email)])->exists()) {
            return back()->with('error', "Cannot approve: a user account with email {$registration->admin_email} already exists.");
        }

        $requestedCode = trim((string) ($validated['company_code'] ?? ''));
        if ($requestedCode !== '') {
            $check = $this->codes->check(CodeUniquenessService::ENTITY_COMPANY, $requestedCode);
            if (! $check['valid'] || ! $check['available']) {
                return back()->withErrors(['company_code' => $check['message']]);
            }
            $code = $check['normalized_code'];
        } elseif ($registration->company_code && ! $this->codes->existsAnywhere($registration->company_code)) {
            $code = $registration->company_code;
        } else {
            $base = $this->codes->normalize($registration->company_name) ?: 'COMP';
            $code = ! $this->codes->existsAnywhere($base)
                ? mb_substr($base, 0, 40)
                : $this->codes->suggestAvailableCode($base);
        }

        [$company, $masterAdmin] = DB::transaction(function () use ($registration, $validated, $code, $actor): array {
            $company = Company::query()->create([
                'name' => $registration->company_name,
                'code' => $code,
                'status' => Company::STATUS_ACTIVE,
                'registration_key' => 'sp_creg_'.bin2hex(random_bytes(24)),
                'contact_email' => $registration->contact_email,
                'website_url' => $registration->website_url,
                'location' => $registration->location,
                'country' => $registration->country,
                'region' => $registration->region,
                'max_branches' => isset($validated['max_branches']) && $validated['max_branches'] !== '' ? (int) $validated['max_branches'] : null,
                'max_websites' => isset($validated['max_websites']) && $validated['max_websites'] !== '' ? (int) $validated['max_websites'] : null,
                'max_users' => isset($validated['max_users']) && $validated['max_users'] !== '' ? (int) $validated['max_users'] : null,
                'notes' => $registration->notes,
                'created_by' => $actor->id,
            ]);

            $masterAdmin = User::query()->create([
                'name' => $registration->admin_name,
                'email' => Str::lower($registration->admin_email),
                'password' => $registration->admin_password_hash,
                'role' => User::ROLE_MASTER_ADMIN,
                'company_id' => $company->id,
                'branch_id' => null,
                'is_active' => true,
            ]);

            if (Schema::hasTable('user_workspace_memberships')) {
                UserWorkspaceMembership::query()->updateOrCreate(
                    [
                        'user_id' => $masterAdmin->id,
                        'company_id' => $company->id,
                        'branch_id' => null,
                    ],
                    [
                        'role' => User::ROLE_MASTER_ADMIN,
                        'is_primary' => true,
                        'is_active' => true,
                        'granted_by' => $actor->id,
                    ]
                );
            }

            $registration->forceFill([
                'status' => CompanyRegistration::STATUS_APPROVED,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'review_note' => ($validated['review_note'] ?? '') !== '' ? trim((string) $validated['review_note']) : null,
                'approved_company_id' => $company->id,
                'approved_user_id' => $masterAdmin->id,
            ])->save();

            return [$company, $masterAdmin];
        });

        $this->audit->log(
            'company',
            'company.registration_approved',
            "Approved company registration for '{$company->name}' ({$company->code}) and activated Master Admin {$masterAdmin->email}.",
            [
                'actor_id' => $actor->id,
                'company_id' => $company->id,
                'target_user_id' => $masterAdmin->id,
                'metadata' => [
                    'registration_id' => $registration->id,
                    'review_note' => $registration->review_note,
                ],
            ],
            'info',
            'success',
            $request
        );

        $mailResult = $this->notifyApplicant($registration, true, $company->code);

        $msg = "Approved '{$company->name}' ({$company->code}) and activated Master Admin account {$masterAdmin->email}.";
        if (empty($mailResult['ok'])) {
            $msg .= ' (Approval email failed: '.$mailResult['message'].')';
        } elseif (! empty($mailResult['skipped'])) {
            $msg .= ' (Approval email skipped — notifications or template disabled in Email & Templates.)';
        }

        return back()->with('success', $msg);
    }

    /**
     * Reject a pending company registration (Super Admin & Server Admin only).
     */
    public function reject(Request $request, CompanyRegistration $registration): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless(
            $actor->isServerAdmin() || ($actor->hasPermission('companies.manage') && $actor->hasGlobalCompanyScope()),
            403
        );

        if (! $registration->isPending()) {
            return back()->with('error', "This company registration request has already been {$registration->status}.");
        }

        $validated = $request->validate([
            'review_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $registration->forceFill([
            'status' => CompanyRegistration::STATUS_REJECTED,
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
            'review_note' => ($validated['review_note'] ?? '') !== '' ? trim((string) $validated['review_note']) : null,
        ])->save();

        $this->audit->log(
            'company',
            'company.registration_rejected',
            "Rejected company registration for '{$registration->company_name}' ({$registration->admin_email}).",
            [
                'actor_id' => $actor->id,
                'metadata' => [
                    'registration_id' => $registration->id,
                    'company_name' => $registration->company_name,
                    'admin_email' => $registration->admin_email,
                    'review_note' => $registration->review_note,
                ],
            ],
            'warning',
            'success',
            $request
        );

        $mailResult = $this->notifyApplicant($registration, false);

        $msg = "Rejected company registration request for '{$registration->company_name}'.";
        if (empty($mailResult['ok'])) {
            $msg .= ' (Notification email failed: '.$mailResult['message'].')';
        }

        return back()->with('success', $msg);
    }

    /**
     * @return array{ok: bool, skipped?: bool, message: string}
     */
    private function notifyRegistrationSubmitted(CompanyRegistration $registration): array
    {
        try {
            $mailer = app(\App\Services\EmailTemplateService::class);
            $loginUrl = rtrim((string) config('app.url'), '/').'/login';
            $queueUrl = rtrim((string) config('app.url'), '/').'/companies?tab=registrations';

            // 1. Send confirmation email to the registering applicant
            $applicantResult = $mailer->send('company_registration_received', $registration->admin_email, [
                'admin_name' => $registration->admin_name,
                'admin_email' => $registration->admin_email,
                'company_name' => $registration->company_name,
                'login_url' => $loginUrl,
            ]);

            // 2. Alert active Server Super Admins (and configured support_email) to review the registration
            $recipients = [];
            $supportEmail = trim((string) SystemSetting::getValue('support_email', ''));
            if ($supportEmail !== '' && filter_var($supportEmail, FILTER_VALIDATE_EMAIL)) {
                $recipients[strtolower($supportEmail)] = 'Platform Administrator';
            }

            User::query()
                ->whereIn('role', [User::ROLE_SUPER_ADMIN, User::ROLE_ADMIN])
                ->where('is_active', true)
                ->limit(10)
                ->get(['name', 'email'])
                ->each(function (User $admin) use (&$recipients): void {
                    $key = strtolower(trim($admin->email));
                    if ($key !== '' && ! isset($recipients[$key])) {
                        $recipients[$key] = $admin->name;
                    }
                });

            foreach ($recipients as $email => $reviewerName) {
                $mailer->send('company_registration_admin_alert', $email, [
                    'reviewer_name' => $reviewerName,
                    'company_name' => $registration->company_name,
                    'admin_name' => $registration->admin_name,
                    'admin_email' => $registration->admin_email,
                    'contact_email' => $registration->contact_email ?: $registration->admin_email,
                    'website_url' => $registration->website_url ?: 'Not provided',
                    'notes' => $registration->notes ?: 'None provided',
                    'action_url' => $queueUrl,
                ]);
            }

            return $applicantResult;
        } catch (\Throwable $e) {
            try {
                $this->audit->log(
                    'system',
                    'email.delivery_failed',
                    'Company registration email exception: '.Str::limit($e->getMessage(), 260),
                    ['metadata' => ['registration_id' => $registration->id, 'recipient' => $registration->admin_email]],
                    'warning',
                    'failure'
                );
            } catch (\Throwable) {
                // Audit logging must never interrupt public registration submissions
            }

            return ['ok' => false, 'skipped' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * @return array{ok: bool, skipped?: bool, message: string}
     */
    private function notifyApplicant(CompanyRegistration $registration, bool $approved, ?string $companyCode = null): array
    {
        try {
            $mailer = app(\App\Services\EmailTemplateService::class);
            $loginUrl = url('/login');

            return $mailer->send('company_registration_decision', $registration->admin_email, [
                'admin_name' => $registration->admin_name,
                'admin_email' => $registration->admin_email,
                'company_name' => $registration->company_name,
                'company_code' => $companyCode ?: ($registration->company_code ?: 'Pending'),
                'decision' => $approved ? 'Approved' : 'Rejected',
                'decision_details' => $approved
                    ? "Your Master Admin account ({$registration->admin_email}) is now active. You can sign in immediately and connect your client websites."
                    : 'At this time your company workspace application could not be approved. Please contact our support team if you believe this was in error.',
                'review_note' => $registration->review_note ?: ($approved ? 'Welcome aboard!' : 'No additional note provided.'),
                'cta_label_text' => $approved ? 'Sign In to '.app(\App\Services\BrandingService::class)->platformName() : 'Visit Portal',
                'login_url' => $loginUrl,
            ]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'skipped' => false, 'message' => $e->getMessage()];
        }
    }
}
