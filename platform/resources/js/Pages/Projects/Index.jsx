import { useMemo, useState } from 'react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Eye, FolderPlus, Loader2, Search, Upload } from 'lucide-react';
import ActionIconButton from '@/Components/ActionIconButton';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import BranchBadge, { buildBranchFilterOptions } from '@/Components/BranchBadge';
import CompanyBadge, { buildCompanyFilterOptions } from '@/Components/CompanyBadge';
import CsvImportModal from '@/Components/CsvImportModal';
import FilterDrawer, { FilterToggleButton } from '@/Components/FilterDrawer';
import ModalDialog from '@/Components/ModalDialog';
import Pagination from '@/Components/Pagination';
import ResponsiveTable from '@/Components/ResponsiveTable';
import SearchableSelect from '@/Components/SearchableSelect';
import StatusBadge from '@/Components/StatusBadge';
import TierBadge from '@/Components/TierBadge';
import useLiveFilter from '@/hooks/useLiveFilter';

export default function ProjectsIndex({ projects, companies = [], branches = [], allBranches = null, projectTiers = {}, filters = {} }) {
    const { auth } = usePage().props;
    const user = auth?.user;
    const [showCreate, setShowCreate] = useState(false);
    const [showCsvImport, setShowCsvImport] = useState(false);
    const [showFilters, setShowFilters] = useState(false);
    const { values: f, isFiltering, updateInstant, updateDebounced, reset, dispatch } = useLiveFilter('/projects', {
        search: filters.search || '',
        status: filters.status || '',
        tier_priority: filters.tier_priority || '',
        company_id: filters.company_id || '',
        branch_id: filters.branch_id || '',
    });

    const activeFilterCount = [f.tier_priority, f.company_id, f.branch_id, f.status].filter(Boolean).length;

    const form = useForm({
        name: '',
        code: '',
        client_name: '',
        description: '',
        status: 'active',
        tier_priority: 'tier_3',
        company_id: '',
        branch_id: '',
    });

    const modalBranches = useMemo(() => {
        const list = allBranches ?? branches;
        if (!user?.has_global_company_scope || !form.data.company_id) return list;
        return list.filter((b) => String(b.company_id ?? '') === String(form.data.company_id));
    }, [allBranches, branches, user?.has_global_company_scope, form.data.company_id]);

    const openCreateModal = () => {
        const initialCompany = f.company_id && f.company_id !== 'hq' ? String(f.company_id) : '';
        const initialBranch = f.branch_id && f.branch_id !== 'hq' ? String(f.branch_id) : '';
        form.setData((prev) => ({
            ...prev,
            company_id: initialCompany,
            branch_id: initialBranch,
        }));
        setShowCreate(true);
    };

    const handleFilter = (e) => {
        e.preventDefault();
        dispatch(f);
    };

    const handleCreate = (e) => {
        e.preventDefault();
        form.post('/projects', {
            onSuccess: () => {
                form.reset();
                setShowCreate(false);
            },
        });
    };

    return (
        <AppLayout
            title="Project Management"
            subtitle="Group client websites under projects and delegate website access control to Team Leads."
            actions={
                user?.can_create_projects && (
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
                            <FolderPlus className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>New Project</span>
                        </button>
                    </div>
                )
            }
        >
            <Head title="Project Management" />

            <search>
                <form onSubmit={handleFilter} method="GET" action="/projects" className="flex flex-wrap items-center gap-3 rounded-2xl border border-zinc-200/80 bg-white p-3.5 shadow-2xs">
                    <div className="min-w-[220px] flex-1">
                        <label htmlFor="pr-search" className="sr-only">Search Project, Client, or Code</label>
                        <div className="relative">
                            {isFiltering ? (
                                <Loader2 className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 animate-spin text-sky-600" aria-hidden="true" />
                            ) : (
                                <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                            )}
                            <input
                                id="pr-search"
                                name="search"
                                type="search"
                                value={f.search}
                                onChange={(e) => updateDebounced({ search: e.target.value })}
                                placeholder="Live search project name, client, or code…"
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
                            onClick={() => reset({ search: '', status: '', tier_priority: '', company_id: '', branch_id: '' })}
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
                title="Filter Projects"
                activeCount={activeFilterCount}
                isFiltering={isFiltering}
                onReset={() => reset({ search: f.search, status: '', tier_priority: '', company_id: '', branch_id: '' })}
            >
                <div className="space-y-1.5">
                    <label htmlFor="pr-tier" className="block text-xs font-semibold text-zinc-700">Tier Priority</label>
                    <SearchableSelect
                        id="pr-tier"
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
                {user?.has_global_company_scope && (
                    <div className="space-y-1.5">
                        <label htmlFor="pr-company" className="block text-xs font-semibold text-zinc-700">Company</label>
                        <SearchableSelect
                            id="pr-company"
                            name="company_id"
                            value={f.company_id}
                            onChange={(val) => updateInstant({ company_id: val, branch_id: '' })}
                            options={buildCompanyFilterOptions(companies)}
                            searchPlaceholder="Search company…"
                        />
                    </div>
                )}
                {user?.has_global_branch_scope && (
                    <div className="space-y-1.5">
                        <label htmlFor="pr-branch" className="block text-xs font-semibold text-zinc-700">Branch</label>
                        <SearchableSelect
                            id="pr-branch"
                            name="branch_id"
                            value={f.branch_id}
                            onChange={(val) => updateInstant({ branch_id: val })}
                            options={buildBranchFilterOptions(branches)}
                            searchPlaceholder="Search branch…"
                        />
                    </div>
                )}
                <div className="space-y-1.5">
                    <label htmlFor="pr-status" className="block text-xs font-semibold text-zinc-700">Project Status</label>
                    <SearchableSelect
                        id="pr-status"
                        name="status"
                        value={f.status}
                        onChange={(val) => updateInstant({ status: val })}
                        options={[
                            { value: '', label: 'All Statuses' },
                            { value: 'active', label: 'Active' },
                            { value: 'on_hold', label: 'On Hold' },
                            { value: 'archived', label: 'Archived' },
                        ]}
                        searchPlaceholder="Search status…"
                    />
                </div>
            </FilterDrawer>

            <ResponsiveTable
                caption="Client projects"
                headers={[
                    'Project',
                    'Client',
                    ...(user?.has_global_company_scope ? ['Company'] : []),
                    ...(user?.has_global_branch_scope ? ['Branch'] : []),
                    'Code',
                    'Tier Priority',
                    'Status',
                    'Websites',
                    'Team',
                    'Created',
                    'Actions',
                ]}
                isEmpty={projects.data.length === 0}
                emptyText="No client projects match the current filter."
            >
                {projects.data.map((project) => (
                    <tr key={project.id} className="hover:bg-slate-50/80">
                        <th scope="row" className="px-4 py-3.5 text-left font-medium">
                            <Link href={`/projects/${project.id}`} className="font-semibold text-slate-900 hover:text-sky-700">
                                {project.name}
                            </Link>
                        </th>
                        <td data-label="Client" className="px-4 py-3.5 text-slate-700">{project.client_name}</td>
                        {user?.has_global_company_scope && (
                            <td data-label="Company" className="px-4 py-3.5">
                                <CompanyBadge company={project.company} />
                            </td>
                        )}
                        {user?.has_global_branch_scope && (
                            <td data-label="Branch" className="px-4 py-3.5">
                                <BranchBadge branch={project.branch} />
                            </td>
                        )}
                        <td data-label="Code" className="px-4 py-3.5 font-mono text-xs text-slate-600">{project.code}</td>
                        <td data-label="Tier Priority" className="px-4 py-3.5"><TierBadge tier={project.tier_priority} /></td>
                        <td data-label="Status" className="px-4 py-3.5"><StatusBadge status={project.status} /></td>
                        <td data-label="Websites" className="px-4 py-3.5 text-xs font-semibold text-slate-700">{project.websites_count}</td>
                        <td data-label="Team" className="px-4 py-3.5 text-xs font-semibold text-slate-700">{project.users_count}</td>
                        <td data-label="Created" className="px-4 py-3.5 text-xs text-slate-500 whitespace-nowrap">{formatDateTime(project.created_at)}</td>
                        <td data-label="Actions" className="px-4 py-3.5 text-right">
                            <ActionIconButton
                                icon={Eye}
                                label={`Manage ${project.name}`}
                                href={`/projects/${project.id}`}
                                variant="neutral"
                            />
                        </td>
                    </tr>
                ))}
            </ResponsiveTable>

            <Pagination paginator={projects} />

            <ModalDialog open={showCreate} onClose={() => setShowCreate(false)} title="Create Client Project">
                <form onSubmit={handleCreate} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <label htmlFor="p-name" className="block text-sm font-semibold text-slate-800">Project Name *</label>
                            <input id="p-name" type="text" required autoFocus value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5" />
                            {form.errors.name && <p role="alert" className="text-xs text-rose-600">{form.errors.name}</p>}
                        </div>
                        <div className="space-y-1.5">
                            <label htmlFor="p-client" className="block text-sm font-semibold text-slate-800">Client Name *</label>
                            <input id="p-client" type="text" required value={form.data.client_name} onChange={(e) => form.setData('client_name', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5" />
                            {form.errors.client_name && <p role="alert" className="text-xs text-rose-600">{form.errors.client_name}</p>}
                        </div>
                    </div>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="space-y-1.5">
                            <label htmlFor="p-code" className="block text-sm font-semibold text-slate-800">Project Code</label>
                            <input id="p-code" type="text" value={form.data.code} onChange={(e) => form.setData('code', e.target.value)} placeholder="Auto-generated" className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5" />
                        </div>
                        <div className="space-y-1.5">
                            <label htmlFor="p-tier" className="block text-sm font-semibold text-slate-800">Tier Priority *</label>
                            <select id="p-tier" value={form.data.tier_priority} onChange={(e) => form.setData('tier_priority', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3">
                                {Object.entries(projectTiers).map(([val, label]) => (
                                    <option key={val} value={val}>{label}</option>
                                ))}
                            </select>
                        </div>
                        <div className="space-y-1.5">
                            <label htmlFor="p-status" className="block text-sm font-semibold text-slate-800">Status</label>
                            <select id="p-status" value={form.data.status} onChange={(e) => form.setData('status', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3">
                                <option value="active">Active</option>
                                <option value="on_hold">On Hold</option>
                                <option value="archived">Archived</option>
                            </select>
                        </div>
                    </div>
                    {user?.has_global_company_scope && (
                        <div className="space-y-1.5">
                            <label htmlFor="p-company" className="block text-sm font-semibold text-slate-800">Company Assignment</label>
                            <SearchableSelect
                                id="p-company"
                                name="company_id"
                                value={form.data.company_id}
                                onChange={(val) =>
                                    form.setData((prev) => ({
                                        ...prev,
                                        company_id: val,
                                        branch_id: '',
                                    }))
                                }
                                options={[
                                    { value: '', label: 'Server / Unassigned Company' },
                                    ...companies.map((c) => ({ value: String(c.id), label: c.name, sublabel: c.code })),
                                ]}
                                searchPlaceholder="Search company…"
                            />
                            {form.errors.company_id && <p role="alert" className="text-xs text-rose-600">{form.errors.company_id}</p>}
                        </div>
                    )}
                    {user?.has_global_branch_scope && (
                        <div className="space-y-1.5">
                            <label htmlFor="p-branch" className="block text-sm font-semibold text-slate-800">Branch Assignment</label>
                            <SearchableSelect
                                id="p-branch"
                                name="branch_id"
                                value={form.data.branch_id}
                                onChange={(val) => {
                                    const list = allBranches ?? branches;
                                    const picked = list.find((b) => String(b.id) === String(val));
                                    form.setData((prev) => ({
                                        ...prev,
                                        branch_id: val,
                                        company_id:
                                            !prev.company_id && picked?.company_id
                                                ? String(picked.company_id)
                                                : prev.company_id,
                                    }));
                                }}
                                options={[
                                    { value: '', label: 'HQ / Unassigned Branch' },
                                    ...modalBranches.map((b) => ({ value: String(b.id), label: b.name, sublabel: b.code })),
                                ]}
                                searchPlaceholder="Search branch…"
                                emptyText="No branches found for selected company"
                            />
                        </div>
                    )}
                    <div className="space-y-1.5">
                        <label htmlFor="p-desc" className="block text-sm font-semibold text-slate-800">Description</label>
                        <textarea id="p-desc" rows={3} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} className="w-full rounded-lg border border-slate-300 p-3 text-sm" />
                    </div>
                    <div className="flex justify-end gap-3 border-t border-slate-200 pt-4">
                        <button type="button" onClick={() => setShowCreate(false)} className="min-h-[42px] rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700">Cancel</button>
                        <button type="submit" disabled={form.processing} className="min-h-[42px] rounded-xl bg-sky-600 px-5 text-sm font-semibold text-white">Create Project</button>
                    </div>
                </form>
            </ModalDialog>

            {user?.can_create_projects && (
                <CsvImportModal
                    open={showCsvImport}
                    onClose={() => setShowCsvImport(false)}
                    resource="projects"
                    defaultCompanyId={f.company_id}
                    defaultBranchId={f.branch_id}
                />
            )}
        </AppLayout>
    );
}
