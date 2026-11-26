import { Head, Link, router } from '@inertiajs/react';
import { LogOut, RefreshCw, ShieldAlert, ShieldCheck } from 'lucide-react';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import Pagination from '@/Components/Pagination';
import ResponsiveTable from '@/Components/ResponsiveTable';
import StatusBadge from '@/Components/StatusBadge';

export default function SecurityAuditIndex({ metrics, securityEvents, revocationTasks, activeSessions }) {
    const revRows = revocationTasks?.data || [];
    const sessRows = activeSessions?.data || [];
    const eventRows = securityEvents?.data || [];
    return (
        <AppLayout
            title="Security & Audit"
            subtitle="Monitor security events, 2FA adoption, active central sessions, and remote WordPress session revocations."
        >
            <Head title="Security & Audit" />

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
                            <td data-label="Action" className="px-4 py-3">
                                {task.status !== 'completed' && (
                                    <button
                                        type="button"
                                        onClick={() => router.post(`/security-audit/revocations/${task.id}/retry`)}
                                        className="inline-flex min-h-[34px] items-center gap-1 rounded-lg border border-sky-300 bg-sky-50 px-2.5 text-xs font-semibold text-sky-800 hover:bg-sky-100"
                                    >
                                        <RefreshCw className="h-3.5 w-3.5" aria-hidden="true" />
                                        <span>Retry Now</span>
                                    </button>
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
                            <td data-label="Action" className="px-4 py-3">
                                {sess.is_current ? (
                                    <span className="text-xs font-semibold text-emerald-700">Current Session</span>
                                ) : (
                                    <button
                                        type="button"
                                        onClick={() => router.delete(`/security-audit/sessions/${sess.id}`)}
                                        className="inline-flex min-h-[34px] items-center gap-1 rounded-lg border border-rose-300 bg-rose-50 px-2.5 text-xs font-semibold text-rose-700 hover:bg-rose-100"
                                    >
                                        <LogOut className="h-3.5 w-3.5" aria-hidden="true" />
                                        <span>Force Logout</span>
                                    </button>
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
