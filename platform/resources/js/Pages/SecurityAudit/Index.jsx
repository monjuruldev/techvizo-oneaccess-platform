import { Head, Link, router, usePage } from '@inertiajs/react';
import { Loader2, LogOut, RefreshCw, Search, ShieldAlert, ShieldCheck } from 'lucide-react';
import ActionIconButton from '@/Components/ActionIconButton';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import { buildBranchFilterOptions } from '@/Components/BranchBadge';
import { buildCompanyFilterOptions } from '@/Components/CompanyBadge';
import Pagination from '@/Components/Pagination';
import ResponsiveTable from '@/Components/ResponsiveTable';
import SearchableSelect from '@/Components/SearchableSelect';
import StatusBadge from '@/Components/StatusBadge';
import useLiveFilter from '@/hooks/useLiveFilter';

export default function SecurityAuditIndex({ metrics, securityEvents, revocationTasks, activeSessions, companies = [], branches = [], filters = {} }) {
    const { auth } = usePage().props;
    const user = auth?.user;
    const revRows = revocationTasks?.data || [];
    const sessRows = activeSessions?.data || [];
    const eventRows = securityEvents?.data || [];

    const { values: f, isFiltering, updateInstant, updateDebounced, reset, dispatch } = useLiveFilter('/security-audit', {
        search: filters.search || '',
        company_id: filters.company_id || '',
        branch_id: filters.branch_id || '',
        severity: filters.severity || '',
        status: filters.status || '',
    });

    return (
        <AppLayout
            title="Security & Audit"
            subtitle="Monitor security events, 2FA adoption, active central sessions, and remote WordPress session revocations."
        >
            <Head title="Security & Audit" />

            {/* Live Search & Branch Filter Bar */}
            <search>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        dispatch(f);
                    }}
                    method="GET"
                    action="/security-audit"
                    className="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs"
                >
                    <div className="min-w-[220px] flex-1 space-y-1">
                        <label htmlFor="sa-search" className="block text-xs font-semibold text-slate-600">
                            Search Events, Users, Websites, or IP
                        </label>
                        <div className="relative">
                            {isFiltering ? (
                                <Loader2 className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 animate-spin text-sky-600" aria-hidden="true" />
                            ) : (
                                <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                            )}
                            <input
                                id="sa-search"
                                name="search"
                                type="search"
                                autoCorrect="off"
                                autoCapitalize="none"
                                spellCheck={false}
                                value={f.search}
                                onChange={(e) => updateDebounced({ search: e.target.value })}
                                placeholder="Live search security events, sessions, or revocations…"
                                className="min-h-[42px] w-full rounded-lg border border-slate-300 pr-3 pl-9 text-sm"
                            />
                        </div>
                    </div>

                    {user?.has_global_company_scope && (
                        <div className="w-48 space-y-1">
                            <label htmlFor="sa-company" className="block text-xs font-semibold text-slate-600">Company</label>
                            <SearchableSelect
                                id="sa-company"
                                name="company_id"
                                value={f.company_id}
                                onChange={(val) => updateInstant({ company_id: val, branch_id: '' })}
                                options={buildCompanyFilterOptions(companies)}
                                searchPlaceholder="Search company…"
                            />
                        </div>
                    )}

                    {user?.has_global_branch_scope && (
                        <div className="w-48 space-y-1">
                            <label htmlFor="sa-branch" className="block text-xs font-semibold text-slate-600">Branch</label>
                            <SearchableSelect
                                id="sa-branch"
                                name="branch_id"
                                value={f.branch_id}
                                onChange={(val) => updateInstant({ branch_id: val })}
                                options={buildBranchFilterOptions(branches)}
                                searchPlaceholder="Search branch…"
                            />
                        </div>
                    )}

                    <div className="w-40 space-y-1">
                        <label htmlFor="sa-severity" className="block text-xs font-semibold text-slate-600">Severity</label>
                        <SearchableSelect
                            id="sa-severity"
                            name="severity"
                            value={f.severity}
                            onChange={(val) => updateInstant({ severity: val })}
                            options={[
                                { value: '', label: 'All Severities' },
                                { value: 'critical', label: 'Critical' },
                                { value: 'warning', label: 'Warning' },
                                { value: 'info', label: 'Info' },
                            ]}
                            searchPlaceholder="Search severity…"
                        />
                    </div>

                    <div className="w-40 space-y-1">
                        <label htmlFor="sa-status" className="block text-xs font-semibold text-slate-600">Outcome</label>
                        <SearchableSelect
                            id="sa-status"
                            name="status"
                            value={f.status}
                            onChange={(val) => updateInstant({ status: val })}
                            options={[
                                { value: '', label: 'All Outcomes' },
                                { value: 'success', label: 'Success' },
                                { value: 'failure', label: 'Failure' },
                            ]}
                            searchPlaceholder="Search outcome…"
                        />
                    </div>

                    {(f.search || f.company_id || f.branch_id || f.severity || f.status) && (
                        <button
                            type="button"
                            onClick={() => reset({ search: '', company_id: '', branch_id: '', severity: '', status: '' })}
                            className="min-h-[42px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            Reset
                        </button>
                    )}
                </form>
            </search>

            {/* Live Security Posture Cards */}
            <section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                    <div className="flex items-center justify-between">
                        <span className="text-xs font-semibold text-slate-500 uppercase">2FA Adoption</span>
                        <ShieldCheck className="h-5 w-5 text-emerald-600" aria-hidden="true" />
                    </div>
                    <p className="mt-3 text-3xl font-bold text-slate-900">{metrics.two_factor_percent}%</p>
                    <p className="mt-1 text-xs text-slate-500">
                        {metrics.two_factor_enabled} of {metrics.active_users} active employees
                    </p>
                </div>

                <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                    <span className="text-xs font-semibold text-slate-500 uppercase">HTTPS Websites</span>
                    <p className="mt-3 text-3xl font-bold text-slate-900">
                        {metrics.https_websites} / {metrics.total_websites}
                    </p>
                    <p className="mt-1 text-xs text-slate-500">Encrypted TLS website endpoints</p>
                </div>

                <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                    <div className="flex items-center justify-between">
                        <span className="text-xs font-semibold text-slate-500 uppercase">Security Alerts (24h)</span>
                        <ShieldAlert className="h-5 w-5 text-amber-600" aria-hidden="true" />
                    </div>
                    <p className="mt-3 text-3xl font-bold text-slate-900">{metrics.failed_events_24h}</p>
                    <p className="mt-1 text-xs text-slate-500">{metrics.rejected_tokens_7d} rejected/revoked tokens (7d)</p>
                </div>

                <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                    <span className="text-xs font-semibold text-slate-500 uppercase">Pending Revocations</span>
                    <p className="mt-3 text-3xl font-bold text-slate-900">{metrics.pending_revocations}</p>
                    <p className="mt-1 text-xs text-slate-500">Remote WP session kill tasks queued</p>
                </div>
            </section>

            {/* Remote WordPress Session Revocation Queue */}
            <section className="space-y-3">
                <div>
                    <h2 className="text-lg font-bold text-slate-900">Remote WordPress Revocation Queue</h2>
                    <p className="text-xs text-slate-500">
                        Tracks immediate session destruction on client WordPress websites during offboarding or access revocation. Unreachable sites automatically retry via cron.
                    </p>
                </div>
                <ResponsiveTable
                    caption="Remote WordPress session revocations"
                    headers={['Employee', 'Website', 'Reason', 'Status', 'Attempts', 'Last Error / Completed', 'Action']}
                    isEmpty={revRows.length === 0}
                    emptyText="No remote session revocation tasks recorded."
                >
                    {revRows.map((task) => (
                        <tr key={task.id}>
                            <th scope="row" className="px-4 py-3 text-left font-medium text-slate-900">
                                <div>{task.user?.name || '—'}</div>
                                <div className="text-xs font-normal text-slate-500">{task.user?.email}</div>
                            </th>
                            <td data-label="Website" className="px-4 py-3 text-xs text-slate-700">{task.website?.name || '—'}</td>
                            <td data-label="Reason" className="px-4 py-3 font-mono text-xs text-slate-600">{task.reason}</td>
                            <td data-label="Status" className="px-4 py-3"><StatusBadge status={task.status} /></td>
                            <td data-label="Attempts" className="px-4 py-3 text-xs text-slate-700">{task.attempts} / {task.max_attempts}</td>
                            <td data-label="Details" className="px-4 py-3 text-xs text-slate-600">
                                {task.completed_at ? formatDateTime(task.completed_at) : task.last_error || 'Scheduled'}
                            </td>
                            <td data-label="Action" className="px-4 py-3 text-right">
                                {task.status !== 'completed' && (
                                    <ActionIconButton
                                        icon={RefreshCw}
                                        label="Retry Remote WP Revocation"
                                        onClick={() => router.post(`/security-audit/revocations/${task.id}/retry`)}
                                        variant="info"
                                    />
                                )}
                            </td>
                        </tr>
                    ))}
                </ResponsiveTable>
                <Pagination paginator={revocationTasks} />
            </section>

            {/* Active Central Platform Sessions */}
            <section className="space-y-3">
                <h2 className="text-lg font-bold text-slate-900">Active Central Platform Sessions ({activeSessions?.total ?? 0})</h2>
                <ResponsiveTable
                    caption="Active authenticated sessions"
                    headers={['Employee', 'Role', 'IP Address', 'Client / Browser', 'Last Activity', 'Action']}
                    isEmpty={sessRows.length === 0}
                    emptyText="Database session driver is not active or no sessions found."
                >
                    {sessRows.map((sess) => (
                        <tr key={sess.id}>
                            <th scope="row" className="px-4 py-3 text-left font-medium text-slate-900">
                                <div>{sess.user?.name || 'Unknown'}</div>
                                <div className="text-xs font-normal text-slate-500">{sess.user?.email}</div>
                            </th>
                            <td data-label="Role" className="px-4 py-3 text-xs capitalize">{sess.user?.role?.replace('_', ' ') || '—'}</td>
                            <td data-label="IP" className="px-4 py-3 font-mono text-xs text-slate-600">{sess.ip_address || '—'}</td>
                            <td data-label="Browser" className="px-4 py-3 max-w-xs truncate text-xs text-slate-500" title={sess.user_agent}>
                                {sess.user_agent || '—'}
                            </td>
                            <td data-label="Last Activity" className="px-4 py-3 text-xs text-slate-500 whitespace-nowrap">{formatDateTime(sess.last_activity)}</td>
                            <td data-label="Action" className="px-4 py-3 text-right">
                                {sess.is_current ? (
                                    <span className="text-xs font-semibold text-emerald-700">Current</span>
                                ) : (
                                    <ActionIconButton
                                        icon={LogOut}
                                        label={`Force Logout ${sess.user?.name || 'session'}`}
                                        onClick={() =>
                                            router.post(
                                                `/security-audit/sessions/${encodeURIComponent(sess.id)}/terminate`,
                                                {},
                                                { preserveScroll: true }
                                            )
                                        }
                                        variant="danger"
                                    />
                                )}
                            </td>
                        </tr>
                    ))}
                </ResponsiveTable>
                {activeSessions && <Pagination paginator={activeSessions} />}
            </section>

            {/* Security Event Stream */}
            <section className="space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 className="text-lg font-bold text-slate-900">Security Event Monitoring ({securityEvents?.total ?? 0})</h2>
                    <Link href="/activity-logs?category=security" className="text-xs font-semibold text-sky-700 hover:underline">
                        Open in Activity Logs page &rarr;
                    </Link>
                </div>
                <ResponsiveTable
                    caption="Security audit events"
                    headers={['Time', 'Event', 'Severity', 'Status', 'Actor', 'Website', 'IP', 'Message']}
                    isEmpty={eventRows.length === 0}
                    emptyText="No security events recorded yet."
                >
                    {eventRows.map((ev) => (
                        <tr key={ev.id}>
                            <th scope="row" className="px-4 py-3 text-left text-xs text-slate-500 whitespace-nowrap">{formatDateTime(ev.created_at)}</th>
                            <td data-label="Event" className="px-4 py-3 font-mono text-xs text-slate-700">{ev.event}</td>
                            <td data-label="Severity" className="px-4 py-3"><StatusBadge status={ev.severity} /></td>
                            <td data-label="Status" className="px-4 py-3"><StatusBadge status={ev.status} /></td>
                            <td data-label="Actor" className="px-4 py-3 text-xs text-slate-800">{ev.actor?.name || ev.metadata?.wp_actor_email || 'System'}</td>
                            <td data-label="Website" className="px-4 py-3 text-xs text-slate-700">{ev.website?.name || '—'}</td>
                            <td data-label="IP" className="px-4 py-3 font-mono text-xs text-slate-500">{ev.ip_address || '—'}</td>
                            <td data-label="Message" className="px-4 py-3 text-xs text-slate-600">{ev.message}</td>
                        </tr>
                    ))}
                </ResponsiveTable>
                <Pagination paginator={securityEvents} />
            </section>
        </AppLayout>
    );
}
