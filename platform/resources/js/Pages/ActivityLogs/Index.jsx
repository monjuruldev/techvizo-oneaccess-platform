import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowLeft, ArrowUp, ArrowUpDown, Download, Eye, Globe, Loader2, Search, Server, Trash2 } from 'lucide-react';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import ActivityLogModal from '@/Components/ActivityLogModal';
import { buildBranchFilterOptions } from '@/Components/BranchBadge';
import { buildCompanyFilterOptions } from '@/Components/CompanyBadge';
import FilterDrawer, { FilterToggleButton } from '@/Components/FilterDrawer';
import ModalDialog from '@/Components/ModalDialog';
import Pagination from '@/Components/Pagination';
import SearchableSelect from '@/Components/SearchableSelect';
import StatusBadge from '@/Components/StatusBadge';
import useLiveFilter from '@/hooks/useLiveFilter';

export default function ActivityLogsIndex({ logs, employees, websites, companies = [], branches = [], activeWebsite, filters = {}, canBulkDelete }) {
    const { auth } = usePage().props;
    const user = auth?.user;
    const [selectedIds, setSelectedIds] = useState([]);
    const [showConfirmBulk, setShowConfirmBulk] = useState(false);
    const [bulkDeleting, setBulkDeleting] = useState(false);
    const [selectedLog, setSelectedLog] = useState(null);
    const [showFilters, setShowFilters] = useState(false);

    const { values: f, isFiltering, updateInstant, updateDebounced, reset, dispatch } = useLiveFilter(
        '/activity-logs',
        {
            search: filters.search || '',
            source: filters.source || '',
            company_id: filters.company_id || '',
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

    const activeFilterCount = [
        f.source,
        f.company_id,
        f.branch_id,
        f.employee_id,
        f.website_id,
        f.category,
        f.status,
        f.severity,
        f.date_from,
        f.date_to,
        f.per_page !== '25' ? f.per_page : '',
    ].filter(Boolean).length;

    const visibleIds = (logs?.data || []).map((l) => l.id);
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
        if (bulkDeleting || selectedIds.length === 0) return;
        router.delete('/activity-logs/bulk', {
            data: { ids: selectedIds },
            preserveScroll: true,
            onStart: () => setBulkDeleting(true),
            onSuccess: () => {
                setSelectedIds([]);
                setShowConfirmBulk(false);
            },
            onFinish: () => setBulkDeleting(false),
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
                    className="flex flex-wrap items-center gap-3 rounded-2xl border border-zinc-200/80 bg-white p-3.5 shadow-2xs"
                >
                    <div className="min-w-[220px] flex-1">
                        <label htmlFor="al-search" className="sr-only">Search Event, Message, or IP</label>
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
                                placeholder="Live search event, message, or IP address…"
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
                            onClick={() =>
                                reset({
                                    search: '',
                                    source: '',
                                    company_id: '',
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
                title="Filter Activity Logs"
                activeCount={activeFilterCount}
                isFiltering={isFiltering}
                onReset={() =>
                    reset({
                        search: f.search,
                        source: '',
                        company_id: '',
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
            >
                <div className="space-y-1.5">
                    <label htmlFor="al-source" className="block text-xs font-semibold text-zinc-700">Log Source</label>
                    <SearchableSelect
                        id="al-source"
                        name="source"
                        value={f.source}
                        onChange={(val) => updateInstant({ source: val })}
                        options={[
                            { value: '', label: 'All Sources' },
                            { value: 'wordpress', label: 'WordPress / WooCommerce' },
                            { value: 'shopify', label: 'Shopify Stores' },
                            { value: 'laravel', label: 'Laravel Apps' },
                            { value: 'magento', label: 'Magento / Adobe Commerce' },
                            { value: 'platform', label: 'Central Platform' },
                        ]}
                        searchPlaceholder="Search source…"
                    />
                </div>

                {user?.has_global_company_scope && (
                    <div className="space-y-1.5">
                        <label htmlFor="al-company" className="block text-xs font-semibold text-zinc-700">Company</label>
                        <SearchableSelect
                            id="al-company"
                            name="company_id"
                            value={f.company_id}
                            onChange={(val) => updateInstant({ company_id: val, branch_id: '', employee_id: '', website_id: '' })}
                            options={buildCompanyFilterOptions(companies)}
                            searchPlaceholder="Search company…"
                        />
                    </div>
                )}

                {user?.has_global_branch_scope && (
                    <div className="space-y-1.5">
                        <label htmlFor="al-branch" className="block text-xs font-semibold text-zinc-700">Branch</label>
                        <SearchableSelect
                            id="al-branch"
                            name="branch_id"
                            value={f.branch_id}
                            onChange={(val) => updateInstant({ branch_id: val, employee_id: '', website_id: '' })}
                            options={buildBranchFilterOptions(branches)}
                            searchPlaceholder="Search branch…"
                        />
                    </div>
                )}

                <div className="space-y-1.5">
                    <label htmlFor="al-site" className="block text-xs font-semibold text-zinc-700">Client Website</label>
                    <SearchableSelect
                        id="al-site"
                        name="website_id"
                        value={f.website_id}
                        onChange={(val) => updateInstant({ website_id: val })}
                        options={[
                            { value: '', label: 'All Websites' },
                            ...websites.map((w) => ({ value: String(w.id), label: w.name, sublabel: w.url })),
                        ]}
                        searchPlaceholder="Search website…"
                    />
                </div>

                <div className="space-y-1.5">
                    <label htmlFor="al-emp" className="block text-xs font-semibold text-zinc-700">Employee / User</label>
                    <SearchableSelect
                        id="al-emp"
                        name="employee_id"
                        value={f.employee_id}
                        onChange={(val) => updateInstant({ employee_id: val })}
                        options={[
                            { value: '', label: 'All Employees & Users' },
                            ...employees.map((emp) => ({ value: String(emp.id), label: emp.name, sublabel: emp.email })),
                        ]}
                        searchPlaceholder="Search employee…"
                    />
                </div>

                <div className="space-y-1.5">
                    <label htmlFor="al-cat" className="block text-xs font-semibold text-zinc-700">Category</label>
                    <SearchableSelect
                        id="al-cat"
                        name="category"
                        value={f.category}
                        onChange={(val) => updateInstant({ category: val })}
                        options={[
                            { value: '', label: 'All Categories' },
                            { value: 'wp_activity', label: 'WordPress Activity' },
                            { value: 'sso', label: 'One-Click WP Login (SSO)' },
                            { value: 'auth', label: 'Central Auth' },
                            { value: 'company', label: 'Companies' },
                            { value: 'branch', label: 'Branches' },
                            { value: 'website', label: 'Websites' },
                            { value: 'employee', label: 'Employees & Users' },
                            { value: 'permission', label: 'Permissions' },
                            { value: 'revocation', label: 'Revocations' },
                            { value: 'security', label: 'Security' },
                            { value: 'system', label: 'System' },
                        ]}
                        searchPlaceholder="Search category…"
                    />
                </div>

                <div className="space-y-1.5">
                    <label htmlFor="al-status" className="block text-xs font-semibold text-zinc-700">Outcome</label>
                    <SearchableSelect
                        id="al-status"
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

                <div className="grid grid-cols-2 gap-3">
                    <div className="space-y-1.5">
                        <label htmlFor="al-from" className="block text-xs font-semibold text-zinc-700">Date From</label>
                        <input id="al-from" type="date" value={f.date_from} onChange={(e) => updateInstant({ date_from: e.target.value })} className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm" />
                    </div>
                    <div className="space-y-1.5">
                        <label htmlFor="al-to" className="block text-xs font-semibold text-zinc-700">Date To</label>
                        <input id="al-to" type="date" value={f.date_to} onChange={(e) => updateInstant({ date_to: e.target.value })} className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm" />
                    </div>
                </div>

                <div className="space-y-1.5">
                    <label htmlFor="al-pp" className="block text-xs font-semibold text-zinc-700">Rows per Page</label>
                    <SearchableSelect
                        id="al-pp"
                        name="per_page"
                        value={f.per_page}
                        onChange={(val) => updateInstant({ per_page: val })}
                        options={[
                            { value: '15', label: '15 / page' },
                            { value: '25', label: '25 / page' },
                            { value: '50', label: '50 / page' },
                            { value: '100', label: '100 / page' },
                        ]}
                        searchPlaceholder="Rows per page…"
                    />
                </div>
            </FilterDrawer>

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
                                            <span className="inline-flex items-center gap-1 rounded-full border border-sky-200 bg-sky-50 px-2 py-0.5 text-[11px] font-semibold text-sky-800">
                                                <Globe className="h-3 w-3" aria-hidden="true" />
                                                <span>WordPress</span>
                                            </span>
                                        ) : log.source === 'shopify' ? (
                                            <span className="inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-800">
                                                <Globe className="h-3 w-3" aria-hidden="true" />
                                                <span>Shopify</span>
                                            </span>
                                        ) : log.source === 'laravel' ? (
                                            <span className="inline-flex items-center gap-1 rounded-full border border-rose-200 bg-rose-50 px-2 py-0.5 text-[11px] font-semibold text-rose-800">
                                                <Globe className="h-3 w-3" aria-hidden="true" />
                                                <span>Laravel</span>
                                            </span>
                                        ) : log.source === 'magento' ? (
                                            <span className="inline-flex items-center gap-1 rounded-full border border-orange-200 bg-orange-50 px-2 py-0.5 text-[11px] font-semibold text-orange-900">
                                                <Globe className="h-3 w-3" aria-hidden="true" />
                                                <span>Magento</span>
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
                        disabled={bulkDeleting}
                        onClick={executeBulkDelete}
                        className="min-h-[42px] rounded-xl bg-rose-600 px-4 text-sm font-semibold text-white hover:bg-rose-700 disabled:opacity-60"
                    >
                        {bulkDeleting ? 'Deleting…' : 'Delete Selected Logs'}
                    </button>
                </div>
            </ModalDialog>
        </AppLayout>
    );
}
