import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowLeft, ArrowUp, ArrowUpDown, Download, Eye, Globe, Loader2, Search, Server, Trash2 } from 'lucide-react';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import ActivityLogModal from '@/Components/ActivityLogModal';
import ModalDialog from '@/Components/ModalDialog';
import Pagination from '@/Components/Pagination';
import StatusBadge from '@/Components/StatusBadge';
import useLiveFilter from '@/hooks/useLiveFilter';

export default function ActivityLogsIndex({ logs, employees, websites, branches = [], activeWebsite, filters = {}, canBulkDelete }) {
    const { auth } = usePage().props;
    const user = auth?.user;
    const [selectedIds, setSelectedIds] = useState([]);
    const [showConfirmBulk, setShowConfirmBulk] = useState(false);
    const [selectedLog, setSelectedLog] = useState(null);

    const { values: f, isFiltering, updateInstant, updateDebounced, reset, dispatch } = useLiveFilter(
        '/activity-logs',
        {
            search: filters.search || '',
            source: filters.source || '',
            branch_id: filters.branch_id || '',
            employee_id: filters.employee_id || '',
            website_id: filters.website_id || '',
            category: filters.category || '',
            status: filters.status || '',
            severity: filters.severity || '',
            date_from: filters.date_from || '',
            date_to: filters.date_to || '',
            sort: filters.sort || 'created_at',
            direction: filters.direction || 'desc',
            per_page: filters.per_page || '25',
        },
        { onBeforeFilter: () => setSelectedIds([]) }
    );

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

    const toggleSort = (col) => {
        const nextDir = f.sort === col && f.direction === 'desc' ? 'asc' : 'desc';
        updateInstant({ sort: col, direction: nextDir });
    };

    const renderSortIcon = (col) => {
        if (f.sort !== col) return <ArrowUpDown className="h-3.5 w-3.5 text-zinc-400" aria-hidden="true" />;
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
        Object.fromEntries(Object.entries(f).filter(([, v]) => v !== '' && v !== null && v !== undefined))
    ).toString()}`;

    return (
        <AppLayout
            title={activeWebsite ? `Activity Logs — ${activeWebsite.name}` : 'Activity Logs'}
            subtitle={
                activeWebsite
                    ? `Unified WordPress & central platform audit log for ${activeWebsite.url}.`
                    : 'Live AJAX-filtered audit trail of central platform actions, one-click logins, and synced WordPress site activities.'
            }
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    {activeWebsite && (
                        <Link
                            href={`/websites/${activeWebsite.id}`}
                            className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl border border-zinc-200 bg-white px-3.5 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            <ArrowLeft className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Back to Website</span>
                        </Link>
                    )}
                    {canBulkDelete && selectedIds.length > 0 && (
                        <button
                            type="button"
                            onClick={() => setShowConfirmBulk(true)}
                            className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-rose-600 px-3.5 text-xs font-semibold text-white hover:bg-rose-700"
                        >
                            <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Delete Selected ({selectedIds.length})</span>
                        </button>
                    )}
                    {user?.can_view_audit && (
                        <a
                            href={exportUrl}
                            className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl border border-zinc-200 bg-white px-3.5 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            <Download className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Export CSV</span>
                        </a>
                    )}
                </div>
            }
        >
            <Head title={activeWebsite ? `${activeWebsite.name} Logs` : 'Activity Logs'} />

            <search>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        dispatch(f);
                    }}
                    method="GET"
                    action="/activity-logs"
                    className="grid gap-3 rounded-2xl border border-zinc-200/80 bg-white p-4 sm:grid-cols-2 lg:grid-cols-5"
                >
                    <div className="space-y-1 lg:col-span-2">
                        <label htmlFor="al-search" className="block text-xs font-medium text-zinc-600">Search Event, Message, or IP</label>
                        <div className="relative">
                            {isFiltering ? (
                                <Loader2 className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 animate-spin text-sky-600" aria-hidden="true" />
                            ) : (
                                <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                            )}
                            <input
                                id="al-search"
                                type="search"
                                value={f.search}
                                onChange={(e) => updateDebounced({ search: e.target.value })}
                                placeholder="Live search logs…"
                                className="min-h-[40px] w-full border pr-3 pl-9 text-sm"
                            />
                        </div>
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="al-source" className="block text-xs font-medium text-zinc-600">Log Source</label>
                        <select id="al-source" value={f.source} onChange={(e) => updateInstant({ source: e.target.value })} className="min-h-[40px] w-full border px-3 text-sm">
                            <option value="">All Sources</option>
                            <option value="wordpress">WordPress Sites</option>
                            <option value="platform">Central Platform</option>
                        </select>
                    </div>

                    {branches.length > 0 && (
                        <div className="space-y-1">
                            <label htmlFor="al-branch" className="block text-xs font-medium text-zinc-600">Branch</label>
                            <select id="al-branch" value={f.branch_id} onChange={(e) => updateInstant({ branch_id: e.target.value })} className="min-h-[40px] w-full border px-3 text-sm">
                                <option value="">All Branches</option>
                                <option value="hq">HQ / Server</option>
                                {branches.map((b) => <option key={b.id} value={String(b.id)}>{b.name}</option>)}
                            </select>
                        </div>
                    )}

                    <div className="space-y-1">
                        <label htmlFor="al-site" className="block text-xs font-medium text-zinc-600">Client Website</label>
                        <select id="al-site" value={f.website_id} onChange={(e) => updateInstant({ website_id: e.target.value })} className="min-h-[40px] w-full border px-3 text-sm">
                            <option value="">All Websites</option>
                            {websites.map((w) => <option key={w.id} value={String(w.id)}>{w.name}</option>)}
                        </select>
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="al-emp" className="block text-xs font-medium text-zinc-600">Employee</label>
                        <select id="al-emp" value={f.employee_id} onChange={(e) => updateInstant({ employee_id: e.target.value })} className="min-h-[40px] w-full border px-3 text-sm">
                            <option value="">All Employees</option>
                            {employees.map((emp) => <option key={emp.id} value={String(emp.id)}>{emp.name}</option>)}
                        </select>
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="al-cat" className="block text-xs font-medium text-zinc-600">Category</label>
                        <select id="al-cat" value={f.category} onChange={(e) => updateInstant({ category: e.target.value })} className="min-h-[40px] w-full border px-3 text-sm">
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
                        <label htmlFor="al-status" className="block text-xs font-medium text-zinc-600">Outcome</label>
                        <select id="al-status" value={f.status} onChange={(e) => updateInstant({ status: e.target.value })} className="min-h-[40px] w-full border px-3 text-sm">
                            <option value="">All Outcomes</option>
                            <option value="success">Success</option>
                            <option value="failure">Failure</option>
                        </select>
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="al-from" className="block text-xs font-medium text-zinc-600">Date From</label>
                        <input id="al-from" type="date" value={f.date_from} onChange={(e) => updateInstant({ date_from: e.target.value })} className="min-h-[40px] w-full border px-3 text-sm" />
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="al-to" className="block text-xs font-medium text-zinc-600">Date To</label>
                        <input id="al-to" type="date" value={f.date_to} onChange={(e) => updateInstant({ date_to: e.target.value })} className="min-h-[40px] w-full border px-3 text-sm" />
                    </div>

                    <div className="flex items-end gap-2">
                        <div className="flex-1 space-y-1">
                            <label htmlFor="al-pp" className="block text-xs font-medium text-zinc-600">Rows</label>
                            <select id="al-pp" value={f.per_page} onChange={(e) => updateInstant({ per_page: e.target.value })} className="min-h-[40px] w-full border px-3 text-sm">
                                <option value="15">15 / page</option>
                                <option value="25">25 / page</option>
                                <option value="50">50 / page</option>
                                <option value="100">100 / page</option>
                            </select>
                        </div>
                        <button
                            type="button"
                            onClick={() =>
                                reset({
                                    search: '',
                                    source: '',
                                    branch_id: '',
                                    employee_id: '',
                                    website_id: '',
                                    category: '',
                                    status: '',
                                    severity: '',
                                    date_from: '',
                                    date_to: '',
                                    sort: 'created_at',
                                    direction: 'desc',
                                    per_page: '25',
                                })
                            }
                            className="min-h-[40px] rounded-xl border border-zinc-200 bg-white px-3 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            Reset
                        </button>
                    </div>
                </form>
            </search>

            {/* Sortable, Selectable Activity Logs Table */}
            <div
                tabIndex={0}
                role="region"
                aria-label="Activity logs table"
                className={`table-wrapper border border-zinc-200/80 bg-white transition-opacity ${isFiltering ? 'opacity-60' : 'opacity-100'}`}
            >
                <table className="oa-table text-sm">
                    <thead className="bg-zinc-50 text-xs font-semibold tracking-wider text-zinc-600 uppercase">
                        <tr>
                            {canBulkDelete && (
                                <th scope="col" className="w-10 border-b border-zinc-200 px-3 py-3 text-center">
                                    <input
                                        type="checkbox"
                                        aria-label="Select all logs on this page"
                                        checked={allSelected}
                                        onChange={toggleSelectAll}
                                    />
                                </th>
                            )}
                            <th scope="col" className="border-b border-zinc-200 px-4 py-3 text-left whitespace-nowrap">
                                <button type="button" onClick={() => toggleSort('created_at')} className="inline-flex items-center gap-1 font-semibold uppercase hover:text-zinc-950">
                                    <span>Timestamp</span>
                                    {renderSortIcon('created_at')}
                                </button>
                            </th>
                            <th scope="col" className="border-b border-zinc-200 px-4 py-3 text-left whitespace-nowrap">
                                <button type="button" onClick={() => toggleSort('source')} className="inline-flex items-center gap-1 font-semibold uppercase hover:text-zinc-950">
                                    <span>Source</span>
                                    {renderSortIcon('source')}
                                </button>
                            </th>
                            <th scope="col" className="border-b border-zinc-200 px-4 py-3 text-left whitespace-nowrap">Actor / WP User</th>
                            <th scope="col" className="border-b border-zinc-200 px-4 py-3 text-left whitespace-nowrap">Website / IP</th>
                            <th scope="col" className="border-b border-zinc-200 px-4 py-3 text-left whitespace-nowrap">
                                <button type="button" onClick={() => toggleSort('event')} className="inline-flex items-center gap-1 font-semibold uppercase hover:text-zinc-950">
                                    <span>Event</span>
                                    {renderSortIcon('event')}
                                </button>
                            </th>
                            <th scope="col" className="border-b border-zinc-200 px-4 py-3 text-left whitespace-nowrap">
                                <button type="button" onClick={() => toggleSort('severity')} className="inline-flex items-center gap-1 font-semibold uppercase hover:text-zinc-950">
                                    <span>Severity</span>
                                    {renderSortIcon('severity')}
                                </button>
                            </th>
                            <th scope="col" className="border-b border-zinc-200 px-4 py-3 text-left whitespace-nowrap">
                                <button type="button" onClick={() => toggleSort('status')} className="inline-flex items-center gap-1 font-semibold uppercase hover:text-zinc-950">
                                    <span>Status</span>
                                    {renderSortIcon('status')}
                                </button>
                            </th>
                            <th scope="col" className="border-b border-zinc-200 px-4 py-3 text-left">Message</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-zinc-100 text-zinc-700">
                        {logs.data.length === 0 ? (
                            <tr>
                                <td colSpan={canBulkDelete ? 9 : 8} className="px-4 py-10 text-center text-sm text-zinc-500">
                                    No activity logs match your filter criteria.
                                </td>
                            </tr>
                        ) : (
                            logs.data.map((log) => (
                                <tr key={log.id} className={selectedIds.includes(log.id) ? 'bg-sky-50/70' : 'hover:bg-zinc-50/70'}>
                                    {canBulkDelete && (
                                        <td data-label="Select" className="px-3 py-3 text-center">
                                            <input
                                                type="checkbox"
                                                aria-label={`Select log #${log.id}`}
                                                checked={selectedIds.includes(log.id)}
                                                onChange={() => toggleSelectOne(log.id)}
                                            />
                                        </td>
                                    )}
                                    <th scope="row" className="px-4 py-3 text-left text-xs font-medium text-zinc-500 whitespace-nowrap">
                                        {formatDateTime(log.created_at)}
                                    </th>
                                    <td data-label="Source" className="px-4 py-3 whitespace-nowrap">
                                        {log.source === 'wordpress' ? (
                                            <span className="inline-flex items-center gap-1 rounded-full border border-indigo-200 bg-indigo-50 px-2 py-0.5 text-[11px] font-semibold text-indigo-800">
                                                <Globe className="h-3 w-3" aria-hidden="true" />
                                                <span>WordPress</span>
                                            </span>
                                        ) : (
                                            <span className="inline-flex items-center gap-1 rounded-full border border-zinc-200 bg-zinc-100 px-2 py-0.5 text-[11px] font-semibold text-zinc-700">
                                                <Server className="h-3 w-3" aria-hidden="true" />
                                                <span>Platform</span>
                                            </span>
                                        )}
                                    </td>
                                    <td data-label="Actor" className="px-4 py-3 text-xs font-medium text-zinc-800">
                                        {log.actor?.name || log.metadata?.wp_actor_email || 'System'}
                                    </td>
                                    <td data-label="Website / IP" className="px-4 py-3 text-xs text-zinc-700">
                                        {log.website ? (
                                            <Link href={`/websites/${log.website.id}`} className="font-medium text-zinc-900 hover:text-sky-700">
                                                {log.website.name}
                                            </Link>
                                        ) : (
                                            <span className="text-zinc-400">—</span>
                                        )}
                                        {log.ip_address && (
                                            <div className="mt-0.5 font-mono text-[11px] text-zinc-500">
                                                {log.ip_address}
                                            </div>
                                        )}
                                    </td>
                                    <td data-label="Event" className="px-4 py-3 font-mono text-xs text-zinc-600 whitespace-nowrap">
                                        {log.event}
                                    </td>
                                    <td data-label="Severity" className="px-4 py-3">
                                        <StatusBadge status={log.severity} />
                                    </td>
                                    <td data-label="Status" className="px-4 py-3">
                                        <StatusBadge status={log.status} />
                                    </td>
                                    <td data-label="Message" className="px-4 py-3 text-xs text-zinc-600">
                                        <button
                                            type="button"
                                            onClick={() => setSelectedLog(log)}
                                            className="group flex max-w-xs items-start gap-1.5 rounded-md text-left text-xs text-zinc-700 transition hover:text-sky-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-500"
                                            title="Click to inspect full log message"
                                        >
                                            <Eye className="mt-0.5 h-3.5 w-3.5 shrink-0 text-zinc-400 group-hover:text-sky-600" aria-hidden="true" />
                                            <span className="line-clamp-2 break-words underline decoration-zinc-300 decoration-dotted underline-offset-2 group-hover:decoration-sky-500">
                                                {log.message}
                                            </span>
                                        </button>
                                    </td>
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </div>

            <Pagination paginator={logs} />

            {/* Full Log Message & Details Modal */}
            <ActivityLogModal log={selectedLog} onClose={() => setSelectedLog(null)} />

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
                        className="min-h-[42px] rounded-xl border border-zinc-300 px-4 text-sm font-semibold text-zinc-700 hover:bg-zinc-50"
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
