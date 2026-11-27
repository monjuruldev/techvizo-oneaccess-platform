import { useMemo, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Eye, Trash2, UserMinus, UserPlus } from 'lucide-react';
import ActionIconButton from '@/Components/ActionIconButton';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import BranchBadge from '@/Components/BranchBadge';
import CompanyBadge from '@/Components/CompanyBadge';
import ClientPaginationBar, { useClientPagination } from '@/Components/ClientPagination';
import ModalDialog from '@/Components/ModalDialog';
import OneClickLoginButton from '@/Components/OneClickLoginButton';
import ResponsiveTable from '@/Components/ResponsiveTable';
import SearchableSelect from '@/Components/SearchableSelect';
import StatusBadge from '@/Components/StatusBadge';
import TierBadge from '@/Components/TierBadge';

export default function ProjectsShow({ project, employees, companies = [], branches = [], projectTiers = {}, canEditProject }) {
    const { auth } = usePage().props;
    const user = auth?.user;
    const [showDelete, setShowDelete] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const websitesPage = useClientPagination(project.websites || [], 10);
    const membersPage = useClientPagination(project.members || [], 10);

    const memberForm = useForm({
        user_id: '',
        project_role: 'member',
    });

    const editForm = useForm({
        name: project.name,
        code: project.code,
        client_name: project.client_name,
        description: project.description || '',
        status: project.status,
        tier_priority: project.tier_priority || 'tier_3',
        company_id: project.company_id ? String(project.company_id) : '',
        branch_id: project.branch_id ? String(project.branch_id) : '',
    });

    const editBranches = useMemo(() => {
        if (!user?.has_global_company_scope || !editForm.data.company_id) return branches;
        return branches.filter((b) => String(b.company_id ?? '') === String(editForm.data.company_id));
    }, [branches, user?.has_global_company_scope, editForm.data.company_id]);

    const addMember = (e) => {
        e.preventDefault();
        memberForm.post(`/projects/${project.id}/members`, {
            onSuccess: () => memberForm.reset('user_id'),
        });
    };

    const saveProject = (e) => {
        e.preventDefault();
        editForm.put(`/projects/${project.id}`);
    };

    return (
        <AppLayout
            title={project.name}
            subtitle={`${project.client_name} • Code: ${project.code}`}
            actions={
                <div className="flex flex-wrap items-center justify-end gap-2">
                    <Link
                        href="/projects"
                        className="inline-flex min-h-[38px] items-center gap-1.5 whitespace-nowrap rounded-xl border border-zinc-200 bg-white px-3.5 text-xs font-semibold text-zinc-700 shadow-2xs transition hover:bg-zinc-50"
                    >
                        <ArrowLeft className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Back</span>
                    </Link>
                    {canEditProject && (
                        <button
                            type="button"
                            onClick={() => setShowDelete(true)}
                            className="inline-flex min-h-[38px] items-center gap-1.5 whitespace-nowrap rounded-xl border border-rose-300 bg-rose-50 px-3.5 text-xs font-semibold text-rose-700 transition hover:bg-rose-100"
                        >
                            <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Delete</span>
                        </button>
                    )}
                </div>
            }
        >
            <Head title={project.name} />

            <div className="grid gap-6 lg:grid-cols-3">
                {/* Project Metadata */}
                <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs lg:col-span-2">
                    <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                        <h2 className="text-base font-bold text-slate-900">Project Details</h2>
                        <div className="flex flex-wrap items-center gap-2">
                            {(project.company || user?.has_global_company_scope) && <CompanyBadge company={project.company} />}
                            {(project.branch || user?.has_global_branch_scope) && <BranchBadge branch={project.branch} />}
                            <TierBadge tier={project.tier_priority} />
                            <StatusBadge status={project.status} />
                        </div>
                    </div>

                    {canEditProject ? (
                        <form onSubmit={saveProject} className="space-y-4">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <label htmlFor="pe-name" className="block text-xs font-semibold text-slate-600">Project Name</label>
                                    <input id="pe-name" type="text" required value={editForm.data.name} onChange={(e) => editForm.setData('name', e.target.value)} className="min-h-[42px] w-full rounded-lg border border-slate-300 px-3 text-sm" />
                                </div>
                                <div className="space-y-1">
                                    <label htmlFor="pe-client" className="block text-xs font-semibold text-slate-600">Client Name</label>
                                    <input id="pe-client" type="text" required value={editForm.data.client_name} onChange={(e) => editForm.setData('client_name', e.target.value)} className="min-h-[42px] w-full rounded-lg border border-slate-300 px-3 text-sm" />
                                </div>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-3">
                                <div className="space-y-1">
                                    <label htmlFor="pe-code" className="block text-xs font-semibold text-slate-600">Project Code</label>
                                    <input id="pe-code" type="text" required value={editForm.data.code} onChange={(e) => editForm.setData('code', e.target.value)} className="min-h-[42px] w-full rounded-lg border border-slate-300 px-3 font-mono text-sm" />
                                </div>
                                <div className="space-y-1">
                                    <label htmlFor="pe-tier" className="block text-xs font-semibold text-slate-600">Tier Priority</label>
                                    <select id="pe-tier" value={editForm.data.tier_priority} onChange={(e) => editForm.setData('tier_priority', e.target.value)} className="min-h-[42px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm">
                                        {Object.entries(projectTiers).map(([val, label]) => (
                                            <option key={val} value={val}>{label}</option>
                                        ))}
                                    </select>
                                </div>
                                <div className="space-y-1">
                                    <label htmlFor="pe-status" className="block text-xs font-semibold text-slate-600">Status</label>
                                    <select id="pe-status" value={editForm.data.status} onChange={(e) => editForm.setData('status', e.target.value)} className="min-h-[42px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm">
                                        <option value="active">Active</option>
                                        <option value="on_hold">On Hold</option>
                                        <option value="archived">Archived</option>
                                    </select>
                                </div>
                            </div>
                            {user?.has_global_company_scope && (
                                <div className="space-y-1">
                                    <label htmlFor="pe-company" className="block text-xs font-semibold text-slate-600">Company</label>
                                    <SearchableSelect
                                        id="pe-company"
                                        name="company_id"
                                        value={editForm.data.company_id}
                                        onChange={(val) =>
                                            editForm.setData((prev) => ({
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
                                </div>
                            )}
                            {user?.has_global_branch_scope && (
                                <div className="space-y-1">
                                    <label htmlFor="pe-branch" className="block text-xs font-semibold text-slate-600">Branch</label>
                                    <SearchableSelect
                                        id="pe-branch"
                                        name="branch_id"
                                        value={editForm.data.branch_id}
                                        onChange={(val) => {
                                            const picked = branches.find((b) => String(b.id) === String(val));
                                            editForm.setData((prev) => ({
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
                                            ...editBranches.map((b) => ({ value: String(b.id), label: b.name, sublabel: b.code })),
                                        ]}
                                        searchPlaceholder="Search branch…"
                                        emptyText="No branches found for selected company"
                                    />
                                </div>
                            )}
                            <div className="space-y-1">
                                <label htmlFor="pe-desc" className="block text-xs font-semibold text-slate-600">Description</label>
                                <textarea id="pe-desc" rows={2} value={editForm.data.description} onChange={(e) => editForm.setData('description', e.target.value)} className="w-full rounded-lg border border-slate-300 p-3 text-sm" />
                            </div>
                            <button type="submit" disabled={editForm.processing} className="min-h-[40px] rounded-xl bg-slate-900 px-4 text-sm font-semibold text-white hover:bg-sky-600">
                                Save Project
                            </button>
                        </form>
                    ) : (
                        <p className="text-sm text-slate-600">{project.description || 'No description provided.'}</p>
                    )}
                </section>

                {/* Assign Project Team Member */}
                <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                    <h2 className="text-base font-bold text-slate-900">Assign Employee to Project</h2>
                    <p className="mt-1 text-xs text-slate-500">
                        Project Managers assigned here can configure website access permissions for websites in this project.
                    </p>
                    <form onSubmit={addMember} className="mt-4 space-y-3">
                        <div className="space-y-1">
                            <label htmlFor="pm-emp" className="block text-xs font-semibold text-slate-600">Employee / User *</label>
                            <SearchableSelect
                                id="pm-emp"
                                name="user_id"
                                value={memberForm.data.user_id}
                                onChange={(val) => memberForm.setData('user_id', val)}
                                options={[
                                    { value: '', label: 'Select user…' },
                                    ...employees.map((e) => ({ value: String(e.id), label: e.name, sublabel: e.email })),
                                ]}
                                searchPlaceholder="Search employee or user…"
                                emptyText="No eligible employees in this project's company/branch"
                            />
                            {memberForm.errors.user_id && <p role="alert" className="text-xs text-rose-600">{memberForm.errors.user_id}</p>}
                            {employees.length === 0 && (
                                <p className="text-[11px] text-amber-700">
                                    No active users currently belong to this project&apos;s company/branch workspace. Assign an employee to this company or add a workspace membership first.
                                </p>
                            )}
                        </div>
                        <div className="space-y-1">
                            <label htmlFor="pm-role" className="block text-xs font-semibold text-slate-600">Project Role</label>
                            <select id="pm-role" value={memberForm.data.project_role} onChange={(e) => memberForm.setData('project_role', e.target.value)} className="min-h-[42px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm">
                                <option value="member">Team Member</option>
                                {canEditProject && <option value="manager">Project Manager</option>}
                            </select>
                        </div>
                        <button type="submit" disabled={memberForm.processing} className="flex min-h-[42px] w-full items-center justify-center gap-2 rounded-xl bg-sky-600 px-4 text-sm font-semibold text-white hover:bg-sky-700">
                            <UserPlus className="h-4 w-4" aria-hidden="true" />
                            <span>Assign to Project</span>
                        </button>
                    </form>
                </section>
            </div>

            {/* Project Websites */}
            <section className="space-y-3">
                <h2 className="text-lg font-bold text-slate-900">Websites in This Project ({project.websites.length})</h2>
                <ResponsiveTable
                    caption="Websites linked to this project"
                    headers={['Website', 'Platform', 'Environment', 'Status', 'Last Connected', 'Actions']}
                    isEmpty={websitesPage.pagedItems.length === 0}
                    emptyText="No websites are attached to this project yet. Link websites from the Client Websites page."
                >
                    {websitesPage.pagedItems.map((site) => (
                        <tr key={site.id}>
                            <th scope="row" className="px-4 py-3 text-left font-medium">
                                <Link href={`/websites/${site.id}`} className="font-semibold text-slate-900 hover:text-sky-700">{site.name}</Link>
                                <div className="text-xs font-normal text-slate-500">{site.url}</div>
                            </th>
                            <td data-label="Platform" className="px-4 py-3 text-xs capitalize">
                                <div className="flex flex-wrap items-center gap-1">
                                    <span>{site.platform_type}</span>
                                    {site.cpanel_enabled && (
                                        <span className="rounded bg-orange-50 px-1.5 py-0.5 text-[10px] font-bold text-[#c2410c] ring-1 ring-orange-200/80">
                                            cPanel
                                        </span>
                                    )}
                                </div>
                            </td>
                            <td data-label="Environment" className="px-4 py-3 text-xs capitalize">{site.environment}</td>
                            <td data-label="Status" className="px-4 py-3"><StatusBadge status={site.connection_status} /></td>
                            <td data-label="Last Connected" className="px-4 py-3 text-xs text-slate-500">{formatDateTime(site.last_connected_at)}</td>
                            <td data-label="Actions" className="px-4 py-3 text-right whitespace-nowrap">
                                <div className="inline-flex items-center justify-end gap-1.5">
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
                <ClientPaginationBar
                    page={websitesPage.page}
                    totalPages={websitesPage.totalPages}
                    total={websitesPage.total}
                    from={websitesPage.from}
                    to={websitesPage.to}
                    onPageChange={websitesPage.setPage}
                />
            </section>

            {/* Project Team */}
            <section className="space-y-3">
                <h2 className="text-lg font-bold text-slate-900">Project Team ({project.members.length})</h2>
                <ResponsiveTable
                    caption="Employees assigned to project"
                    headers={['Employee', 'Platform Role', 'Project Role', 'Actions']}
                    isEmpty={membersPage.pagedItems.length === 0}
                    emptyText="No team members assigned yet."
                >
                    {membersPage.pagedItems.map((m) => (
                        <tr key={m.id}>
                            <th scope="row" className="px-4 py-3 text-left font-medium text-slate-900">
                                <div>{m.name}</div>
                                <div className="text-xs font-normal text-slate-500">{m.email}</div>
                            </th>
                            <td data-label="Platform Role" className="px-4 py-3 text-xs capitalize">{m.role.replace('_', ' ')}</td>
                            <td data-label="Project Role" className="px-4 py-3">
                                <span className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${m.project_role === 'manager' ? 'bg-indigo-50 text-indigo-800' : 'bg-slate-100 text-slate-700'}`}>
                                    {m.project_role === 'manager' ? 'Project Manager' : 'Member'}
                                </span>
                            </td>
                            <td data-label="Actions" className="px-4 py-3 text-right">
                                <ActionIconButton
                                    icon={UserMinus}
                                    label={`Remove ${m.name} from project`}
                                    onClick={() => router.delete(`/projects/${project.id}/members/${m.id}`)}
                                    variant="danger"
                                />
                            </td>
                        </tr>
                    ))}
                </ResponsiveTable>
                <ClientPaginationBar
                    page={membersPage.page}
                    totalPages={membersPage.totalPages}
                    total={membersPage.total}
                    from={membersPage.from}
                    to={membersPage.to}
                    onPageChange={membersPage.setPage}
                />
            </section>

            <ModalDialog open={showDelete} onClose={() => setShowDelete(false)} title="Delete Project?" description="Attached websites will remain registered as unassigned websites." maxWidth="max-w-md">
                <div className="flex justify-end gap-3 pt-2">
                    <button type="button" autoFocus onClick={() => setShowDelete(false)} className="min-h-[42px] rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700">Cancel</button>
                    <button
                        type="button"
                        disabled={deleting}
                        onClick={() => {
                            if (deleting) return;
                            router.delete(`/projects/${project.id}`, {
                                onStart: () => setDeleting(true),
                                onFinish: () => setDeleting(false),
                            });
                        }}
                        className="min-h-[42px] rounded-xl bg-rose-600 px-4 text-sm font-semibold text-white hover:bg-rose-700 disabled:opacity-60"
                    >
                        {deleting ? 'Deleting…' : 'Delete Project'}
                    </button>
                </div>
            </ModalDialog>
        </AppLayout>
    );
}
