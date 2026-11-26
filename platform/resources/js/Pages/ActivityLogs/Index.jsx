import { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ArrowUpDown, Download, Globe, Search, Server, Trash2 } from 'lucide-react';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import ModalDialog from '@/Components/ModalDialog';
import Pagination from '@/Components/Pagination';
import StatusBadge from '@/Components/StatusBadge';

export default function ActivityLogsIndex({ logs, employees, websites, filters, canBulkDelete }) {
    const { auth } = usePage().props;
    const user = auth?.user;
    const [f, setF] = useState(filters);
    const [selectedIds, setSelectedIds] = useState([]);
    const [showConfirmBulk, setShowConfirmBulk] = useState(false);

    const visibleIds = logs.data.map((l) => l.id);
    const allSelected = visibleIds.length > 0 && visibleIds.every((id) => selectedIds.includes(id));

    const toggleSelectAll = () => {
        if (allSelected) {
            setSelectedIds((prev) => prev.filter((id) => !visibleIds.includes(id)));
        } else {
            setSelectedIds((prev) => Array.from(new Set([...prev, ...visibleIds])));
        }
    };

    const toggleSelectOne = (id) => {
        setSelectedIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
    };

    const handleFilter = (e) => {
        e.preventDefault();
        setSelectedIds([]);
        router.get('/activity-logs', f, { preserveState: true, replace: true });
    };

    const toggleSort = (col) => {
        const nextDir = f.sort === col && f.direction === 'desc' ? 'asc' : 'desc';
        const nextFilters = { ...f, sort: col, direction: nextDir };
        setF(nextFilters);
        router.get('/activity-logs', nextFilters, { preserveState: true, replace: true });
    };

    const renderSortIcon = (col) => {
        if (f.sort !== col) return <ArrowUpDown className="h-3.5 w-3.5 text-slate-400" aria-hidden="true" />;
        return f.direction === 'asc'
            ? <ArrowUp className="h-3.5 w-3.5 text-sky-600" aria-hidden="true" />
            : <ArrowDown className="h-3.5 w-3.5 text-sky-600" aria-hidden="true" />;
    };

    const executeBulkDelete = () => {
        router.delete('/activity-logs/bulk', {
            data: { ids: selectedIds },
            preserveScroll: true,
            onSuccess: () => {
                setSelectedIds([]);
                setShowConfirmBulk(false);
            },
        });
    };

    const exportUrl = `/activity-logs/export?${new URLSearchParams(
        Object.fromEntries(Object.entries(f).filter(([, v]) => v !== ''))
    ).toString()}`;

    return (
        <AppLayout
            title="Activity Logs"
            subtitle="Unified audit trail of central platform actions, one-click logins, and live WordPress site activities."
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    {canBulkDelete && selectedIds.length > 0 && (
                        <button
                            type="button"
                            onClick={() => setShowConfirmBulk(true)}
                            className="inline-flex min-h-[40px] items-center gap-1.5 rounded-xl bg-rose-600 px-4 text-sm font-semibold text-white hover:bg-rose-700"
                        >
                            <Trash2 className="h-4 w-4" aria-hidden="true" />
                            <span>Delete Selected ({selectedIds.length})</span>
                        </button>
                    )}
                    {user?.can_view_audit && (
                        <a
                            href={exportUrl}
                            className="inline-flex min-h-[40px] items-center gap-2 rounded-xl border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 hover:bg-slate-100"
                        >
                            <Download className="h-4 w-4" aria-hidden="true" />
                            <span>Export CSV</span>
                        </a>
                    )}
                </div>
            }
        >
            <Head title="Activity Logs" />

            <search>
                <form
                    onSubmit={handleFilter}
                    method="GET"
                    action="/activity-logs"
                    className="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs sm:grid-cols-2 lg:grid-cols-5"
                >
                    <div className="space-y-1 lg:col-span-2">
                        <label htmlFor="al-search" className="block text-xs font-semibold text-slate-600">Search Event, Message, or IP</label>
                        <div className="relative">
                            <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                            <input
                                id="al-search"
                                type="search"
                                value={f.search}
                                onChange={(e) => setF({ ...f, search: e.target.value })}
                                placeholder="Search logs…"
                                className="min-h-[40px] w-full rounded-lg border border-slate-300 pr-3 pl-9 text-sm"
                            />
                        </div>
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="al-source" className="block text-xs font-semibold text-slate-600">Log Source</label>
                        <select id="al-source" value={f.source} onChange={(e) => setF({ ...f, source: e.target.value })} className="min-h-[40px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm">
                            <option value="">All Sources</option>
                            <option value="wordpress">WordPress Sites</option>
                            <option value="platform">Central Platform</option>
                        </select>
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="al-site" className="block text-xs font-semibold text-slate-600">Client Website</label>
                        <select id="al-site" value={f.website_id} onChange={(e) => setF({ ...f, website_id: e.target.value })} className="min-h-[40px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm">
                            <option value="">All Websites</option>
                            {websites.map((w) => <option key={w.id} value={w.id}>{w.name}</option>)}
                        </select>
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="al-emp" className="block text-xs font-semibold text-slate-600">Employee</label>
                        <select id="al-emp" value={f.employee_id} onChange={(e) => setF({ ...f, employee_id: e.target.value })} className="min-h-[40px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm">
                            <option value="">All Employees</option>
                            {employees.map((emp) => <option key={emp.id} value={emp.id}>{emp.name}</option>)}
                        </select>
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="al-cat" className="block text-xs font-semibold text-slate-600">Category</label>
                        <select id="al-cat" value={f.category} onChange={(e) => setF({ ...f, category: e.target.value })} className="min-h-[40px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm">
                            <option value="">All Categories</option>
                            <option value="wp_activity">WordPress Activity</option>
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
                        <select id="al-status" value={f.status} onChange={(e) => setF({ ...f, status: e.target.value })} className="min-h-[40px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm">
                            <option value="">All Outcomes</option>
                            <option value="success">Success</option>
                            <option value="failure">Failure</option>
                        </select>
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="al-from" className="block text-xs font-semibold text-slate-600">Date From</label>
                        <input id="al-from" type="date" value={f.date_from} onChange={(e) => setF({ ...f, date_from: e.target.value })} className="min-h-[40px] w-full rounded-lg border border-slate-300 px-3 text-sm" />
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="al-to" className="block text-xs font-semibold text-slate-600">Date To</label>
                        <input id="al-to" type="date" value={f.date_to} onChange={(e) => setF({ ...f, date_to: e.target.value })} className="min-h-[40px] w-full rounded-lg border border-slate-300 px-3 text-sm" />
                    </div>

                    <div className="flex items-end gap-2">
                        <button type="submit" className="min-h-[40px] flex-1 rounded-lg bg-slate-900 px-4 text-sm font-semibold text-white hover:bg-sky-600">
                            Filter
                        </button>
                        <button
                            type="button"
                            onClick={() => {
                                const reset = { search: '', source: '', employee_id: '', website_id: '', category: '', status: '', severity: '', date_from: '', date_to: '', sort: 'created_at', direction: 'desc' };
                                setF(reset);
                                setSelectedIds([]);
                                router.get('/activity-logs');
                            }}
                            className="min-h-[40px] rounded-lg border border-slate-300 bg-white px-3 text-sm font-medium text-slate-700"
                        >
                            Reset
                        </button>
                    </div>
                </form>
            </search>

            {/* Sortable, Selectable Activity Logs Table */}
            <div tabIndex={0} role="region" aria-label="Activity logs table" className="table-wrapper border border-slate-200 bg-white shadow-xs">
                <table className="oa-table text-sm">
                    <thead className="bg-slate-50 text-xs font-semibold tracking-wider text-slate-600 uppercase">
                        <tr>
                            {canBulkDelete && (
                                <th scope="col" className="w-10 border-b border-slate-200 px-3 py-3 text-center">
                                    <input
                                        type="checkbox"
                                        aria-label="Select all logs on this page"
                                        checked={allSelected}
                                        onChange={toggleSelectAll}
                                        className="h-4 w-4 accent-sky-600"
                                    />
                                </th>
                            )}
                            <th scope="col" className="border-b border-slate-200 px-4 py-3 text-left whitespace-nowrap">
                                <button type="button" onClick={() => toggleSort('created_at')} className="inline-flex items-center gap-1 font-semibold uppercase hover:text-slate-900">
                                    <span>Timestamp</span>
                                    {renderSortIcon('created_at')}
                                </button>
                            </th>
                            <th scope="col" className="border-b border-slate-200 px-4 py-3 text-left whitespace-nowrap">
                                <button type="button" onClick={() => toggleSort('source')} className="inline-flex items-center gap-1 font-semibold uppercase hover:text-slate-900">
                                    <span>Source</span>
                                    {renderSortIcon('source')}
                                </button>
                            </th>
                            <th scope="col" className="border-b border-slate-200 px-4 py-3 text-left whitespace-nowrap">Actor / WP User</th>
                            <th scope="col" className="border-b border-slate-200 px-4 py-3 text-left whitespace-nowrap">Website</th>
                            <th scope="col" className="border-b border-slate-200 px-4 py-3 text-left whitespace-nowrap">
                                <button type="button" onClick={() => toggleSort('event')} className="inline-flex items-center gap-1 font-semibold uppercase hover:text-slate-900">
                                    <span>Event</span>
                                    {renderSortIcon('event')}
                                </button>
                            </th>
                            <th scope="col" className="border-b border-slate-200 px-4 py-3 text-left whitespace-nowrap">
                                <button type="button" onClick={() => toggleSort('severity')} className="inline-flex items-center gap-1 font-semibold uppercase hover:text-slate-900">
                                    <span>Severity</span>
                                    {renderSortIcon('severity')}
                                </button>
                            </th>
                            <th scope="col" className="border-b border-slate-200 px-4 py-3 text-left whitespace-nowrap">
                                <button type="button" onClick={() => toggleSort('status')} className="inline-flex items-center gap-1 font-semibold uppercase hover:text-slate-900">
                                    <span>Status</span>
                                    {renderSortIcon('status')}
                                </button>
                            </th>
                            <th scope="col" className="border-b border-slate-200 px-4 py-3 text-left">Message</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100 text-slate-700">
                        {logs.data.length === 0 ? (
                            <tr>
                                <td colSpan={canBulkDelete ? 9 : 8} className="px-4 py-10 text-center text-sm text-slate-500">
                                    No activity logs match your filter criteria.
                                </td>
                            </tr>
                        ) : (
                            logs.data.map((log) => (
                                <tr key={log.id} className={selectedIds.includes(log.id) ? 'bg-sky-50/70' : 'hover:bg-slate-50/70'}>
                                    {canBulkDelete && (
                                        <td data-label="Select" className="px-3 py-3 text-center">
                                            <input
                                                type="checkbox"
                                                aria-label={`Select log #${log.id}`}
                                                checked={selectedIds.includes(log.id)}
                                                onChange={() => toggleSelectOne(log.id)}
                                                className="h-4 w-4 accent-sky-600"
                                            />
                                        </td>
                                    )}
                                    <th scope="row" className="px-4 py-3 text-left text-xs font-medium text-slate-500 whitespace-nowrap">
                                        {formatDateTime(log.created_at)}
                                    </th>
                                    <td data-label="Source" className="px-4 py-3 whitespace-nowrap">
                                        {log.source === 'wordpress' ? (
                                            <span className="inline-flex items-center gap-1 rounded-full border border-indigo-200 bg-indigo-50 px-2 py-0.5 text-[11px] font-semibold text-indigo-800">
                                                <Globe className="h-3 w-3" aria-hidden="true" />
                                                <span>WordPress</span>
                                            </span>
                                        ) : (
                                            <span className="inline-flex items-center gap-1 rounded-full border border-slate-200 bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-700">
                                                <Server className="h-3 w-3" aria-hidden="true" />
                                                <span>Platform</span>
                                            </span>
                                        )}
                                    </td>
                                    <td data-label="Actor" className="px-4 py-3 text-xs font-medium text-slate-800">
                                        {log.actor?.name || log.metadata?.wp_actor_email || 'System'}
                                    </td>
                                    <td data-label="Website" className="px-4 py-3 text-xs text-slate-700">
                                        {log.website?.name || '—'}
                                    </td>
                                    <td data-label="Event" className="px-4 py-3 font-mono text-xs text-slate-600 whitespace-nowrap">
                                        {log.event}
                                    </td>
                                    <td data-label="Severity" className="px-4 py-3">
                                        <StatusBadge status={log.severity} />
                                    </td>
                                    <td data-label="Status" className="px-4 py-3">
                                        <StatusBadge status={log.status} />
                                    </td>
                                    <td data-label="Message" className="px-4 py-3 text-xs text-slate-600">
                                        <div>{log.message}</div>
                                        {log.ip_address && <div className="mt-0.5 font-mono text-[11px] text-slate-400">IP: {log.ip_address}</div>}
                                    </td>
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </div>

            <Pagination links={logs.links} />

            {/* Confirm Bulk Delete Modal */}
            <ModalDialog
                open={showConfirmBulk}
                onClose={() => setShowConfirmBulk(false)}
                title={`Delete ${selectedIds.length} Selected Activity Log(s)?`}
                description="This permanently removes the selected log rows from the database. A single summary audit event will record this bulk deletion."
                maxWidth="max-w-md"
            >
                <div className="flex justify-end gap-3 pt-2">
                    <button
                        type="button"
                        autoFocus
                        onClick={() => setShowConfirmBulk(false)}
                        className="min-h-[42px] rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        onClick={executeBulkDelete}
                        className="min-h-[42px] rounded-xl bg-rose-600 px-4 text-sm font-semibold text-white hover:bg-rose-700"
                    >
                        Delete Selected Logs
                    </button>
                </div>
            </ModalDialog>
        </AppLayout>
    );
}
