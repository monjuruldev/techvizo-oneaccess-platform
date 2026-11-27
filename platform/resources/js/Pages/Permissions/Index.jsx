import { useMemo, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Clock, KeyRound, Loader2, Plus, Search, ShieldOff, Sparkles, Upload } from 'lucide-react';
import ActionIconButton from '@/Components/ActionIconButton';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import { buildBranchFilterOptions } from '@/Components/BranchBadge';
import { buildCompanyFilterOptions } from '@/Components/CompanyBadge';
import CsvImportModal from '@/Components/CsvImportModal';
import FilterDrawer, { FilterToggleButton } from '@/Components/FilterDrawer';
import ModalDialog from '@/Components/ModalDialog';
import Pagination from '@/Components/Pagination';
import ResponsiveTable from '@/Components/ResponsiveTable';
import SearchableSelect from '@/Components/SearchableSelect';
import StatusBadge from '@/Components/StatusBadge';
import WordPressUserPicker from '@/Components/WordPressUserPicker';
import useLiveFilter from '@/hooks/useLiveFilter';

export default function PermissionsIndex({
    permissions,
    websites,
    allWebsites = null,
    projects,
    allProjects = null,
    employees,
    allEmployees = null,
    companies = [],
    branches = [],
    allBranches = null,
    wpRoles,
    filters = {},
}) {
    const { auth, alerts } = usePage().props;
    const user = auth?.user;
    const [showGrant, setShowGrant] = useState(false);
    const [showCsvImport, setShowCsvImport] = useState(false);
    const [showFilters, setShowFilters] = useState(false);
    const [siteSearch, setSiteSearch] = useState('');
    const [modalCompanyId, setModalCompanyId] = useState('');
    const [modalBranchId, setModalBranchId] = useState('');

    const { values: f, isFiltering, updateInstant, updateDebounced, reset, dispatch } = useLiveFilter('/permissions', {
        search: filters.search || '',
        company_id: filters.company_id || '',
        branch_id: filters.branch_id || '',
        website_id: filters.website_id || '',
        user_id: filters.user_id || '',
        wp_role: filters.wp_role || '',
        status: filters.status || 'active',
    });

    const activeFilterCount = [
        f.company_id,
        f.branch_id,
        f.user_id,
        f.website_id,
        f.wp_role,
        f.status !== 'active' ? f.status : '',
    ].filter(Boolean).length;

    const form = useForm({
        user_id: '',
        website_ids: [],
        project_id: '',
        wp_role: 'administrator',
        wp_user_id: '',
        use_default_wp_user: true,
        auto_create_wp_user: false,
        expires_at: '',
        notes: '',
    });

    const sourceWebsites = allWebsites ?? websites;
    const sourceProjects = allProjects ?? projects;
    const sourceEmployees = allEmployees ?? employees;
    const sourceBranches = allBranches ?? branches;

    const modalBranches = useMemo(() => {
        if (!user?.has_global_company_scope || !modalCompanyId) return sourceBranches;
        if (modalCompanyId === 'hq') return sourceBranches.filter((b) => !b.company_id);
        return sourceBranches.filter((b) => String(b.company_id ?? '') === String(modalCompanyId));
    }, [sourceBranches, user?.has_global_company_scope, modalCompanyId]);

    const modalEmployees = useMemo(() => {
        return sourceEmployees.filter((emp) => {
            if (modalCompanyId === 'hq' && emp.company_id) return false;
            if (modalCompanyId && modalCompanyId !== 'hq' && String(emp.company_id ?? '') !== String(modalCompanyId)) return false;
            if (modalBranchId === 'hq' && emp.branch_id) return false;
            if (modalBranchId && modalBranchId !== 'hq' && String(emp.branch_id ?? '') !== String(modalBranchId)) return false;
            return true;
        });
    }, [sourceEmployees, modalCompanyId, modalBranchId]);

    const selectedEmployee = useMemo(
        () => sourceEmployees.find((e) => String(e.id) === String(form.data.user_id)) || null,
        [sourceEmployees, form.data.user_id]
    );

    const modalProjects = useMemo(() => {
        const effCompany = modalCompanyId || (selectedEmployee?.company_id ? String(selectedEmployee.company_id) : '');
        const effBranch = modalBranchId || (selectedEmployee?.branch_id ? String(selectedEmployee.branch_id) : '');
        return sourceProjects.filter((p) => {
            if (effCompany === 'hq' && p.company_id) return false;
            if (effCompany && effCompany !== 'hq' && String(p.company_id ?? '') !== String(effCompany)) return false;
            if (effBranch === 'hq' && p.branch_id) return false;
            if (effBranch && effBranch !== 'hq' && p.branch_id !== null && p.branch_id !== undefined && String(p.branch_id) !== String(effBranch)) return false;
            return true;
        });
    }, [sourceProjects, modalCompanyId, modalBranchId, selectedEmployee]);

    const scopedModalWebsites = useMemo(() => {
        const effCompany = modalCompanyId || (selectedEmployee?.company_id ? String(selectedEmployee.company_id) : '');
        const effBranch = modalBranchId || (selectedEmployee?.branch_id ? String(selectedEmployee.branch_id) : '');
        return sourceWebsites.filter((w) => {
            if (effCompany === 'hq' && w.company_id) return false;
            if (effCompany && effCompany !== 'hq' && String(w.company_id ?? '') !== String(effCompany)) return false;
            if (effBranch === 'hq' && w.branch_id) return false;
            if (effBranch && effBranch !== 'hq' && w.branch_id !== null && w.branch_id !== undefined && String(w.branch_id) !== String(effBranch)) return false;
            return true;
        });
    }, [sourceWebsites, modalCompanyId, modalBranchId, selectedEmployee]);

    const filteredSites = useMemo(() => {
        const q = siteSearch.trim().toLowerCase();
        if (!q) return scopedModalWebsites;
        return scopedModalWebsites.filter(
            (w) => String(w.name || '').toLowerCase().includes(q) || String(w.url || '').toLowerCase().includes(q)
        );
    }, [scopedModalWebsites, siteSearch]);

    const selectedSingleSite = useMemo(() => {
        if (form.data.website_ids.length !== 1 || form.data.project_id) return null;
        return sourceWebsites.find((w) => Number(w.id) === Number(form.data.website_ids[0])) || null;
    }, [form.data.website_ids, form.data.project_id, sourceWebsites]);

    const openGrantModal = () => {
        setModalCompanyId(f.company_id || '');
        setModalBranchId(f.branch_id || '');
        setSiteSearch('');
        setShowGrant(true);
    };

    const toggleSite = (id) => {
        const has = form.data.website_ids.includes(id);
        const nextIds = has ? form.data.website_ids.filter((x) => x !== id) : [...form.data.website_ids, id];

        if (nextIds.length === 1 && !form.data.project_id) {
            const site = sourceWebsites.find((w) => Number(w.id) === Number(nextIds[0]));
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
                <div className="flex flex-wrap items-center justify-end gap-2">
                    <button
                        type="button"
                        onClick={() => setShowCsvImport(true)}
                        className="inline-flex min-h-[38px] items-center gap-1.5 whitespace-nowrap rounded-xl border border-zinc-200 bg-white px-3.5 text-xs font-semibold text-zinc-700 shadow-2xs transition hover:bg-zinc-50"
                    >
                        <Upload className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>CSV Import</span>
                    </button>
                    <button
                        type="button"
                        onClick={openGrantModal}
                        className="inline-flex min-h-[38px] items-center gap-1.5 whitespace-nowrap rounded-xl bg-zinc-950 px-3.5 text-xs font-semibold text-white shadow-xs transition hover:bg-zinc-800"
                    >
                        <Plus className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Assign Website Access</span>
                    </button>
                </div>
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
                <form onSubmit={applyFilters} method="GET" action="/permissions" className="flex flex-wrap items-center gap-3 rounded-2xl border border-zinc-200/80 bg-white p-3.5 shadow-2xs">
                    <div className="min-w-[210px] flex-1">
                        <label htmlFor="pf-search" className="sr-only">Search Employee, Website, or WP User</label>
                        <div className="relative">
                            {isFiltering ? (
                                <Loader2 className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 animate-spin text-sky-600" aria-hidden="true" />
                            ) : (
                                <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                            )}
                            <input
                                id="pf-search"
                                name="search"
                                type="search"
                                autoCorrect="off"
                                autoCapitalize="none"
                                spellCheck={false}
                                value={f.search}
                                onChange={(e) => updateDebounced({ search: e.target.value })}
                                placeholder="Live search employee, website, or WP user…"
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
                            onClick={() => reset({ search: '', company_id: '', branch_id: '', website_id: '', user_id: '', wp_role: '', status: 'active' })}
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
                title="Filter Permissions"
                activeCount={activeFilterCount}
                isFiltering={isFiltering}
                onReset={() => reset({ search: f.search, company_id: '', branch_id: '', website_id: '', user_id: '', wp_role: '', status: 'active' })}
            >
                {user?.has_global_company_scope && (
                    <div className="space-y-1.5">
                        <label htmlFor="pf-company" className="block text-xs font-semibold text-zinc-700">Company</label>
                        <SearchableSelect
                            id="pf-company"
                            name="company_id"
                            value={f.company_id}
                            onChange={(val) => updateInstant({ company_id: val, branch_id: '', user_id: '', website_id: '' })}
                            options={buildCompanyFilterOptions(companies)}
                            searchPlaceholder="Search company…"
                        />
                    </div>
                )}
                {user?.has_global_branch_scope && (
                    <div className="space-y-1.5">
                        <label htmlFor="pf-branch" className="block text-xs font-semibold text-zinc-700">Branch</label>
                        <SearchableSelect
                            id="pf-branch"
                            name="branch_id"
                            value={f.branch_id}
                            onChange={(val) => updateInstant({ branch_id: val, user_id: '', website_id: '' })}
                            options={buildBranchFilterOptions(branches)}
                            searchPlaceholder="Search branch…"
                        />
                    </div>
                )}
                <div className="space-y-1.5">
                    <label htmlFor="pf-emp" className="block text-xs font-semibold text-zinc-700">Employee / User</label>
                    <SearchableSelect
                        id="pf-emp"
                        name="user_id"
                        value={f.user_id}
                        onChange={(val) => updateInstant({ user_id: val })}
                        options={[
                            { value: '', label: 'All Employees & Users' },
                            ...employees.map((e) => ({ value: String(e.id), label: e.name, sublabel: e.email })),
                        ]}
                        searchPlaceholder="Search employee…"
                    />
                </div>
                <div className="space-y-1.5">
                    <label htmlFor="pf-site" className="block text-xs font-semibold text-zinc-700">Website</label>
                    <SearchableSelect
                        id="pf-site"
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
                    <label htmlFor="pf-role" className="block text-xs font-semibold text-zinc-700">WordPress Role</label>
                    <SearchableSelect
                        id="pf-role"
                        name="wp_role"
                        value={f.wp_role}
                        onChange={(val) => updateInstant({ wp_role: val })}
                        options={[
                            { value: '', label: 'All WP Roles' },
                            ...Object.entries(wpRoles).map(([val, label]) => ({ value: val, label })),
                        ]}
                        searchPlaceholder="Search WP role…"
                    />
                </div>
                <div className="space-y-1.5">
                    <label htmlFor="pf-status" className="block text-xs font-semibold text-zinc-700">Status</label>
                    <SearchableSelect
                        id="pf-status"
                        name="status"
                        value={f.status}
                        onChange={(val) => updateInstant({ status: val })}
                        options={[
                            { value: 'active', label: 'Active' },
                            { value: 'revoked', label: 'Revoked' },
                            { value: 'all', label: 'All' },
                        ]}
                        searchPlaceholder="Search status…"
                    />
                </div>
            </FilterDrawer>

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
                                {perm.auto_create_wp_user && (
                                    <span className="rounded-md bg-emerald-50 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700">
                                        Auto-Provisioned Role
                                    </span>
                                )}
                            </div>
                        </td>
                        <td data-label="Status" className="px-4 py-3"><StatusBadge status={perm.is_active ? 'active' : 'revoked'} /></td>
                        <td data-label="Expiry" className="px-4 py-3 text-xs text-slate-500">{perm.expires_at ? formatDateTime(perm.expires_at) : 'No expiry'}</td>
                        <td data-label="Granted By" className="px-4 py-3 text-xs text-slate-600">{perm.granted_by || '—'}</td>
                        <td data-label="Actions" className="px-4 py-3 text-right">
                            {perm.is_active && (
                                <ActionIconButton
                                    icon={ShieldOff}
                                    label={`Revoke ${perm.user?.name || 'user'} access`}
                                    onClick={() => router.post(`/permissions/${perm.id}/revoke`)}
                                    variant="danger"
                                />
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
                    {(user?.has_global_company_scope || user?.has_global_branch_scope) && (
                        <div className="grid gap-4 sm:grid-cols-2">
                            {user?.has_global_company_scope && (
                                <div className="space-y-1.5">
                                    <label htmlFor="pg-company" className="block text-sm font-semibold text-slate-800">Filter by Company</label>
                                    <SearchableSelect
                                        id="pg-company"
                                        value={modalCompanyId}
                                        onChange={(val) => {
                                            setModalCompanyId(val);
                                            setModalBranchId('');
                                            form.setData((prev) => ({
                                                ...prev,
                                                user_id: '',
                                                project_id: '',
                                                website_ids: [],
                                                wp_user_id: '',
                                            }));
                                        }}
                                        options={buildCompanyFilterOptions(companies)}
                                        searchPlaceholder="Search company…"
                                    />
                                </div>
                            )}
                            {user?.has_global_branch_scope && (
                                <div className="space-y-1.5">
                                    <label htmlFor="pg-branch" className="block text-sm font-semibold text-slate-800">Filter by Branch</label>
                                    <SearchableSelect
                                        id="pg-branch"
                                        value={modalBranchId}
                                        onChange={(val) => {
                                            setModalBranchId(val);
                                            const picked = sourceBranches.find((b) => String(b.id) === String(val));
                                            if (!modalCompanyId && picked?.company_id) {
                                                setModalCompanyId(String(picked.company_id));
                                            }
                                            form.setData((prev) => ({
                                                ...prev,
                                                user_id: '',
                                                project_id: '',
                                                website_ids: [],
                                                wp_user_id: '',
                                            }));
                                        }}
                                        options={buildBranchFilterOptions(modalBranches)}
                                        searchPlaceholder="Search branch…"
                                        emptyText="No branches found for selected company"
                                    />
                                </div>
                            )}
                        </div>
                    )}

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <label htmlFor="pg-user" className="block text-sm font-semibold text-slate-800">Employee / User *</label>
                            <SearchableSelect
                                id="pg-user"
                                name="user_id"
                                value={form.data.user_id}
                                onChange={(val) => {
                                    const picked = sourceEmployees.find((e) => String(e.id) === String(val));
                                    form.setData((prev) => ({
                                        ...prev,
                                        user_id: val,
                                        project_id: '',
                                        website_ids: [],
                                        wp_user_id: '',
                                    }));
                                    if (picked) {
                                        if (!modalCompanyId && picked.company_id) {
                                            setModalCompanyId(String(picked.company_id));
                                        }
                                        if (!modalBranchId && picked.branch_id) {
                                            setModalBranchId(String(picked.branch_id));
                                        }
                                    }
                                }}
                                options={[
                                    { value: '', label: 'Select active user…' },
                                    ...modalEmployees.map((e) => ({ value: String(e.id), label: e.name, sublabel: e.email })),
                                ]}
                                searchPlaceholder="Search employee or user…"
                                emptyText="No users found for selected scope"
                            />
                            {form.errors.user_id && <p role="alert" className="text-xs text-rose-600">{form.errors.user_id}</p>}
                        </div>
                        <div className="min-w-0 space-y-1.5">
                            <label htmlFor="pg-proj" className="block text-sm font-semibold text-slate-800">Or Assign Entire Project</label>
                            <SearchableSelect
                                id="pg-proj"
                                name="project_id"
                                value={form.data.project_id}
                                onChange={(val) => form.setData('project_id', val)}
                                options={[
                                    { value: '', label: 'None (pick sites below)' },
                                    ...modalProjects.map((p) => ({ value: String(p.id), label: p.name, sublabel: p.client_name })),
                                ]}
                                searchPlaceholder="Search project…"
                                emptyText="No projects found for selected scope"
                            />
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
                            {filteredSites.length === 0 && (
                                <p className="py-2 text-center text-xs text-slate-500">
                                    No client websites match the selected Company / Branch scope.
                                </p>
                            )}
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
                            allowCreateRole
                            autoCreateWpUser={form.data.auto_create_wp_user}
                            onToggleAutoCreate={(next) => {
                                if (next) {
                                    form.setData((prev) => ({
                                        ...prev,
                                        auto_create_wp_user: true,
                                        wp_user_id: '',
                                        use_default_wp_user: false,
                                        wp_role: prev.wp_role || 'editor',
                                    }));
                                } else {
                                    form.setData((prev) => ({
                                        ...prev,
                                        auto_create_wp_user: false,
                                        wp_user_id: selectedSingleSite.default_wp_user_id ? String(selectedSingleSite.default_wp_user_id) : '',
                                        use_default_wp_user: Boolean(selectedSingleSite.default_wp_user_id),
                                    }));
                                }
                            }}
                            onSelectUser={(wpUser) => {
                                if (!wpUser) {
                                    form.setData((prev) => ({ ...prev, wp_user_id: '', use_default_wp_user: false, auto_create_wp_user: false }));
                                    return;
                                }
                                form.setData((prev) => ({
                                    ...prev,
                                    wp_user_id: String(wpUser.id),
                                    wp_role: wpRoles[wpUser.wp_role] ? wpUser.wp_role : prev.wp_role,
                                    use_default_wp_user: Number(wpUser.id) === Number(selectedSingleSite.default_wp_user_id),
                                    auto_create_wp_user: false,
                                }));
                            }}
                            onSelectRoleFallback={(role) => form.setData((prev) => ({ ...prev, wp_role: role, wp_user_id: '', use_default_wp_user: false }))}
                        />
                    ) : (
                        <div className="space-y-3">
                            <div className="space-y-1.5">
                                <label htmlFor="pg-role" className="block text-sm font-semibold text-slate-800">WordPress Role *</label>
                                <select id="pg-role" value={form.data.wp_role} onChange={(e) => form.setData('wp_role', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3">
                                    {Object.entries(wpRoles).map(([val, label]) => <option key={val} value={val}>{label}</option>)}
                                </select>
                            </div>
                            <label className={`flex items-start gap-2.5 rounded-xl border px-3.5 py-3 text-xs transition ${
                                form.data.auto_create_wp_user
                                    ? 'border-emerald-300 bg-emerald-50/70 text-emerald-950'
                                    : 'border-zinc-200 bg-zinc-50 text-zinc-700'
                            }`}>
                                <input
                                    type="checkbox"
                                    checked={form.data.auto_create_wp_user}
                                    onChange={(e) => {
                                        const checked = e.target.checked;
                                        form.setData((prev) => ({
                                            ...prev,
                                            auto_create_wp_user: checked,
                                            use_default_wp_user: checked ? false : prev.use_default_wp_user,
                                        }));
                                    }}
                                    className="mt-0.5 accent-emerald-600"
                                />
                                <span>
                                    <span className="inline-flex items-center gap-1 font-semibold">
                                        <Sparkles className="h-3.5 w-3.5 text-emerald-600" aria-hidden="true" />
                                        Create WordPress &ldquo;{wpRoles[form.data.wp_role] || form.data.wp_role}&rdquo; account if missing
                                    </span>
                                    <span className="mt-0.5 block text-[11px] opacity-80">
                                        Even if a project&apos;s website only has an Administrator user, ShieldPass automatically creates a dedicated SSO-only {wpRoles[form.data.wp_role] || form.data.wp_role} user on WordPress.
                                    </span>
                                </span>
                            </label>
                            {!form.data.auto_create_wp_user && (
                                <label className="flex items-center gap-2 rounded-xl border border-zinc-200 bg-zinc-50 px-3.5 py-2.5 text-xs font-medium text-zinc-700">
                                    <input
                                        type="checkbox"
                                        checked={form.data.use_default_wp_user}
                                        onChange={(e) => form.setData('use_default_wp_user', e.target.checked)}
                                    />
                                    <span>Automatically bind each selected website&apos;s Default Connected WP User (when configured)</span>
                                </label>
                            )}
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

            <CsvImportModal
                open={showCsvImport}
                onClose={() => setShowCsvImport(false)}
                resource="permissions"
            />
        </AppLayout>
    );
}
