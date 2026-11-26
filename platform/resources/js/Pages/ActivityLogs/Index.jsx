import { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { Download, Search } from 'lucide-react';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import Pagination from '@/Components/Pagination';
import ResponsiveTable from '@/Components/ResponsiveTable';
import StatusBadge from '@/Components/StatusBadge';

export default function ActivityLogsIndex({ logs, employees, websites, filters }) {
    const { auth } = usePage().props;
    const user = auth?.user;
    const [f, setF] = useState(filters);

    const handleFilter = (e) => {
        e.preventDefault();
        router.get('/activity-logs', f, { preserveState: true, replace: true });
    };

    const exportUrl = `/activity-logs/export?${new URLSearchParams(
        Object.fromEntries(Object.entries(f).filter(([, v]) => v !== ''))
    ).toString()}`;

    return (
        <AppLayout
            title="Activity Logs"
            subtitle="Complete audit trail of one-click WordPress logins, failed attempts, access changes, and revocations."
            actions={
                user?.can_view_audit && (
                    <a
                        href={exportUrl}
                        className="inline-flex min-h-[42px] items-center gap-2 rounded-xl border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 hover:bg-slate-100"
                    >
                        <Download className="h-4 w-4" aria-hidden="true" />
                        <span>Export CSV</span>
                    </a>
                )
            }
        >
            <Head title="Activity Logs" />

            <search>
                <form onSubmit={handleFilter} method="GET" action="/activity-logs" className="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs sm:grid-cols-2 lg:grid-cols-4">
                    <div className="space-y-1">
                        <label htmlFor="al-search" className="block text-xs font-semibold text-slate-600">Search Event / Message / IP</label>
                        <div className="relative">
                            <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                            <input
                                id="al-search"
                                type="search"
                                value={f.search}
                                onChange={(e) => setF({ ...f, search: e.target.value })}
                                placeholder="Search logs…"
                                className="min-h-[42px] w-full rounded-lg border border-slate-300 pr-3 pl-9 text-sm"
                            />
                        </div>
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="al-emp" className="block text-xs font-semibold text-slate-600">Employee</label>
                        <select id="al-emp" value={f.employee_id} onChange={(e) => setF({ ...f, employee_id: e.target.value })} className="min-h-[42px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm">
                            <option value="">All Employees</option>
                            {employees.map((emp) => <option key={emp.id} value={emp.id}>{emp.name}</option>)}
                        </select>
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="al-site" className="block text-xs font-semibold text-slate-600">Client Website</label>
                        <select id="al-site" value={f.website_id} onChange={(e) => setF({ ...f, website_id: e.target.value })} className="min-h-[42px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm">
                            <option value="">All Websites</option>
                            {websites.map((w) => <option key={w.id} value={w.id}>{w.name}</option>)}
                        </select>
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="al-cat" className="block text-xs font-semibold text-slate-600">Category</label>
                        <select id="al-cat" value={f.category} onChange={(e) => setF({ ...f, category: e.target.value })} className="min-h-[42px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm">
                            <option value="">All Categories</option>
                            <option value="sso">One-Click WP Login (SSO)</option>
                            <option value="auth">Central Auth</option>
                            <option value="website">Websites</option>
                            <option value="employee">Employees</option>
                            <option value="permission">Permissions</option>
                            <option value="revocation">Revocations</option>
                            <option value="security">Security</option>
                            <option value="system">System</option>
                        </select>
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="al-status" className="block text-xs font-semibold text-slate-600">Outcome</label>
                        <select id="al-status" value={f.status} onChange={(e) => setF({ ...f, status: e.target.value })} className="min-h-[42px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm">
                            <option value="">All</option>
                            <option value="success">Success</option>
                            <option value="failure">Failure</option>
                        </select>
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="al-from" className="block text-xs font-semibold text-slate-600">Date From</label>
                        <input id="al-from" type="date" value={f.date_from} onChange={(e) => setF({ ...f, date_from: e.target.value })} className="min-h-[42px] w-full rounded-lg border border-slate-300 px-3 text-sm" />
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="al-to" className="block text-xs font-semibold text-slate-600">Date To</label>
                        <input id="al-to" type="date" value={f.date_to} onChange={(e) => setF({ ...f, date_to: e.target.value })} className="min-h-[42px] w-full rounded-lg border border-slate-300 px-3 text-sm" />
                    </div>

                    <div className="flex items-end gap-2">
                        <button type="submit" className="min-h-[42px] flex-1 rounded-lg bg-slate-900 px-4 text-sm font-semibold text-white hover:bg-sky-600">
                            Filter Logs
                        </button>
                        <button
                            type="button"
                            onClick={() => {
                                const empty = { search: '', employee_id: '', website_id: '', category: '', status: '', severity: '', date_from: '', date_to: '' };
                                setF(empty);
                                router.get('/activity-logs');
                            }}
                            className="min-h-[42px] rounded-lg border border-slate-300 bg-white px-3 text-sm font-medium text-slate-700"
                        >
                            Reset
                        </button>
                    </div>
                </form>
            </search>

            <ResponsiveTable
                caption="Platform activity and login logs"
                headers={['Timestamp', 'Actor', 'Website', 'Event', 'Severity', 'Status', 'IP', 'Message']}
                isEmpty={logs.data.length === 0}
                emptyText="No activity logs match your filter criteria."
            >
                {logs.data.map((log) => (
                    <tr key={log.id} className="hover:bg-slate-50/70">
                        <th scope="row" className="px-4 py-3 text-left text-xs text-slate-500 whitespace-nowrap">{formatDateTime(log.created_at)}</th>
                        <td data-label="Actor" className="px-4 py-3 text-xs font-medium text-slate-800">{log.actor?.name || 'System'}</td>
                        <td data-label="Website" className="px-4 py-3 text-xs text-slate-700">{log.website?.name || '—'}</td>
                        <td data-label="Event" className="px-4 py-3 font-mono text-xs text-slate-600">{log.event}</td>
                        <td data-label="Severity" className="px-4 py-3"><StatusBadge status={log.severity} /></td>
                        <td data-label="Status" className="px-4 py-3"><StatusBadge status={log.status} /></td>
                        <td data-label="IP" className="px-4 py-3 font-mono text-xs text-slate-500">{log.ip_address || '—'}</td>
                        <td data-label="Message" className="px-4 py-3 text-xs text-slate-600">{log.message}</td>
                    </tr>
                ))}
            </ResponsiveTable>

            <Pagination links={logs.links} />
        </AppLayout>
    );
}
