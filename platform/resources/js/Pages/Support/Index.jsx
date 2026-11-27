import { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    BookOpen,
    Bug,
    Check,
    CheckCircle2,
    Copy,
    Download,
    Eye,
    HelpCircle,
    Inbox,
    LifeBuoy,
    Lightbulb,
    Loader2,
    Mail,
    MessageSquarePlus,
    Search,
    Send,
    ShieldAlert,
    Sparkles,
    XCircle,
} from 'lucide-react';
import ActionIconButton from '@/Components/ActionIconButton';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import FilterDrawer, { FilterToggleButton } from '@/Components/FilterDrawer';
import { IntegrationDocButton } from '@/Components/IntegrationDocsModal';
import ModalDialog from '@/Components/ModalDialog';
import Pagination from '@/Components/Pagination';
import { PlatformIcon } from '@/Components/PlatformBadge';
import ResponsiveTable from '@/Components/ResponsiveTable';
import SearchableSelect from '@/Components/SearchableSelect';
import SettingsTabsLayout from '@/Components/SettingsTabsLayout';
import StatusBadge from '@/Components/StatusBadge';
import UserAvatar from '@/Components/UserAvatar';
import useLiveFilter from '@/hooks/useLiveFilter';

const CATEGORY_ICONS = {
    support: LifeBuoy,
    bug: Bug,
    feature: Lightbulb,
    security: ShieldAlert,
    feedback: Sparkles,
};

const PRIORITY_STYLES = {
    low: 'bg-zinc-100 text-zinc-700',
    normal: 'bg-sky-50 text-sky-800',
    high: 'bg-amber-50 text-amber-800 ring-1 ring-amber-200',
    urgent: 'bg-rose-50 text-rose-800 ring-1 ring-rose-200',
};

const STATUS_MAP = {
    open: { badge: 'pending', label: 'Open' },
    in_progress: { badge: 'warning', label: 'In Progress' },
    resolved: { badge: 'active', label: 'Resolved' },
    closed: { badge: 'archived', label: 'Closed' },
};

export default function SupportIndex({
    myTickets,
    allTickets,
    queueStats = { open: 0, in_progress: 0, resolved: 0, total: 0 },
    canManageTickets = false,
    websites = [],
    supportEmail = '',
    categories = {},
    priorities = {},
    statuses = {},
    filters = {},
}) {
    const [activeTab, setActiveTab] = useState(
        canManageTickets ? 'queue' : 'submit',
    );
    const [showFilters, setShowFilters] = useState(false);
    const [viewTicket, setViewTicket] = useState(null);
    const [replyTicket, setReplyTicket] = useState(null);
    const [copiedEmail, setCopiedEmail] = useState(false);

    const { values: f, isFiltering, updateInstant, updateDebounced, reset, dispatch } = useLiveFilter('/support', {
        search: filters.search || '',
        status: filters.status || '',
        category: filters.category || '',
        priority: filters.priority || '',
    });

    const activeFilterCount = [f.status, f.category, f.priority].filter(Boolean).length;

    const form = useForm({
        category: 'support',
        priority: 'normal',
        website_id: '',
        subject: '',
        message: '',
    });

    const replyForm = useForm({
        status: 'in_progress',
        admin_reply: '',
    });

    const submitTicket = (e) => {
        e.preventDefault();
        form.post('/support', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('subject', 'message', 'website_id');
                setActiveTab('my_tickets');
            },
        });
    };

    const openReplyModal = (ticket) => {
        replyForm.clearErrors();
        replyForm.setData({
            status: ticket.status === 'open' ? 'in_progress' : ticket.status,
            admin_reply: ticket.admin_reply || '',
        });
        setReplyTicket(ticket);
    };

    const submitReply = (e) => {
        e.preventDefault();
        if (!replyTicket) return;
        replyForm.put(`/support/${replyTicket.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setReplyTicket(null);
            },
        });
    };

    const copySupportEmail = async () => {
        if (!supportEmail) return;
        try {
            await navigator.clipboard.writeText(supportEmail);
            setCopiedEmail(true);
            setTimeout(() => setCopiedEmail(false), 1800);
        } catch {
            // Clipboard unavailable
        }
    };

    const myRows = myTickets?.data || [];
    const queueRows = allTickets?.data || [];

    const tabs = [
        {
            id: 'submit',
            label: 'New Request / Feedback',
            description: 'Report issues or share ideas',
            icon: MessageSquarePlus,
        },
        {
            id: 'my_tickets',
            label: 'My Submissions',
            description: 'Track your support requests',
            icon: Inbox,
            badge: myTickets?.total ?? myRows.length,
        },
        ...(canManageTickets
            ? [
                  {
                      id: 'queue',
                      label: 'All Support Queue',
                      description: 'Respond & resolve tickets',
                      icon: LifeBuoy,
                      badge: queueStats.open > 0 ? `${queueStats.open} open` : queueStats.total,
                  },
                  {
                      id: 'docs',
                      label: 'Integration Docs',
                      description: 'All 4 platform guides',
                      icon: BookOpen,
                      badge: '4',
                  },
              ]
            : [
                  {
                      id: 'help',
                      label: 'Docs & FAQ',
                      description: 'Integration guides & support',
                      icon: BookOpen,
                  },
              ]),
    ];

    const integrationGuides = [
        {
            id: 'wordpress',
            name: 'WordPress & WooCommerce',
            badge: 'Plugin ZIP',
            summary: '1-click HMAC SSO, Direct wp-login.php Shield, user lock, password vault, and live inventory.',
            downloadUrl: '/connectors/wordpress/download',
        },
        {
            id: 'shopify',
            name: 'Shopify',
            badge: 'Installable OAuth App',
            summary: '1-click Partners OAuth app, real-time webhooks, GDPR compliance, and Shopify Plus Multipass.',
            downloadUrl: '/connectors/shopify/download',
        },
        {
            id: 'laravel',
            name: 'Laravel',
            badge: 'Composer Package',
            summary: 'Artisan pairing, multi-guard passwordless SSO (Filament/Nova/Breeze), and Sanctum revocation.',
            downloadUrl: '/connectors/laravel/download',
        },
        {
            id: 'magento',
            name: 'Magento / Adobe Commerce',
            badge: 'Magento Module',
            summary: 'Signed Admin SSO, REST API fallback, module/admin sync, and instant session kill.',
            downloadUrl: '/connectors/magento/download',
        },
    ];

    const faqs = [
        {
            q: 'A WordPress website is not connecting or shows an API error',
            a: 'Download the latest ShieldPass Connect ZIP from the WP Plugin page, upgrade the plugin on WordPress, verify HTTPS is active, and click Sync Now on the website details page. If a WAF blocks /wp-json/, the plugin automatically falls back to /?shieldpass_api= and admin-ajax.php.',
        },
        {
            q: 'How do I grant Editor/Author access when a site only has an Administrator user?',
            a: 'In Assign Website Access or Approve Access Request, switch to the "Create Role Account" tab, choose Editor/Author/Contributor, and save. ShieldPass automatically creates a passwordless SSO-only WordPress user with that role.',
        },
        {
            q: 'I am locked out of WordPress wp-login.php due to Login Shield',
            a: 'Sign in directly via ShieldPass One-Click Login. For hosting emergencies when ShieldPass is unreachable, add define(\'SHIELDPASS_BYPASS_LOGIN_BLOCK\', true); in wp-config.php temporarily.',
        },
        {
            q: 'How do I work across multiple companies or branches without multiple logins?',
            a: 'Ask a Server Admin to assign your additional workspace directly, or accept a Workspace Invitation banner from another company admin. Use the Switch Workspace selector in the top-left sidebar anytime.',
        },
    ];

    return (
        <AppLayout
            title="Support & Feedback"
            subtitle="Get help with WordPress connections, report bugs, request new features, or share product feedback."
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <Link
                        href={canManageTickets ? '/integrations' : '/wp-plugin'}
                        className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl border border-zinc-200 bg-white px-3.5 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                    >
                        <Download className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>{canManageTickets ? 'Integrations' : 'WP Plugin'}</span>
                    </Link>
                    <button
                        type="button"
                        onClick={() => setActiveTab('submit')}
                        className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800"
                    >
                        <MessageSquarePlus className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>New Ticket / Feedback</span>
                    </button>
                </div>
            }
        >
            <Head title="Support & Feedback" />

            <SettingsTabsLayout tabs={tabs} activeTab={activeTab} onChangeTab={setActiveTab}>
                {/* TAB 1: SUBMIT NEW SUPPORT REQUEST OR FEEDBACK */}
                {activeTab === 'submit' && (
                    <section className="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-2xs">
                        <div className="flex items-center gap-3 border-b border-zinc-100 px-6 py-4">
                            <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-zinc-950 text-white">
                                <MessageSquarePlus className="h-4.5 w-4.5" aria-hidden="true" />
                            </span>
                            <div>
                                <h2 className="text-sm font-semibold text-zinc-950">Submit Support Request or Feedback</h2>
                                <p className="text-xs text-zinc-500">
                                    Every submission receives a tracked ticket number so you can monitor status and team responses.
                                </p>
                            </div>
                        </div>

                        <form onSubmit={submitTicket} className="space-y-5 p-6">
                            {/* Category Picker Cards (Icon Left, Label Right) */}
                            <div className="space-y-2">
                                <span className="block text-xs font-semibold text-zinc-700">Category *</span>
                                <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3" role="group" aria-label="Support request category">
                                    {Object.entries(categories).map(([key, label]) => {
                                        const Icon = CATEGORY_ICONS[key] || HelpCircle;
                                        const active = form.data.category === key;
                                        return (
                                            <button
                                                key={key}
                                                type="button"
                                                aria-pressed={active}
                                                onClick={() => form.setData('category', key)}
                                                className={`flex min-h-[44px] items-center gap-2.5 rounded-xl border px-3.5 py-2.5 text-left transition ${
                                                    active
                                                        ? 'border-zinc-950 bg-zinc-950 text-white shadow-2xs'
                                                        : 'border-zinc-200 bg-white text-zinc-700 hover:border-zinc-300 hover:bg-zinc-50'
                                                }`}
                                            >
                                                <Icon
                                                    className={`h-4 w-4 shrink-0 ${active ? 'text-white' : 'text-zinc-500'}`}
                                                    aria-hidden="true"
                                                />
                                                <span className="text-xs font-semibold leading-tight">{label}</span>
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <label htmlFor="sup-priority" className="block text-xs font-semibold text-zinc-700">
                                        Priority *
                                    </label>
                                    <select
                                        id="sup-priority"
                                        value={form.data.priority}
                                        onChange={(e) => form.setData('priority', e.target.value)}
                                        className="min-h-[42px] w-full rounded-xl border border-zinc-300 bg-white px-3 text-sm"
                                    >
                                        {Object.entries(priorities).map(([val, label]) => (
                                            <option key={val} value={val}>{label}</option>
                                        ))}
                                    </select>
                                </div>

                                <div className="space-y-1.5">
                                    <label htmlFor="sup-site" className="block text-xs font-semibold text-zinc-700">
                                        Related Client Website (Optional)
                                    </label>
                                    <SearchableSelect
                                        id="sup-site"
                                        name="website_id"
                                        value={form.data.website_id}
                                        onChange={(val) => form.setData('website_id', val)}
                                        options={[
                                            { value: '', label: 'General / Not site-specific' },
                                            ...websites.map((w) => ({
                                                value: String(w.id),
                                                label: w.name,
                                                sublabel: w.url,
                                            })),
                                        ]}
                                        searchPlaceholder="Search website…"
                                    />
                                </div>
                            </div>

                            <div className="space-y-1.5">
                                <label htmlFor="sup-subject" className="block text-xs font-semibold text-zinc-700">
                                    Subject <span className="text-rose-600">*</span>
                                </label>
                                <input
                                    id="sup-subject"
                                    type="text"
                                    required
                                    minLength={4}
                                    maxLength={190}
                                    value={form.data.subject}
                                    onChange={(e) => form.setData('subject', e.target.value)}
                                    placeholder="Brief summary (e.g. Unable to pair WooCommerce site or Suggestion for reports)"
                                    className="min-h-[42px] w-full rounded-xl border border-zinc-300 px-3.5 text-sm focus:border-zinc-900 focus:outline-none"
                                />
                                {form.errors.subject && <p role="alert" className="text-xs text-rose-600">{form.errors.subject}</p>}
                            </div>

                            <div className="space-y-1.5">
                                <label htmlFor="sup-msg" className="block text-xs font-semibold text-zinc-700">
                                    Details <span className="text-rose-600">*</span>
                                </label>
                                <textarea
                                    id="sup-msg"
                                    rows={5}
                                    required
                                    minLength={10}
                                    maxLength={5000}
                                    value={form.data.message}
                                    onChange={(e) => form.setData('message', e.target.value)}
                                    placeholder="Describe steps to reproduce, error message, or your feedback/feature idea…"
                                    className="w-full rounded-xl border border-zinc-300 p-3.5 text-sm focus:border-zinc-900 focus:outline-none"
                                />
                                {form.errors.message && <p role="alert" className="text-xs text-rose-600">{form.errors.message}</p>}
                            </div>

                            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-100 pt-4">
                                <span className="text-xs text-zinc-500">
                                    {supportEmail ? `Urgent inquiries can also email ${supportEmail}.` : 'All submissions are tracked under My Submissions.'}
                                </span>
                                <button
                                    type="submit"
                                    disabled={form.processing}
                                    className="inline-flex min-h-[40px] items-center gap-2 rounded-xl bg-zinc-950 px-5 text-xs font-semibold text-white hover:bg-zinc-800 disabled:opacity-60"
                                >
                                    <Send className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>{form.processing ? 'Submitting…' : 'Submit Request'}</span>
                                </button>
                            </div>
                        </form>
                    </section>
                )}

                {/* TAB 2: MY SUBMISSIONS */}
                {activeTab === 'my_tickets' && (
                    <section className="space-y-3">
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-zinc-200/80 bg-white px-5 py-4">
                            <div>
                                <h2 className="text-sm font-semibold text-zinc-950">My Support Tickets &amp; Feedback</h2>
                                <p className="text-xs text-zinc-500">Track status updates and replies from the support team.</p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setActiveTab('submit')}
                                className="inline-flex min-h-[36px] items-center gap-1.5 rounded-xl bg-zinc-950 px-3.5 text-xs font-semibold text-white hover:bg-zinc-800"
                            >
                                <MessageSquarePlus className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Submit New</span>
                            </button>
                        </div>

                        <ResponsiveTable
                            caption="My submitted support tickets and feedback"
                            headers={['Ticket', 'Category / Priority', 'Subject', 'Status', 'Submitted', 'Actions']}
                            isEmpty={myRows.length === 0}
                            emptyText="You have not submitted any support requests or feedback yet."
                        >
                            {myRows.map((t) => {
                                const st = STATUS_MAP[t.status] || { badge: 'pending', label: t.status_label };
                                return (
                                    <tr key={t.id} className="hover:bg-zinc-50/70">
                                        <th scope="row" className="px-4 py-3 text-left font-mono text-xs font-bold text-zinc-900 whitespace-nowrap">
                                            {t.ticket_number}
                                        </th>
                                        <td data-label="Category" className="px-4 py-3 text-xs whitespace-nowrap">
                                            <div className="font-medium text-zinc-800">{t.category_label}</div>
                                            <span className={`mt-1 inline-block rounded-full px-2 py-0.5 text-[10px] font-semibold ${PRIORITY_STYLES[t.priority] || PRIORITY_STYLES.normal}`}>
                                                {t.priority_label}
                                            </span>
                                        </td>
                                        <td data-label="Subject" className="max-w-xs px-4 py-3 text-xs">
                                            <div className="font-semibold text-zinc-900">{t.subject}</div>
                                            {t.website && <div className="truncate text-[11px] text-zinc-500">{t.website.name}</div>}
                                            {t.admin_reply && (
                                                <div className="mt-1 line-clamp-1 rounded bg-emerald-50 px-2 py-0.5 text-[11px] text-emerald-800">
                                                    Reply: {t.admin_reply}
                                                </div>
                                            )}
                                        </td>
                                        <td data-label="Status" className="px-4 py-3">
                                            <StatusBadge status={st.badge} label={st.label} />
                                        </td>
                                        <td data-label="Submitted" className="px-4 py-3 text-xs text-zinc-500 whitespace-nowrap">
                                            {formatDateTime(t.created_at)}
                                        </td>
                                        <td data-label="Actions" className="px-4 py-3 text-right whitespace-nowrap">
                                            <div className="inline-flex items-center justify-end gap-1.5">
                                                <ActionIconButton
                                                    icon={Eye}
                                                    label={`View ${t.ticket_number}`}
                                                    onClick={() => setViewTicket(t)}
                                                    variant="neutral"
                                                />
                                                {t.status !== 'closed' && (
                                                    <ActionIconButton
                                                        icon={XCircle}
                                                        label={`Close ${t.ticket_number}`}
                                                        onClick={() => router.post(`/support/${t.id}/close`, {}, { preserveScroll: true })}
                                                        variant="neutral"
                                                    />
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                );
                            })}
                        </ResponsiveTable>
                        {myTickets && <Pagination paginator={myTickets} />}
                    </section>
                )}

                {/* TAB 3: ADMIN SUPPORT QUEUE */}
                {activeTab === 'queue' && canManageTickets && (
                    <section className="space-y-4">
                        <div className="grid gap-3 sm:grid-cols-4">
                            {[
                                ['Open', queueStats.open, 'text-amber-700 bg-amber-50 border-amber-200/80'],
                                ['In Progress', queueStats.in_progress, 'text-sky-700 bg-sky-50 border-sky-200/80'],
                                ['Resolved / Closed', queueStats.resolved, 'text-emerald-700 bg-emerald-50 border-emerald-200/80'],
                                ['Total Tickets', queueStats.total, 'text-zinc-800 bg-white border-zinc-200/80'],
                            ].map(([label, val, cls]) => (
                                <div key={label} className={`rounded-2xl border p-4 ${cls}`}>
                                    <p className="text-[11px] font-semibold uppercase tracking-wide opacity-80">{label}</p>
                                    <p className="mt-1 text-2xl font-bold tabular-nums">{val}</p>
                                </div>
                            ))}
                        </div>

                        <search>
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    dispatch(f);
                                }}
                                method="GET"
                                action="/support"
                                className="flex flex-wrap items-center gap-3 rounded-2xl border border-zinc-200/80 bg-white p-3.5 shadow-2xs"
                            >
                                <div className="min-w-[200px] flex-1">
                                    <div className="relative">
                                        {isFiltering ? (
                                            <Loader2 className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 animate-spin text-sky-600" aria-hidden="true" />
                                        ) : (
                                            <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                                        )}
                                        <input
                                            type="search"
                                            value={f.search}
                                            onChange={(e) => updateDebounced({ search: e.target.value })}
                                            placeholder="Search ticket #, user, subject, or website…"
                                            className="min-h-[40px] w-full rounded-xl border border-zinc-200 bg-zinc-50/40 pr-3 pl-9 text-sm focus:border-zinc-900 focus:bg-white focus:outline-none"
                                        />
                                    </div>
                                </div>

                                <FilterToggleButton
                                    activeCount={activeFilterCount}
                                    onClick={() => setShowFilters(true)}
                                    isFiltering={isFiltering}
                                />

                                {(f.search || activeFilterCount > 0) && (
                                    <button
                                        type="button"
                                        onClick={() => reset({ search: '', status: '', category: '', priority: '' })}
                                        className="min-h-[40px] rounded-xl border border-zinc-200 bg-white px-3.5 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                                    >
                                        Reset
                                    </button>
                                )}
                            </form>
                        </search>

                        <FilterDrawer
                            open={showFilters}
                            onClose={() => setShowFilters(false)}
                            title="Filter Support Queue"
                            activeCount={activeFilterCount}
                            isFiltering={isFiltering}
                            onReset={() => reset({ search: f.search, status: '', category: '', priority: '' })}
                        >
                            <div className="space-y-1.5">
                                <label htmlFor="sq-status" className="block text-xs font-semibold text-zinc-700">Status</label>
                                <SearchableSelect
                                    id="sq-status"
                                    value={f.status}
                                    onChange={(val) => updateInstant({ status: val })}
                                    options={[
                                        { value: '', label: 'All Statuses' },
                                        ...Object.entries(statuses).map(([v, l]) => ({ value: v, label: l })),
                                    ]}
                                />
                            </div>
                            <div className="space-y-1.5">
                                <label htmlFor="sq-cat" className="block text-xs font-semibold text-zinc-700">Category</label>
                                <SearchableSelect
                                    id="sq-cat"
                                    value={f.category}
                                    onChange={(val) => updateInstant({ category: val })}
                                    options={[
                                        { value: '', label: 'All Categories' },
                                        ...Object.entries(categories).map(([v, l]) => ({ value: v, label: l })),
                                    ]}
                                />
                            </div>
                            <div className="space-y-1.5">
                                <label htmlFor="sq-prio" className="block text-xs font-semibold text-zinc-700">Priority</label>
                                <SearchableSelect
                                    id="sq-prio"
                                    value={f.priority}
                                    onChange={(val) => updateInstant({ priority: val })}
                                    options={[
                                        { value: '', label: 'All Priorities' },
                                        ...Object.entries(priorities).map(([v, l]) => ({ value: v, label: l })),
                                    ]}
                                />
                            </div>
                        </FilterDrawer>

                        <ResponsiveTable
                            caption="All platform support tickets and feedback"
                            headers={['Ticket / User', 'Category', 'Subject', 'Status', 'Created', 'Actions']}
                            isEmpty={queueRows.length === 0}
                            emptyText="No support tickets match the current filter."
                        >
                            {queueRows.map((t) => {
                                const st = STATUS_MAP[t.status] || { badge: 'pending', label: t.status_label };
                                return (
                                    <tr key={t.id} className="hover:bg-zinc-50/70">
                                        <th scope="row" className="px-4 py-3 text-left">
                                            <div className="flex items-start gap-2.5">
                                                <UserAvatar user={t.user} size="xs" className="mt-0.5" />
                                                <div className="min-w-0">
                                                    <div className="font-mono text-xs font-bold text-zinc-950">{t.ticket_number}</div>
                                                    <div className="truncate text-xs font-medium text-zinc-700">{t.user?.name || 'User'}</div>
                                                    <div className="truncate text-[11px] font-normal text-zinc-400">
                                                        {t.company?.name || 'Global'}
                                                        {t.branch?.name ? ` • ${t.branch.name}` : ''}
                                                    </div>
                                                </div>
                                            </div>
                                        </th>
                                        <td data-label="Category" className="px-4 py-3 text-xs whitespace-nowrap">
                                            <div className="font-medium text-zinc-800">{t.category_label}</div>
                                            <span className={`mt-1 inline-block rounded-full px-2 py-0.5 text-[10px] font-semibold ${PRIORITY_STYLES[t.priority] || PRIORITY_STYLES.normal}`}>
                                                {t.priority_label}
                                            </span>
                                        </td>
                                        <td data-label="Subject" className="max-w-xs px-4 py-3 text-xs">
                                            <div className="font-semibold text-zinc-950">{t.subject}</div>
                                            <p className="mt-0.5 line-clamp-2 text-[11px] text-zinc-500">{t.message}</p>
                                        </td>
                                        <td data-label="Status" className="px-4 py-3">
                                            <StatusBadge status={st.badge} label={st.label} />
                                        </td>
                                        <td data-label="Created" className="px-4 py-3 text-xs text-zinc-500 whitespace-nowrap">
                                            {formatDateTime(t.created_at)}
                                        </td>
                                        <td data-label="Actions" className="px-4 py-3 text-right whitespace-nowrap">
                                            <button
                                                type="button"
                                                onClick={() => openReplyModal(t)}
                                                className="inline-flex min-h-[32px] items-center gap-1 rounded-lg bg-zinc-950 px-3 text-xs font-semibold text-white hover:bg-zinc-800"
                                            >
                                                <span>Respond</span>
                                            </button>
                                        </td>
                                    </tr>
                                );
                            })}
                        </ResponsiveTable>
                        {allTickets && <Pagination paginator={allTickets} />}
                    </section>
                )}

                {/* TAB 4: INTEGRATION DOCS (All 4 Platforms — available to admins via 'docs' tab and non-admins via 'help' tab) */}
                {(activeTab === 'docs' || (activeTab === 'help' && !canManageTickets)) && (
                    <div className="space-y-5">
                        <section className="rounded-2xl border border-zinc-200/80 bg-white p-6 shadow-2xs space-y-4">
                            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-100 pb-3">
                                <div className="flex items-center gap-2.5">
                                    <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-zinc-950 text-white">
                                        <BookOpen className="h-4.5 w-4.5" aria-hidden="true" />
                                    </span>
                                    <div>
                                        <h2 className="text-sm font-semibold text-zinc-950">Platform Integration Documentation</h2>
                                        <p className="text-xs text-zinc-500">
                                            Open any interactive step-by-step popup guide below with ready-to-copy commands, webhook URLs, and connector downloads.
                                        </p>
                                    </div>
                                </div>
                                <span className="rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-800 ring-1 ring-emerald-200">
                                    4 Platforms Supported
                                </span>
                            </div>

                            <div className="grid gap-3.5 sm:grid-cols-2">
                                {integrationGuides.map((guide) => (
                                    <div
                                        key={guide.id}
                                        className="flex flex-col justify-between gap-3 rounded-xl border border-zinc-200/80 bg-zinc-50/50 p-4 transition hover:border-zinc-300 hover:bg-white"
                                    >
                                        <div className="space-y-2">
                                            <div className="flex items-center justify-between gap-2">
                                                <div className="flex items-center gap-2">
                                                    <span className="flex h-8 w-8 items-center justify-center rounded-lg border border-zinc-200 bg-white">
                                                        <PlatformIcon platformType={guide.id} className="h-4 w-4" />
                                                    </span>
                                                    <h3 className="text-xs font-bold text-zinc-950">{guide.name}</h3>
                                                </div>
                                                <span className="rounded-full bg-white px-2 py-0.5 text-[10px] font-semibold text-zinc-600 ring-1 ring-zinc-200">
                                                    {guide.badge}
                                                </span>
                                            </div>
                                            <p className="text-xs leading-relaxed text-zinc-600">{guide.summary}</p>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-2 pt-1">
                                            <IntegrationDocButton
                                                platform={guide.id}
                                                label="View Documentation"
                                                className="min-h-[32px] px-3 text-[11px]"
                                            />
                                            <a
                                                href={guide.downloadUrl}
                                                className="inline-flex min-h-[32px] items-center gap-1 rounded-xl border border-zinc-200 bg-white px-2.5 text-[11px] font-semibold text-zinc-700 hover:bg-zinc-100"
                                            >
                                                <Download className="h-3 w-3" aria-hidden="true" />
                                                <span>Download ZIP</span>
                                            </a>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </section>

                        {activeTab === 'help' && !canManageTickets && (
                            <>
                                <section className="rounded-2xl border border-zinc-200/80 bg-white p-6 shadow-2xs">
                                    <div className="flex flex-wrap items-center justify-between gap-4">
                                        <div className="flex items-center gap-3">
                                            <span className="flex h-10 w-10 items-center justify-center rounded-xl bg-zinc-950 text-white">
                                                <Mail className="h-5 w-5" aria-hidden="true" />
                                            </span>
                                            <div>
                                                <h2 className="text-sm font-semibold text-zinc-950">Direct Support Contact</h2>
                                                <p className="text-xs text-zinc-500">
                                                    {supportEmail
                                                        ? `Reach our security & platform team directly at ${supportEmail}.`
                                                        : 'Submit a ticket under New Request / Feedback for tracked platform support.'}
                                                </p>
                                            </div>
                                        </div>
                                        {supportEmail && (
                                            <div className="flex items-center gap-2">
                                                <button
                                                    type="button"
                                                    onClick={copySupportEmail}
                                                    className="inline-flex min-h-[36px] items-center gap-1.5 rounded-xl border border-zinc-200 bg-white px-3 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                                                >
                                                    {copiedEmail ? <Check className="h-3.5 w-3.5 text-emerald-600" /> : <Copy className="h-3.5 w-3.5" />}
                                                    <span>{copiedEmail ? 'Copied' : 'Copy Email'}</span>
                                                </button>
                                                <a
                                                    href={`mailto:${supportEmail}`}
                                                    className="inline-flex min-h-[36px] items-center gap-1.5 rounded-xl bg-zinc-950 px-3.5 text-xs font-semibold text-white hover:bg-zinc-800"
                                                >
                                                    <Mail className="h-3.5 w-3.5" aria-hidden="true" />
                                                    <span>Email Support</span>
                                                </a>
                                            </div>
                                        )}
                                    </div>
                                </section>

                                <section
                                    aria-labelledby="support-faq-heading"
                                    className="oa-accordion rounded-2xl border border-zinc-200/80 bg-white p-6 shadow-2xs space-y-4"
                                >
                                    <div className="border-b border-zinc-100 pb-3">
                                        <h2 id="support-faq-heading" className="text-sm font-semibold text-zinc-950">
                                            Frequently Asked Questions
                                        </h2>
                                        <p className="text-xs text-zinc-500">
                                            Click any question below to expand step-by-step guidance for common platform connection, role access, and login questions.
                                        </p>
                                    </div>
                                    <div className="space-y-2.5">
                                        {faqs.map((item) => (
                                            <details
                                                key={item.q}
                                                className="rounded-xl border border-zinc-200/80 bg-zinc-50/50 transition open:border-zinc-300 open:bg-white"
                                            >
                                                <summary className="px-4 py-3.5 text-xs font-semibold text-zinc-950 select-none hover:text-zinc-700">
                                                    <span>{item.q}</span>
                                                </summary>
                                                <div className="border-t border-zinc-100 px-4 pt-3 pb-4 text-xs leading-relaxed text-zinc-600">
                                                    {item.a}
                                                </div>
                                            </details>
                                        ))}
                                    </div>
                                </section>
                            </>
                        )}
                    </div>
                )}
            </SettingsTabsLayout>

            {/* View Ticket Details Modal */}
            <ModalDialog
                open={Boolean(viewTicket)}
                onClose={() => setViewTicket(null)}
                title={viewTicket ? `${viewTicket.ticket_number} — ${viewTicket.subject}` : 'Ticket Details'}
                description={viewTicket ? `${viewTicket.category_label} • Priority: ${viewTicket.priority_label}` : ''}
            >
                {viewTicket && (
                    <div className="space-y-4 text-xs">
                        <div className="flex flex-wrap items-center gap-2">
                            <StatusBadge
                                status={(STATUS_MAP[viewTicket.status] || {}).badge || 'pending'}
                                label={viewTicket.status_label}
                            />
                            <span className="text-zinc-500">Submitted {formatDateTime(viewTicket.created_at)}</span>
                            {viewTicket.website && (
                                <span className="rounded-md bg-zinc-100 px-2 py-0.5 font-medium text-zinc-700">
                                    Site: {viewTicket.website.name}
                                </span>
                            )}
                        </div>
                        <div className="rounded-xl border border-zinc-200 bg-zinc-50 p-4 whitespace-pre-line leading-relaxed text-zinc-800">
                            {viewTicket.message}
                        </div>
                        {viewTicket.admin_reply ? (
                            <div className="rounded-xl border border-emerald-200 bg-emerald-50/70 p-4 space-y-1.5">
                                <p className="font-semibold text-emerald-950">
                                    Support Team Response {viewTicket.responder ? `(${viewTicket.responder.name})` : ''}
                                </p>
                                <p className="whitespace-pre-line leading-relaxed text-emerald-900">{viewTicket.admin_reply}</p>
                                {viewTicket.responded_at && (
                                    <p className="text-[11px] text-emerald-700">Updated {formatDateTime(viewTicket.responded_at)}</p>
                                )}
                            </div>
                        ) : (
                            <p className="text-zinc-500 italic">No team response yet. We will update this ticket once reviewed.</p>
                        )}
                        <div className="flex justify-end border-t border-zinc-100 pt-3">
                            <button
                                type="button"
                                onClick={() => setViewTicket(null)}
                                className="min-h-[38px] rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800"
                            >
                                Close
                            </button>
                        </div>
                    </div>
                )}
            </ModalDialog>

            {/* Admin Respond / Update Status Modal */}
            <ModalDialog
                open={Boolean(replyTicket)}
                onClose={() => setReplyTicket(null)}
                title={replyTicket ? `Respond to ${replyTicket.ticket_number}` : 'Respond to Ticket'}
                description={replyTicket ? `${replyTicket.user?.name} (${replyTicket.user?.email}) — ${replyTicket.subject}` : ''}
            >
                {replyTicket && (
                    <form onSubmit={submitReply} className="space-y-4">
                        <div className="rounded-xl border border-zinc-200 bg-zinc-50 p-3.5 text-xs whitespace-pre-line text-zinc-700">
                            {replyTicket.message}
                        </div>
                        <div className="space-y-1.5">
                            <label htmlFor="rep-status" className="block text-xs font-semibold text-zinc-700">Ticket Status</label>
                            <select
                                id="rep-status"
                                value={replyForm.data.status}
                                onChange={(e) => replyForm.setData('status', e.target.value)}
                                className="min-h-[40px] w-full rounded-xl border border-zinc-300 bg-white px-3 text-sm"
                            >
                                {Object.entries(statuses).map(([val, label]) => (
                                    <option key={val} value={val}>{label}</option>
                                ))}
                            </select>
                        </div>
                        <div className="space-y-1.5">
                            <label htmlFor="rep-note" className="block text-xs font-semibold text-zinc-700">Response / Resolution Note</label>
                            <textarea
                                id="rep-note"
                                rows={4}
                                value={replyForm.data.admin_reply}
                                onChange={(e) => replyForm.setData('admin_reply', e.target.value)}
                                placeholder="Write a helpful reply or resolution summary for the user…"
                                className="w-full rounded-xl border border-zinc-300 p-3 text-sm"
                            />
                        </div>
                        <div className="flex justify-end gap-2 border-t border-zinc-100 pt-3">
                            <button
                                type="button"
                                onClick={() => setReplyTicket(null)}
                                className="min-h-[38px] rounded-xl border border-zinc-300 px-4 text-xs font-semibold text-zinc-700"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                disabled={replyForm.processing}
                                className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800"
                            >
                                <CheckCircle2 className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>{replyForm.processing ? 'Saving…' : 'Save Response'}</span>
                            </button>
                        </div>
                    </form>
                )}
            </ModalDialog>
        </AppLayout>
    );
}
