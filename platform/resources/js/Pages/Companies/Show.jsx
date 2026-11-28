import { useMemo, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Activity,
    ArrowLeft,
    ArrowUpRight,
    Ban,
    Briefcase,
    Building2,
    Check,
    CheckCircle2,
    Copy,
    Edit3,
    ExternalLink,
    Eye,
    FolderKanban,
    Globe,
    KeyRound,
    Mail,
    MapPin,
    Plus,
    RefreshCw,
    Save,
    Search,
    Server,
    ShieldCheck,
    Trash2,
    Upload,
    Users,
} from 'lucide-react';
import ActionIconButton from '@/Components/ActionIconButton';
import ActivityLogModal from '@/Components/ActivityLogModal';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import BranchBadge from '@/Components/BranchBadge';
import ClientPaginationBar, { useClientPagination } from '@/Components/ClientPagination';
import CountryRegionFields from '@/Components/CountryRegionFields';
import CsvImportModal from '@/Components/CsvImportModal';
import DetailTabs from '@/Components/DetailTabs';
import ModalDialog from '@/Components/ModalDialog';
import OneClickLoginButton from '@/Components/OneClickLoginButton';
import ResponsiveTable from '@/Components/ResponsiveTable';
import StatusBadge from '@/Components/StatusBadge';
import TierBadge from '@/Components/TierBadge';
import UniqueCodeInput from '@/Components/UniqueCodeInput';
import WpSecurityPolicyCard from '@/Components/WpSecurityPolicyCard';

function QuotaBar({ count, limit, tone = 'bg-zinc-900' }) {
    if (!limit) {
        return <p className="mt-1 text-[11px] text-zinc-400">Unlimited quota</p>;
    }
    const pct = Math.min(100, Math.round((count / limit) * 100));
    const barColor = pct >= 90 ? 'bg-rose-600' : pct >= 75 ? 'bg-amber-500' : tone;
    return (
        <div className="mt-2 space-y-1">
            <div className="h-1.5 w-full overflow-hidden rounded-full bg-zinc-100">
                <div className={`h-full rounded-full transition-all ${barColor}`} style={{ width: `${pct}%` }} />
            </div>
            <p className="text-[11px] text-zinc-500 tabular-nums">
                {count} of {limit} used ({pct}%)
            </p>
        </div>
    );
}

export default function CompaniesShow({
    company,
    branches = [],
    employees = [],
    projects = [],
    websites = [],
    recentLogs = [],
    wpSecurityPolicy = null,
    globalWpSecurityPolicy = null,
    wpRoles = {},
    canManageCompanies = false,
    canManageBranches = false,
}) {
    const [showEdit, setShowEdit] = useState(false);
    const [showNewBranch, setShowNewBranch] = useState(false);
    const [showCsvBranchImport, setShowCsvBranchImport] = useState(false);
    const [editingBranch, setEditingBranch] = useState(null);
    const [editCoCodeState, setEditCoCodeState] = useState({ checking: false, hasConflict: false });
    const [createBrCodeState, setCreateBrCodeState] = useState({ checking: false, hasConflict: false });
    const [editBrCodeState, setEditBrCodeState] = useState({ checking: false, hasConflict: false });
    const [rotatingBranch, setRotatingBranch] = useState(null);
    const [deletingBranch, setDeletingBranch] = useState(null);
    const [copiedBranchId, setCopiedBranchId] = useState(null);
    const [showSuspend, setShowSuspend] = useState(false);
    const [showRotateKey, setShowRotateKey] = useState(false);
    const [showDelete, setShowDelete] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [copiedKey, setCopiedKey] = useState(false);
    const [selectedLog, setSelectedLog] = useState(null);

    // Live tab search filters
    const [branchQuery, setBranchQuery] = useState('');
    const [empQuery, setEmpQuery] = useState('');
    const [projQuery, setProjQuery] = useState('');
    const [siteQuery, setSiteQuery] = useState('');

    const editForm = useForm({
        name: company.name || '',
        code: company.code || '',
        status: company.status || 'active',
        contact_email: company.contact_email || '',
        website_url: company.website_url || '',
        country: company.country || '',
        region: company.region || '',
        location: company.location || '',
        max_branches: company.max_branches ?? '',
        max_websites: company.max_websites ?? '',
        max_users: company.max_users ?? '',
        notes: company.notes || '',
    });

    const branchForm = useForm({
        company_id: String(company.id),
        name: '',
        code: '',
        status: 'active',
        country: '',
        region: '',
        location: '',
        contact_email: '',
        notes: '',
    });

    const editBranchForm = useForm({
        company_id: String(company.id),
        name: '',
        code: '',
        status: 'active',
        country: '',
        region: '',
        location: '',
        contact_email: '',
        notes: '',
    });

    const wpSecurityForm = useForm({
        wp_policy_override: Boolean(wpSecurityPolicy?.wp_policy_override ?? false),
        wp_password_rotation_enabled: Boolean(wpSecurityPolicy?.wp_password_rotation_enabled ?? false),
        wp_password_rotation_roles: Array.isArray(wpSecurityPolicy?.wp_password_rotation_roles)
            ? wpSecurityPolicy.wp_password_rotation_roles
            : ['administrator', 'editor', 'author', 'contributor'],
        wp_password_rotation_interval_minutes: wpSecurityPolicy?.wp_password_rotation_interval_minutes ?? 60,
        wp_session_destroy_after_login: Boolean(wpSecurityPolicy?.wp_session_destroy_after_login ?? false),
        wp_session_ttl_minutes: wpSecurityPolicy?.wp_session_ttl_minutes ?? 60,
        wp_block_login_page: Boolean(wpSecurityPolicy?.wp_block_login_page ?? false),
        wp_block_login_title: wpSecurityPolicy?.wp_block_login_title || '',
        wp_block_login_message: wpSecurityPolicy?.wp_block_login_message || '',
        wp_block_login_platform_url: wpSecurityPolicy?.wp_block_login_platform_url || '',
        wp_block_user_management: Boolean(wpSecurityPolicy?.wp_block_user_management ?? true),
    });

    const handleSaveWpSecurity = (e) => {
        e.preventDefault();
        wpSecurityForm.put(`/companies/${company.id}/wp-security`, {
            preserveScroll: true,
        });
    };

    const openEditBranch = (branch) => {
        setEditingBranch(branch);
        editBranchForm.setData({
            company_id: String(company.id),
            name: branch.name || '',
            code: branch.code || '',
            status: branch.status || 'active',
            country: branch.country || '',
            region: branch.region || '',
            location: branch.location || '',
            contact_email: branch.contact_email || '',
            notes: branch.notes || '',
        });
        editBranchForm.clearErrors();
    };

    const handleUpdateBranch = (e) => {
        e.preventDefault();
        if (!editingBranch) return;
        editBranchForm.put(`/branches/${editingBranch.id}`, {
            preserveScroll: true,
            onSuccess: () => setEditingBranch(null),
        });
    };

    const copyBranchKey = async (branch) => {
        if (!branch?.api_key) return;
        try {
            await navigator.clipboard.writeText(branch.api_key);
            setCopiedBranchId(branch.id);
            setTimeout(() => setCopiedBranchId(null), 2000);
        } catch {
            // Clipboard unavailable
        }
    };

    const filteredBranches = useMemo(() => {
        const q = branchQuery.trim().toLowerCase();
        if (!q) return branches;
        return branches.filter(
            (b) =>
                String(b.name || '').toLowerCase().includes(q) ||
                String(b.code || '').toLowerCase().includes(q) ||
                String(b.location || '').toLowerCase().includes(q)
        );
    }, [branches, branchQuery]);

    const filteredEmployees = useMemo(() => {
        const q = empQuery.trim().toLowerCase();
        if (!q) return employees;
        return employees.filter(
            (e) =>
                String(e.name || '').toLowerCase().includes(q) ||
                String(e.email || '').toLowerCase().includes(q) ||
                String(e.role_label || '').toLowerCase().includes(q) ||
                String(e.branch?.name || '').toLowerCase().includes(q)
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
                String(w.branch?.name || '').toLowerCase().includes(q)
        );
    }, [websites, siteQuery]);

    const branchesPage = useClientPagination(filteredBranches, 10);
    const employeesPage = useClientPagination(filteredEmployees, 10);
    const projectsPage = useClientPagination(filteredProjects, 10);
    const websitesPage = useClientPagination(filteredWebsites, 10);
    const logsPage = useClientPagination(recentLogs, 10);

    const copyApiKey = async () => {
        if (!company?.api_key) return;
        try {
            await navigator.clipboard.writeText(company.api_key);
            setCopiedKey(true);
            setTimeout(() => setCopiedKey(false), 2000);
        } catch {
            // Clipboard unavailable
        }
    };

    const handleUpdate = (e) => {
        e.preventDefault();
        editForm.put(`/companies/${company.id}`, {
            preserveScroll: true,
            onSuccess: () => setShowEdit(false),
        });
    };

    const handleCreateBranch = (e) => {
        e.preventDefault();
        branchForm.post('/branches', {
            preserveScroll: true,
            onSuccess: () => {
                branchForm.reset('name', 'code', 'location', 'contact_email', 'notes');
                setShowNewBranch(false);
            },
        });
    };

    const isNonEmpty =
        company.branches_count > 0 ||
        company.users_count > 0 ||
        company.projects_count > 0 ||
        company.websites_count > 0;

    const tabs = [
        {
            id: 'branches',
            label: 'Branches',
            icon: Building2,
            count: branches.length,
            content: (
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="relative min-w-[220px] flex-1">
                            <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                            <input
                                type="search"
                                value={branchQuery}
                                onChange={(e) => {
                                    setBranchQuery(e.target.value);
                                    branchesPage.setPage(1);
                                }}
                                placeholder="Search branches in this company…"
                                aria-label="Search company branches"
                                className="min-h-[38px] w-full border pr-3 pl-9 text-sm"
                            />
                        </div>
                        <div className="flex items-center gap-2">
                            {canManageBranches && (
                                <>
                                    <button
                                        type="button"
                                        onClick={() => setShowCsvBranchImport(true)}
                                        className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl border border-zinc-200 bg-white px-3.5 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                                    >
                                        <Upload className="h-3.5 w-3.5" aria-hidden="true" />
                                        <span>CSV Import</span>
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setShowNewBranch(true)}
                                        className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-zinc-950 px-3.5 text-xs font-semibold text-white hover:bg-zinc-800"
                                    >
                                        <Plus className="h-3.5 w-3.5" aria-hidden="true" />
                                        <span>Add Branch</span>
                                    </button>
                                </>
                            )}
                        </div>
                    </div>

                    <ResponsiveTable
                        caption={`Branches inside ${company.name}`}
                        headers={[
                            'Branch',
                            'Status',
                            'Resources',
                            ...(canManageBranches ? ['Branch WP API Key'] : []),
                            'Created',
                            'Actions',
                        ]}
                        isEmpty={branchesPage.pagedItems.length === 0}
                        emptyText={branches.length === 0 ? 'No branches created for this company yet.' : 'No branches match your search.'}
                    >
                        {branchesPage.pagedItems.map((b) => (
                            <tr key={b.id} className="hover:bg-zinc-50/70">
                                <th scope="row" className="px-4 py-3 text-left font-medium">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Link href={`/branches/${b.id}`} className="font-semibold text-zinc-950 hover:text-sky-700">
                                            {b.name}
                                        </Link>
                                        <span className="rounded-md border border-zinc-200 bg-zinc-50 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-zinc-600">
                                            {b.code}
                                        </span>
                                    </div>
                                    {(b.location || b.country || b.region) && (
                                        <div className="mt-0.5 text-xs font-normal text-zinc-500">
                                            {[b.location, b.country, b.region].filter(Boolean).join(' · ')}
                                        </div>
                                    )}
                                </th>
                                <td data-label="Status" className="px-4 py-3">
                                    <StatusBadge status={b.status} />
                                </td>
                                <td data-label="Resources" className="px-4 py-3 text-xs text-zinc-700">
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        <span className="inline-flex items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2 py-0.5 font-medium">
                                            <Users className="h-3 w-3 text-zinc-400" aria-hidden="true" />
                                            {b.users_count}
                                        </span>
                                        <span className="inline-flex items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2 py-0.5 font-medium">
                                            <FolderKanban className="h-3 w-3 text-zinc-400" aria-hidden="true" />
                                            {b.projects_count}
                                        </span>
                                        <span className="inline-flex items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2 py-0.5 font-medium">
                                            <Globe className="h-3 w-3 text-zinc-400" aria-hidden="true" />
                                            {b.websites_count}
                                        </span>
                                    </div>
                                </td>
                                {canManageBranches && (
                                    <td data-label="Branch WP API Key" className="px-4 py-3">
                                        {b.api_key ? (
                                            <div className="flex items-center gap-1.5">
                                                <code className="max-w-[130px] truncate rounded-lg border border-zinc-200 bg-zinc-50 px-2 py-1 font-mono text-[11px] text-zinc-700">
                                                    {b.api_key}
                                                </code>
                                                <ActionIconButton
                                                    icon={copiedBranchId === b.id ? Check : Copy}
                                                    label={copiedBranchId === b.id ? 'Copied Branch API Key' : 'Copy Branch WP API Key'}
                                                    onClick={() => copyBranchKey(b)}
                                                    variant={copiedBranchId === b.id ? 'success' : 'neutral'}
                                                />
                                                <ActionIconButton
                                                    icon={RefreshCw}
                                                    label={`Rotate API Key for ${b.name}`}
                                                    onClick={() => setRotatingBranch(b)}
                                                    variant="warning"
                                                />
                                            </div>
                                        ) : (
                                            <span className="text-xs text-zinc-400">—</span>
                                        )}
                                    </td>
                                )}
                                <td data-label="Created" className="px-4 py-3 text-xs whitespace-nowrap text-zinc-500">
                                    {formatDateTime(b.created_at)}
                                </td>
                                <td data-label="Actions" className="px-4 py-3 text-right whitespace-nowrap">
                                    <div className="inline-flex items-center justify-end gap-1.5">
                                        <ActionIconButton
                                            icon={Eye}
                                            label={`View ${b.name} Details`}
                                            href={`/branches/${b.id}`}
                                            variant="neutral"
                                        />
                                        {canManageBranches && (
                                            <>
                                                <ActionIconButton
                                                    icon={Edit3}
                                                    label={`Edit ${b.name}`}
                                                    onClick={() => openEditBranch(b)}
                                                    variant="neutral"
                                                />
                                                <ActionIconButton
                                                    icon={Trash2}
                                                    label={`Delete ${b.name}`}
                                                    onClick={() => setDeletingBranch(b)}
                                                    variant="danger"
                                                />
                                            </>
                                        )}
                                    </div>
                                </td>
                            </tr>
                        ))}
                    </ResponsiveTable>

                    <ClientPaginationBar
                        page={branchesPage.page}
                        totalPages={branchesPage.totalPages}
                        total={branchesPage.total}
                        from={branchesPage.from}
                        to={branchesPage.to}
                        onPageChange={branchesPage.setPage}
                    />
                </div>
            ),
        },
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
                                placeholder="Search employees & users in this company…"
                                aria-label="Search company employees"
                                className="min-h-[38px] w-full border pr-3 pl-9 text-sm"
                            />
                        </div>
                        <Link
                            href={`/users?company_id=${company.id}`}
                            className="inline-flex min-h-[38px] items-center gap-1 rounded-xl border border-zinc-200 bg-white px-3 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            <span>Manage in Users</span>
                            <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
                        </Link>
                    </div>

                    <ResponsiveTable
                        caption={`Employees and users in ${company.name}`}
                        headers={['Employee / User', 'Role', 'Branch', 'Status', '2FA', 'Last Login', 'Actions']}
                        isEmpty={employeesPage.pagedItems.length === 0}
                        emptyText={employees.length === 0 ? 'No users assigned to this company yet.' : 'No users match your search.'}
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
                                <td data-label="Branch" className="px-4 py-3">
                                    {emp.branch ? (
                                        <Link href={`/branches/${emp.branch.id}`} className="hover:opacity-80">
                                            <BranchBadge branch={emp.branch} />
                                        </Link>
                                    ) : (
                                        <BranchBadge branch={null} fallback="All Branches" />
                                    )}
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
                                placeholder="Search projects in this company…"
                                aria-label="Search company projects"
                                className="min-h-[38px] w-full border pr-3 pl-9 text-sm"
                            />
                        </div>
                        <Link
                            href={`/projects?company_id=${company.id}`}
                            className="inline-flex min-h-[38px] items-center gap-1 rounded-xl border border-zinc-200 bg-white px-3 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            <span>Open Projects</span>
                            <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
                        </Link>
                    </div>

                    <ResponsiveTable
                        caption={`Projects in ${company.name}`}
                        headers={['Project', 'Client', 'Branch', 'Tier', 'Status', 'Sites / Team', 'Actions']}
                        isEmpty={projectsPage.pagedItems.length === 0}
                        emptyText={projects.length === 0 ? 'No projects assigned to this company yet.' : 'No projects match your search.'}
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
                                <td data-label="Branch" className="px-4 py-3">
                                    {p.branch ? (
                                        <Link href={`/branches/${p.branch.id}`} className="hover:opacity-80">
                                            <BranchBadge branch={p.branch} />
                                        </Link>
                                    ) : (
                                        <BranchBadge branch={null} fallback="Company HQ" />
                                    )}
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
                                placeholder="Search websites in this company…"
                                aria-label="Search company websites"
                                className="min-h-[38px] w-full border pr-3 pl-9 text-sm"
                            />
                        </div>
                        <Link
                            href={`/websites?company_id=${company.id}`}
                            className="inline-flex min-h-[38px] items-center gap-1 rounded-xl border border-zinc-200 bg-white px-3 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            <span>Open Websites</span>
                            <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
                        </Link>
                    </div>

                    <ResponsiveTable
                        caption={`Websites in ${company.name}`}
                        headers={['Website', 'Branch', 'Project', 'Status', 'Updates', 'Actions']}
                        isEmpty={websitesPage.pagedItems.length === 0}
                        emptyText={websites.length === 0 ? 'No websites connected to this company yet.' : 'No websites match your search.'}
                    >
                        {websitesPage.pagedItems.map((site) => (
                            <tr key={site.id} className="hover:bg-zinc-50/70">
                                <th scope="row" className="px-4 py-3 text-left font-medium">
                                    <Link href={`/websites/${site.id}`} className="font-semibold text-zinc-950 hover:text-sky-700">
                                        {site.name}
                                    </Link>
                                    <div className="text-xs font-normal text-zinc-500">{site.url}</div>
                                </th>
                                <td data-label="Branch" className="px-4 py-3">
                                    {site.branch ? (
                                        <Link href={`/branches/${site.branch.id}`} className="hover:opacity-80">
                                            <BranchBadge branch={site.branch} />
                                        </Link>
                                    ) : (
                                        <BranchBadge branch={null} fallback="Company HQ" />
                                    )}
                                </td>
                                <td data-label="Project" className="px-4 py-3 text-xs text-zinc-700">
                                    {site.project ? (
                                        <Link href={`/projects/${site.project.id}`} className="font-medium hover:text-sky-700">
                                            {site.project.name}
                                        </Link>
                                    ) : (
                                        <span className="text-zinc-400">—</span>
                                    )}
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
                        <p className="text-xs text-zinc-500">Latest 30 audit and WordPress events recorded under {company.name}.</p>
                        <Link
                            href={`/activity-logs?company_id=${company.id}`}
                            className="inline-flex items-center gap-1 text-xs font-semibold text-sky-700 hover:text-sky-800"
                        >
                            <span>Full Company Activity Log</span>
                            <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
                        </Link>
                    </div>

                    <ResponsiveTable
                        caption={`Recent activity logs for ${company.name}`}
                        headers={['Time', 'Source', 'Actor', 'Branch', 'Event', 'Status', 'Message']}
                        isEmpty={logsPage.pagedItems.length === 0}
                        emptyText="No activity logs recorded for this company yet."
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
                                <td data-label="Branch" className="px-4 py-3">
                                    {log.branch ? <BranchBadge branch={log.branch} /> : <span className="text-xs text-zinc-400">—</span>}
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
        {
            id: 'wp-security',
            label: 'WP Security Settings',
            icon: KeyRound,
            content: (
                <form onSubmit={handleSaveWpSecurity} className="space-y-4">
                    <WpSecurityPolicyCard
                        idPrefix={`co-${company.id}-wp-sec`}
                        title={`${company.name} — WordPress Password Rotation & Ephemeral Login Sessions`}
                        subtitle="Inherit the server-wide Global policy or toggle Override On to enforce company-specific role rotation, interval duration, and post-login session destruction."
                        data={wpSecurityForm.data}
                        setData={wpSecurityForm.setData}
                        errors={wpSecurityForm.errors}
                        wpRoles={wpRoles}
                        isCompanyOverride
                        globalPolicy={globalWpSecurityPolicy}
                        readOnly={!canManageCompanies}
                        footer={
                            canManageCompanies ? (
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <p className="text-xs text-zinc-500">
                                        Applied automatically to all websites in {company.name} on SSO login, verify, and health sync.
                                    </p>
                                    <button
                                        type="submit"
                                        disabled={wpSecurityForm.processing}
                                        className="inline-flex min-h-[38px] items-center gap-2 rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800 disabled:opacity-60"
                                    >
                                        <Save className="h-3.5 w-3.5" aria-hidden="true" />
                                        <span>{wpSecurityForm.processing ? 'Saving…' : 'Save Company WP Security'}</span>
                                    </button>
                                </div>
                            ) : null
                        }
                    />
                </form>
            ),
        },
    ];

    return (
        <AppLayout
            title={company.name}
            subtitle={`Company Workspace • Code: ${company.code}`}
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <Link
                        href="/companies"
                        className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl border border-zinc-200 bg-white px-3.5 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                    >
                        <ArrowLeft className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Back</span>
                    </Link>

                    {canManageCompanies && (
                        <>
                            <button
                                type="button"
                                onClick={() => setShowEdit(true)}
                                className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl border border-zinc-200 bg-white px-3.5 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                            >
                                <Edit3 className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Edit</span>
                            </button>

                            {company.status === 'active' ? (
                                <button
                                    type="button"
                                    onClick={() => setShowSuspend(true)}
                                    className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl border border-amber-300 bg-amber-50 px-3.5 text-xs font-semibold text-amber-900 hover:bg-amber-100"
                                >
                                    <Ban className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>Suspend</span>
                                </button>
                            ) : (
                                <button
                                    type="button"
                                    onClick={() => router.post(`/companies/${company.id}/activate`, {}, { preserveScroll: true })}
                                    className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 text-xs font-semibold text-white hover:bg-emerald-700"
                                >
                                    <CheckCircle2 className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>Activate</span>
                                </button>
                            )}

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
            <Head title={`${company.name} — Company Details`} />

            {company.status === 'suspended' && (
                <div role="status" className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-rose-200 bg-rose-50 px-5 py-3.5 text-xs text-rose-900">
                    <div className="flex items-center gap-2.5">
                        <Ban className="h-4 w-4 shrink-0 text-rose-600" aria-hidden="true" />
                        <span>
                            <strong>Company Suspended:</strong> All user logins and WordPress auto-connect registrations for{' '}
                            <strong>{company.name}</strong> are currently blocked
                            {company.suspended_at ? ` (since ${formatDateTime(company.suspended_at)})` : ''}.
                        </span>
                    </div>
                    {canManageCompanies && (
                        <button
                            type="button"
                            onClick={() => router.post(`/companies/${company.id}/activate`, {}, { preserveScroll: true })}
                            className="inline-flex min-h-[32px] items-center gap-1.5 rounded-lg bg-emerald-600 px-3 text-xs font-semibold text-white hover:bg-emerald-700"
                        >
                            <CheckCircle2 className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Reactivate Now</span>
                        </button>
                    )}
                </div>
            )}

            {/* KPI & Resource Quota Strip */}
            <section aria-label="Company metrics and quotas" className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div className="rounded-2xl border border-zinc-200/80 bg-white p-4 shadow-2xs">
                    <div className="flex items-center justify-between">
                        <p className="text-xs font-medium text-zinc-500">Branches</p>
                        <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-indigo-50 text-indigo-700">
                            <Building2 className="h-4 w-4" aria-hidden="true" />
                        </span>
                    </div>
                    <p className="mt-2 text-2xl font-semibold tracking-tight text-zinc-950 tabular-nums">
                        {company.branches_count}
                    </p>
                    <QuotaBar count={company.branches_count} limit={company.max_branches} tone="bg-indigo-600" />
                </div>

                <div className="rounded-2xl border border-zinc-200/80 bg-white p-4 shadow-2xs">
                    <div className="flex items-center justify-between">
                        <p className="text-xs font-medium text-zinc-500">Employees &amp; Users</p>
                        <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-sky-50 text-sky-700">
                            <Users className="h-4 w-4" aria-hidden="true" />
                        </span>
                    </div>
                    <p className="mt-2 text-2xl font-semibold tracking-tight text-zinc-950 tabular-nums">
                        {company.users_count}
                        <span className="ml-1.5 text-xs font-normal text-zinc-400">({company.active_users_count} active)</span>
                    </p>
                    <QuotaBar count={company.users_count} limit={company.max_users} tone="bg-sky-600" />
                </div>

                <div className="rounded-2xl border border-zinc-200/80 bg-white p-4 shadow-2xs">
                    <div className="flex items-center justify-between">
                        <p className="text-xs font-medium text-zinc-500">Client Websites</p>
                        <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700">
                            <Globe className="h-4 w-4" aria-hidden="true" />
                        </span>
                    </div>
                    <p className="mt-2 text-2xl font-semibold tracking-tight text-zinc-950 tabular-nums">
                        {company.websites_count}
                        <span className="ml-1.5 text-xs font-normal text-zinc-400">({company.connected_websites_count} connected)</span>
                    </p>
                    <QuotaBar count={company.websites_count} limit={company.max_websites} tone="bg-emerald-600" />
                </div>

                <div className="rounded-2xl border border-zinc-200/80 bg-white p-4 shadow-2xs">
                    <div className="flex items-center justify-between">
                        <p className="text-xs font-medium text-zinc-500">Client Projects</p>
                        <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-zinc-100 text-zinc-700">
                            <FolderKanban className="h-4 w-4" aria-hidden="true" />
                        </span>
                    </div>
                    <p className="mt-2 text-2xl font-semibold tracking-tight text-zinc-950 tabular-nums">
                        {company.projects_count}
                    </p>
                    <div className="mt-1.5 flex items-center gap-2">
                        <StatusBadge status={company.status} />
                    </div>
                </div>
            </section>

            {/* Profile Overview & Company WP API Key */}
            <section className="grid gap-5 lg:grid-cols-3">
                <div className="rounded-2xl border border-zinc-200/80 bg-white p-6 shadow-2xs lg:col-span-2">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-100 pb-3.5">
                        <div className="flex items-center gap-2.5">
                            <span className="flex h-9 w-9 items-center justify-center rounded-xl border border-sky-200/80 bg-sky-50 text-sky-700">
                                <Briefcase className="h-4 w-4" aria-hidden="true" />
                            </span>
                            <div>
                                <h2 className="text-base font-semibold text-zinc-950">Company Overview</h2>
                                <p className="text-xs text-zinc-500">Isolated tenant metadata, contact details, and limits.</p>
                            </div>
                        </div>
                        <StatusBadge status={company.status} />
                    </div>

                    <dl className="mt-4 grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                        <div>
                            <dt className="text-xs font-medium text-zinc-500">Company Code</dt>
                            <dd className="mt-0.5 font-mono text-xs font-semibold text-zinc-900">{company.code}</dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-zinc-500">Location / Headquarters</dt>
                            <dd className="mt-0.5 flex items-center gap-1.5 text-xs text-zinc-800">
                                <MapPin className="h-3.5 w-3.5 text-zinc-400" aria-hidden="true" />
                                <span>{company.location || 'Not specified'}</span>
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-zinc-500">Country / Region</dt>
                            <dd className="mt-0.5 flex items-center gap-1.5 text-xs text-zinc-800">
                                <Globe className="h-3.5 w-3.5 text-zinc-400" aria-hidden="true" />
                                <span>
                                    {[company.country, company.region].filter(Boolean).join(' · ') || 'Not specified'}
                                </span>
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-zinc-500">Contact Email</dt>
                            <dd className="mt-0.5 flex items-center gap-1.5 text-xs text-zinc-800">
                                <Mail className="h-3.5 w-3.5 text-zinc-400" aria-hidden="true" />
                                {company.contact_email ? (
                                    <a href={`mailto:${company.contact_email}`} className="text-sky-700 hover:underline">
                                        {company.contact_email}
                                    </a>
                                ) : (
                                    <span>Not specified</span>
                                )}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-zinc-500">Company Website</dt>
                            <dd className="mt-0.5 text-xs text-zinc-800">
                                {company.website_url ? (
                                    <a
                                        href={company.website_url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="inline-flex items-center gap-1 text-sky-700 hover:underline"
                                    >
                                        <span>{company.website_url}</span>
                                        <ExternalLink className="h-3 w-3" aria-hidden="true" />
                                    </a>
                                ) : (
                                    <span>Not specified</span>
                                )}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-zinc-500">Created On</dt>
                            <dd className="mt-0.5 text-xs text-zinc-700">
                                {formatDateTime(company.created_at)}
                                {company.creator ? ` by ${company.creator.name}` : ''}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-zinc-500">Resource Limits</dt>
                            <dd className="mt-0.5 text-xs text-zinc-700">
                                Branches: <strong>{company.max_branches ?? 'Unlimited'}</strong> • Websites:{' '}
                                <strong>{company.max_websites ?? 'Unlimited'}</strong> • Users:{' '}
                                <strong>{company.max_users ?? 'Unlimited'}</strong>
                            </dd>
                        </div>
                    </dl>

                    {company.notes && (
                        <div className="mt-4 rounded-xl bg-zinc-50 px-3.5 py-2.5 text-xs text-zinc-600">
                            <strong className="text-zinc-800">Notes:</strong> {company.notes}
                        </div>
                    )}
                </div>

                {/* Company WP Auto-Connect Key Panel */}
                <div className="flex flex-col justify-between rounded-2xl border border-zinc-200/80 bg-white p-6 shadow-2xs">
                    <div>
                        <div className="flex items-center gap-2">
                            <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-sky-50 text-sky-700">
                                <KeyRound className="h-4 w-4" aria-hidden="true" />
                            </span>
                            <h2 className="text-base font-semibold text-zinc-950">WP Auto-Connect Key</h2>
                        </div>
                        <p className="mt-2 text-xs leading-relaxed text-zinc-500">
                            Paste this dedicated company API key into ShieldPax Connect on any WordPress site to auto-bind new sites directly under{' '}
                            <strong className="text-zinc-800">{company.name}</strong>.
                        </p>

                        {company.api_key ? (
                            <div className="mt-3 rounded-xl border border-zinc-200 bg-zinc-50 p-3">
                                <code className="block break-all font-mono text-[11px] leading-relaxed text-zinc-800">
                                    {company.api_key}
                                </code>
                            </div>
                        ) : (
                            <p className="mt-3 text-xs text-zinc-400">API key visible only to company managers.</p>
                        )}
                    </div>

                    {canManageCompanies && company.api_key && (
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
            <DetailTabs ariaLabel={`${company.name} workspace sections`} tabs={tabs} defaultTab="branches" />

            <ActivityLogModal log={selectedLog} onClose={() => setSelectedLog(null)} />

            {/* Edit Company Modal */}
            <ModalDialog
                open={showEdit}
                onClose={() => setShowEdit(false)}
                title={`Edit Company — ${company.name}`}
                description="Update company metadata, country/region, status, or optional resource quotas."
                maxWidth="max-w-2xl"
            >
                <form onSubmit={handleUpdate} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1">
                            <label htmlFor="ed-co-name" className="block text-xs font-semibold text-zinc-700">Company Name *</label>
                            <input
                                id="ed-co-name"
                                type="text"
                                required
                                value={editForm.data.name}
                                onChange={(e) => editForm.setData('name', e.target.value)}
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                            />
                            {editForm.errors.name && <p className="text-xs text-rose-600">{editForm.errors.name}</p>}
                        </div>
                        <UniqueCodeInput
                            id="ed-co-code"
                            label="Company Code *"
                            entityType="company"
                            value={editForm.data.code}
                            onChange={(val) => editForm.setData('code', val)}
                            ignoreId={company.id}
                            initialCode={company.code || ''}
                            active={showEdit}
                            required
                            serverError={editForm.errors.code}
                            onValidityChange={setEditCoCodeState}
                        />
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="ed-co-email" className="block text-xs font-semibold text-zinc-700">Contact Email</label>
                        <input
                            id="ed-co-email"
                            type="email"
                            value={editForm.data.contact_email}
                            onChange={(e) => editForm.setData('contact_email', e.target.value)}
                            className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                        />
                    </div>

                    <CountryRegionFields
                        idPrefix="ed-co"
                        data={editForm.data}
                        setData={editForm.setData}
                        errors={editForm.errors}
                        locationLabel="Location / Headquarters"
                        locationPlaceholder="e.g. Dhaka / London / Austin, TX"
                    />

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1">
                            <label htmlFor="ed-co-web" className="block text-xs font-semibold text-zinc-700">Website URL</label>
                            <input
                                id="ed-co-web"
                                type="url"
                                value={editForm.data.website_url}
                                onChange={(e) => editForm.setData('website_url', e.target.value)}
                                placeholder="https://company.com"
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                            />
                        </div>
                        <div className="space-y-1">
                            <label htmlFor="ed-co-status" className="block text-xs font-semibold text-zinc-700">Status</label>
                            <select
                                id="ed-co-status"
                                value={editForm.data.status}
                                onChange={(e) => editForm.setData('status', e.target.value)}
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 bg-white px-3 text-sm"
                            >
                                <option value="active">Active</option>
                                <option value="suspended">Suspended</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>

                    <div className="grid gap-3 sm:grid-cols-3">
                        <div className="space-y-1">
                            <label htmlFor="ed-co-mb" className="block text-xs font-semibold text-zinc-700">Max Branches</label>
                            <input
                                id="ed-co-mb"
                                type="number"
                                min="1"
                                placeholder="Unlimited"
                                value={editForm.data.max_branches}
                                onChange={(e) => editForm.setData('max_branches', e.target.value)}
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                            />
                        </div>
                        <div className="space-y-1">
                            <label htmlFor="ed-co-mw" className="block text-xs font-semibold text-zinc-700">Max Websites</label>
                            <input
                                id="ed-co-mw"
                                type="number"
                                min="1"
                                placeholder="Unlimited"
                                value={editForm.data.max_websites}
                                onChange={(e) => editForm.setData('max_websites', e.target.value)}
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                            />
                        </div>
                        <div className="space-y-1">
                            <label htmlFor="ed-co-mu" className="block text-xs font-semibold text-zinc-700">Max Users</label>
                            <input
                                id="ed-co-mu"
                                type="number"
                                min="1"
                                placeholder="Unlimited"
                                value={editForm.data.max_users}
                                onChange={(e) => editForm.setData('max_users', e.target.value)}
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                            />
                        </div>
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="ed-co-notes" className="block text-xs font-semibold text-zinc-700">Notes</label>
                        <textarea
                            id="ed-co-notes"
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
                        <button type="submit" disabled={editForm.processing || editCoCodeState.checking || editCoCodeState.hasConflict} className="min-h-[38px] rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800 disabled:opacity-60">
                            {editForm.processing ? 'Saving…' : 'Save Changes'}
                        </button>
                    </div>
                </form>
            </ModalDialog>

            {/* Quick Create Branch Under This Company Modal */}
            <ModalDialog
                open={showNewBranch}
                onClose={() => setShowNewBranch(false)}
                title={`Add Branch — ${company.name}`}
                description={`Creates a new isolated branch inside ${company.name} with its own WordPress Auto-Connect API key.`}
                maxWidth="max-w-2xl"
            >
                <form onSubmit={handleCreateBranch} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1">
                            <label htmlFor="cb-name" className="block text-xs font-semibold text-zinc-700">Branch Name *</label>
                            <input
                                id="cb-name"
                                type="text"
                                required
                                autoFocus
                                value={branchForm.data.name}
                                onChange={(e) => branchForm.setData('name', e.target.value)}
                                placeholder="e.g. Dhaka Office"
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                            />
                            {branchForm.errors.name && <p className="text-xs text-rose-600">{branchForm.errors.name}</p>}
                        </div>
                        <UniqueCodeInput
                            id="cb-code"
                            label="Branch Code (optional)"
                            entityType="branch"
                            value={branchForm.data.code}
                            onChange={(val) => branchForm.setData('code', val)}
                            active={showNewBranch}
                            placeholder="Auto-generated"
                            serverError={branchForm.errors.code}
                            onValidityChange={setCreateBrCodeState}
                        />
                    </div>

                    <CountryRegionFields
                        idPrefix="cb"
                        data={branchForm.data}
                        setData={branchForm.setData}
                        errors={branchForm.errors}
                    />

                    <div className="space-y-1">
                        <label htmlFor="cb-email" className="block text-xs font-semibold text-zinc-700">Contact Email</label>
                        <input
                            id="cb-email"
                            type="email"
                            value={branchForm.data.contact_email}
                            onChange={(e) => branchForm.setData('contact_email', e.target.value)}
                            className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                        />
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="cb-notes" className="block text-xs font-semibold text-zinc-700">Notes</label>
                        <textarea
                            id="cb-notes"
                            rows={2}
                            value={branchForm.data.notes}
                            onChange={(e) => branchForm.setData('notes', e.target.value)}
                            className="w-full rounded-xl border border-zinc-200 px-3 py-2 text-sm"
                        />
                    </div>

                    <div className="flex justify-end gap-2 border-t border-zinc-100 pt-4">
                        <button type="button" onClick={() => setShowNewBranch(false)} className="min-h-[38px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700">
                            Cancel
                        </button>
                        <button type="submit" disabled={branchForm.processing || createBrCodeState.checking || createBrCodeState.hasConflict} className="min-h-[38px] rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800 disabled:opacity-60">
                            {branchForm.processing ? 'Creating…' : 'Create Branch'}
                        </button>
                    </div>
                </form>
            </ModalDialog>

            {/* Suspend Modal */}
            <ModalDialog
                open={showSuspend}
                onClose={() => setShowSuspend(false)}
                title={`Suspend ${company.name}?`}
                description="Suspending immediately terminates all active sessions for users in this company, blocks logins, and blocks new WP auto-connections until reactivated."
                maxWidth="max-w-md"
            >
                <div className="flex justify-end gap-2 pt-2">
                    <button type="button" autoFocus onClick={() => setShowSuspend(false)} className="min-h-[38px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700">
                        Cancel
                    </button>
                    <button
                        type="button"
                        onClick={() => router.post(`/companies/${company.id}/suspend`, {}, { preserveScroll: true, onSuccess: () => setShowSuspend(false) })}
                        className="min-h-[38px] rounded-xl bg-amber-600 px-4 text-xs font-semibold text-white hover:bg-amber-700"
                    >
                        Suspend Company
                    </button>
                </div>
            </ModalDialog>

            {/* Rotate Company API Key Modal */}
            <ModalDialog
                open={showRotateKey}
                onClose={() => setShowRotateKey(false)}
                title="Rotate Company WordPress API Key?"
                description="Already-connected websites stay online. Only new site auto-connections will require the new company key."
                maxWidth="max-w-md"
            >
                <div className="flex justify-end gap-2 pt-2">
                    <button type="button" autoFocus onClick={() => setShowRotateKey(false)} className="min-h-[38px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700">
                        Cancel
                    </button>
                    <button
                        type="button"
                        onClick={() => router.post(`/companies/${company.id}/rotate-key`, {}, { preserveScroll: true, onSuccess: () => setShowRotateKey(false) })}
                        className="min-h-[38px] rounded-xl bg-amber-600 px-4 text-xs font-semibold text-white hover:bg-amber-700"
                    >
                        Rotate Key
                    </button>
                </div>
            </ModalDialog>

            {/* Delete Company Modal */}
            <ModalDialog
                open={showDelete}
                onClose={() => setShowDelete(false)}
                title={`Delete ${company.name}?`}
                description="Deleting permanently removes this company and its exclusive branches, tenant-only users, projects, and websites."
                maxWidth="max-w-md"
            >
                <div className="space-y-4">
                    {isNonEmpty && (
                        <div className="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                            This will also remove <strong>{company.branches_count} branch(es)</strong>,{' '}
                            <strong>{company.projects_count} project(s)</strong>, <strong>{company.websites_count} website(s)</strong>, and{' '}
                            exclusive users in <strong>{company.users_count} assigned account(s)</strong>. Shared multi-company accounts remain active.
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
                                router.delete(`/companies/${company.id}`, {
                                    data: { force: true },
                                    onStart: () => setDeleting(true),
                                    onFinish: () => setDeleting(false),
                                });
                            }}
                            className="min-h-[38px] rounded-xl bg-rose-600 px-4 text-xs font-semibold text-white hover:bg-rose-700 disabled:opacity-60"
                        >
                            {deleting ? 'Deleting…' : isNonEmpty ? 'Delete Company & Data' : 'Delete Company'}
                        </button>
                    </div>
                </div>
            </ModalDialog>

            {/* Edit Branch Modal (inline inside Company Details) */}
            <ModalDialog
                open={Boolean(editingBranch)}
                onClose={() => setEditingBranch(null)}
                title={`Edit Branch — ${editingBranch?.name || ''}`}
                description={`Update branch metadata, country/region, or status under ${company.name}.`}
                maxWidth="max-w-2xl"
            >
                <form onSubmit={handleUpdateBranch} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1">
                            <label htmlFor="ceb-name" className="block text-xs font-semibold text-zinc-700">Branch Name *</label>
                            <input
                                id="ceb-name"
                                type="text"
                                required
                                value={editBranchForm.data.name}
                                onChange={(e) => editBranchForm.setData('name', e.target.value)}
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                            />
                            {editBranchForm.errors.name && <p className="text-xs text-rose-600">{editBranchForm.errors.name}</p>}
                        </div>
                        <UniqueCodeInput
                            id="ceb-code"
                            label="Branch Code *"
                            entityType="branch"
                            value={editBranchForm.data.code}
                            onChange={(val) => editBranchForm.setData('code', val)}
                            ignoreId={editingBranch?.id}
                            initialCode={editingBranch?.code || ''}
                            active={Boolean(editingBranch)}
                            required
                            serverError={editBranchForm.errors.code}
                            onValidityChange={setEditBrCodeState}
                        />
                    </div>

                    <CountryRegionFields
                        idPrefix="ceb"
                        data={editBranchForm.data}
                        setData={editBranchForm.setData}
                        errors={editBranchForm.errors}
                    />

                    <div className="space-y-1">
                        <label htmlFor="ceb-email" className="block text-xs font-semibold text-zinc-700">Contact Email</label>
                        <input
                            id="ceb-email"
                            type="email"
                            value={editBranchForm.data.contact_email}
                            onChange={(e) => editBranchForm.setData('contact_email', e.target.value)}
                            className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                        />
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="ceb-status" className="block text-xs font-semibold text-zinc-700">Status</label>
                        <select
                            id="ceb-status"
                            value={editBranchForm.data.status}
                            onChange={(e) => editBranchForm.setData('status', e.target.value)}
                            className="min-h-[40px] w-full rounded-xl border border-zinc-200 bg-white px-3 text-sm"
                        >
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="ceb-notes" className="block text-xs font-semibold text-zinc-700">Notes</label>
                        <textarea
                            id="ceb-notes"
                            rows={2}
                            value={editBranchForm.data.notes}
                            onChange={(e) => editBranchForm.setData('notes', e.target.value)}
                            className="w-full rounded-xl border border-zinc-200 px-3 py-2 text-sm"
                        />
                    </div>

                    <div className="flex justify-end gap-2 border-t border-zinc-100 pt-4">
                        <button type="button" onClick={() => setEditingBranch(null)} className="min-h-[38px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700">
                            Cancel
                        </button>
                        <button type="submit" disabled={editBranchForm.processing || editBrCodeState.checking || editBrCodeState.hasConflict} className="min-h-[38px] rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800 disabled:opacity-60">
                            {editBranchForm.processing ? 'Saving…' : 'Save Changes'}
                        </button>
                    </div>
                </form>
            </ModalDialog>

            {/* Rotate Branch API Key Modal */}
            <ModalDialog
                open={Boolean(rotatingBranch)}
                onClose={() => setRotatingBranch(null)}
                title="Rotate Branch WordPress API Key?"
                description="Existing connected websites stay online. Only new auto-connections require the newly generated branch key."
                maxWidth="max-w-md"
            >
                <div className="space-y-4">
                    <p className="text-sm text-zinc-600">
                        Rotate the WordPress Auto-Connect API key for{' '}
                        <strong className="font-semibold text-zinc-950">{rotatingBranch?.name}</strong>?
                    </p>
                    <div className="flex justify-end gap-2">
                        <button type="button" autoFocus onClick={() => setRotatingBranch(null)} className="min-h-[38px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700">
                            Cancel
                        </button>
                        <button
                            type="button"
                            onClick={() =>
                                router.post(
                                    `/branches/${rotatingBranch.id}/rotate-key`,
                                    {},
                                    { preserveScroll: true, onSuccess: () => setRotatingBranch(null) }
                                )
                            }
                            className="min-h-[38px] rounded-xl bg-amber-600 px-4 text-xs font-semibold text-white hover:bg-amber-700"
                        >
                            Rotate Key
                        </button>
                    </div>
                </div>
            </ModalDialog>

            {/* Delete Branch Modal */}
            <ModalDialog
                open={Boolean(deletingBranch)}
                onClose={() => setDeletingBranch(null)}
                title={`Delete Branch — ${deletingBranch?.name || ''}?`}
                description="Branches can only be deleted once all users, projects, and websites have been reassigned."
                maxWidth="max-w-md"
            >
                <div className="space-y-4">
                    {(deletingBranch?.users_count > 0 ||
                        deletingBranch?.projects_count > 0 ||
                        deletingBranch?.websites_count > 0) && (
                        <div className="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                            This branch currently holds <strong>{deletingBranch.users_count} user(s)</strong>,{' '}
                            <strong>{deletingBranch.projects_count} project(s)</strong>, and{' '}
                            <strong>{deletingBranch.websites_count} website(s)</strong>. Reassign them first.
                        </div>
                    )}
                    <div className="flex justify-end gap-2">
                        <button type="button" autoFocus onClick={() => setDeletingBranch(null)} className="min-h-[38px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700">
                            Cancel
                        </button>
                        <button
                            type="button"
                            disabled={deleting}
                            onClick={() => {
                                if (!deletingBranch || deleting) return;
                                router.delete(`/branches/${deletingBranch.id}`, {
                                    preserveScroll: true,
                                    onStart: () => setDeleting(true),
                                    onSuccess: () => setDeletingBranch(null),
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

            {canManageBranches && (
                <CsvImportModal
                    open={showCsvBranchImport}
                    onClose={() => setShowCsvBranchImport(false)}
                    resource="branches"
                    defaultCompanyId={company.id}
                />
            )}
        </AppLayout>
    );
}
