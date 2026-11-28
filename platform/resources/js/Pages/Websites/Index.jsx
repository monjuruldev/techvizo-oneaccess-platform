import { useEffect, useMemo, useRef, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Eye, KeyRound, Loader2, Plus, RefreshCw, Search, ShieldCheck, Upload } from 'lucide-react';
import ActionIconButton from '@/Components/ActionIconButton';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import BranchBadge, { buildBranchFilterOptions } from '@/Components/BranchBadge';
import CompanyBadge, { buildCompanyFilterOptions } from '@/Components/CompanyBadge';
import CpanelConfigFields from '@/Components/CpanelConfigFields';
import CsvImportModal from '@/Components/CsvImportModal';
import FilterDrawer, { FilterToggleButton } from '@/Components/FilterDrawer';
import ModalDialog from '@/Components/ModalDialog';
import OneClickLoginButton from '@/Components/OneClickLoginButton';
import Pagination from '@/Components/Pagination';
import PlatformBadge, { getPlatformMeta } from '@/Components/PlatformBadge';
import PlatformConfigFields from '@/Components/PlatformConfigFields';
import ResponsiveTable from '@/Components/ResponsiveTable';
import SearchableSelect from '@/Components/SearchableSelect';
import StatusBadge from '@/Components/StatusBadge';
import TierBadge from '@/Components/TierBadge';
import useLiveFilter from '@/hooks/useLiveFilter';

const ENV_STYLES = {
    production: 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200/80',
    staging: 'bg-amber-50 text-amber-800 ring-1 ring-amber-200/80',
    development: 'bg-sky-50 text-sky-800 ring-1 ring-sky-200/80',
};

export default function WebsitesIndex({
    websites,
    projects,
    allProjects = null,
    companies = [],
    branches = [],
    allBranches = null,
    projectTiers = {},
    environmentCounts = { all: 0, production: 0, staging: 0, development: 0 },
    filters = {},
    platforms,
    canSyncWebsites = false,
}) {
    const { auth } = usePage().props;
    const user = auth?.user;
    const [showCreate, setShowCreate] = useState(false);
    const [showCsvImport, setShowCsvImport] = useState(false);
    const [showFilters, setShowFilters] = useState(false);
    const [selectedSites, setSelectedSites] = useState({});
    const [syncRun, setSyncRun] = useState(null);
    const syncRequest = useRef(null);
    const selectableSites = websites.data.filter((site) => site.can_sync);
    const currentPageSelected = selectableSites.filter((site) => selectedSites[site.id]).length;
    const allOnPageSelected = selectableSites.length > 0 && currentPageSelected === selectableSites.length;
    const selectedCount = Object.keys(selectedSites).length;

    useEffect(() => () => syncRequest.current?.abort(), []);

    const selectSites = (sites, checked) => {
        setSelectedSites((previous) => {
            const next = { ...previous };
            for (const { id, name } of sites) {
                if (checked) next[id] = { id, name };
                else delete next[id];
            }
            return next;
        });
    };

    const syncSites = async (selection = null) => {
        if (syncRequest.current) return;

        const controller = new AbortController();
        syncRequest.current = controller;
        const run = {
            running: true,
            total: selection?.length ?? null,
            completed: 0,
            failures: [],
            current: '',
            error: '',
        };
        setSyncRun(run);

        const request = async (path, method = 'GET') => {
            const response = await fetch(path, {
                method,
                credentials: 'same-origin',
                cache: 'no-store',
                signal: controller.signal,
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                },
            });
            const payload = await response.json().catch(() => null);
            if (!response.ok || !payload) {
                throw new Error(payload?.message || 'The request did not complete.');
            }
            return payload;
        };

        try {
            const sites = selection ?? (await request('/websites/sync-targets')).sites;
            run.total = sites.length;
            for (const site of sites) {
                setSyncRun({ ...run, current: site.name });
                try {
                    const result = await request(`/websites/${site.id}/sync`, 'POST');
                    if (result.ok !== true) throw new Error(result.message || 'The sync did not complete.');
                } catch (error) {
                    if (controller.signal.aborted) return;
                    run.failures = [...run.failures, { ...site, message: error.message }];
                }
                run.completed++;
            }
            setSyncRun({ ...run, running: false });
            if (sites.length) router.reload({ only: ['websites'] });
        } catch (error) {
            if (!controller.signal.aborted) setSyncRun({ ...run, running: false, error: error.message });
        } finally {
            syncRequest.current = null;
        }
    };

    const syncPercent = syncRun?.total ? Math.floor((100 * syncRun.completed) / syncRun.total) : 0;

    const { values: f, isFiltering, updateInstant, updateDebounced, reset, dispatch } = useLiveFilter('/websites', {
        search: filters.search || '',
        status: filters.status || '',
        platform: filters.platform || '',
        environment: filters.environment || '',
        project_id: filters.project_id || '',
        tier_priority: filters.tier_priority || '',
        company_id: filters.company_id || '',
        branch_id: filters.branch_id || '',
    });

    const activeFilterCount = [
        f.company_id,
        f.branch_id,
        f.project_id,
        f.tier_priority,
        f.platform,
        f.environment,
        f.status,
    ].filter(Boolean).length;

    const envTabs = [
        { id: '', label: 'All Sites', count: environmentCounts.all ?? 0, dot: 'bg-zinc-400' },
        { id: 'production', label: 'Production', count: environmentCounts.production ?? 0, dot: 'bg-emerald-500' },
        { id: 'staging', label: 'Staging', count: environmentCounts.staging ?? 0, dot: 'bg-amber-500' },
        { id: 'development', label: 'Development', count: environmentCounts.development ?? 0, dot: 'bg-sky-500' },
    ];

    const form = useForm({
        name: '',
        url: 'https://',
        project_id: '',
        company_id: '',
        branch_id: '',
        platform_type: 'wordpress',
        environment: 'production',
        tier_priority: 'tier_3',
        admin_path: '/wp-admin/',
        notes: '',
        cpanel_enabled: false,
        cpanel_auth_type: 'credentials',
        cpanel_url: '',
        cpanel_username: '',
        cpanel_password: '',
        cpanel_whm_url: '',
        cpanel_whm_username: '',
        cpanel_whm_api_token: '',
        cpanel_allow_employees: true,
        shopify_shop_domain: '',
        shopify_store_handle: '',
        shopify_api_version: '2025-01',
        shopify_auth_mode: 'admin_api',
        shopify_admin_api_token: '',
        shopify_multipass_secret: '',
        shopify_collaborator_code: '',
        connector_mode: 'connector',
        laravel_auth_guard: 'web',
        laravel_user_model: 'App\\Models\\User',
        magento_admin_frontname: 'admin',
        magento_edition: 'Magento Open Source',
        magento_rest_api_token: '',
    });

    const modalBranches = useMemo(() => {
        const list = allBranches ?? branches;
        if (!user?.has_global_company_scope || !form.data.company_id) return list;
        return list.filter((b) => String(b.company_id ?? '') === String(form.data.company_id));
    }, [allBranches, branches, user?.has_global_company_scope, form.data.company_id]);

    const modalProjects = useMemo(() => {
        const list = allProjects ?? projects;
        return list.filter((p) => {
            if (user?.has_global_company_scope && form.data.company_id && String(p.company_id ?? '') !== String(form.data.company_id)) {
                return false;
            }
            if (user?.has_global_branch_scope && form.data.branch_id && p.branch_id !== null && p.branch_id !== undefined && String(p.branch_id) !== String(form.data.branch_id)) {
                return false;
            }
            return true;
        });
    }, [allProjects, projects, user?.has_global_company_scope, user?.has_global_branch_scope, form.data.company_id, form.data.branch_id]);

    const openCreateModal = () => {
        const initialCompany = f.company_id && f.company_id !== 'hq' ? String(f.company_id) : '';
        const initialBranch = f.branch_id && f.branch_id !== 'hq' ? String(f.branch_id) : '';
        const initialProject = f.project_id ? String(f.project_id) : '';
        const initialEnv = ['production', 'staging', 'development'].includes(f.environment) ? f.environment : 'production';
        form.setData((prev) => ({
            ...prev,
            company_id: initialCompany,
            branch_id: initialBranch,
            project_id: initialProject,
            environment: initialEnv,
        }));
        setShowCreate(true);
    };

    const handleFilter = (e) => {
        e.preventDefault();
        dispatch(f);
    };

    const handleCreate = (e) => {
        e.preventDefault();
        form.post('/websites', {
            onSuccess: () => {
                form.reset();
                setShowCreate(false);
            },
        });
    };

    return (
        <AppLayout
            title="Client Websites"
            subtitle="Register WordPress & WooCommerce client sites, monitor connection health, and launch one-click admin sessions."
            actions={
                user?.can_manage_websites ? (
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
                            onClick={openCreateModal}
                            className="inline-flex min-h-[38px] items-center gap-1.5 whitespace-nowrap rounded-xl bg-zinc-950 px-3.5 text-xs font-semibold text-white shadow-xs transition hover:bg-zinc-800"
                        >
                            <Plus className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Add Client Website</span>
                        </button>
                    </div>
                ) : (
                    <Link
                        href="/access-requests"
                        className="inline-flex min-h-[38px] items-center gap-1.5 whitespace-nowrap rounded-xl bg-zinc-950 px-3.5 text-xs font-semibold text-white shadow-xs transition hover:bg-zinc-800"
                    >
                        <KeyRound className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Request Website Access</span>
                    </Link>
                )
            }
        >
            <Head title="Client Websites" />

            {/* Top Environment Tabs (All | Production | Staging | Development) */}
            <nav aria-label="Filter websites by environment" className="flex flex-wrap items-center gap-2">
                {envTabs.map((tab) => {
                    const active = (f.environment || '') === tab.id;
                    return (
                        <button
                            key={tab.id || 'all'}
                            type="button"
                            aria-current={active ? 'page' : undefined}
                            onClick={() => updateInstant({ environment: tab.id })}
                            className={`inline-flex min-h-[38px] items-center gap-2 rounded-xl border px-3.5 text-xs font-semibold transition ${
                                active
                                    ? 'border-zinc-950 bg-zinc-950 text-white shadow-2xs'
                                    : 'border-zinc-200/80 bg-white text-zinc-700 hover:border-zinc-300 hover:bg-zinc-50'
                            }`}
                        >
                            <span className={`h-2 w-2 rounded-full ${active ? 'bg-white' : tab.dot}`} aria-hidden="true" />
                            <span>{tab.label}</span>
                            <span
                                className={`rounded-full px-1.5 py-0.5 text-[10px] font-bold tabular-nums ${
                                    active ? 'bg-white/20 text-white' : 'bg-zinc-100 text-zinc-600'
                                }`}
                            >
                                {tab.count}
                            </span>
                        </button>
                    );
                })}
            </nav>

            <search>
                <form
                    onSubmit={handleFilter}
                    method="GET"
                    action="/websites"
                    className="flex flex-wrap items-center gap-3 rounded-2xl border border-zinc-200/80 bg-white p-3.5 shadow-2xs"
                >
                    <div className="min-w-[220px] flex-1">
                        <label htmlFor="ws-search" className="sr-only">
                            Search Name, Domain, or Site Key
                        </label>
                        <div className="relative">
                            {isFiltering ? (
                                <Loader2 className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 animate-spin text-sky-600" aria-hidden="true" />
                            ) : (
                                <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                            )}
                            <input
                                id="ws-search"
                                name="search"
                                type="search"
                                autoCorrect="off"
                                autoCapitalize="none"
                                spellCheck={false}
                                value={f.search}
                                onChange={(e) => updateDebounced({ search: e.target.value })}
                                placeholder="Live search website name, domain, or site key…"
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
                            onClick={() => reset({ search: '', project_id: '', tier_priority: '', platform: '', environment: '', status: '', company_id: '', branch_id: '' })}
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
                title="Filter Client Websites"
                activeCount={activeFilterCount}
                isFiltering={isFiltering}
                onReset={() => reset({ search: f.search, project_id: '', tier_priority: '', platform: '', environment: '', status: '', company_id: '', branch_id: '' })}
            >
                {user?.has_global_company_scope && (
                    <div className="space-y-1.5">
                        <label htmlFor="ws-company" className="block text-xs font-semibold text-zinc-700">Company</label>
                        <SearchableSelect
                            id="ws-company"
                            name="company_id"
                            value={f.company_id}
                            onChange={(val) => updateInstant({ company_id: val, branch_id: '', project_id: '' })}
                            options={buildCompanyFilterOptions(companies)}
                            searchPlaceholder="Search company…"
                        />
                    </div>
                )}

                {user?.has_global_branch_scope && (
                    <div className="space-y-1.5">
                        <label htmlFor="ws-branch" className="block text-xs font-semibold text-zinc-700">Branch</label>
                        <SearchableSelect
                            id="ws-branch"
                            name="branch_id"
                            value={f.branch_id}
                            onChange={(val) => updateInstant({ branch_id: val, project_id: '' })}
                            options={buildBranchFilterOptions(branches)}
                            searchPlaceholder="Search branch…"
                        />
                    </div>
                )}

                <div className="space-y-1.5">
                    <label htmlFor="ws-project" className="block text-xs font-semibold text-zinc-700">Project</label>
                    <SearchableSelect
                        id="ws-project"
                        name="project_id"
                        value={f.project_id}
                        onChange={(val) => updateInstant({ project_id: val })}
                        options={[
                            { value: '', label: 'All Projects' },
                            ...projects.map((p) => ({ value: String(p.id), label: p.name, sublabel: p.client_name })),
                        ]}
                        searchPlaceholder="Search project…"
                    />
                </div>

                <div className="space-y-1.5">
                    <label htmlFor="ws-tier" className="block text-xs font-semibold text-zinc-700">Tier Priority</label>
                    <SearchableSelect
                        id="ws-tier"
                        name="tier_priority"
                        value={f.tier_priority}
                        onChange={(val) => updateInstant({ tier_priority: val })}
                        options={[
                            { value: '', label: 'All Tiers' },
                            ...Object.entries(projectTiers).map(([val, label]) => ({ value: val, label })),
                        ]}
                        searchPlaceholder="Search tier…"
                    />
                </div>

                <div className="space-y-1.5">
                    <label htmlFor="ws-platform" className="block text-xs font-semibold text-zinc-700">Platform</label>
                    <SearchableSelect
                        id="ws-platform"
                        name="platform"
                        value={f.platform}
                        onChange={(val) => updateInstant({ platform: val })}
                        options={[
                            { value: '', label: 'All Platforms' },
                            ...Object.entries(platforms).map(([val, label]) => ({ value: val, label })),
                        ]}
                        searchPlaceholder="Search platform…"
                    />
                </div>

                <div className="space-y-1.5">
                    <label htmlFor="ws-env" className="block text-xs font-semibold text-zinc-700">Environment</label>
                    <SearchableSelect
                        id="ws-env"
                        name="environment"
                        value={f.environment}
                        onChange={(val) => updateInstant({ environment: val })}
                        options={[
                            { value: '', label: 'All Environments' },
                            { value: 'production', label: 'Production' },
                            { value: 'staging', label: 'Staging' },
                            { value: 'development', label: 'Development' },
                        ]}
                        searchPlaceholder="Search environment…"
                    />
                </div>

                <div className="space-y-1.5">
                    <label htmlFor="ws-status" className="block text-xs font-semibold text-zinc-700">Connection Status</label>
                    <SearchableSelect
                        id="ws-status"
                        name="status"
                        value={f.status}
                        onChange={(val) => updateInstant({ status: val })}
                        options={[
                            { value: '', label: 'All Statuses' },
                            { value: 'connected', label: 'Connected' },
                            { value: 'pending', label: 'Pending' },
                            { value: 'error', label: 'Error' },
                            { value: 'disconnected', label: 'Disconnected' },
                        ]}
                        searchPlaceholder="Search status…"
                    />
                </div>
            </FilterDrawer>

            {canSyncWebsites && (
                <section aria-label="Website sync" className="space-y-3 rounded-2xl border border-zinc-200 bg-white p-3.5 shadow-2xs">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex flex-wrap items-center gap-3">
                            <label className="inline-flex items-center gap-2 text-xs font-semibold text-zinc-700">
                                <input
                                    type="checkbox"
                                    checked={allOnPageSelected}
                                    ref={(input) => { if (input) input.indeterminate = currentPageSelected > 0 && !allOnPageSelected; }}
                                    onChange={(event) => selectSites(selectableSites, event.target.checked)}
                                    disabled={!selectableSites.length || syncRun?.running}
                                />
                                Select this page
                            </label>
                            {selectedCount > 0 && (
                                <button type="button" disabled={syncRun?.running} onClick={() => setSelectedSites({})} className="text-xs font-semibold text-sky-700 underline disabled:text-zinc-400">
                                    Clear {selectedCount} selected
                                </button>
                            )}
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <button
                                type="button"
                                disabled={!selectedCount || syncRun?.running}
                                onClick={() => syncSites(Object.values(selectedSites))}
                                className="min-h-[38px] rounded-xl bg-zinc-950 px-3.5 text-xs font-semibold text-white hover:bg-zinc-800 disabled:bg-zinc-100 disabled:text-zinc-500"
                            >
                                Sync Selected{selectedCount > 0 && ` (${selectedCount})`}
                            </button>
                            <button
                                type="button"
                                disabled={syncRun?.running}
                                onClick={() => syncSites()}
                                title="Sync every eligible website you manage, across all pages and filters."
                                className="min-h-[38px] rounded-xl border border-zinc-200 px-3.5 text-xs font-semibold text-zinc-700 hover:bg-zinc-50 disabled:text-zinc-400"
                            >
                                Sync All Sites
                            </button>
                        </div>
                    </div>
                    {syncRun && (
                        <div className="space-y-2 border-t border-zinc-100 pt-3">
                            {syncRun.running && (
                                <div className="flex items-center gap-3">
                                    <progress aria-label="Website sync progress" max="100" value={syncRun.total === null ? undefined : syncPercent} className="h-2.5 flex-1 accent-sky-700" />
                                    {syncRun.total !== null && <span className="text-xs font-semibold text-zinc-700 tabular-nums">{syncPercent}%</span>}
                                </div>
                            )}
                            <p role="status" className="text-xs font-medium text-zinc-700">
                                {syncRun.running
                                    ? (syncRun.current ? `Syncing ${syncRun.current} · ${syncRun.completed} of ${syncRun.total} complete` : 'Loading eligible websites…')
                                    : syncRun.error || (syncRun.total
                                        ? `100% complete · ${syncRun.completed - syncRun.failures.length} synced · ${syncRun.failures.length} failed`
                                        : 'No eligible websites to sync.')}
                            </p>
                            {!syncRun.running && syncRun.failures.length > 0 && (
                                <ul className="max-h-40 list-inside list-disc overflow-y-auto text-xs text-rose-700">
                                    {syncRun.failures.map((site) => <li key={site.id}>{site.name} · {site.message}</li>)}
                                </ul>
                            )}
                        </div>
                    )}
                </section>
            )}

            <ResponsiveTable
                caption="Registered client websites"
                headers={['Website', 'Tier Priority', 'Project', 'Platform / Env', 'Status & Telemetry', 'Updates', 'Assigned', 'Actions']}
                isEmpty={websites.data.length === 0}
                emptyText="No client websites match the current filter. Click 'Add Client Website' or connect directly from the WordPress plugin."
            >
                {websites.data.map((site) => (
                    <tr key={site.id} className="hover:bg-slate-50/80">
                        <th scope="row" className="px-4 py-3.5 text-left font-medium">
                            <div className="flex flex-wrap items-center gap-2">
                                {site.can_sync && (
                                    <input
                                        type="checkbox"
                                        aria-label={`Select ${site.name} for sync`}
                                        checked={Boolean(selectedSites[site.id])}
                                        disabled={syncRun?.running}
                                        onChange={(event) => selectSites([site], event.target.checked)}
                                    />
                                )}
                                <Link href={`/websites/${site.id}`} className="font-semibold text-slate-900 hover:text-sky-700">
                                    {site.name}
                                </Link>
                                {user?.has_global_company_scope && site.company && <CompanyBadge company={site.company} fallback={null} />}
                                {site.branch && <BranchBadge branch={site.branch} fallback={null} />}
                            </div>
                            <div className="text-xs font-normal text-slate-500">{site.url}</div>
                        </th>
                        <td data-label="Tier Priority" className="px-4 py-3.5 whitespace-nowrap">
                            <TierBadge tier={site.tier_priority} compact />
                        </td>
                        <td data-label="Project" className="px-4 py-3.5 text-xs text-slate-600">
                            {site.project ? (
                                <div className="space-y-0.5">
                                    <div className="font-semibold text-slate-800">{site.project.name}</div>
                                    <div>{site.project.client_name}</div>
                                </div>
                            ) : (
                                <span className="text-slate-400">—</span>
                            )}
                        </td>
                        <td data-label="Platform" className="px-4 py-3.5 text-xs">
                            <div className="flex flex-wrap items-center gap-1">
                                <PlatformBadge platformType={site.platform_type} compact />
                                {site.cpanel_enabled && (
                                    <span className="inline-block rounded-md bg-orange-50 px-1.5 py-0.5 text-[10px] font-bold text-[#c2410c] ring-1 ring-orange-200/80">
                                        cPanel
                                    </span>
                                )}
                            </div>
                            <div className="mt-1.5">
                                <span
                                    className={`inline-block rounded-full px-2 py-0.5 text-[10px] font-semibold capitalize ${
                                        ENV_STYLES[site.environment] || 'bg-zinc-100 text-zinc-700'
                                    }`}
                                >
                                    {site.environment}
                                </span>
                            </div>
                        </td>
                        <td data-label="Status" className="px-4 py-3.5">
                            <StatusBadge status={site.connection_status} />
                            {site.wp_version && (
                                <div className="mt-1 text-[11px] text-slate-500">
                                    {['wordpress', 'woocommerce'].includes(site.platform_type)
                                        ? `WP ${site.wp_version} • Plugin ${site.plugin_version || '—'}`
                                        : `${site.wp_version}${site.plugin_version ? ` • ${site.plugin_version}` : ''}`}
                                    {site.last_health_latency_ms ? ` • ${site.last_health_latency_ms}ms` : ''}
                                </div>
                            )}
                            {site.last_error && (
                                <div className="mt-1 max-w-xs truncate text-[11px] text-rose-600" title={site.last_error}>
                                    {site.last_error}
                                </div>
                            )}
                        </td>
                        <td data-label="Updates" className="px-4 py-3.5 text-xs whitespace-nowrap">
                            {site.connection_status === 'connected' ? (
                                site.total_updates_count > 0 ? (
                                    <Link href={`/websites/${site.id}`} className="inline-flex items-center gap-1 rounded-full border border-amber-300 bg-amber-50 px-2.5 py-0.5 font-semibold text-amber-800 hover:bg-amber-100">
                                        {site.total_updates_count} update(s)
                                    </Link>
                                ) : (
                                    <span className="inline-flex items-center rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 font-semibold text-emerald-800">
                                        Up to date
                                    </span>
                                )
                            ) : (
                                <span className="text-slate-400">—</span>
                            )}
                            {site.plugins_count > 0 && (
                                <div className="mt-1 text-[11px] text-slate-500">
                                    {site.plugins_count} plugins • {site.themes_count} themes
                                </div>
                            )}
                        </td>
                        <td data-label="Assigned" className="px-4 py-3.5 text-xs font-semibold text-slate-700">
                            {site.assigned_employees_count} user(s)
                        </td>
                        <td data-label="Actions" className="px-4 py-3.5 whitespace-nowrap">
                            <div className="flex items-center justify-end gap-1.5">
                                <OneClickLoginButton
                                    websiteId={site.id}
                                    websiteName={site.name}
                                    websiteUrl={site.url}
                                    platformType={site.platform_type}
                                    environment={site.environment}
                                    wpRole={site.wp_role}
                                    canWpLogin={site.can_login}
                                    canCpanelLogin={site.can_cpanel_login}
                                    cpanelAuthType={site.cpanel_auth_type}
                                    cpanelHostLabel={site.cpanel_host_label}
                                    canManage={site.can_manage}
                                    iconOnly
                                />
                                {canSyncWebsites && site.can_manage && (
                                    <ActionIconButton
                                        icon={RefreshCw}
                                        label={site.can_sync ? `Sync ${site.name}` : `Run Health Check for ${site.name}`}
                                        disabled={syncRun?.running}
                                        onClick={() => site.can_sync ? syncSites([site]) : router.post(`/websites/${site.id}/health-check`)}
                                        variant="neutral"
                                    />
                                )}
                                <ActionIconButton
                                    icon={Eye}
                                    label={`View ${site.name} Details`}
                                    href={`/websites/${site.id}`}
                                    variant="neutral"
                                />
                            </div>
                        </td>
                    </tr>
                ))}
            </ResponsiveTable>

            <Pagination paginator={websites} />

            {/* Register New Client Website Modal */}
            <ModalDialog
                open={showCreate}
                onClose={() => setShowCreate(false)}
                title="Register Client Website"
                description="Generates unique encrypted integration credentials & a one-time pairing token for ShieldPax Connect."
            >
                <form onSubmit={handleCreate} method="POST" action="/websites" className="space-y-4">
                    <div className="space-y-1.5">
                        <label htmlFor="site-name" className="block text-sm font-semibold text-slate-800">
                            Website Name <span className="text-rose-600">*</span>
                        </label>
                        <input
                            id="site-name"
                            name="name"
                            type="text"
                            required
                            autoFocus
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            placeholder="e.g. Acme Store Production"
                            className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5"
                        />
                        {form.errors.name && <p role="alert" className="text-xs text-rose-600">{form.errors.name}</p>}
                    </div>

                    <div className="space-y-1.5">
                        <label htmlFor="site-url" className="block text-sm font-semibold text-slate-800">
                            {getPlatformMeta(form.data.platform_type).label} Site URL <span className="text-rose-600">*</span>
                        </label>
                        <input
                            id="site-url"
                            name="url"
                            type="url"
                            required
                            autoCorrect="off"
                            autoCapitalize="none"
                            spellCheck={false}
                            value={form.data.url}
                            onChange={(e) => form.setData('url', e.target.value)}
                            placeholder={
                                form.data.platform_type === 'shopify'
                                    ? 'https://your-store.myshopify.com'
                                    : 'https://client-website.com'
                            }
                            className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5"
                        />
                        {form.errors.url && <p role="alert" className="text-xs text-rose-600">{form.errors.url}</p>}
                    </div>

                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="space-y-1.5">
                            <label htmlFor="site-platform" className="block text-sm font-semibold text-slate-800">
                                Platform Type <span className="text-rose-600">*</span>
                            </label>
                            <select
                                id="site-platform"
                                name="platform_type"
                                value={form.data.platform_type}
                                onChange={(e) => {
                                    const nextPlatform = e.target.value;
                                    const defaultPath = getPlatformMeta(nextPlatform).defaultAdminPath;
                                    form.setData((prev) => ({
                                        ...prev,
                                        platform_type: nextPlatform,
                                        admin_path: defaultPath,
                                    }));
                                }}
                                className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3"
                            >
                                {Object.entries(platforms).map(([val, label]) => (
                                    <option key={val} value={val}>{label}</option>
                                ))}
                            </select>
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="site-env" className="block text-sm font-semibold text-slate-800">
                                Environment
                            </label>
                            <select
                                id="site-env"
                                name="environment"
                                value={form.data.environment}
                                onChange={(e) => form.setData('environment', e.target.value)}
                                className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3"
                            >
                                <option value="production">Production</option>
                                <option value="staging">Staging</option>
                                <option value="development">Development</option>
                            </select>
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="site-tier" className="block text-sm font-semibold text-slate-800">
                                Tier Priority
                            </label>
                            <select
                                id="site-tier"
                                name="tier_priority"
                                value={form.data.tier_priority}
                                onChange={(e) => form.setData('tier_priority', e.target.value)}
                                className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm"
                            >
                                {Object.entries(projectTiers).map(([val, label]) => (
                                    <option key={val} value={val}>{label}</option>
                                ))}
                            </select>
                        </div>
                    </div>

                    <PlatformConfigFields
                        platformType={form.data.platform_type}
                        data={form.data}
                        setData={form.setData}
                        errors={form.errors}
                    />

                    {user?.has_global_company_scope && (
                        <div className="space-y-1.5">
                            <label htmlFor="site-company" className="block text-sm font-semibold text-slate-800">
                                Company Assignment
                            </label>
                            <SearchableSelect
                                id="site-company"
                                name="company_id"
                                value={form.data.company_id}
                                onChange={(val) =>
                                    form.setData((prev) => ({
                                        ...prev,
                                        company_id: val,
                                        branch_id: '',
                                        project_id: '',
                                    }))
                                }
                                options={[
                                    { value: '', label: 'Server / Unassigned Company (or inherit from Project/Branch)' },
                                    ...companies.map((c) => ({ value: String(c.id), label: c.name, sublabel: c.code })),
                                ]}
                                searchPlaceholder="Search company…"
                            />
                            {form.errors.company_id && <p role="alert" className="text-xs text-rose-600">{form.errors.company_id}</p>}
                        </div>
                    )}

                    {user?.has_global_branch_scope && (
                        <div className="space-y-1.5">
                            <label htmlFor="site-branch" className="block text-sm font-semibold text-slate-800">
                                Branch Assignment
                            </label>
                            <SearchableSelect
                                id="site-branch"
                                name="branch_id"
                                value={form.data.branch_id}
                                onChange={(val) => {
                                    const list = allBranches ?? branches;
                                    const picked = list.find((b) => String(b.id) === String(val));
                                    form.setData((prev) => {
                                        const nextCompanyId =
                                            !prev.company_id && picked?.company_id
                                                ? String(picked.company_id)
                                                : prev.company_id;
                                        const currentProj = (allProjects ?? projects).find(
                                            (p) => String(p.id) === String(prev.project_id)
                                        );
                                        const keepProject =
                                            currentProj &&
                                            (!val || !currentProj.branch_id || String(currentProj.branch_id) === String(val));
                                        return {
                                            ...prev,
                                            company_id: nextCompanyId,
                                            branch_id: val,
                                            project_id: keepProject ? prev.project_id : '',
                                        };
                                    });
                                }}
                                options={[
                                    { value: '', label: 'HQ / Unassigned Branch (or inherit from selected Project)' },
                                    ...modalBranches.map((b) => ({ value: String(b.id), label: b.name, sublabel: b.code })),
                                ]}
                                searchPlaceholder="Search branch…"
                                emptyText="No branches found for selected company"
                            />
                        </div>
                    )}

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <label htmlFor="site-project" className="block text-sm font-semibold text-slate-800">
                                Client Project
                            </label>
                            <SearchableSelect
                                id="site-project"
                                name="project_id"
                                value={form.data.project_id}
                                onChange={(val) => {
                                    const picked = (allProjects ?? projects).find((p) => String(p.id) === String(val));
                                    form.setData((prev) => ({
                                        ...prev,
                                        project_id: val,
                                        tier_priority: picked?.tier_priority || prev.tier_priority,
                                        company_id:
                                            !prev.company_id && picked?.company_id
                                                ? String(picked.company_id)
                                                : prev.company_id,
                                        branch_id:
                                            !prev.branch_id && picked?.branch_id
                                                ? String(picked.branch_id)
                                                : prev.branch_id,
                                    }));
                                }}
                                options={[
                                    { value: '', label: 'No project assigned' },
                                    ...modalProjects.map((p) => ({
                                        value: String(p.id),
                                        label: p.name,
                                        sublabel: p.client_name,
                                    })),
                                ]}
                                searchPlaceholder="Search project…"
                                emptyText="No projects found for selected scope"
                            />
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="site-admin-path" className="block text-sm font-semibold text-slate-800">
                                WP Admin Redirect Path
                            </label>
                            <input
                                id="site-admin-path"
                                name="admin_path"
                                type="text"
                                autoCorrect="off"
                                autoCapitalize="none"
                                spellCheck={false}
                                value={form.data.admin_path}
                                onChange={(e) => form.setData('admin_path', e.target.value)}
                                className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5"
                            />
                        </div>
                    </div>

                    <div className="space-y-1.5">
                        <label htmlFor="site-notes" className="block text-sm font-semibold text-slate-800">
                            Notes
                        </label>
                        <textarea
                            id="site-notes"
                            name="notes"
                            rows={2}
                            value={form.data.notes}
                            onChange={(e) => form.setData('notes', e.target.value)}
                            className="w-full rounded-lg border border-slate-300 p-3 text-sm"
                        />
                    </div>

                    <CpanelConfigFields
                        idPrefix="create-cp"
                        data={form.data}
                        setData={form.setData}
                        errors={form.errors}
                    />

                    <div className="flex items-center justify-end gap-3 border-t border-slate-200 pt-4">
                        <button
                            type="button"
                            onClick={() => setShowCreate(false)}
                            className="min-h-[42px] rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="inline-flex min-h-[42px] items-center gap-2 rounded-xl bg-sky-600 px-5 text-sm font-semibold text-white hover:bg-sky-700 disabled:opacity-60"
                        >
                            <ShieldCheck className="h-4 w-4" aria-hidden="true" />
                            <span>{form.processing ? 'Registering…' : 'Register & Generate Credentials'}</span>
                        </button>
                    </div>
                </form>
            </ModalDialog>

            {user?.can_manage_websites && (
                <CsvImportModal
                    open={showCsvImport}
                    onClose={() => setShowCsvImport(false)}
                    resource="websites"
                    defaultCompanyId={f.company_id}
                    defaultBranchId={f.branch_id}
                />
            )}
        </AppLayout>
    );
}
