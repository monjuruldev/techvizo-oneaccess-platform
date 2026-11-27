import { useMemo, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Clock, KeyRound, Plus, Search, ShieldOff } from 'lucide-react';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import ModalDialog from '@/Components/ModalDialog';
import Pagination from '@/Components/Pagination';
import ResponsiveTable from '@/Components/ResponsiveTable';
import StatusBadge from '@/Components/StatusBadge';
import WordPressUserPicker from '@/Components/WordPressUserPicker';
import useLiveFilter from '@/hooks/useLiveFilter';

export default function PermissionsIndex({ permissions, websites, projects, employees, branches = [], wpRoles, filters = {} }) {
    const { alerts } = usePage().props;
    const [showGrant, setShowGrant] = useState(false);
    const [siteSearch, setSiteSearch] = useState('');

    const { values: f, isFiltering, updateInstant, reset, dispatch } = useLiveFilter('/permissions', {
        branch_id: filters.branch_id || '',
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
        wp_user_id: '',
        use_default_wp_user: true,
        expires_at: '',
        notes: '',
    });

    const filteredSites = useMemo(() => {
        const q = siteSearch.trim().toLowerCase();
        if (!q) return websites;
        return websites.filter(
            (w) => String(w.name || '').toLowerCase().includes(q) || String(w.url || '').toLowerCase().includes(q)
        );
    }, [websites, siteSearch]);

    const selectedSingleSite = useMemo(() => {
        if (form.data.website_ids.length !== 1 || form.data.project_id) return null;
        return websites.find((w) => Number(w.id) === Number(form.data.website_ids[0])) || null;
    }, [form.data.website_ids, form.data.project_id, websites]);

    const toggleSite = (id) => {
        const has = form.data.website_ids.includes(id);
        const nextIds = has ? form.data.website_ids.filter((x) => x !== id) : [...form.data.website_ids, id];

        if (nextIds.length === 1 && !form.data.project_id) {
            const site = websites.find((w) => Number(w.id) === Number(nextIds[0]));
            form.setData((prev) => ({
                ...prev,
                website_ids: nextIds,
                wp_user_id: site?.default_wp_user_id ? String(site.default_wp_user_id) : '',
                wp_role: site?.default_wp_role && wpRoles[site.default_wp_role] ? site.default_wp_role : prev.wp_role,
                use_default_wp_user: true,
            }));
        } else {
            form.setData((prev) => ({
                ...prev,
                website_ids: nextIds,
                wp_user_id: '',
            }));
        }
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
                    {branches.length > 0 && (
                        <div className="w-44 space-y-1">
                            <label htmlFor="pf-branch" className="block text-xs font-semibold text-slate-600">Branch</label>
                            <select id="pf-branch" value={f.branch_id} onChange={(e) => updateInstant({ branch_id: e.target.value })} className="min-h-[42px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm">
                                <option value="">All Branches</option>
                                <option value="hq">HQ / Server</option>
                                {branches.map((b) => <option key={b.id} value={String(b.id)}>{b.name}</option>)}
                            </select>
                        </div>
                    )}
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
                    {(f.branch_id || f.user_id || f.website_id || f.wp_role || f.status !== 'active') && (
                        <button
                            type="button"
                            onClick={() => reset({ branch_id: '', website_id: '', user_id: '', wp_role: '', status: 'active' })}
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
                            <div className="flex flex-wrap items-center gap-1.5">
                                <span className="rounded-md bg-sky-50 px-2 py-0.5 font-mono text-xs font-semibold text-sky-800">{perm.wp_role}</span>
                                {perm.wp_user_login && (
                                    <span className="rounded-md bg-zinc-100 px-2 py-0.5 font-mono text-[11px] text-zinc-700">@{perm.wp_user_login}</span>
                                )}
                            </div>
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
                description="Grant an employee one-click login access mapped to an existing WordPress user (with role) instead of creating new users."
            >
                <form onSubmit={submitGrant} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <label htmlFor="pg-user" className="block text-sm font-semibold text-slate-800">Employee *</label>
                            <select id="pg-user" required autoFocus value={form.data.user_id} onChange={(e) => form.setData('user_id', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3">
                                <option value="">Select active employee…</option>
                                {employees.map((e) => <option key={e.id} value={e.id}>{e.name} ({e.email})</option>)}
                            </select>
                            {form.errors.user_id && <p role="alert" className="text-xs text-rose-600">{form.errors.user_id}</p>}
                        </div>
                        <div className="min-w-0 space-y-1.5">
                            <label htmlFor="pg-proj" className="block text-sm font-semibold text-slate-800">Or Assign Entire Project</label>
                            <select id="pg-proj" value={form.data.project_id} onChange={(e) => form.setData('project_id', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3">
                                <option value="">None (pick sites below)</option>
                                {projects.map((p) => <option key={p.id} value={p.id}>{p.name} ({p.client_name})</option>)}
                            </select>
                        </div>
                    </div>

                    <fieldset className="space-y-2 rounded-xl border border-slate-200 p-3">
                        <legend className="px-1 text-xs font-semibold text-slate-600 uppercase">Select Client Websites</legend>
                        <div className="relative">
                            <Search className="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                            <input
                                type="search"
                                value={siteSearch}
                                onChange={(e) => setSiteSearch(e.target.value)}
                                placeholder="Search client websites…"
                                className="min-h-[36px] w-full rounded-lg border border-slate-200 bg-white pr-3 pl-8 text-xs"
                            />
                        </div>
                        <div className="max-h-44 space-y-1.5 overflow-y-auto pt-1">
                            {filteredSites.map((w) => (
                                <label key={w.id} className="flex items-center justify-between gap-2 rounded-lg p-1.5 text-sm hover:bg-slate-50">
                                    <span className="flex min-w-0 items-center gap-2.5">
                                        <input
                                            type="checkbox"
                                            checked={form.data.website_ids.includes(w.id)}
                                            onChange={() => toggleSite(w.id)}
                                            className="h-4 w-4 accent-zinc-900"
                                        />
                                        <span className="truncate font-medium text-slate-900">{w.name}</span>
                                        <span className="truncate text-xs text-slate-500">({w.url})</span>
                                    </span>
                                    {w.default_wp_user_login && (
                                        <span className="shrink-0 rounded bg-emerald-50 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-emerald-700">
                                            @{w.default_wp_user_login} ({w.default_wp_role || 'admin'})
                                        </span>
                                    )}
                                </label>
                            ))}
                        </div>
                    </fieldset>

                    {selectedSingleSite ? (
                        <WordPressUserPicker
                            idPrefix="pg-wp"
                            users={selectedSingleSite.wp_users || []}
                            defaultUserId={selectedSingleSite.default_wp_user_id}
                            selectedUserId={form.data.wp_user_id}
                            selectedRole={form.data.wp_role}
                            wpRoles={wpRoles}
                            onSelectUser={(wpUser) => {
                                if (!wpUser) {
                                    form.setData((prev) => ({ ...prev, wp_user_id: '', use_default_wp_user: false }));
                                    return;
                                }
                                form.setData((prev) => ({
                                    ...prev,
                                    wp_user_id: String(wpUser.id),
                                    wp_role: wpRoles[wpUser.wp_role] ? wpUser.wp_role : prev.wp_role,
                                    use_default_wp_user: Number(wpUser.id) === Number(selectedSingleSite.default_wp_user_id),
                                }));
                            }}
                            onSelectRoleFallback={(role) => form.setData((prev) => ({ ...prev, wp_role: role, wp_user_id: '', use_default_wp_user: false }))}
                        />
                    ) : (
                        <div className="space-y-3">
                            <div className="space-y-1.5">
                                <label htmlFor="pg-role" className="block text-sm font-semibold text-slate-800">Fallback WordPress Role *</label>
                                <select id="pg-role" value={form.data.wp_role} onChange={(e) => form.setData('wp_role', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3">
                                    {Object.entries(wpRoles).map(([val, label]) => <option key={val} value={val}>{label}</option>)}
                                </select>
                            </div>
                            <label className="flex items-center gap-2 rounded-xl border border-zinc-200 bg-zinc-50 px-3.5 py-2.5 text-xs font-medium text-zinc-700">
                                <input
                                    type="checkbox"
                                    checked={form.data.use_default_wp_user}
                                    onChange={(e) => form.setData('use_default_wp_user', e.target.checked)}
                                />
                                <span>Automatically bind each selected website&apos;s Default Connected WP User (when configured)</span>
                            </label>
                        </div>
                    )}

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
                        <button type="submit" disabled={form.processing} className="inline-flex min-h-[42px] items-center gap-2 rounded-xl bg-zinc-950 px-5 text-sm font-semibold text-white hover:bg-zinc-800">
                            <KeyRound className="h-4 w-4" aria-hidden="true" />
                            <span>Save Permissions</span>
                        </button>
                    </div>
                </form>
            </ModalDialog>
        </AppLayout>
    );
}
