import { useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Clock, KeyRound, Plus, ShieldOff } from 'lucide-react';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import ModalDialog from '@/Components/ModalDialog';
import Pagination from '@/Components/Pagination';
import ResponsiveTable from '@/Components/ResponsiveTable';
import StatusBadge from '@/Components/StatusBadge';
import useLiveFilter from '@/hooks/useLiveFilter';

export default function PermissionsIndex({ permissions, websites, projects, employees, wpRoles, filters }) {
    const { alerts } = usePage().props;
    const [showGrant, setShowGrant] = useState(false);

    const { values: f, isFiltering, updateInstant, reset, dispatch } = useLiveFilter('/permissions', {
        website_id: filters.website_id || '',
        user_id: filters.user_id || '',
        wp_role: filters.wp_role || '',
        status: filters.status || 'active',
    });

    const form = useForm({
        user_id: '',
        website_ids: [],
        project_id: '',
        wp_role: 'administrator',
        expires_at: '',
        notes: '',
    });

    const toggleSite = (id) => {
        const has = form.data.website_ids.includes(id);
        form.setData('website_ids', has ? form.data.website_ids.filter((x) => x !== id) : [...form.data.website_ids, id]);
    };

    const applyFilters = (e) => {
        e.preventDefault();
        dispatch(f);
    };

    const submitGrant = (e) => {
        e.preventDefault();
        form.post('/permissions', {
            onSuccess: () => {
                form.reset();
                setShowGrant(false);
            },
        });
    };

    return (
        <AppLayout
            title="Website Access Permissions"
            subtitle="Assign employees to specific client websites or projects with granular WordPress role enforcement."
            actions={
                <button
                    type="button"
                    onClick={() => setShowGrant(true)}
                    className="inline-flex min-h-[42px] items-center gap-2 rounded-xl bg-slate-900 px-4 text-sm font-semibold text-white hover:bg-sky-600"
                >
                    <Plus className="h-4 w-4" aria-hidden="true" />
                    <span>Assign Website Access</span>
                </button>
            }
        >
            <Head title="Website Access Permissions" />

            {alerts?.pending_access_requests > 0 && (
                <div role="status" className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-200 bg-amber-50/90 px-5 py-3.5 text-sm text-amber-950">
                    <div className="flex items-center gap-2.5">
                        <Clock className="h-4.5 w-4.5 shrink-0 text-amber-600" aria-hidden="true" />
                        <span>
                            <strong>{alerts.pending_access_requests} pending website access request(s)</strong> awaiting approval.
                        </span>
                    </div>
                    <Link
                        href="/access-requests"
                        className="inline-flex min-h-[34px] items-center rounded-lg bg-amber-600 px-3.5 text-xs font-semibold text-white hover:bg-amber-700"
                    >
                        Review Requests &rarr;
                    </Link>
                </div>
            )}

            <search>
                <form onSubmit={applyFilters} method="GET" action="/permissions" className="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs">
                    <div className="min-w-[180px] flex-1 space-y-1">
                        <label htmlFor="pf-emp" className="block text-xs font-semibold text-slate-600">Employee</label>
                        <select id="pf-emp" value={f.user_id} onChange={(e) => updateInstant({ user_id: e.target.value })} className="min-h-[42px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm">
                            <option value="">All Employees</option>
                            {employees.map((e) => <option key={e.id} value={String(e.id)}>{e.name}</option>)}
                        </select>
                    </div>
                    <div className="min-w-[180px] flex-1 space-y-1">
                        <label htmlFor="pf-site" className="block text-xs font-semibold text-slate-600">Website</label>
                        <select id="pf-site" value={f.website_id} onChange={(e) => updateInstant({ website_id: e.target.value })} className="min-h-[42px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm">
                            <option value="">All Websites</option>
                            {websites.map((w) => <option key={w.id} value={String(w.id)}>{w.name}</option>)}
                        </select>
                    </div>
                    <div className="w-44 space-y-1">
                        <label htmlFor="pf-role" className="block text-xs font-semibold text-slate-600">WP Role</label>
                        <select id="pf-role" value={f.wp_role} onChange={(e) => updateInstant({ wp_role: e.target.value })} className="min-h-[42px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm">
                            <option value="">All Roles</option>
                            {Object.entries(wpRoles).map(([val, label]) => <option key={val} value={val}>{label}</option>)}
                        </select>
                    </div>
                    <div className="w-36 space-y-1">
                        <label htmlFor="pf-status" className="block text-xs font-semibold text-slate-600">Status</label>
                        <select id="pf-status" value={f.status} onChange={(e) => updateInstant({ status: e.target.value })} className="min-h-[42px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm">
                            <option value="active">Active</option>
                            <option value="revoked">Revoked</option>
                            <option value="all">All</option>
                        </select>
                    </div>
                    {(f.user_id || f.website_id || f.wp_role || f.status !== 'active') && (
                        <button
                            type="button"
                            onClick={() => reset({ website_id: '', user_id: '', wp_role: '', status: 'active' })}
                            className="min-h-[42px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            Reset
                        </button>
                    )}
                </form>
            </search>

            <div className={`transition-opacity ${isFiltering ? 'opacity-60' : 'opacity-100'}`}>
            <ResponsiveTable
                caption="Website access permissions"
                headers={['Employee', 'Client Website', 'WP Role', 'Status', 'Expiry', 'Granted By', 'Actions']}
                isEmpty={permissions.data.length === 0}
                emptyText="No website access permissions found."
            >
                {permissions.data.map((perm) => (
                    <tr key={perm.id} className="hover:bg-slate-50/80">
                        <th scope="row" className="px-4 py-3 text-left font-medium text-slate-900">
                            <div>{perm.user?.name || '—'}</div>
                            <div className="text-xs font-normal text-slate-500">{perm.user?.email}</div>
                        </th>
                        <td data-label="Website" className="px-4 py-3 text-xs">
                            <Link href={`/websites/${perm.website?.id}`} className="font-semibold text-slate-900 hover:text-sky-700">
                                {perm.website?.name}
                            </Link>
                            <div className="text-slate-500">{perm.website?.project_name || perm.website?.url}</div>
                        </td>
                        <td data-label="WP Role" className="px-4 py-3">
                            <span className="rounded-md bg-sky-50 px-2 py-0.5 font-mono text-xs font-semibold text-sky-800">{perm.wp_role}</span>
                        </td>
                        <td data-label="Status" className="px-4 py-3"><StatusBadge status={perm.is_active ? 'active' : 'revoked'} /></td>
                        <td data-label="Expiry" className="px-4 py-3 text-xs text-slate-500">{perm.expires_at ? formatDateTime(perm.expires_at) : 'No expiry'}</td>
                        <td data-label="Granted By" className="px-4 py-3 text-xs text-slate-600">{perm.granted_by || '—'}</td>
                        <td data-label="Actions" className="px-4 py-3 text-right">
                            {perm.is_active && (
                                <button
                                    type="button"
                                    onClick={() => router.post(`/permissions/${perm.id}/revoke`)}
                                    className="inline-flex min-h-[34px] items-center gap-1 rounded-lg border border-rose-300 bg-rose-50 px-2.5 text-xs font-semibold text-rose-700 hover:bg-rose-100"
                                >
                                    <ShieldOff className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>Revoke</span>
                                </button>
                            )}
                        </td>
                    </tr>
                ))}
            </ResponsiveTable>
            </div>

            <Pagination paginator={permissions} />

            <ModalDialog
                open={showGrant}
                onClose={() => setShowGrant(false)}
                title="Assign Website Access Permissions"
                description="Grant an employee one-click login access to one or more client websites with a defined WordPress role."
            >
                <form onSubmit={submitGrant} className="space-y-4">
                    <div className="space-y-1.5">
                        <label htmlFor="pg-user" className="block text-sm font-semibold text-slate-800">Employee *</label>
                        <select id="pg-user" required autoFocus value={form.data.user_id} onChange={(e) => form.setData('user_id', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3">
                            <option value="">Select active employee…</option>
                            {employees.map((e) => <option key={e.id} value={e.id}>{e.name} ({e.email})</option>)}
                        </select>
                        {form.errors.user_id && <p role="alert" className="text-xs text-rose-600">{form.errors.user_id}</p>}
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <label htmlFor="pg-role" className="block text-sm font-semibold text-slate-800">Permitted WP Role *</label>
                            <select id="pg-role" value={form.data.wp_role} onChange={(e) => form.setData('wp_role', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3">
                                {Object.entries(wpRoles).map(([val, label]) => <option key={val} value={val}>{label}</option>)}
                            </select>
                        </div>
                        <div className="space-y-1.5">
                            <label htmlFor="pg-proj" className="block text-sm font-semibold text-slate-800">Assign All Websites in Project</label>
                            <select id="pg-proj" value={form.data.project_id} onChange={(e) => form.setData('project_id', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3">
                                <option value="">None (pick individual sites below)</option>
                                {projects.map((p) => <option key={p.id} value={p.id}>{p.name} ({p.client_name})</option>)}
                            </select>
                        </div>
                    </div>

                    <fieldset className="space-y-2 rounded-xl border border-slate-200 p-3">
                        <legend className="px-1 text-xs font-semibold text-slate-600 uppercase">Select Client Websites</legend>
                        <div className="max-h-48 space-y-1.5 overflow-y-auto">
                            {websites.map((w) => (
                                <label key={w.id} className="flex items-center gap-2.5 rounded-lg p-1.5 text-sm hover:bg-slate-50">
                                    <input
                                        type="checkbox"
                                        checked={form.data.website_ids.includes(w.id)}
                                        onChange={() => toggleSite(w.id)}
                                        className="h-4 w-4 accent-sky-600"
                                    />
                                    <span className="font-medium text-slate-900">{w.name}</span>
                                    <span className="text-xs text-slate-500">({w.url})</span>
                                </label>
                            ))}
                        </div>
                    </fieldset>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <label htmlFor="pg-exp" className="block text-sm font-semibold text-slate-800">Expiry (Optional)</label>
                            <input id="pg-exp" type="datetime-local" value={form.data.expires_at} onChange={(e) => form.setData('expires_at', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3" />
                        </div>
                        <div className="space-y-1.5">
                            <label htmlFor="pg-note" className="block text-sm font-semibold text-slate-800">Justification / Notes</label>
                            <input id="pg-note" type="text" value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3" />
                        </div>
                    </div>

                    <div className="flex justify-end gap-3 border-t border-slate-200 pt-4">
                        <button type="button" onClick={() => setShowGrant(false)} className="min-h-[42px] rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700">Cancel</button>
                        <button type="submit" disabled={form.processing} className="inline-flex min-h-[42px] items-center gap-2 rounded-xl bg-sky-600 px-5 text-sm font-semibold text-white">
                            <KeyRound className="h-4 w-4" aria-hidden="true" />
                            <span>Save Permissions</span>
                        </button>
                    </div>
                </form>
            </ModalDialog>
        </AppLayout>
    );
}
