import { useMemo, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Activity,
    ArrowLeft,
    ArrowUpRight,
    Briefcase,
    Building2,
    Check,
    Copy,
    Edit3,
    Eye,
    FolderKanban,
    Globe,
    KeyRound,
    Mail,
    MapPin,
    RefreshCw,
    Search,
    Server,
    ShieldCheck,
    Trash2,
    Users,
} from 'lucide-react';
import ActionIconButton from '@/Components/ActionIconButton';
import ActivityLogModal from '@/Components/ActivityLogModal';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import ClientPaginationBar, { useClientPagination } from '@/Components/ClientPagination';
import CompanyBadge from '@/Components/CompanyBadge';
import CountryRegionFields from '@/Components/CountryRegionFields';
import DetailTabs from '@/Components/DetailTabs';
import ModalDialog from '@/Components/ModalDialog';
import OneClickLoginButton from '@/Components/OneClickLoginButton';
import ResponsiveTable from '@/Components/ResponsiveTable';
import SearchableSelect from '@/Components/SearchableSelect';
import StatusBadge from '@/Components/StatusBadge';
import TierBadge from '@/Components/TierBadge';
import UniqueCodeInput from '@/Components/UniqueCodeInput';

export default function BranchesShow({
    branch,
    companies = [],
    employees = [],
    projects = [],
    websites = [],
    recentLogs = [],
    canManageBranches = false,
}) {
    const { auth } = usePage().props;
    const user = auth?.user;
    const [showEdit, setShowEdit] = useState(false);
    const [editCodeState, setEditCodeState] = useState({ checking: false, hasConflict: false });
    const [showRotateKey, setShowRotateKey] = useState(false);
    const [showDelete, setShowDelete] = useState(false);
    const [copiedKey, setCopiedKey] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [selectedLog, setSelectedLog] = useState(null);

    const [empQuery, setEmpQuery] = useState('');
    const [projQuery, setProjQuery] = useState('');
    const [siteQuery, setSiteQuery] = useState('');

    const editForm = useForm({
        company_id: branch.company_id ? String(branch.company_id) : '',
        name: branch.name || '',
        code: branch.code || '',
        status: branch.status || 'active',
        country: branch.country || '',
        region: branch.region || '',
        location: branch.location || '',
        contact_email: branch.contact_email || '',
        notes: branch.notes || '',
    });

    const filteredEmployees = useMemo(() => {
        const q = empQuery.trim().toLowerCase();
        if (!q) return employees;
        return employees.filter(
            (e) =>
                String(e.name || '').toLowerCase().includes(q) ||
                String(e.email || '').toLowerCase().includes(q) ||
                String(e.role_label || '').toLowerCase().includes(q)
        );
    }, [employees, empQuery]);

    const filteredProjects = useMemo(() => {
        const q = projQuery.trim().toLowerCase();
        if (!q) return projects;
        return projects.filter(
            (p) =>
                String(p.name || '').toLowerCase().includes(q) ||
                String(p.client_name || '').toLowerCase().includes(q) ||
                String(p.code || '').toLowerCase().includes(q)
        );
    }, [projects, projQuery]);

    const filteredWebsites = useMemo(() => {
        const q = siteQuery.trim().toLowerCase();
        if (!q) return websites;
        return websites.filter(
            (w) =>
                String(w.name || '').toLowerCase().includes(q) ||
                String(w.url || '').toLowerCase().includes(q) ||
                String(w.project?.name || '').toLowerCase().includes(q)
        );
    }, [websites, siteQuery]);

    const employeesPage = useClientPagination(filteredEmployees, 10);
    const projectsPage = useClientPagination(filteredProjects, 10);
    const websitesPage = useClientPagination(filteredWebsites, 10);
    const logsPage = useClientPagination(recentLogs, 10);

    const copyApiKey = async () => {
        if (!branch?.api_key) return;
        try {
            await navigator.clipboard.writeText(branch.api_key);
            setCopiedKey(true);
            setTimeout(() => setCopiedKey(false), 2000);
        } catch {
            // Clipboard unavailable
        }
    };

    const handleUpdate = (e) => {
        e.preventDefault();
        editForm.put(`/branches/${branch.id}`, {
            preserveScroll: true,
            onSuccess: () => setShowEdit(false),
        });
    };

    const isNonEmpty = branch.users_count > 0 || branch.projects_count > 0 || branch.websites_count > 0;

    const tabs = [
        {
            id: 'employees',
            label: 'Employees & Users',
            icon: Users,
            count: employees.length,
            content: (
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="relative min-w-[220px] flex-1">
                            <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                            <input
                                type="search"
                                value={empQuery}
                                onChange={(e) => {
                                    setEmpQuery(e.target.value);
                                    employeesPage.setPage(1);
                                }}
                                placeholder="Search employees & users in this branch…"
                                aria-label="Search branch employees"
                                className="min-h-[38px] w-full border pr-3 pl-9 text-sm"
                            />
                        </div>
                        <Link
                            href={`/users?branch_id=${branch.id}`}
                            className="inline-flex min-h-[38px] items-center gap-1 rounded-xl border border-zinc-200 bg-white px-3 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            <span>Open in Users</span>
                            <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
                        </Link>
                    </div>

                    <ResponsiveTable
                        caption={`Employees and users in ${branch.name}`}
                        headers={['Employee / User', 'Role', 'Status', '2FA', 'Last Login', 'Actions']}
                        isEmpty={employeesPage.pagedItems.length === 0}
                        emptyText={employees.length === 0 ? 'No employees assigned to this branch yet.' : 'No users match your search.'}
                    >
                        {employeesPage.pagedItems.map((emp) => (
                            <tr key={emp.id} className="hover:bg-zinc-50/70">
                                <th scope="row" className="px-4 py-3 text-left font-medium">
                                    <Link href={`/employees/${emp.id}`} className="font-semibold text-zinc-950 hover:text-sky-700">
                                        {emp.name}
                                    </Link>
                                    <div className="text-xs font-normal text-zinc-500">{emp.email}</div>
                                </th>
                                <td data-label="Role" className="px-4 py-3 text-xs font-semibold text-zinc-700">
                                    {emp.role_label}
                                </td>
                                <td data-label="Status" className="px-4 py-3">
                                    <StatusBadge status={emp.is_active ? 'active' : 'inactive'} label={emp.is_active ? 'Active' : 'Suspended'} />
                                </td>
                                <td data-label="2FA" className="px-4 py-3 text-xs">
                                    {emp.two_factor_enabled ? (
                                        <span className="inline-flex items-center gap-1 font-semibold text-emerald-700">
                                            <ShieldCheck className="h-3.5 w-3.5" aria-hidden="true" />
                                            Enabled
                                        </span>
                                    ) : (
                                        <span className="text-zinc-400">Not set</span>
                                    )}
                                </td>
                                <td data-label="Last Login" className="px-4 py-3 text-xs whitespace-nowrap text-zinc-500">
                                    {formatDateTime(emp.last_login_at)}
                                </td>
                                <td data-label="Actions" className="px-4 py-3 text-right">
                                    <ActionIconButton
                                        icon={Eye}
                                        label={`Manage ${emp.name}`}
                                        href={`/employees/${emp.id}`}
                                        variant="neutral"
                                    />
                                </td>
                            </tr>
                        ))}
                    </ResponsiveTable>

                    <ClientPaginationBar
                        page={employeesPage.page}
                        totalPages={employeesPage.totalPages}
                        total={employeesPage.total}
                        from={employeesPage.from}
                        to={employeesPage.to}
                        onPageChange={employeesPage.setPage}
                    />
                </div>
            ),
        },
        {
            id: 'projects',
            label: 'Projects',
            icon: FolderKanban,
            count: projects.length,
            content: (
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="relative min-w-[220px] flex-1">
                            <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                            <input
                                type="search"
                                value={projQuery}
                                onChange={(e) => {
                                    setProjQuery(e.target.value);
                                    projectsPage.setPage(1);
                                }}
                                placeholder="Search projects in this branch…"
                                aria-label="Search branch projects"
                                className="min-h-[38px] w-full border pr-3 pl-9 text-sm"
                            />
                        </div>
                        <Link
                            href={`/projects?branch_id=${branch.id}`}
                            className="inline-flex min-h-[38px] items-center gap-1 rounded-xl border border-zinc-200 bg-white px-3 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            <span>Open Projects</span>
                            <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
                        </Link>
                    </div>

                    <ResponsiveTable
                        caption={`Projects in ${branch.name}`}
                        headers={['Project', 'Client', 'Tier', 'Status', 'Sites / Team', 'Created', 'Actions']}
                        isEmpty={projectsPage.pagedItems.length === 0}
                        emptyText={projects.length === 0 ? 'No projects assigned to this branch yet.' : 'No projects match your search.'}
                    >
                        {projectsPage.pagedItems.map((p) => (
                            <tr key={p.id} className="hover:bg-zinc-50/70">
                                <th scope="row" className="px-4 py-3 text-left font-medium">
                                    <Link href={`/projects/${p.id}`} className="font-semibold text-zinc-950 hover:text-sky-700">
                                        {p.name}
                                    </Link>
                                    <div className="font-mono text-[11px] font-normal text-zinc-500">{p.code}</div>
                                </th>
                                <td data-label="Client" className="px-4 py-3 text-xs text-zinc-700">
                                    {p.client_name}
                                </td>
                                <td data-label="Tier" className="px-4 py-3">
                                    <TierBadge tier={p.tier_priority} compact />
                                </td>
                                <td data-label="Status" className="px-4 py-3">
                                    <StatusBadge status={p.status} />
                                </td>
                                <td data-label="Sites / Team" className="px-4 py-3 text-xs font-semibold text-zinc-700">
                                    {p.websites_count} site(s) • {p.users_count} user(s)
                                </td>
                                <td data-label="Created" className="px-4 py-3 text-xs whitespace-nowrap text-zinc-500">
                                    {formatDateTime(p.created_at)}
                                </td>
                                <td data-label="Actions" className="px-4 py-3 text-right">
                                    <ActionIconButton
                                        icon={Eye}
                                        label={`Manage ${p.name}`}
                                        href={`/projects/${p.id}`}
                                        variant="neutral"
                                    />
                                </td>
                            </tr>
                        ))}
                    </ResponsiveTable>

                    <ClientPaginationBar
                        page={projectsPage.page}
                        totalPages={projectsPage.totalPages}
                        total={projectsPage.total}
                        from={projectsPage.from}
                        to={projectsPage.to}
                        onPageChange={projectsPage.setPage}
                    />
                </div>
            ),
        },
        {
            id: 'websites',
            label: 'Websites',
            icon: Globe,
            count: websites.length,
            content: (
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="relative min-w-[220px] flex-1">
                            <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                            <input
                                type="search"
                                value={siteQuery}
                                onChange={(e) => {
                                    setSiteQuery(e.target.value);
                                    websitesPage.setPage(1);
                                }}
                                placeholder="Search websites in this branch…"
                                aria-label="Search branch websites"
                                className="min-h-[38px] w-full border pr-3 pl-9 text-sm"
                            />
                        </div>
                        <Link
                            href={`/websites?branch_id=${branch.id}`}
                            className="inline-flex min-h-[38px] items-center gap-1 rounded-xl border border-zinc-200 bg-white px-3 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            <span>Open Websites</span>
                            <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
                        </Link>
                    </div>

                    <ResponsiveTable
                        caption={`Websites in ${branch.name}`}
                        headers={['Website', 'Project', 'Platform / Env', 'Status', 'Updates', 'Actions']}
                        isEmpty={websitesPage.pagedItems.length === 0}
                        emptyText={websites.length === 0 ? 'No websites assigned to this branch yet.' : 'No websites match your search.'}
                    >
                        {websitesPage.pagedItems.map((site) => (
                            <tr key={site.id} className="hover:bg-zinc-50/70">
                                <th scope="row" className="px-4 py-3 text-left font-medium">
                                    <Link href={`/websites/${site.id}`} className="font-semibold text-zinc-950 hover:text-sky-700">
                                        {site.name}
                                    </Link>
                                    <div className="text-xs font-normal text-zinc-500">{site.url}</div>
                                </th>
                                <td data-label="Project" className="px-4 py-3 text-xs text-zinc-700">
                                    {site.project ? (
                                        <Link href={`/projects/${site.project.id}`} className="font-medium hover:text-sky-700">
                                            {site.project.name}
                                        </Link>
                                    ) : (
                                        <span className="text-zinc-400">—</span>
                                    )}
                                </td>
                                <td data-label="Platform / Env" className="px-4 py-3 text-xs capitalize text-zinc-600">
                                    {site.platform_type} • {site.environment}
                                </td>
                                <td data-label="Status" className="px-4 py-3">
                                    <StatusBadge status={site.connection_status} />
                                    {site.wp_version && <div className="mt-0.5 text-[11px] text-zinc-500">WP {site.wp_version}</div>}
                                </td>
                                <td data-label="Updates" className="px-4 py-3 text-xs whitespace-nowrap">
                                    {site.connection_status === 'connected' ? (
                                        site.total_updates_count > 0 ? (
                                            <span className="rounded-full bg-amber-50 px-2 py-0.5 font-semibold text-amber-800">
                                                {site.total_updates_count} update(s)
                                            </span>
                                        ) : (
                                            <span className="font-medium text-emerald-700">Up to date</span>
                                        )
                                    ) : (
                                        <span className="text-zinc-400">—</span>
                                    )}
                                </td>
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
                </div>
            ),
        },
        {
            id: 'activity',
            label: 'Recent Activity',
            icon: Activity,
            count: recentLogs.length,
            content: (
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <p className="text-xs text-zinc-500">Latest 30 platform and WordPress events recorded under {branch.name}.</p>
                        <Link
                            href={`/activity-logs?branch_id=${branch.id}`}
                            className="inline-flex items-center gap-1 text-xs font-semibold text-sky-700 hover:text-sky-800"
                        >
                            <span>Full Branch Activity Log</span>
                            <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
                        </Link>
                    </div>

                    <ResponsiveTable
                        caption={`Recent activity logs for ${branch.name}`}
                        headers={['Time', 'Source', 'Actor', 'Website', 'Event', 'Status', 'Message']}
                        isEmpty={logsPage.pagedItems.length === 0}
                        emptyText="No activity logs recorded for this branch yet."
                    >
                        {logsPage.pagedItems.map((log) => (
                            <tr key={log.id} className="hover:bg-zinc-50/70">
                                <th scope="row" className="px-4 py-3 text-left text-xs font-medium whitespace-nowrap text-zinc-500">
                                    {formatDateTime(log.created_at)}
                                </th>
                                <td data-label="Source" className="px-4 py-3 whitespace-nowrap">
                                    {log.source === 'wordpress' ? (
                                        <span className="inline-flex items-center gap-1 rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-semibold text-indigo-800">
                                            <Globe className="h-3 w-3" aria-hidden="true" /> WP
                                        </span>
                                    ) : (
                                        <span className="inline-flex items-center gap-1 rounded-full bg-zinc-100 px-2 py-0.5 text-[11px] font-semibold text-zinc-700">
                                            <Server className="h-3 w-3" aria-hidden="true" /> Platform
                                        </span>
                                    )}
                                </td>
                                <td data-label="Actor" className="px-4 py-3 text-xs font-medium text-zinc-800">
                                    {log.actor?.name || log.metadata?.wp_actor_email || 'System'}
                                </td>
                                <td data-label="Website" className="px-4 py-3 text-xs text-zinc-700">
                                    {log.website ? (
                                        <Link href={`/websites/${log.website.id}`} className="font-medium hover:text-sky-700">
                                            {log.website.name}
                                        </Link>
                                    ) : (
                                        <span className="text-zinc-400">—</span>
                                    )}
                                </td>
                                <td data-label="Event" className="px-4 py-3 font-mono text-xs text-zinc-600">
                                    {log.event}
                                </td>
                                <td data-label="Status" className="px-4 py-3">
                                    <StatusBadge status={log.status} />
                                </td>
                                <td data-label="Message" className="px-4 py-3 text-xs text-zinc-600">
                                    <button
                                        type="button"
                                        onClick={() => setSelectedLog(log)}
                                        className="group flex max-w-xs items-start gap-1.5 rounded-md text-left text-xs text-zinc-700 hover:text-sky-700"
                                    >
                                        <Eye className="mt-0.5 h-3.5 w-3.5 shrink-0 text-zinc-400 group-hover:text-sky-600" aria-hidden="true" />
                                        <span className="line-clamp-2 break-words underline decoration-zinc-300 decoration-dotted underline-offset-2">
                                            {log.message}
                                        </span>
                                    </button>
                                </td>
                            </tr>
                        ))}
                    </ResponsiveTable>

                    <ClientPaginationBar
                        page={logsPage.page}
                        totalPages={logsPage.totalPages}
                        total={logsPage.total}
                        from={logsPage.from}
                        to={logsPage.to}
                        onPageChange={logsPage.setPage}
                    />
                </div>
            ),
        },
    ];

    return (
        <AppLayout
            title={branch.name}
            subtitle={`Branch Workspace • Code: ${branch.code}${branch.company ? ` • ${branch.company.name}` : ''}`}
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <Link
                        href={
                            user?.can_view_companies
                                ? branch.company
                                    ? `/companies/${branch.company.id}`
                                    : '/companies'
                                : '/branches'
                        }
                        className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl border border-zinc-200 bg-white px-3.5 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                    >
                        <ArrowLeft className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>
                            {user?.can_view_companies
                                ? branch.company
                                    ? `Back to ${branch.company.name}`
                                    : 'Back to Companies'
                                : 'Back'}
                        </span>
                    </Link>

                    {canManageBranches && (
                        <>
                            <button
                                type="button"
                                onClick={() => setShowEdit(true)}
                                className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl border border-zinc-200 bg-white px-3.5 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                            >
                                <Edit3 className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Edit</span>
                            </button>

                            <button
                                type="button"
                                onClick={() => setShowDelete(true)}
                                className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-rose-600 px-3.5 text-xs font-semibold text-white hover:bg-rose-700"
                            >
                                <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Delete</span>
                            </button>
                        </>
                    )}
                </div>
            }
        >
            <Head title={`${branch.name} — Branch Details`} />

            {/* KPI Strip */}
            <section aria-label="Branch overview metrics" className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div className="rounded-2xl border border-zinc-200/80 bg-white p-4 shadow-2xs">
                    <div className="flex items-center justify-between">
                        <p className="text-xs font-medium text-zinc-500">Employees &amp; Users</p>
                        <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-sky-50 text-sky-700">
                            <Users className="h-4 w-4" aria-hidden="true" />
                        </span>
                    </div>
                    <p className="mt-2 text-2xl font-semibold tracking-tight text-zinc-950 tabular-nums">{branch.users_count}</p>
                    <p className="mt-0.5 text-[11px] text-zinc-400">{branch.active_users_count} active account(s)</p>
                </div>

                <div className="rounded-2xl border border-zinc-200/80 bg-white p-4 shadow-2xs">
                    <div className="flex items-center justify-between">
                        <p className="text-xs font-medium text-zinc-500">Client Websites</p>
                        <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700">
                            <Globe className="h-4 w-4" aria-hidden="true" />
                        </span>
                    </div>
                    <p className="mt-2 text-2xl font-semibold tracking-tight text-zinc-950 tabular-nums">{branch.websites_count}</p>
                    <p className="mt-0.5 text-[11px] text-zinc-400">{branch.connected_websites_count} connected &amp; online</p>
                </div>

                <div className="rounded-2xl border border-zinc-200/80 bg-white p-4 shadow-2xs">
                    <div className="flex items-center justify-between">
                        <p className="text-xs font-medium text-zinc-500">Projects</p>
                        <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-zinc-100 text-zinc-700">
                            <FolderKanban className="h-4 w-4" aria-hidden="true" />
                        </span>
                    </div>
                    <p className="mt-2 text-2xl font-semibold tracking-tight text-zinc-950 tabular-nums">{branch.projects_count}</p>
                    <p className="mt-0.5 text-[11px] text-zinc-400">Assigned to this branch</p>
                </div>

                <div className="rounded-2xl border border-zinc-200/80 bg-white p-4 shadow-2xs">
                    <div className="flex items-center justify-between">
                        <p className="text-xs font-medium text-zinc-500">Parent Company</p>
                        <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-indigo-50 text-indigo-700">
                            <Briefcase className="h-4 w-4" aria-hidden="true" />
                        </span>
                    </div>
                    <div className="mt-2">
                        {branch.company ? (
                            user?.can_view_companies ? (
                                <Link href={`/companies/${branch.company.id}`} className="text-sm font-semibold text-sky-700 hover:underline">
                                    {branch.company.name} &rarr;
                                </Link>
                            ) : (
                                <p className="text-sm font-semibold text-zinc-950">{branch.company.name}</p>
                            )
                        ) : (
                            <p className="text-sm font-semibold text-zinc-600">Server / Unassigned</p>
                        )}
                    </div>
                    <div className="mt-1.5 flex items-center gap-2">
                        <StatusBadge status={branch.status} />
                    </div>
                </div>
            </section>

            {/* Branch Profile & Dedicated WP API Key */}
            <section className="grid gap-5 lg:grid-cols-3">
                <div className="rounded-2xl border border-zinc-200/80 bg-white p-6 shadow-2xs lg:col-span-2">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-100 pb-3.5">
                        <div className="flex items-center gap-2.5">
                            <span className="flex h-9 w-9 items-center justify-center rounded-xl border border-zinc-200 bg-zinc-50 text-zinc-700">
                                <Building2 className="h-4 w-4" aria-hidden="true" />
                            </span>
                            <div>
                                <h2 className="text-base font-semibold text-zinc-950">Branch Overview</h2>
                                <p className="text-xs text-zinc-500">Operational metadata, location, and isolation scope.</p>
                            </div>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            {branch.company && (
                                user?.can_view_companies ? (
                                    <Link href={`/companies/${branch.company.id}`} className="hover:opacity-80">
                                        <CompanyBadge company={branch.company} />
                                    </Link>
                                ) : (
                                    <CompanyBadge company={branch.company} />
                                )
                            )}
                            <StatusBadge status={branch.status} />
                        </div>
                    </div>

                    <dl className="mt-4 grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                        <div>
                            <dt className="text-xs font-medium text-zinc-500">Branch Code</dt>
                            <dd className="mt-0.5 font-mono text-xs font-semibold text-zinc-900">{branch.code}</dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-zinc-500">Location / City</dt>
                            <dd className="mt-0.5 flex items-center gap-1.5 text-xs text-zinc-800">
                                <MapPin className="h-3.5 w-3.5 text-zinc-400" aria-hidden="true" />
                                <span>{branch.location || 'Not specified'}</span>
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-zinc-500">Country / Region</dt>
                            <dd className="mt-0.5 flex items-center gap-1.5 text-xs text-zinc-800">
                                <Globe className="h-3.5 w-3.5 text-zinc-400" aria-hidden="true" />
                                <span>
                                    {[branch.country, branch.region].filter(Boolean).join(' · ') || 'Not specified'}
                                </span>
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-zinc-500">Contact Email</dt>
                            <dd className="mt-0.5 flex items-center gap-1.5 text-xs text-zinc-800">
                                <Mail className="h-3.5 w-3.5 text-zinc-400" aria-hidden="true" />
                                {branch.contact_email ? (
                                    <a href={`mailto:${branch.contact_email}`} className="text-sky-700 hover:underline">
                                        {branch.contact_email}
                                    </a>
                                ) : (
                                    <span>Not specified</span>
                                )}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-zinc-500">Created On</dt>
                            <dd className="mt-0.5 text-xs text-zinc-700">
                                {formatDateTime(branch.created_at)}
                                {branch.creator ? ` by ${branch.creator.name}` : ''}
                            </dd>
                        </div>
                    </dl>

                    {branch.notes && (
                        <div className="mt-4 rounded-xl bg-zinc-50 px-3.5 py-2.5 text-xs text-zinc-600">
                            <strong className="text-zinc-800">Notes:</strong> {branch.notes}
                        </div>
                    )}
                </div>

                {/* Branch WP Auto-Connect Key Panel */}
                <div className="flex flex-col justify-between rounded-2xl border border-zinc-200/80 bg-white p-6 shadow-2xs">
                    <div>
                        <div className="flex items-center gap-2">
                            <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-indigo-50 text-indigo-700">
                                <KeyRound className="h-4 w-4" aria-hidden="true" />
                            </span>
                            <h2 className="text-base font-semibold text-zinc-950">Branch WP API Key</h2>
                        </div>
                        <p className="mt-2 text-xs leading-relaxed text-zinc-500">
                            Paste this branch key into ShieldPass Connect on any WordPress site to auto-bind new sites directly into{' '}
                            <strong className="text-zinc-800">{branch.name}</strong>.
                        </p>

                        {branch.api_key ? (
                            <div className="mt-3 rounded-xl border border-zinc-200 bg-zinc-50 p-3">
                                <code className="block break-all font-mono text-[11px] leading-relaxed text-zinc-800">
                                    {branch.api_key}
                                </code>
                            </div>
                        ) : (
                            <p className="mt-3 text-xs text-zinc-400">API key visible only to branch managers.</p>
                        )}
                    </div>

                    {canManageBranches && branch.api_key && (
                        <div className="mt-4 flex flex-wrap gap-2">
                            <button
                                type="button"
                                onClick={copyApiKey}
                                className="inline-flex min-h-[38px] flex-1 items-center justify-center gap-1.5 rounded-xl bg-zinc-950 px-3 text-xs font-semibold text-white hover:bg-zinc-800"
                            >
                                {copiedKey ? <Check className="h-3.5 w-3.5 text-emerald-400" /> : <Copy className="h-3.5 w-3.5" />}
                                <span>{copiedKey ? 'Copied Key' : 'Copy API Key'}</span>
                            </button>
                            <button
                                type="button"
                                onClick={() => setShowRotateKey(true)}
                                className="inline-flex min-h-[38px] items-center justify-center gap-1.5 rounded-xl border border-amber-300 bg-amber-50 px-3 text-xs font-semibold text-amber-900 hover:bg-amber-100"
                            >
                                <RefreshCw className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Rotate</span>
                            </button>
                        </div>
                    )}
                </div>
            </section>

            {/* Tabbed Resources Section */}
            <DetailTabs ariaLabel={`${branch.name} workspace sections`} tabs={tabs} defaultTab="employees" />

            <ActivityLogModal log={selectedLog} onClose={() => setSelectedLog(null)} />

            {/* Edit Branch Modal */}
            <ModalDialog
                open={showEdit}
                onClose={() => setShowEdit(false)}
                title={`Edit Branch — ${branch.name}`}
                description="Update branch details, code, country/region, parent company, or operational status."
                maxWidth="max-w-2xl"
            >
                <form onSubmit={handleUpdate} className="space-y-4">
                    {user?.has_global_company_scope && (
                        <div className="space-y-1">
                            <label htmlFor="eb-company" className="block text-xs font-semibold text-zinc-700">Company</label>
                            <SearchableSelect
                                id="eb-company"
                                name="company_id"
                                value={editForm.data.company_id}
                                onChange={(val) => editForm.setData('company_id', val)}
                                options={[
                                    { value: '', label: 'Server / Unassigned Company' },
                                    ...companies.map((c) => ({ value: String(c.id), label: c.name, sublabel: c.code })),
                                ]}
                                searchPlaceholder="Search company…"
                            />
                            {editForm.errors.company_id && <p className="text-xs text-rose-600">{editForm.errors.company_id}</p>}
                        </div>
                    )}

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1">
                            <label htmlFor="eb-name" className="block text-xs font-semibold text-zinc-700">Branch Name *</label>
                            <input
                                id="eb-name"
                                type="text"
                                required
                                value={editForm.data.name}
                                onChange={(e) => editForm.setData('name', e.target.value)}
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                            />
                            {editForm.errors.name && <p className="text-xs text-rose-600">{editForm.errors.name}</p>}
                        </div>
                        <UniqueCodeInput
                            id="eb-code"
                            label="Branch Code *"
                            entityType="branch"
                            value={editForm.data.code}
                            onChange={(val) => editForm.setData('code', val)}
                            ignoreId={branch.id}
                            initialCode={branch.code || ''}
                            active={showEdit}
                            required
                            serverError={editForm.errors.code}
                            onValidityChange={setEditCodeState}
                        />
                    </div>

                    <CountryRegionFields
                        idPrefix="eb"
                        data={editForm.data}
                        setData={editForm.setData}
                        errors={editForm.errors}
                    />

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1">
                            <label htmlFor="eb-email" className="block text-xs font-semibold text-zinc-700">Contact Email</label>
                            <input
                                id="eb-email"
                                type="email"
                                value={editForm.data.contact_email}
                                onChange={(e) => editForm.setData('contact_email', e.target.value)}
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                            />
                        </div>
                        <div className="space-y-1">
                            <label htmlFor="eb-status" className="block text-xs font-semibold text-zinc-700">Status</label>
                            <select
                                id="eb-status"
                                value={editForm.data.status}
                                onChange={(e) => editForm.setData('status', e.target.value)}
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 bg-white px-3 text-sm"
                            >
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="eb-notes" className="block text-xs font-semibold text-zinc-700">Notes</label>
                        <textarea
                            id="eb-notes"
                            rows={2}
                            value={editForm.data.notes}
                            onChange={(e) => editForm.setData('notes', e.target.value)}
                            className="w-full rounded-xl border border-zinc-200 px-3 py-2 text-sm"
                        />
                    </div>

                    <div className="flex justify-end gap-2 border-t border-zinc-100 pt-4">
                        <button type="button" onClick={() => setShowEdit(false)} className="min-h-[38px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700">
                            Cancel
                        </button>
                        <button type="submit" disabled={editForm.processing || editCodeState.checking || editCodeState.hasConflict} className="min-h-[38px] rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800 disabled:opacity-60">
                            {editForm.processing ? 'Saving…' : 'Save Changes'}
                        </button>
                    </div>
                </form>
            </ModalDialog>

            {/* Rotate Branch API Key Modal */}
            <ModalDialog
                open={showRotateKey}
                onClose={() => setShowRotateKey(false)}
                title="Rotate Branch WordPress API Key?"
                description="Already-connected websites stay online. Only new site auto-connections will require the new branch key."
                maxWidth="max-w-md"
            >
                <div className="flex justify-end gap-2 pt-2">
                    <button type="button" autoFocus onClick={() => setShowRotateKey(false)} className="min-h-[38px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700">
                        Cancel
                    </button>
                    <button
                        type="button"
                        onClick={() => router.post(`/branches/${branch.id}/rotate-key`, {}, { preserveScroll: true, onSuccess: () => setShowRotateKey(false) })}
                        className="min-h-[38px] rounded-xl bg-amber-600 px-4 text-xs font-semibold text-white hover:bg-amber-700"
                    >
                        Rotate Key
                    </button>
                </div>
            </ModalDialog>

            {/* Delete Branch Modal */}
            <ModalDialog
                open={showDelete}
                onClose={() => setShowDelete(false)}
                title={`Delete ${branch.name}?`}
                description="A branch can only be deleted once all employees, projects, and websites have been reassigned."
                maxWidth="max-w-md"
            >
                <div className="space-y-4">
                    {isNonEmpty && (
                        <div className="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                            This branch currently holds <strong>{branch.users_count} employee(s)</strong>,{' '}
                            <strong>{branch.projects_count} project(s)</strong>, and{' '}
                            <strong>{branch.websites_count} website(s)</strong>. Reassign them before deleting.
                        </div>
                    )}
                    <div className="flex justify-end gap-2">
                        <button type="button" autoFocus onClick={() => setShowDelete(false)} className="min-h-[38px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700">
                            Cancel
                        </button>
                        <button
                            type="button"
                            disabled={deleting}
                            onClick={() => {
                                if (deleting) return;
                                router.delete(`/branches/${branch.id}`, {
                                    onStart: () => setDeleting(true),
                                    onFinish: () => setDeleting(false),
                                });
                            }}
                            className="min-h-[38px] rounded-xl bg-rose-600 px-4 text-xs font-semibold text-white hover:bg-rose-700 disabled:opacity-60"
                        >
                            {deleting ? 'Deleting…' : 'Delete Branch'}
                        </button>
                    </div>
                </div>
            </ModalDialog>
        </AppLayout>
    );
}
