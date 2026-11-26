import { useMemo, useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { CheckCircle2, Clock, Globe, KeyRound, Loader2, Search, Send, ShieldCheck, XCircle } from 'lucide-react';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import ClientPaginationBar, { useClientPagination } from '@/Components/ClientPagination';
import ModalDialog from '@/Components/ModalDialog';
import Pagination from '@/Components/Pagination';
import ResponsiveTable from '@/Components/ResponsiveTable';
import StatusBadge from '@/Components/StatusBadge';
import useLiveFilter from '@/hooks/useLiveFilter';

export default function AccessRequestsIndex({
    canReview,
    canRequest,
    incomingRequests,
    pendingIncomingCount,
    requestableWebsites,
    myRequests,
    wpRoles,
    filters,
}) {
    const [activeSection, setActiveSection] = useState(canReview ? 'review' : 'request');
    const [catalogSearch, setCatalogSearch] = useState('');

    const { values: qf, isFiltering, updateInstant, updateDebounced, reset, dispatch } = useLiveFilter('/access-requests', {
        status: filters.status || 'pending',
        search: filters.search || '',
    });

    // Modals
    const [requestSite, setRequestSite] = useState(null);
    const [approveTarget, setApproveTarget] = useState(null);
    const [rejectTarget, setRejectTarget] = useState(null);

    const requestForm = useForm({
        website_id: '',
        requested_wp_role: 'editor',
        requested_expires_at: '',
        reason: '',
    });

    const approveForm = useForm({
        approved_wp_role: 'editor',
        expires_at: '',
        review_notes: '',
    });

    const rejectForm = useForm({
        review_notes: '',
    });

    const filteredCatalog = useMemo(() => {
        const q = catalogSearch.trim().toLowerCase();
        if (!q) return requestableWebsites;
        return requestableWebsites.filter(
            (w) =>
                String(w.name || '').toLowerCase().includes(q) ||
                String(w.url || '').toLowerCase().includes(q) ||
                String(w.project?.name || '').toLowerCase().includes(q)
        );
    }, [requestableWebsites, catalogSearch]);

    const catalogPage = useClientPagination(filteredCatalog, 9);
    const myRequestRows = myRequests?.data || [];

    const openRequestModal = (site) => {
        requestForm.clearErrors();
        requestForm.setData({
            website_id: site.id,
            requested_wp_role: 'editor',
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
        approveForm.setData({
            approved_wp_role: req.requested_wp_role || 'editor',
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
                            className="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs"
                        >
                            <div className="min-w-[220px] flex-1 space-y-1">
                                <label htmlFor="ar-search" className="block text-xs font-semibold text-slate-600">
                                    Search Employee, Website, or Reason
                                </label>
                                <div className="relative">
                                    {isFiltering ? (
                                        <Loader2 className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 animate-spin text-sky-600" aria-hidden="true" />
                                    ) : (
                                        <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                                    )}
                                    <input
                                        id="ar-search"
                                        type="search"
                                        value={qf.search}
                                        onChange={(e) => updateDebounced({ search: e.target.value })}
                                        placeholder="Live filter access requests…"
                                        className="min-h-[40px] w-full rounded-lg border border-slate-300 pr-3 pl-9 text-sm"
                                    />
                                </div>
                            </div>

                            <div className="w-44 space-y-1">
                                <label htmlFor="ar-status" className="block text-xs font-semibold text-slate-600">
                                    Status
                                </label>
                                <select
                                    id="ar-status"
                                    value={qf.status}
                                    onChange={(e) => updateInstant({ status: e.target.value })}
                                    className="min-h-[40px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm"
                                >
                                    <option value="pending">Pending ({pendingIncomingCount})</option>
                                    <option value="approved">Approved</option>
                                    <option value="rejected">Rejected</option>
                                    <option value="cancelled">Cancelled</option>
                                    <option value="all">All Requests</option>
                                </select>
                            </div>

                            {(qf.search || qf.status !== 'pending') && (
                                <button
                                    type="button"
                                    onClick={() => reset({ status: 'pending', search: '' })}
                                    className="min-h-[40px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                                >
                                    Reset
                                </button>
                            )}
                        </form>
                    </search>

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
                                    <span className="rounded-md bg-sky-50 px-2 py-0.5 font-mono text-xs font-semibold text-sky-800">
                                        {req.approved_wp_role || req.requested_wp_role}
                                    </span>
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
                                        <div className="flex items-center justify-end gap-1.5">
                                            <button
                                                type="button"
                                                onClick={() => openApproveModal(req)}
                                                className="inline-flex min-h-[34px] items-center gap-1 rounded-lg bg-emerald-600 px-3 text-xs font-semibold text-white hover:bg-emerald-700"
                                            >
                                                <CheckCircle2 className="h-3.5 w-3.5" aria-hidden="true" />
                                                <span>Approve</span>
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => openRejectModal(req)}
                                                className="inline-flex min-h-[34px] items-center gap-1 rounded-lg border border-rose-300 bg-rose-50 px-3 text-xs font-semibold text-rose-700 hover:bg-rose-100"
                                            >
                                                <XCircle className="h-3.5 w-3.5" aria-hidden="true" />
                                                <span>Reject</span>
                                            </button>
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
                    {/* Available Websites to Request */}
                    <section aria-label="Websites available for access request" className="space-y-3">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 className="text-base font-bold text-slate-900">Request Access to a Website</h2>
                                <p className="text-xs text-slate-500">
                                    Select any client website you don&apos;t yet have access to and submit a role request for approval.
                                </p>
                            </div>
                            <div className="relative w-full sm:w-72">
                                <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                                <input
                                    type="search"
                                    value={catalogSearch}
                                    onChange={(e) => setCatalogSearch(e.target.value)}
                                    placeholder="Search websites…"
                                    aria-label="Search websites available for access request"
                                    className="min-h-[38px] w-full rounded-xl border border-slate-200 bg-white pr-3 pl-9 text-sm shadow-2xs"
                                />
                            </div>
                        </div>

                        {catalogPage.pagedItems.length === 0 ? (
                            <div className="rounded-2xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500">
                                {requestableWebsites.length === 0
                                    ? 'You already have access to all active client websites.'
                                    : 'No websites match your search.'}
                            </div>
                        ) : (
                            <>
                            <div className="grid gap-3.5 sm:grid-cols-2 lg:grid-cols-3">
                                {catalogPage.pagedItems.map((site) => (
                                    <div
                                        key={site.id}
                                        className="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs transition hover:border-slate-300"
                                    >
                                        <div>
                                            <div className="flex items-start justify-between gap-2">
                                                <div className="flex items-center gap-2.5">
                                                    <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-600">
                                                        <Globe className="h-4 w-4" aria-hidden="true" />
                                                    </span>
                                                    <div className="min-w-0">
                                                        <p className="truncate text-sm font-semibold text-slate-900">{site.name}</p>
                                                        <p className="truncate text-xs text-slate-500">{site.url}</p>
                                                    </div>
                                                </div>
                                            </div>
                                            <div className="mt-3 flex flex-wrap items-center gap-1.5 text-[11px]">
                                                <span className="rounded-md bg-slate-100 px-2 py-0.5 font-medium text-slate-600 capitalize">
                                                    {site.platform_type}
                                                </span>
                                                <span className="rounded-md bg-slate-100 px-2 py-0.5 font-medium text-slate-600 capitalize">
                                                    {site.environment}
                                                </span>
                                                {site.project && (
                                                    <span className="truncate rounded-md bg-sky-50 px-2 py-0.5 font-medium text-sky-800">
                                                        {site.project.name}
                                                    </span>
                                                )}
                                            </div>
                                        </div>

                                        <div className="mt-4 border-t border-slate-100 pt-3">
                                            {site.has_pending_request ? (
                                                <span className="inline-flex min-h-[36px] w-full items-center justify-center gap-1.5 rounded-xl border border-amber-200 bg-amber-50 px-3 text-xs font-semibold text-amber-800">
                                                    <Clock className="h-3.5 w-3.5" aria-hidden="true" />
                                                    <span>Request Pending Approval</span>
                                                </span>
                                            ) : (
                                                <button
                                                    type="button"
                                                    onClick={() => openRequestModal(site)}
                                                    className="inline-flex min-h-[36px] w-full items-center justify-center gap-1.5 rounded-xl bg-slate-900 px-3 text-xs font-semibold text-white transition hover:bg-sky-600"
                                                >
                                                    <Send className="h-3.5 w-3.5" aria-hidden="true" />
                                                    <span>Request Access</span>
                                                </button>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                            <ClientPaginationBar
                                page={catalogPage.page}
                                totalPages={catalogPage.totalPages}
                                total={catalogPage.total}
                                from={catalogPage.from}
                                to={catalogPage.to}
                                onPageChange={catalogPage.setPage}
                            />
                            </>
                        )}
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
                                        <span className="rounded-md bg-sky-50 px-2 py-0.5 font-mono text-xs font-semibold text-sky-800">
                                            {req.approved_wp_role || req.requested_wp_role}
                                        </span>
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
                                            <button
                                                type="button"
                                                onClick={() => router.post(`/access-requests/${req.id}/cancel`)}
                                                className="inline-flex min-h-[32px] items-center rounded-lg border border-slate-300 bg-white px-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                                            >
                                                Cancel
                                            </button>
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
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <label htmlFor="req-role" className="block text-sm font-semibold text-slate-800">
                                Requested WordPress Role <span className="text-rose-600">*</span>
                            </label>
                            <select
                                id="req-role"
                                required
                                autoFocus
                                value={requestForm.data.requested_wp_role}
                                onChange={(e) => requestForm.setData('requested_wp_role', e.target.value)}
                                className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm"
                            >
                                {Object.entries(wpRoles).map(([val, label]) => (
                                    <option key={val} value={val}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                            {requestForm.errors.requested_wp_role && (
                                <p role="alert" className="text-xs text-rose-600">{requestForm.errors.requested_wp_role}</p>
                            )}
                        </div>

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

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <label htmlFor="app-role" className="block text-sm font-semibold text-slate-800">
                                Granted WP Role <span className="text-rose-600">*</span>
                            </label>
                            <select
                                id="app-role"
                                required
                                autoFocus
                                value={approveForm.data.approved_wp_role}
                                onChange={(e) => approveForm.setData('approved_wp_role', e.target.value)}
                                className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm"
                            >
                                {Object.entries(wpRoles).map(([val, label]) => (
                                    <option key={val} value={val}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                        </div>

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
