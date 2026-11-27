import { useMemo, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Clock, Globe, KeyRound, Loader2, Search, Send, ShieldCheck, XCircle } from 'lucide-react';
import ActionIconButton from '@/Components/ActionIconButton';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import { buildBranchFilterOptions } from '@/Components/BranchBadge';
import { buildCompanyFilterOptions } from '@/Components/CompanyBadge';
import ClientPaginationBar, { useClientPagination } from '@/Components/ClientPagination';
import FilterDrawer, { FilterToggleButton } from '@/Components/FilterDrawer';
import ModalDialog from '@/Components/ModalDialog';
import Pagination from '@/Components/Pagination';
import ResponsiveTable from '@/Components/ResponsiveTable';
import SearchableSelect from '@/Components/SearchableSelect';
import StatusBadge from '@/Components/StatusBadge';
import TierBadge from '@/Components/TierBadge';
import WordPressUserPicker from '@/Components/WordPressUserPicker';
import useLiveFilter from '@/hooks/useLiveFilter';

export default function AccessRequestsIndex({
    canReview,
    canRequest,
    incomingRequests,
    pendingIncomingCount,
    requestableWebsites,
    myRequests,
    companies = [],
    branches = [],
    wpRoles,
    projectTiers = {},
    filters = {},
}) {
    const { auth } = usePage().props;
    const user = auth?.user;
    const [activeSection, setActiveSection] = useState(canReview ? 'review' : 'request');
    const [catalogSearch, setCatalogSearch] = useState('');
    const [catalogPlatform, setCatalogPlatform] = useState('');
    const [catalogEnv, setCatalogEnv] = useState('');
    const [catalogTier, setCatalogTier] = useState('');
    const [catalogReqState, setCatalogReqState] = useState('');
    const [showCatalogFilters, setShowCatalogFilters] = useState(false);
    const [showFilters, setShowFilters] = useState(false);

    const { values: qf, isFiltering, updateInstant, updateDebounced, reset, dispatch } = useLiveFilter('/access-requests', {
        status: filters.status || 'pending',
        search: filters.search || '',
        company_id: filters.company_id || '',
        branch_id: filters.branch_id || '',
    });

    const activeFilterCount = [
        qf.company_id,
        qf.branch_id,
        qf.status !== 'pending' ? qf.status : '',
    ].filter(Boolean).length;

    // Modals
    const [requestSite, setRequestSite] = useState(null);
    const [approveTarget, setApproveTarget] = useState(null);
    const [rejectTarget, setRejectTarget] = useState(null);

    const requestForm = useForm({
        website_id: '',
        requested_wp_role: 'editor',
        requested_wp_user_id: '',
        auto_create_wp_user: false,
        requested_expires_at: '',
        reason: '',
    });

    const approveForm = useForm({
        approved_wp_role: 'editor',
        approved_wp_user_id: '',
        use_default_wp_user: true,
        auto_create_wp_user: false,
        expires_at: '',
        review_notes: '',
    });

    const rejectForm = useForm({
        review_notes: '',
    });

    const activeCatalogFilterCount = [catalogPlatform, catalogEnv, catalogTier, catalogReqState].filter(Boolean).length;

    const filteredCatalog = useMemo(() => {
        const q = catalogSearch.trim().toLowerCase();
        return requestableWebsites.filter((w) => {
            if (catalogPlatform && w.platform_type !== catalogPlatform) return false;
            if (catalogEnv && w.environment !== catalogEnv) return false;
            if (catalogTier && (w.tier_priority || 'tier_3') !== catalogTier) return false;
            if (catalogReqState === 'pending' && !w.has_pending_request) return false;
            if (catalogReqState === 'available' && w.has_pending_request) return false;
            if (q) {
                const hay = `${w.name || ''} ${w.url || ''} ${w.project?.name || ''}`.toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });
    }, [requestableWebsites, catalogSearch, catalogPlatform, catalogEnv, catalogTier, catalogReqState]);

    const catalogPage = useClientPagination(filteredCatalog, 12);
    const myRequestRows = myRequests?.data || [];

    const openRequestModal = (site) => {
        requestForm.clearErrors();
        requestForm.setData({
            website_id: site.id,
            requested_wp_role: site.default_wp_role && wpRoles[site.default_wp_role] ? site.default_wp_role : 'editor',
            requested_wp_user_id: site.default_wp_user_id ? String(site.default_wp_user_id) : '',
            auto_create_wp_user: false,
            requested_expires_at: '',
            reason: '',
        });
        setRequestSite(site);
    };

    const submitAccessRequest = (e) => {
        e.preventDefault();
        requestForm.post('/access-requests', {
            preserveScroll: true,
            onSuccess: () => {
                setRequestSite(null);
                requestForm.reset();
            },
        });
    };

    const openApproveModal = (req) => {
        approveForm.clearErrors();
        const shouldAutoCreate = Boolean(req.auto_create_wp_user);
        const preferredWpId = shouldAutoCreate ? '' : (req.requested_wp_user_id || req.website?.default_wp_user_id || '');
        approveForm.setData({
            approved_wp_role: req.requested_wp_role || req.website?.default_wp_role || 'editor',
            approved_wp_user_id: preferredWpId ? String(preferredWpId) : '',
            use_default_wp_user: !shouldAutoCreate && Boolean(preferredWpId && Number(preferredWpId) === Number(req.website?.default_wp_user_id)),
            auto_create_wp_user: shouldAutoCreate,
            expires_at: req.requested_expires_at ? req.requested_expires_at.slice(0, 16) : '',
            review_notes: '',
        });
        setApproveTarget(req);
    };

    const submitApprove = (e) => {
        e.preventDefault();
        if (!approveTarget) return;
        approveForm.post(`/access-requests/${approveTarget.id}/approve`, {
            preserveScroll: true,
            onSuccess: () => {
                setApproveTarget(null);
                approveForm.reset();
            },
        });
    };

    const openRejectModal = (req) => {
        rejectForm.clearErrors();
        rejectForm.setData({ review_notes: '' });
        setRejectTarget(req);
    };

    const submitReject = (e) => {
        e.preventDefault();
        if (!rejectTarget) return;
        rejectForm.post(`/access-requests/${rejectTarget.id}/reject`, {
            preserveScroll: true,
            onSuccess: () => {
                setRejectTarget(null);
                rejectForm.reset();
            },
        });
    };

    const filterQueue = (e) => {
        e.preventDefault();
        dispatch(qf);
    };

    return (
        <AppLayout
            title="Website Access Requests"
            subtitle={
                canReview && canRequest
                    ? 'Approve employee website access requests or request access to websites outside your assigned projects.'
                    : canReview
                      ? 'Review, approve, or reject employee access requests for client WordPress websites.'
                      : 'Request WordPress access for specific client websites and track approval status.'
            }
        >
            <Head title="Website Access Requests" />

            {/* Mode Switcher when user can both review (PM) and request */}
            {canReview && canRequest && (
                <div className="inline-flex rounded-xl border border-slate-200 bg-white p-1 shadow-xs">
                    <button
                        type="button"
                        onClick={() => setActiveSection('review')}
                        className={`inline-flex min-h-[36px] items-center gap-2 rounded-lg px-4 text-xs font-semibold transition ${
                            activeSection === 'review' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:text-slate-900'
                        }`}
                    >
                        <ShieldCheck className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Approval Queue</span>
                        {pendingIncomingCount > 0 && (
                            <span className="rounded-full bg-amber-500 px-1.5 py-0.5 text-[10px] font-bold text-white">
                                {pendingIncomingCount}
                            </span>
                        )}
                    </button>
                    <button
                        type="button"
                        onClick={() => setActiveSection('request')}
                        className={`inline-flex min-h-[36px] items-center gap-2 rounded-lg px-4 text-xs font-semibold transition ${
                            activeSection === 'request' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:text-slate-900'
                        }`}
                    >
                        <KeyRound className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Request Website Access ({requestableWebsites.length})</span>
                    </button>
                </div>
            )}

            {/* REVIEWER QUEUE (Admin / Super Admin / Project Manager) */}
            {canReview && (!canRequest || activeSection === 'review') && (
                <section aria-label="Incoming access requests" className="space-y-4">
                    <search>
                        <form
                            onSubmit={filterQueue}
                            method="GET"
                            action="/access-requests"
                            className="flex flex-wrap items-center gap-3 rounded-2xl border border-zinc-200/80 bg-white p-3.5 shadow-2xs"
                        >
                            <div className="min-w-[220px] flex-1">
                                <label htmlFor="ar-search" className="sr-only">
                                    Search Employee, Website, or Reason
                                </label>
                                <div className="relative">
                                    {isFiltering ? (
                                        <Loader2 className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 animate-spin text-sky-600" aria-hidden="true" />
                                    ) : (
                                        <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                                    )}
                                    <input
                                        id="ar-search"
                                        type="search"
                                        value={qf.search}
                                        onChange={(e) => updateDebounced({ search: e.target.value })}
                                        placeholder="Live search employee, website, or reason…"
                                        className="min-h-[40px] w-full rounded-xl border border-zinc-200 bg-zinc-50/40 pr-3 pl-9 text-sm focus:border-zinc-900 focus:bg-white focus:outline-none"
                                    />
                                </div>
                            </div>

                            <FilterToggleButton
                                activeCount={activeFilterCount}
                                onClick={() => setShowFilters(true)}
                                isFiltering={isFiltering}
                            />

                            {(qf.search || activeFilterCount > 0) && (
                                <button
                                    type="button"
                                    onClick={() => reset({ status: 'pending', search: '', company_id: '', branch_id: '' })}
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
                        title="Filter Access Requests"
                        activeCount={activeFilterCount}
                        isFiltering={isFiltering}
                        onReset={() => reset({ status: 'pending', search: qf.search, company_id: '', branch_id: '' })}
                    >
                        {user?.has_global_company_scope && (
                            <div className="space-y-1.5">
                                <label htmlFor="ar-company" className="block text-xs font-semibold text-zinc-700">
                                    Company
                                </label>
                                <SearchableSelect
                                    id="ar-company"
                                    name="company_id"
                                    value={qf.company_id}
                                    onChange={(val) => updateInstant({ company_id: val, branch_id: '' })}
                                    options={buildCompanyFilterOptions(companies)}
                                    searchPlaceholder="Search company…"
                                />
                            </div>
                        )}

                        {user?.has_global_branch_scope && (
                            <div className="space-y-1.5">
                                <label htmlFor="ar-branch" className="block text-xs font-semibold text-zinc-700">
                                    Branch
                                </label>
                                <SearchableSelect
                                    id="ar-branch"
                                    name="branch_id"
                                    value={qf.branch_id}
                                    onChange={(val) => updateInstant({ branch_id: val })}
                                    options={buildBranchFilterOptions(branches)}
                                    searchPlaceholder="Search branch…"
                                />
                            </div>
                        )}

                        <div className="space-y-1.5">
                            <label htmlFor="ar-status" className="block text-xs font-semibold text-zinc-700">
                                Request Status
                            </label>
                            <SearchableSelect
                                id="ar-status"
                                name="status"
                                value={qf.status}
                                onChange={(val) => updateInstant({ status: val })}
                                options={[
                                    { value: 'pending', label: `Pending (${pendingIncomingCount})` },
                                    { value: 'approved', label: 'Approved' },
                                    { value: 'rejected', label: 'Rejected' },
                                    { value: 'cancelled', label: 'Cancelled' },
                                    { value: 'all', label: 'All Requests' },
                                ]}
                                searchPlaceholder="Search status…"
                            />
                        </div>
                    </FilterDrawer>

                    <ResponsiveTable
                        caption="Employee website access requests"
                        headers={['Employee', 'Website', 'Requested Role', 'Reason', 'Status', 'Submitted', 'Actions']}
                        isEmpty={!incomingRequests || incomingRequests.data.length === 0}
                        emptyText={
                            qf.status === 'pending'
                                ? 'No pending website access requests right now.'
                                : 'No website access requests match this filter.'
                        }
                    >
                        {incomingRequests?.data.map((req) => (
                            <tr key={req.id} className="hover:bg-slate-50/70">
                                <th scope="row" className="px-4 py-3 text-left font-medium text-slate-900">
                                    <div>{req.user?.name || 'Unknown'}</div>
                                    <div className="text-xs font-normal text-slate-500">{req.user?.email}</div>
                                </th>
                                <td data-label="Website" className="px-4 py-3 text-xs">
                                    <div className="font-semibold text-slate-900">{req.website?.name || '—'}</div>
                                    <div className="text-slate-500">{req.website?.project_name || req.website?.url}</div>
                                </td>
                                <td data-label="Requested Role" className="px-4 py-3">
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        <span className="rounded-md bg-sky-50 px-2 py-0.5 font-mono text-xs font-semibold text-sky-800">
                                            {req.approved_wp_role || req.requested_wp_role}
                                        </span>
                                        {(req.approved_wp_user_login || req.requested_wp_user_login) && (
                                            <span className="rounded-md bg-zinc-100 px-2 py-0.5 font-mono text-[11px] text-zinc-700">
                                                @{req.approved_wp_user_login || req.requested_wp_user_login}
                                            </span>
                                        )}
                                        {req.auto_create_wp_user && (
                                            <span className="rounded-md bg-emerald-50 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700">
                                                Create WP Role
                                            </span>
                                        )}
                                    </div>
                                    {req.requested_expires_at && (
                                        <div className="mt-1 text-[11px] text-slate-500">
                                            Until {formatDateTime(req.requested_expires_at)}
                                        </div>
                                    )}
                                </td>
                                <td data-label="Reason" className="max-w-xs px-4 py-3 text-xs text-slate-600">
                                    <div>{req.reason}</div>
                                    {req.review_notes && (
                                        <div className="mt-1 text-[11px] text-slate-400">
                                            Review: {req.review_notes} {req.reviewer ? `(${req.reviewer.name})` : ''}
                                        </div>
                                    )}
                                </td>
                                <td data-label="Status" className="px-4 py-3">
                                    <StatusBadge status={req.status} />
                                </td>
                                <td data-label="Submitted" className="px-4 py-3 text-xs text-slate-500 whitespace-nowrap">
                                    {formatDateTime(req.created_at)}
                                </td>
                                <td data-label="Actions" className="px-4 py-3 text-right whitespace-nowrap">
                                    {req.status === 'pending' ? (
                                        <div className="inline-flex items-center justify-end gap-1.5">
                                            <ActionIconButton
                                                icon={CheckCircle2}
                                                label="Approve Access Request"
                                                onClick={() => openApproveModal(req)}
                                                variant="successSolid"
                                            />
                                            <ActionIconButton
                                                icon={XCircle}
                                                label="Reject Access Request"
                                                onClick={() => openRejectModal(req)}
                                                variant="danger"
                                            />
                                        </div>
                                    ) : (
                                        <span className="text-xs text-slate-400">
                                            {req.reviewer ? `By ${req.reviewer.name}` : '—'}
                                        </span>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </ResponsiveTable>

                    {incomingRequests && <Pagination paginator={incomingRequests} />}
                </section>
            )}

            {/* NON-ACCESS USER REQUEST DIRECTORY & MY REQUESTS */}
            {canRequest && (!canReview || activeSection === 'request') && (
                <div className="space-y-6">
                    {/* Compact Available Websites Table (scales cleanly for hundreds of sites) */}
                    <section aria-label="Websites available for access request" className="space-y-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h2 className="text-base font-bold text-zinc-950">
                                    Request Access to a Website ({filteredCatalog.length})
                                </h2>
                                <p className="text-xs text-zinc-500">
                                    Compact searchable list of active websites you can request WordPress role access for.
                                </p>
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-3 rounded-2xl border border-zinc-200/80 bg-white p-3.5 shadow-2xs">
                            <div className="relative min-w-[200px] flex-1">
                                <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                                <input
                                    type="search"
                                    value={catalogSearch}
                                    onChange={(e) => setCatalogSearch(e.target.value)}
                                    placeholder="Live search website name, domain, or project…"
                                    aria-label="Search websites available for access request"
                                    className="min-h-[40px] w-full rounded-xl border border-zinc-200 bg-zinc-50/40 pr-3 pl-9 text-sm focus:border-zinc-900 focus:bg-white focus:outline-none"
                                />
                            </div>

                            <FilterToggleButton
                                activeCount={activeCatalogFilterCount}
                                onClick={() => setShowCatalogFilters(true)}
                            />

                            {(catalogSearch || activeCatalogFilterCount > 0) && (
                                <button
                                    type="button"
                                    onClick={() => {
                                        setCatalogSearch('');
                                        setCatalogPlatform('');
                                        setCatalogEnv('');
                                        setCatalogTier('');
                                        setCatalogReqState('');
                                    }}
                                    className="min-h-[40px] rounded-xl border border-zinc-200 bg-white px-3.5 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                                >
                                    Reset
                                </button>
                            )}
                        </div>

                        <FilterDrawer
                            open={showCatalogFilters}
                            onClose={() => setShowCatalogFilters(false)}
                            title="Filter Requestable Websites"
                            activeCount={activeCatalogFilterCount}
                            onReset={() => {
                                setCatalogPlatform('');
                                setCatalogEnv('');
                                setCatalogTier('');
                                setCatalogReqState('');
                            }}
                        >
                            <div className="space-y-1.5">
                                <label htmlFor="cat-tier" className="block text-xs font-semibold text-zinc-700">Tier Priority</label>
                                <SearchableSelect
                                    id="cat-tier"
                                    value={catalogTier}
                                    onChange={setCatalogTier}
                                    options={[
                                        { value: '', label: 'All Tiers' },
                                        ...Object.entries(projectTiers).map(([val, label]) => ({ value: val, label })),
                                    ]}
                                />
                            </div>
                            <div className="space-y-1.5">
                                <label htmlFor="cat-platform" className="block text-xs font-semibold text-zinc-700">Platform</label>
                                <SearchableSelect
                                    id="cat-platform"
                                    value={catalogPlatform}
                                    onChange={setCatalogPlatform}
                                    options={[
                                        { value: '', label: 'All Platforms' },
                                        { value: 'wordpress', label: 'WordPress' },
                                        { value: 'woocommerce', label: 'WooCommerce' },
                                        { value: 'shopify', label: 'Shopify' },
                                        { value: 'laravel', label: 'Laravel' },
                                        { value: 'magento', label: 'Magento / Adobe Commerce' },
                                    ]}
                                />
                            </div>
                            <div className="space-y-1.5">
                                <label htmlFor="cat-env" className="block text-xs font-semibold text-zinc-700">Environment</label>
                                <SearchableSelect
                                    id="cat-env"
                                    value={catalogEnv}
                                    onChange={setCatalogEnv}
                                    options={[
                                        { value: '', label: 'All Environments' },
                                        { value: 'production', label: 'Production' },
                                        { value: 'staging', label: 'Staging' },
                                        { value: 'development', label: 'Development' },
                                    ]}
                                />
                            </div>
                            <div className="space-y-1.5">
                                <label htmlFor="cat-req" className="block text-xs font-semibold text-zinc-700">Request Status</label>
                                <SearchableSelect
                                    id="cat-req"
                                    value={catalogReqState}
                                    onChange={setCatalogReqState}
                                    options={[
                                        { value: '', label: 'All Websites' },
                                        { value: 'available', label: 'Available to Request' },
                                        { value: 'pending', label: 'Pending Approval' },
                                    ]}
                                />
                            </div>
                        </FilterDrawer>

                        <ResponsiveTable
                            caption="Websites available to request access"
                            headers={['Website', 'Project', 'Tier', 'Platform / Env', 'Action']}
                            isEmpty={catalogPage.pagedItems.length === 0}
                            emptyText={
                                requestableWebsites.length === 0
                                    ? 'You already have access to all active client websites.'
                                    : 'No websites match your search or filter.'
                            }
                        >
                            {catalogPage.pagedItems.map((site) => (
                                <tr key={site.id} className="hover:bg-zinc-50/70">
                                    <th scope="row" className="px-4 py-2.5 text-left font-medium">
                                        <div className="flex items-center gap-2.5">
                                            <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-zinc-100 text-zinc-600">
                                                <Globe className="h-3.5 w-3.5" aria-hidden="true" />
                                            </span>
                                            <div className="min-w-0">
                                                <p className="truncate text-xs font-semibold text-zinc-950">{site.name}</p>
                                                <p className="truncate text-[11px] font-normal text-zinc-500">{site.url}</p>
                                            </div>
                                        </div>
                                    </th>
                                    <td data-label="Project" className="px-4 py-2.5 text-xs text-zinc-700">
                                        {site.project ? (
                                            <span className="inline-block rounded-md bg-sky-50 px-2 py-0.5 text-[11px] font-medium text-sky-800">
                                                {site.project.name}
                                            </span>
                                        ) : (
                                            <span className="text-zinc-400">—</span>
                                        )}
                                    </td>
                                    <td data-label="Tier" className="px-4 py-2.5 whitespace-nowrap">
                                        <TierBadge tier={site.tier_priority} compact />
                                    </td>
                                    <td data-label="Platform / Env" className="px-4 py-2.5 whitespace-nowrap">
                                        <div className="flex items-center gap-1.5 text-[11px]">
                                            <span className="rounded-md bg-zinc-100 px-2 py-0.5 font-medium text-zinc-700 capitalize">
                                                {site.platform_type}
                                            </span>
                                            <span className="rounded-md bg-zinc-100 px-2 py-0.5 font-medium text-zinc-600 capitalize">
                                                {site.environment}
                                            </span>
                                        </div>
                                    </td>
                                    <td data-label="Action" className="px-4 py-2.5 text-right whitespace-nowrap">
                                        {site.has_pending_request ? (
                                            <span className="inline-flex min-h-[30px] items-center gap-1 rounded-lg border border-amber-200 bg-amber-50 px-2.5 text-[11px] font-semibold text-amber-800">
                                                <Clock className="h-3 w-3" aria-hidden="true" />
                                                <span>Pending</span>
                                            </span>
                                        ) : (
                                            <button
                                                type="button"
                                                onClick={() => openRequestModal(site)}
                                                className="inline-flex min-h-[30px] items-center gap-1.5 rounded-lg bg-zinc-950 px-3 text-[11px] font-semibold text-white transition hover:bg-zinc-800"
                                            >
                                                <Send className="h-3 w-3" aria-hidden="true" />
                                                <span>Request Access</span>
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </ResponsiveTable>

                        <ClientPaginationBar
                            page={catalogPage.page}
                            totalPages={catalogPage.totalPages}
                            total={catalogPage.total}
                            from={catalogPage.from}
                            to={catalogPage.to}
                            onPageChange={catalogPage.setPage}
                        />
                    </section>

                    {/* My Submitted Requests History */}
                    <section aria-label="My submitted access requests" className="space-y-3">
                        <h2 className="text-base font-bold text-slate-900">My Access Requests ({myRequests?.total ?? 0})</h2>
                        <ResponsiveTable
                            caption="My submitted website access requests"
                            headers={['Website', 'Requested Role', 'Reason', 'Status', 'Submitted', 'Actions']}
                            isEmpty={myRequestRows.length === 0}
                            emptyText="You have not submitted any website access requests yet."
                        >
                            {myRequestRows.map((req) => (
                                <tr key={req.id}>
                                    <th scope="row" className="px-4 py-3 text-left font-medium text-slate-900">
                                        <div>{req.website?.name || '—'}</div>
                                        <div className="text-xs font-normal text-slate-500">{req.website?.url}</div>
                                    </th>
                                    <td data-label="Role" className="px-4 py-3">
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            <span className="rounded-md bg-sky-50 px-2 py-0.5 font-mono text-xs font-semibold text-sky-800">
                                                {req.approved_wp_role || req.requested_wp_role}
                                            </span>
                                            {(req.approved_wp_user_login || req.requested_wp_user_login) && (
                                                <span className="rounded-md bg-zinc-100 px-2 py-0.5 font-mono text-[11px] text-zinc-700">
                                                    @{req.approved_wp_user_login || req.requested_wp_user_login}
                                                </span>
                                            )}
                                        </div>
                                    </td>
                                    <td data-label="Reason" className="max-w-xs px-4 py-3 text-xs text-slate-600">
                                        <div>{req.reason}</div>
                                        {req.review_notes && (
                                            <div className="mt-1 text-[11px] text-slate-400">
                                                Note: {req.review_notes}
                                            </div>
                                        )}
                                    </td>
                                    <td data-label="Status" className="px-4 py-3">
                                        <StatusBadge status={req.status} />
                                    </td>
                                    <td data-label="Submitted" className="px-4 py-3 text-xs text-slate-500 whitespace-nowrap">
                                        {formatDateTime(req.created_at)}
                                    </td>
                                    <td data-label="Actions" className="px-4 py-3 text-right">
                                        {req.status === 'pending' && (
                                            <ActionIconButton
                                                icon={XCircle}
                                                label="Cancel Pending Request"
                                                onClick={() => router.post(`/access-requests/${req.id}/cancel`)}
                                                variant="neutral"
                                            />
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </ResponsiveTable>
                        {myRequests && <Pagination paginator={myRequests} />}
                    </section>
                </div>
            )}

            {/* MODAL 1: Submit New Access Request */}
            <ModalDialog
                open={Boolean(requestSite)}
                onClose={() => setRequestSite(null)}
                title={requestSite ? `Request Access — ${requestSite.name}` : 'Request Website Access'}
                description={requestSite ? `${requestSite.url} • Requires Administrator or Project Manager approval.` : ''}
            >
                <form onSubmit={submitAccessRequest} className="space-y-4">
                    <WordPressUserPicker
                        idPrefix="ar-req-wp"
                        label="Requested WordPress Account & Role *"
                        users={requestSite?.wp_users || []}
                        defaultUserId={requestSite?.default_wp_user_id}
                        selectedUserId={requestForm.data.requested_wp_user_id}
                        selectedRole={requestForm.data.requested_wp_role}
                        wpRoles={wpRoles}
                        allowCreateRole
                        autoCreateWpUser={requestForm.data.auto_create_wp_user}
                        onToggleAutoCreate={(next) => {
                            if (next) {
                                requestForm.setData((prev) => ({
                                    ...prev,
                                    auto_create_wp_user: true,
                                    requested_wp_user_id: '',
                                    requested_wp_role: prev.requested_wp_role || 'editor',
                                }));
                            } else {
                                requestForm.setData((prev) => ({
                                    ...prev,
                                    auto_create_wp_user: false,
                                    requested_wp_user_id: requestSite?.default_wp_user_id ? String(requestSite.default_wp_user_id) : '',
                                }));
                            }
                        }}
                        onSelectUser={(wpUser) => {
                            if (!wpUser) {
                                requestForm.setData((prev) => ({ ...prev, requested_wp_user_id: '', auto_create_wp_user: false }));
                                return;
                            }
                            requestForm.setData((prev) => ({
                                ...prev,
                                requested_wp_user_id: String(wpUser.id),
                                requested_wp_role: wpRoles[wpUser.wp_role] ? wpUser.wp_role : prev.requested_wp_role,
                                auto_create_wp_user: false,
                            }));
                        }}
                        onSelectRoleFallback={(role) => requestForm.setData((prev) => ({ ...prev, requested_wp_role: role, requested_wp_user_id: '' }))}
                    />
                    {requestForm.errors.requested_wp_role && (
                        <p role="alert" className="text-xs text-rose-600">{requestForm.errors.requested_wp_role}</p>
                    )}

                    <div className="space-y-1.5">
                        <label htmlFor="req-exp" className="block text-sm font-semibold text-slate-800">
                            Temporary Access Until (Optional)
                        </label>
                        <input
                            id="req-exp"
                            type="datetime-local"
                            value={requestForm.data.requested_expires_at}
                            onChange={(e) => requestForm.setData('requested_expires_at', e.target.value)}
                            className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3 text-sm"
                        />
                        {requestForm.errors.requested_expires_at && (
                            <p role="alert" className="text-xs text-rose-600">{requestForm.errors.requested_expires_at}</p>
                        )}
                    </div>

                    <div className="space-y-1.5">
                        <label htmlFor="req-reason" className="block text-sm font-semibold text-slate-800">
                            Business Reason / Task <span className="text-rose-600">*</span>
                        </label>
                        <textarea
                            id="req-reason"
                            rows={3}
                            required
                            minLength={5}
                            maxLength={500}
                            value={requestForm.data.reason}
                            onChange={(e) => requestForm.setData('reason', e.target.value)}
                            placeholder="Explain why you need access (e.g. ticket #421 checkout bug fix or plugin update)…"
                            className="w-full rounded-lg border border-slate-300 p-3 text-sm"
                        />
                        {requestForm.errors.reason && (
                            <p role="alert" className="text-xs text-rose-600">{requestForm.errors.reason}</p>
                        )}
                    </div>

                    <div className="flex justify-end gap-3 border-t border-slate-200 pt-4">
                        <button
                            type="button"
                            onClick={() => setRequestSite(null)}
                            className="min-h-[42px] rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={requestForm.processing}
                            className="inline-flex min-h-[42px] items-center gap-2 rounded-xl bg-slate-900 px-5 text-sm font-semibold text-white hover:bg-sky-600 disabled:opacity-60"
                        >
                            <Send className="h-4 w-4" aria-hidden="true" />
                            <span>{requestForm.processing ? 'Submitting…' : 'Submit Request'}</span>
                        </button>
                    </div>
                </form>
            </ModalDialog>

            {/* MODAL 2: Approve Request */}
            <ModalDialog
                open={Boolean(approveTarget)}
                onClose={() => setApproveTarget(null)}
                title="Approve Website Access Request"
                description={
                    approveTarget
                        ? `Grant ${approveTarget.user?.name} one-click WordPress access to ${approveTarget.website?.name}.`
                        : ''
                }
            >
                <form onSubmit={submitApprove} className="space-y-4">
                    {approveTarget && (
                        <div className="rounded-xl bg-slate-50 px-3.5 py-2.5 text-xs text-slate-600">
                            <strong className="text-slate-800">Employee&apos;s Reason:</strong> {approveTarget.reason}
                        </div>
                    )}

                    <WordPressUserPicker
                        idPrefix="ar-app-wp"
                        label="Granted WordPress Account & Role *"
                        users={approveTarget?.website?.wp_users || []}
                        defaultUserId={approveTarget?.website?.default_wp_user_id}
                        selectedUserId={approveForm.data.approved_wp_user_id}
                        selectedRole={approveForm.data.approved_wp_role}
                        wpRoles={wpRoles}
                        allowCreateRole
                        autoCreateWpUser={approveForm.data.auto_create_wp_user}
                        onToggleAutoCreate={(next) => {
                            if (next) {
                                approveForm.setData((prev) => ({
                                    ...prev,
                                    auto_create_wp_user: true,
                                    approved_wp_user_id: '',
                                    use_default_wp_user: false,
                                    approved_wp_role: prev.approved_wp_role || 'editor',
                                }));
                            } else {
                                const defId = approveTarget?.website?.default_wp_user_id ? String(approveTarget.website.default_wp_user_id) : '';
                                approveForm.setData((prev) => ({
                                    ...prev,
                                    auto_create_wp_user: false,
                                    approved_wp_user_id: defId,
                                    use_default_wp_user: Boolean(defId),
                                }));
                            }
                        }}
                        onSelectUser={(wpUser) => {
                            if (!wpUser) {
                                approveForm.setData((prev) => ({ ...prev, approved_wp_user_id: '', use_default_wp_user: false, auto_create_wp_user: false }));
                                return;
                            }
                            approveForm.setData((prev) => ({
                                ...prev,
                                approved_wp_user_id: String(wpUser.id),
                                approved_wp_role: wpRoles[wpUser.wp_role] ? wpUser.wp_role : prev.approved_wp_role,
                                use_default_wp_user: Number(wpUser.id) === Number(approveTarget?.website?.default_wp_user_id),
                                auto_create_wp_user: false,
                            }));
                        }}
                        onSelectRoleFallback={(role) => approveForm.setData((prev) => ({ ...prev, approved_wp_role: role, approved_wp_user_id: '', use_default_wp_user: false }))}
                    />

                    <div className="space-y-1.5">
                        <label htmlFor="app-exp" className="block text-sm font-semibold text-slate-800">
                            Access Expiry (Optional)
                        </label>
                        <input
                            id="app-exp"
                            type="datetime-local"
                            value={approveForm.data.expires_at}
                            onChange={(e) => approveForm.setData('expires_at', e.target.value)}
                            className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3 text-sm"
                        />
                    </div>

                    <div className="space-y-1.5">
                        <label htmlFor="app-notes" className="block text-sm font-semibold text-slate-800">
                            Approval Notes (Optional)
                        </label>
                        <input
                            id="app-notes"
                            type="text"
                            value={approveForm.data.review_notes}
                            onChange={(e) => approveForm.setData('review_notes', e.target.value)}
                            placeholder="e.g. Approved for 48 hours"
                            className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5 text-sm"
                        />
                    </div>

                    <div className="flex justify-end gap-3 border-t border-slate-200 pt-4">
                        <button
                            type="button"
                            onClick={() => setApproveTarget(null)}
                            className="min-h-[42px] rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={approveForm.processing}
                            className="inline-flex min-h-[42px] items-center gap-2 rounded-xl bg-emerald-600 px-5 text-sm font-semibold text-white hover:bg-emerald-700"
                        >
                            <CheckCircle2 className="h-4 w-4" aria-hidden="true" />
                            <span>{approveForm.processing ? 'Approving…' : 'Approve & Grant Access'}</span>
                        </button>
                    </div>
                </form>
            </ModalDialog>

            {/* MODAL 3: Reject Request */}
            <ModalDialog
                open={Boolean(rejectTarget)}
                onClose={() => setRejectTarget(null)}
                title="Reject Access Request"
                description={
                    rejectTarget
                        ? `Decline ${rejectTarget.user?.name}'s request for ${rejectTarget.website?.name}.`
                        : ''
                }
                maxWidth="max-w-md"
            >
                <form onSubmit={submitReject} className="space-y-4">
                    <div className="space-y-1.5">
                        <label htmlFor="rej-notes" className="block text-sm font-semibold text-slate-800">
                            Reason for Rejection (Optional)
                        </label>
                        <textarea
                            id="rej-notes"
                            rows={3}
                            autoFocus
                            value={rejectForm.data.review_notes}
                            onChange={(e) => rejectForm.setData('review_notes', e.target.value)}
                            placeholder="Provide context for the employee…"
                            className="w-full rounded-lg border border-slate-300 p-3 text-sm"
                        />
                    </div>

                    <div className="flex justify-end gap-3 border-t border-slate-200 pt-4">
                        <button
                            type="button"
                            onClick={() => setRejectTarget(null)}
                            className="min-h-[42px] rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={rejectForm.processing}
                            className="inline-flex min-h-[42px] items-center gap-2 rounded-xl bg-rose-600 px-5 text-sm font-semibold text-white hover:bg-rose-700"
                        >
                            <XCircle className="h-4 w-4" aria-hidden="true" />
                            <span>Reject Request</span>
                        </button>
                    </div>
                </form>
            </ModalDialog>
        </AppLayout>
    );
}
