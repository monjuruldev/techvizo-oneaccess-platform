<?php

namespace App\Http\Controllers;

use App\Models\SupportTicket;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Website;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SupportController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $canManage = $user->isServerAdmin();

        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $category = (string) $request->query('category', '');
        $priority = (string) $request->query('priority', '');

        $myTickets = SupportTicket::query()
            ->where('user_id', $user->id)
            ->with(['website:id,name,url', 'responder:id,name,email,avatar_path'])
            ->latest('created_at')
            ->paginate(10, ['*'], 'my_page')
            ->withQueryString()
            ->through(fn (SupportTicket $t) => $this->serializeTicket($t));

        $allTickets = null;
        $queueStats = [
            'open' => 0,
            'in_progress' => 0,
            'resolved' => 0,
            'total' => 0,
        ];

        if ($canManage) {
            $queueStats = [
                'open' => SupportTicket::query()->where('status', SupportTicket::STATUS_OPEN)->count(),
                'in_progress' => SupportTicket::query()->where('status', SupportTicket::STATUS_IN_PROGRESS)->count(),
                'resolved' => SupportTicket::query()->whereIn('status', [SupportTicket::STATUS_RESOLVED, SupportTicket::STATUS_CLOSED])->count(),
                'total' => SupportTicket::query()->count(),
            ];

            $q = SupportTicket::query()
                ->with([
                    'user:id,name,email,role,avatar_path,updated_at',
                    'company:id,name,code',
                    'branch:id,name,code',
                    'website:id,name,url',
                    'responder:id,name,email',
                ]);

            if ($search !== '') {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('ticket_number', 'like', "%{$search}%")
                        ->orWhere('subject', 'like', "%{$search}%")
                        ->orWhere('message', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                        ->orWhereHas('website', fn ($wq) => $wq->where('name', 'like', "%{$search}%")->orWhere('url', 'like', "%{$search}%"));
                });
            }

            if ($status !== '' && array_key_exists($status, SupportTicket::STATUSES)) {
                $q->where('status', $status);
            }

            if ($category !== '' && array_key_exists($category, SupportTicket::CATEGORIES)) {
                $q->where('category', $category);
            }

            if ($priority !== '' && array_key_exists($priority, SupportTicket::PRIORITIES)) {
                $q->where('priority', $priority);
            }

            $allTickets = $q
                ->orderByRaw("CASE WHEN status = 'open' THEN 0 WHEN status = 'in_progress' THEN 1 ELSE 2 END")
                ->latest('created_at')
                ->paginate(15, ['*'], 'queue_page')
                ->withQueryString()
                ->through(fn (SupportTicket $t) => $this->serializeTicket($t));
        }

        $websites = $user->viewableWebsitesQuery()
            ->orderBy('name')
            ->limit(250)
            ->get(['id', 'name', 'url']);

        return Inertia::render('Support/Index', [
            'myTickets' => $myTickets,
            'allTickets' => $allTickets,
            'queueStats' => $queueStats,
            'canManageTickets' => $canManage,
            'websites' => $websites,
            'supportEmail' => (string) SystemSetting::getValue('support_email', ''),
            'categories' => SupportTicket::CATEGORIES,
            'priorities' => SupportTicket::PRIORITIES,
            'statuses' => SupportTicket::STATUSES,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'category' => $category,
                'priority' => $priority,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'category' => ['required', Rule::in(array_keys(SupportTicket::CATEGORIES))],
            'priority' => ['required', Rule::in(array_keys(SupportTicket::PRIORITIES))],
            'website_id' => ['nullable', 'integer', 'exists:websites,id'],
            'subject' => ['required', 'string', 'min:4', 'max:190'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
        ]);

        $websiteId = null;
        if (! empty($validated['website_id'])) {
            $site = Website::query()->find((int) $validated['website_id']);
            if ($site && $user->canAccessCompany($site->company_id) && $user->canAccessBranch($site->branch_id, $site->company_id)) {
                $websiteId = $site->id;
            }
        }

        $ticket = SupportTicket::query()->create([
            'ticket_number' => SupportTicket::generateTicketNumber(),
            'user_id' => $user->id,
            'company_id' => $user->effectiveCompanyId() ?? $user->company_id,
            'branch_id' => $user->effectiveBranchId() ?? $user->branch_id,
            'website_id' => $websiteId,
            'category' => $validated['category'],
            'priority' => $validated['priority'],
            'status' => SupportTicket::STATUS_OPEN,
            'subject' => trim($validated['subject']),
            'message' => trim($validated['message']),
        ]);

        $this->audit->log('system', 'support.ticket_created', "{$user->email} submitted {$ticket->category} ticket {$ticket->ticket_number}: {$ticket->subject}", [
            'actor_id' => $user->id,
            'website_id' => $websiteId,
            'metadata' => [
                'ticket_id' => $ticket->id,
                'ticket_number' => $ticket->ticket_number,
                'category' => $ticket->category,
                'priority' => $ticket->priority,
            ],
        ], 'info', 'success', $request);

        $this->notifyTicketSubmitted($ticket, $user);

        return back()->with('success', "Submitted {$ticket->ticket_number}. Our team has received your request and will review it shortly.");
    }

    public function update(Request $request, SupportTicket $supportTicket): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isServerAdmin(), 403);

        $validated = $request->validate([
            'status' => ['required', Rule::in(array_keys(SupportTicket::STATUSES))],
            'admin_reply' => ['nullable', 'string', 'max:5000'],
        ]);

        $reply = isset($validated['admin_reply']) ? trim((string) $validated['admin_reply']) : $supportTicket->admin_reply;
        $nextStatus = (string) $validated['status'];
        $isResolved = in_array($nextStatus, [SupportTicket::STATUS_RESOLVED, SupportTicket::STATUS_CLOSED], true);

        $supportTicket->forceFill([
            'status' => $nextStatus,
            'admin_reply' => $reply !== '' ? $reply : null,
            'responded_by' => $actor->id,
            'responded_at' => now(),
            'resolved_at' => $isResolved ? ($supportTicket->resolved_at ?? now()) : null,
        ])->save();

        $this->audit->log('system', 'support.ticket_updated', "Updated ticket {$supportTicket->ticket_number} status to {$nextStatus}.", [
            'actor_id' => $actor->id,
            'target_user_id' => $supportTicket->user_id,
            'metadata' => [
                'ticket_id' => $supportTicket->id,
                'ticket_number' => $supportTicket->ticket_number,
                'status' => $nextStatus,
            ],
        ], 'info', 'success', $request);

        $this->notifyTicketReplied($supportTicket, $actor);

        return back()->with('success', "Updated ticket {$supportTicket->ticket_number} ({$nextStatus}).");
    }

    public function close(Request $request, SupportTicket $supportTicket): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->isServerAdmin() || (int) $supportTicket->user_id === (int) $actor->id, 403);

        $supportTicket->forceFill([
            'status' => SupportTicket::STATUS_CLOSED,
            'resolved_at' => $supportTicket->resolved_at ?? now(),
        ])->save();

        $this->audit->log('system', 'support.ticket_closed', "{$actor->email} closed ticket {$supportTicket->ticket_number}.", [
            'actor_id' => $actor->id,
            'target_user_id' => $supportTicket->user_id,
            'metadata' => ['ticket_number' => $supportTicket->ticket_number],
        ], 'info', 'success', $request);

        return back()->with('success', "Closed ticket {$supportTicket->ticket_number}.");
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeTicket(SupportTicket $t): array
    {
        return [
            'id' => $t->id,
            'ticket_number' => $t->ticket_number,
            'category' => $t->category,
            'category_label' => SupportTicket::CATEGORIES[$t->category] ?? ucfirst($t->category),
            'priority' => $t->priority,
            'priority_label' => SupportTicket::PRIORITIES[$t->priority] ?? ucfirst($t->priority),
            'status' => $t->status,
            'status_label' => SupportTicket::STATUSES[$t->status] ?? ucfirst($t->status),
            'subject' => $t->subject,
            'message' => $t->message,
            'admin_reply' => $t->admin_reply,
            'responded_at' => $t->responded_at?->toIso8601String(),
            'resolved_at' => $t->resolved_at?->toIso8601String(),
            'created_at' => $t->created_at?->toIso8601String(),
            'user' => $t->user ? [
                'id' => $t->user->id,
                'name' => $t->user->name,
                'email' => $t->user->email,
                'avatar_url' => $t->user->avatarUrl(),
            ] : null,
            'company' => $t->company?->only(['id', 'name', 'code']),
            'branch' => $t->branch?->only(['id', 'name', 'code']),
            'website' => $t->website?->only(['id', 'name', 'url']),
            'responder' => $t->responder?->only(['id', 'name', 'email']),
        ];
    }

    private function notifyTicketSubmitted(SupportTicket $ticket, User $submitter): void
    {
        try {
            $mailer = app(\App\Services\EmailTemplateService::class);
            $supportUrl = rtrim((string) config('app.url'), '/').'/support';
            $statusLabel = SupportTicket::STATUSES[$ticket->status] ?? ucfirst($ticket->status);
            $priorityLabel = SupportTicket::PRIORITIES[$ticket->priority] ?? ucfirst($ticket->priority);

            // 1. Confirmation email to the user who opened the ticket
            $mailer->send('support_ticket_update', $submitter->email, [
                'recipient_name' => $submitter->name,
                'ticket_number' => $ticket->ticket_number,
                'event_title' => 'Support Request Received',
                'subject_line' => $ticket->subject,
                'ticket_status' => $statusLabel,
                'ticket_priority' => $priorityLabel,
                'message_body' => "We have received your request and logged it as {$ticket->ticket_number}:\n\n{$ticket->message}",
                'action_url' => $supportUrl,
            ]);

            // 2. Alert support desk (or active Server Admins if support_email is not set)
            $deskRecipients = [];
            $supportEmail = trim((string) SystemSetting::getValue('support_email', ''));
            if ($supportEmail !== '' && filter_var($supportEmail, FILTER_VALIDATE_EMAIL)) {
                $deskRecipients[strtolower($supportEmail)] = 'Support Team';
            } else {
                User::query()
                    ->whereIn('role', [User::ROLE_SUPER_ADMIN, User::ROLE_ADMIN])
                    ->where('is_active', true)
                    ->where('id', '!=', $submitter->id)
                    ->limit(5)
                    ->get(['name', 'email'])
                    ->each(function (User $admin) use (&$deskRecipients): void {
                        $key = strtolower(trim($admin->email));
                        if ($key !== '') {
                            $deskRecipients[$key] = $admin->name;
                        }
                    });
            }

            unset($deskRecipients[strtolower(trim($submitter->email))]);
            foreach ($deskRecipients as $email => $name) {
                $mailer->send('support_ticket_update', $email, [
                    'recipient_name' => $name,
                    'ticket_number' => $ticket->ticket_number,
                    'event_title' => "New Support Ticket from {$submitter->name}",
                    'subject_line' => $ticket->subject,
                    'ticket_status' => $statusLabel,
                    'ticket_priority' => $priorityLabel,
                    'message_body' => "Submitted by {$submitter->name} ({$submitter->email}):\n\n{$ticket->message}",
                    'action_url' => $supportUrl,
                ]);
            }
        } catch (\Throwable) {
            // Non-blocking support notification
        }
    }

    private function notifyTicketReplied(SupportTicket $ticket, User $responder): void
    {
        try {
            $ticket->loadMissing('user:id,name,email');
            if (! $ticket->user || ! $ticket->user->email) {
                return;
            }

            $mailer = app(\App\Services\EmailTemplateService::class);
            $statusLabel = SupportTicket::STATUSES[$ticket->status] ?? ucfirst($ticket->status);
            $priorityLabel = SupportTicket::PRIORITIES[$ticket->priority] ?? ucfirst($ticket->priority);

            $mailer->send('support_ticket_update', $ticket->user->email, [
                'recipient_name' => $ticket->user->name,
                'ticket_number' => $ticket->ticket_number,
                'event_title' => 'Support Team Updated Your Ticket',
                'subject_line' => $ticket->subject,
                'ticket_status' => $statusLabel,
                'ticket_priority' => $priorityLabel,
                'message_body' => $ticket->admin_reply
                    ? "Response from {$responder->name}:\n\n{$ticket->admin_reply}"
                    : "Your ticket status was updated to {$statusLabel} by {$responder->name}.",
                'action_url' => rtrim((string) config('app.url'), '/').'/support',
            ]);
        } catch (\Throwable) {
            // Non-blocking support notification
        }
    }
}
