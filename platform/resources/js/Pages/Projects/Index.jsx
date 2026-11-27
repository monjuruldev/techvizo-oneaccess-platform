import { useState } from 'react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { FolderPlus, Loader2, Search } from 'lucide-react';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import BranchBadge from '@/Components/BranchBadge';
import ModalDialog from '@/Components/ModalDialog';
import Pagination from '@/Components/Pagination';
import ResponsiveTable from '@/Components/ResponsiveTable';
import StatusBadge from '@/Components/StatusBadge';
import TierBadge from '@/Components/TierBadge';
import useLiveFilter from '@/hooks/useLiveFilter';

export default function ProjectsIndex({ projects, branches = [], projectTiers = {}, filters = {} }) {
    const { auth } = usePage().props;
    const user = auth?.user;
    const [showCreate, setShowCreate] = useState(false);
    const { values: f, isFiltering, updateInstant, updateDebounced, reset, dispatch } = useLiveFilter('/projects', {
        search: filters.search || '',
        status: filters.status || '',
        tier_priority: filters.tier_priority || '',
        branch_id: filters.branch_id || '',
    });

    const form = useForm({
        name: '',
        code: '',
        client_name: '',
        description: '',
        status: 'active',
        tier_priority: 'tier_3',
        branch_id: '',
    });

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
                    <button
                        type="button"
                        onClick={() => setShowCreate(true)}
                        className="inline-flex min-h-[42px] items-center gap-2 rounded-xl bg-slate-900 px-4 text-sm font-semibold text-white hover:bg-sky-600"
                    >
                        <FolderPlus className="h-4 w-4" aria-hidden="true" />
                        <span>New Project</span>
                    </button>
                )
            }
        >
            <Head title="Project Management" />

            <search>
                <form onSubmit={handleFilter} method="GET" action="/projects" className="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs">
                    <div className="min-w-[220px] flex-1 space-y-1">
                        <label htmlFor="pr-search" className="block text-xs font-semibold text-slate-600">Search Project, Client, or Code</label>
                        <div className="relative">
                            {isFiltering ? (
                                <Loader2 className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 animate-spin text-sky-600" aria-hidden="true" />
                            ) : (
                                <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                            )}
                            <input
                                id="pr-search"
                                name="search"
                                type="search"
                                value={f.search}
                                onChange={(e) => updateDebounced({ search: e.target.value })}
                                placeholder="Live search projects…"
                                className="min-h-[42px] w-full rounded-lg border border-slate-300 pr-3 pl-9 text-sm"
                            />
                        </div>
                    </div>
                    <div className="w-44 space-y-1">
                        <label htmlFor="pr-tier" className="block text-xs font-semibold text-slate-600">Tier Priority</label>
                        <select id="pr-tier" name="tier_priority" value={f.tier_priority} onChange={(e) => updateInstant({ tier_priority: e.target.value })} className="min-h-[42px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm">
                            <option value="">All Tiers</option>
                            {Object.entries(projectTiers).map(([val, label]) => (
                                <option key={val} value={val}>{label}</option>
                            ))}
                        </select>
                    </div>
                    {branches.length > 0 && (
                        <div className="w-44 space-y-1">
                            <label htmlFor="pr-branch" className="block text-xs font-semibold text-slate-600">Branch</label>
                            <select
                                id="pr-branch"
                                name="branch_id"
                                value={f.branch_id}
                                onChange={(e) => updateInstant({ branch_id: e.target.value })}
                                className="min-h-[42px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm"
                            >
                                <option value="">All Branches</option>
                                <option value="hq">HQ / Server</option>
                                {branches.map((b) => (
                                    <option key={b.id} value={String(b.id)}>{b.name}</option>
                                ))}
                            </select>
                        </div>
                    )}
                    <div className="w-40 space-y-1">
                        <label htmlFor="pr-status" className="block text-xs font-semibold text-slate-600">Status</label>
                        <select id="pr-status" name="status" value={f.status} onChange={(e) => updateInstant({ status: e.target.value })} className="min-h-[42px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm">
                            <option value="">All</option>
                            <option value="active">Active</option>
                            <option value="on_hold">On Hold</option>
                            <option value="archived">Archived</option>
                        </select>
                    </div>
                    {(f.search || f.status || f.tier_priority || f.branch_id) && (
                        <button
                            type="button"
                            onClick={() => reset({ search: '', status: '', tier_priority: '', branch_id: '' })}
                            className="min-h-[42px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            Reset
                        </button>
                    )}
                </form>
            </search>

            <ResponsiveTable
                caption="Client projects"
                headers={[
                    'Project',
                    'Client',
                    ...(branches.length > 0 ? ['Branch'] : []),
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
                        {branches.length > 0 && (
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
                            <Link href={`/projects/${project.id}`} className="inline-flex min-h-[36px] items-center rounded-lg border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-700 hover:bg-slate-100">
                                Manage
                            </Link>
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
                    {branches.length > 0 && (
                        <div className="space-y-1.5">
                            <label htmlFor="p-branch" className="block text-sm font-semibold text-slate-800">Branch Assignment</label>
                            <select
                                id="p-branch"
                                value={form.data.branch_id}
                                onChange={(e) => form.setData('branch_id', e.target.value)}
                                className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3"
                            >
                                <option value="">HQ / Server (Unassigned Branch)</option>
                                {branches.map((b) => (
                                    <option key={b.id} value={String(b.id)}>
                                        {b.name} ({b.code})
                                    </option>
                                ))}
                            </select>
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
        </AppLayout>
    );
}
