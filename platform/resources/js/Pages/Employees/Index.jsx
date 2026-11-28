import { useEffect, useMemo, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Ban, Eye, Loader2, Lock, Mail, Search, ShieldCheck, Trash2, Upload, UserCheck, UserPlus, X } from 'lucide-react';
import ActionIconButton from '@/Components/ActionIconButton';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import BranchBadge, { buildBranchFilterOptions } from '@/Components/BranchBadge';
import CompanyBadge, { buildCompanyFilterOptions } from '@/Components/CompanyBadge';
import CsvImportModal from '@/Components/CsvImportModal';
import FilterDrawer, { FilterToggleButton } from '@/Components/FilterDrawer';
import ModalDialog from '@/Components/ModalDialog';
import Pagination from '@/Components/Pagination';
import PasswordInput from '@/Components/PasswordInput';
import ResponsiveTable from '@/Components/ResponsiveTable';
import SearchableSelect from '@/Components/SearchableSelect';
import StatusBadge from '@/Components/StatusBadge';
import UserAvatar from '@/Components/UserAvatar';
import useLiveFilter from '@/hooks/useLiveFilter';

export default function EmployeesIndex({
    directoryMode = 'employees',
    basePath = '/employees',
    employees,
    roles = {},
    allRoles = {},
    roleScopesBySlug = {},
    companies = [],
    branches = [],
    allBranches = null,
    canManageEmployees = true,
    pendingInvitations = [],
    inviteRoles = {},
    userManagementPolicy,
    filters = {},
}) {
    const { auth, appName } = usePage().props;
    const brandName = appName || 'ShieldPass';
    const user = auth?.user;
    const isUsersMode = directoryMode === 'users';
    const [showCreate, setShowCreate] = useState(false);
    const [showInvite, setShowInvite] = useState(false);
    const [showCsvImport, setShowCsvImport] = useState(false);
    const [showFilters, setShowFilters] = useState(false);
    const [suspendTarget, setSuspendTarget] = useState(null);
    const [deleteTarget, setDeleteTarget] = useState(null);
    const [deleting, setDeleting] = useState(false);
    const [suspending, setSuspending] = useState(false);

    useEffect(() => {
        setShowCreate(false);
        setShowInvite(false);
        setShowFilters(false);
        setSuspendTarget(null);
        setDeleteTarget(null);
    }, [basePath]);
    const isBlocked = Boolean(userManagementPolicy?.blocked);
    const defaultRole = isUsersMode
        ? (roles.employee ? 'employee' : Object.keys(roles)[0] || 'employee')
        : 'employee';

    const { values: f, isFiltering, updateInstant, updateDebounced, reset, dispatch } = useLiveFilter(basePath, {
        search: filters.search || '',
        role: isUsersMode ? (filters.role || '') : '',
        status: filters.status || '',
        company_id: filters.company_id || '',
        branch_id: filters.branch_id || '',
    });

    const activeFilterCount = [
        f.company_id,
        f.branch_id,
        isUsersMode ? f.role : '',
        f.status,
    ].filter(Boolean).length;

    const inviteDefaultRole = inviteRoles.employee ? 'employee' : Object.keys(inviteRoles)[0] || 'employee';
    const inviteForm = useForm({
        email: '',
        company_id: user?.has_global_company_scope ? '' : (user?.company_id ? String(user.company_id) : ''),
        branch_id: user?.has_global_branch_scope ? '' : (user?.branch_id ? String(user.branch_id) : ''),
        role: inviteDefaultRole,
        note: '',
    });

    const inviteRoleScope = roleScopesBySlug[inviteForm.data.role] || 'branch';
    const inviteBranches = useMemo(() => {
        const list = allBranches ?? branches;
        if (!user?.has_global_company_scope || !inviteForm.data.company_id) return list;
        return list.filter((b) => String(b.company_id ?? '') === String(inviteForm.data.company_id));
    }, [allBranches, branches, user?.has_global_company_scope, inviteForm.data.company_id]);

    const handleSendInvite = (e) => {
        e.preventDefault();
        inviteForm.post('/workspace-invitations', {
            preserveScroll: true,
            onSuccess: () => {
                inviteForm.reset('email', 'note');
                setShowInvite(false);
            },
        });
    };

    const form = useForm({
        name: '',
        email: '',
        role: defaultRole,
        company_id: '',
        branch_id: '',
        job_title: '',
        department: '',
        phone: '',
        password: '',
        password_confirmation: '',
    });

    const selectedRoleScope = isUsersMode ? (roleScopesBySlug[form.data.role] || 'branch') : 'branch';
    const showCompanySelect = Boolean(user?.has_global_company_scope) && selectedRoleScope !== 'server';
    const showBranchSelect = Boolean(user?.has_global_branch_scope) && selectedRoleScope === 'branch';

    const companyCodeById = useMemo(
        () => Object.fromEntries(companies.map((c) => [String(c.id), c.code || c.name])),
        [companies]
    );

    const modalBranches = useMemo(() => {
        const list = allBranches ?? branches;
        if (!user?.has_global_company_scope || !form.data.company_id) return list;
        return list.filter((b) => String(b.company_id ?? '') === String(form.data.company_id));
    }, [allBranches, branches, user?.has_global_company_scope, form.data.company_id]);

    const openCreateModal = () => {
        const nextScope = isUsersMode ? (roleScopesBySlug[defaultRole] || 'branch') : 'branch';
        const initialCompany =
            nextScope !== 'server' && f.company_id && f.company_id !== 'hq' ? String(f.company_id) : '';
        const initialBranch =
            nextScope === 'branch' && f.branch_id && f.branch_id !== 'hq' ? String(f.branch_id) : '';
        form.setData((prev) => ({
            ...prev,
            role: defaultRole,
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
        form.post('/employees', {
            onSuccess: () => {
                form.reset();
                setShowCreate(false);
            },
        });
    };

    const confirmSuspend = () => {
        if (!suspendTarget || suspending) return;
        router.post(
            `/employees/${suspendTarget.id}/suspend`,
            { reason: 'user_suspended' },
            {
                preserveScroll: true,
                onStart: () => setSuspending(true),
                onSuccess: () => setSuspendTarget(null),
                onFinish: () => setSuspending(false),
            }
        );
    };

    const confirmDelete = () => {
        if (!deleteTarget || deleting) return;
        router.delete(`/employees/${deleteTarget.id}`, {
            preserveScroll: true,
            onStart: () => setDeleting(true),
            onSuccess: () => setDeleteTarget(null),
            onFinish: () => setDeleting(false),
        });
    };

    return (
        <AppLayout
            title={isUsersMode ? 'Users' : 'Employees'}
            subtitle={
                isUsersMode
                    ? 'Directory of all platform users across every role — Server Admins, Master Admins, Branch Admins, Team Leads, and Employees.'
                    : 'Manage employee accounts, enforce company & branch access, suspend accounts, or permanently remove employees.'
            }
            actions={
                canManageEmployees ? (
                    <div className="flex flex-wrap items-center justify-end gap-2">
                        {Object.keys(inviteRoles).length > 0 && (
                            <button
                                type="button"
                                onClick={() => setShowInvite(true)}
                                className="inline-flex min-h-[38px] items-center gap-1.5 whitespace-nowrap rounded-xl border border-indigo-200 bg-indigo-50 px-3.5 text-xs font-semibold text-indigo-900 shadow-2xs transition hover:bg-indigo-100"
                            >
                                <Mail className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Invite Existing User</span>
                            </button>
                        )}
                        {!isBlocked ? (
                            <>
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
                                    <UserPlus className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>{isUsersMode ? 'Add User' : 'Add Employee'}</span>
                                </button>
                            </>
                        ) : (
                            <span className="inline-flex min-h-[38px] items-center gap-1.5 whitespace-nowrap rounded-xl border border-amber-200 bg-amber-50 px-3.5 text-xs font-semibold text-amber-900">
                                <Lock className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>User Creation Blocked by Policy</span>
                            </span>
                        )}
                    </div>
                ) : null
            }
        >
            <Head title={isUsersMode ? 'Users' : 'Employees'} />

            {isBlocked && (
                <div role="status" className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-200 bg-amber-50/90 px-5 py-3 text-xs text-amber-950">
                    <div className="flex items-center gap-2.5">
                        <Lock className="h-4 w-4 shrink-0 text-amber-600" aria-hidden="true" />
                        <span>{userManagementPolicy?.message}</span>
                    </div>
                    {user?.role === 'super_admin' && (
                        <Link
                            href="/settings"
                            className="inline-flex min-h-[30px] items-center rounded-lg bg-zinc-950 px-3 text-[11px] font-semibold text-white hover:bg-zinc-800"
                        >
                            Configure in System Settings &rarr;
                        </Link>
                    )}
                </div>
            )}

            {pendingInvitations.length > 0 && (
                <section className="rounded-2xl border border-indigo-200/80 bg-indigo-50/50 p-4">
                    <div className="mb-2.5 flex items-center justify-between gap-2">
                        <div className="flex items-center gap-2 text-xs font-semibold text-indigo-950">
                            <Mail className="h-4 w-4 text-indigo-600" aria-hidden="true" />
                            <span>Pending Workspace Invitations ({pendingInvitations.length})</span>
                        </div>
                        <span className="text-[11px] text-indigo-800/80">
                            Invited users gain access once they click Accept on their account.
                        </span>
                    </div>
                    <div className="grid gap-2 sm:grid-cols-2">
                        {pendingInvitations.map((inv) => (
                            <div
                                key={inv.id}
                                className="flex items-center justify-between gap-2 rounded-xl border border-indigo-200/70 bg-white px-3.5 py-2.5 text-xs"
                            >
                                <div className="min-w-0">
                                    <p className="truncate font-semibold text-zinc-950">{inv.email}</p>
                                    <p className="truncate text-[11px] text-zinc-500">
                                        {inv.company?.name}
                                        {inv.branch?.name ? ` • ${inv.branch.name}` : ' • All Branches'} • {inv.role_label}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => router.delete(`/workspace-invitations/${inv.id}`, { preserveScroll: true })}
                                    className="inline-flex h-7 shrink-0 items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2 text-[11px] font-semibold text-zinc-600 hover:border-rose-200 hover:bg-rose-50 hover:text-rose-700"
                                >
                                    <X className="h-3 w-3" aria-hidden="true" />
                                    <span>Cancel</span>
                                </button>
                            </div>
                        ))}
                    </div>
                </section>
            )}

            <search>
                <form
                    onSubmit={handleFilter}
                    method="GET"
                    action={basePath}
                    className="flex flex-wrap items-center gap-3 rounded-2xl border border-zinc-200/80 bg-white p-3.5 shadow-2xs"
                >
                    <div className="min-w-[220px] flex-1">
                        <label htmlFor="emp-search" className="sr-only">
                            Search Name, Email, or Department
                        </label>
                        <div className="relative">
                            {isFiltering ? (
                                <Loader2 className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 animate-spin text-sky-600" aria-hidden="true" />
                            ) : (
                                <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                            )}
                            <input
                                id="emp-search"
                                name="search"
                                type="search"
                                autoCorrect="off"
                                autoCapitalize="none"
                                spellCheck={false}
                                value={f.search}
                                onChange={(e) => updateDebounced({ search: e.target.value })}
                                placeholder={isUsersMode ? 'Live search name, email, or department…' : 'Live search employees by name, email, or department…'}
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
                            onClick={() => reset({ search: '', role: '', status: '', company_id: '', branch_id: '' })}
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
                title={isUsersMode ? 'Filter Users' : 'Filter Employees'}
                activeCount={activeFilterCount}
                isFiltering={isFiltering}
                onReset={() => reset({ search: f.search, role: '', status: '', company_id: '', branch_id: '' })}
            >
                {user?.has_global_company_scope && (
                    <div className="space-y-1.5">
                        <label htmlFor="emp-company" className="block text-xs font-semibold text-zinc-700">Company</label>
                        <SearchableSelect
                            id="emp-company"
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
                        <label htmlFor="emp-branch" className="block text-xs font-semibold text-zinc-700">Branch</label>
                        <SearchableSelect
                            id="emp-branch"
                            name="branch_id"
                            value={f.branch_id}
                            onChange={(val) => updateInstant({ branch_id: val })}
                            options={buildBranchFilterOptions(branches)}
                            searchPlaceholder="Search branch…"
                        />
                    </div>
                )}

                {isUsersMode && (
                    <div className="space-y-1.5">
                        <label htmlFor="emp-role" className="block text-xs font-semibold text-zinc-700">Role</label>
                        <SearchableSelect
                            id="emp-role"
                            name="role"
                            value={f.role}
                            onChange={(val) => updateInstant({ role: val })}
                            options={[
                                { value: '', label: 'All Roles' },
                                ...Object.entries(allRoles).map(([val, label]) => ({ value: val, label })),
                            ]}
                            searchPlaceholder="Search role…"
                        />
                    </div>
                )}

                <div className="space-y-1.5">
                    <label htmlFor="emp-status" className="block text-xs font-semibold text-zinc-700">Account Status</label>
                    <SearchableSelect
                        id="emp-status"
                        name="status"
                        value={f.status}
                        onChange={(val) => updateInstant({ status: val })}
                        options={[
                            { value: '', label: 'All Statuses' },
                            { value: 'active', label: 'Active' },
                            { value: 'inactive', label: 'Suspended / Offboarded' },
                        ]}
                        searchPlaceholder="Search status…"
                    />
                </div>
            </FilterDrawer>

            <ResponsiveTable
                caption={isUsersMode ? `All ${brandName} users directory` : `${brandName} employees directory`}
                headers={[
                    isUsersMode ? 'User' : 'Employee',
                    ...(isUsersMode ? ['Role'] : []),
                    ...(user?.has_global_company_scope ? ['Company'] : []),
                    ...(user?.has_global_branch_scope ? ['Branch'] : []),
                    'Status',
                    '2FA',
                    'Assigned Sites',
                    'Last Login',
                    'Actions',
                ]}
                isEmpty={employees.data.length === 0}
                emptyText={isUsersMode ? 'No users match your filter.' : 'No employees match your filter.'}
            >
                {employees.data.map((emp) => (
                    <tr key={emp.id} className="hover:bg-slate-50/80">
                        <th scope="row" className="px-4 py-3.5 text-left font-medium">
                            <div className="flex items-start gap-2.5">
                                <UserAvatar user={emp} size="sm" className="mt-0.5" />
                                <div className="min-w-0">
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        <Link href={`/employees/${emp.id}`} className="font-semibold text-slate-900 hover:text-sky-700">
                                            {emp.name}
                                        </Link>
                                        {emp.workspaces_count > 1 && (
                                            <span className="rounded-full bg-indigo-50 px-2 py-0.5 text-[10px] font-semibold text-indigo-700">
                                                {emp.workspaces_count} workspaces
                                            </span>
                                        )}
                                        {emp.is_shared_multi_company && (
                                            <span className="rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-800">
                                                Shared User
                                            </span>
                                        )}
                                    </div>
                                    <div className="text-xs font-normal text-slate-500">{emp.email}</div>
                                    {(emp.job_title || emp.department) && (
                                        <div className="text-[11px] font-normal text-slate-400">
                                            {[emp.job_title, emp.department].filter(Boolean).join(' • ')}
                                        </div>
                                    )}
                                </div>
                            </div>
                        </th>
                        {isUsersMode && (
                            <td data-label="Role" className="px-4 py-3.5 text-xs font-semibold text-slate-700">
                                {emp.role_label}
                            </td>
                        )}
                        {user?.has_global_company_scope && (
                            <td data-label="Company" className="px-4 py-3.5">
                                {emp.company ? (
                                    <Link href={`/companies/${emp.company.id}`} className="hover:opacity-80">
                                        <CompanyBadge company={emp.company} />
                                    </Link>
                                ) : (
                                    <CompanyBadge company={null} fallback="Server / Global" />
                                )}
                            </td>
                        )}
                        {user?.has_global_branch_scope && (
                            <td data-label="Branch" className="px-4 py-3.5">
                                {emp.branch ? (
                                    <Link href={`/branches/${emp.branch.id}`} className="hover:opacity-80">
                                        <BranchBadge branch={emp.branch} />
                                    </Link>
                                ) : (
                                    <BranchBadge branch={null} fallback="Global / HQ" />
                                )}
                            </td>
                        )}
                        <td data-label="Status" className="px-4 py-3.5">
                            <StatusBadge status={emp.is_active ? 'active' : 'inactive'} label={emp.is_active ? 'Active' : 'Suspended'} />
                        </td>
                        <td data-label="2FA" className="px-4 py-3.5">
                            {emp.two_factor_enabled ? (
                                <span className="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700">
                                    <ShieldCheck className="h-4 w-4" aria-hidden="true" />
                                    {emp.two_factor_app_enabled && emp.two_factor_email_enabled
                                        ? 'App + Email'
                                        : emp.two_factor_email_enabled
                                          ? 'Email OTP'
                                          : 'App (TOTP)'}
                                </span>
                            ) : (
                                <span className="text-xs text-slate-400">Not set</span>
                            )}
                        </td>
                        <td data-label="Assigned Sites" className="px-4 py-3.5 text-xs font-semibold text-slate-700">
                            {emp.websites_count} site(s) • {emp.projects_count} proj
                        </td>
                        <td data-label="Last Login" className="px-4 py-3.5 text-xs text-slate-500 whitespace-nowrap">
                            {formatDateTime(emp.last_login_at)}
                        </td>
                        <td data-label="Actions" className="px-4 py-3.5 text-right whitespace-nowrap">
                            <div className="inline-flex items-center justify-end gap-1.5">
                                <ActionIconButton
                                    icon={Eye}
                                    label={`Manage ${emp.name}`}
                                    href={`/employees/${emp.id}`}
                                    variant="neutral"
                                />
                                {emp.can_manage && (
                                    emp.is_active ? (
                                        <ActionIconButton
                                            icon={Ban}
                                            label={`Suspend ${emp.name}`}
                                            onClick={() => setSuspendTarget(emp)}
                                            variant="warning"
                                        />
                                    ) : (
                                        <ActionIconButton
                                            icon={UserCheck}
                                            label={`Unsuspend / Reactivate ${emp.name}`}
                                            onClick={() => router.post(`/employees/${emp.id}/activate`, {}, { preserveScroll: true })}
                                            variant="success"
                                        />
                                    )
                                )}
                                {emp.can_manage && (
                                    <ActionIconButton
                                        icon={Trash2}
                                        label={`Delete ${emp.name}`}
                                        onClick={() => setDeleteTarget(emp)}
                                        variant="danger"
                                    />
                                )}
                            </div>
                        </td>
                    </tr>
                ))}
            </ResponsiveTable>

            <Pagination paginator={employees} />

            {/* Create Employee / User Modal */}
            <ModalDialog
                open={showCreate}
                onClose={() => setShowCreate(false)}
                title={isUsersMode ? 'Add User Account' : 'Add Employee Account'}
                description={
                    isUsersMode
                        ? `Provision a ${brandName} user account and assign their role, company, and branch.`
                        : `Provision a branch employee account in ${brandName}.`
                }
            >
                <form onSubmit={handleCreate} method="POST" action="/employees" className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <label htmlFor="c-name" className="block text-sm font-semibold text-slate-800">Full Name *</label>
                            <input id="c-name" name="name" type="text" required autoFocus value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5" />
                            {form.errors.name && <p role="alert" className="text-xs text-rose-600">{form.errors.name}</p>}
                        </div>
                        <div className="space-y-1.5">
                            <label htmlFor="c-email" className="block text-sm font-semibold text-slate-800">Work Email *</label>
                            <input id="c-email" name="email" type="email" required autoCorrect="off" autoCapitalize="none" spellCheck={false} value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5" />
                            {form.errors.email && <p role="alert" className="text-xs text-rose-600">{form.errors.email}</p>}
                        </div>
                    </div>

                    <div className={`grid gap-4 ${isUsersMode ? 'sm:grid-cols-2' : ''}`}>
                        {isUsersMode && (
                            <div className="space-y-1.5">
                                <label htmlFor="c-role" className="block text-sm font-semibold text-slate-800">Platform Role *</label>
                                <SearchableSelect
                                    id="c-role"
                                    name="role"
                                    value={form.data.role}
                                    onChange={(nextRole) => {
                                        const nextScope = roleScopesBySlug[nextRole] || 'branch';
                                        form.setData((prev) => ({
                                            ...prev,
                                            role: nextRole,
                                            company_id: nextScope === 'server' ? '' : prev.company_id,
                                            branch_id: nextScope === 'branch' ? prev.branch_id : '',
                                        }));
                                    }}
                                    options={Object.entries(roles).map(([val, label]) => ({ value: val, label }))}
                                    searchPlaceholder="Search role…"
                                />
                                {form.errors.role && <p role="alert" className="text-xs text-rose-600">{form.errors.role}</p>}
                            </div>
                        )}
                        <div className="space-y-1.5">
                            <label htmlFor="c-title" className="block text-sm font-semibold text-slate-800">Job Title</label>
                            <input id="c-title" name="job_title" type="text" value={form.data.job_title} onChange={(e) => form.setData('job_title', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5" />
                        </div>
                    </div>

                    {showCompanySelect && (
                        <div className="space-y-1.5">
                            <div className="flex items-center justify-between gap-2">
                                <label htmlFor="c-company" className="block text-sm font-semibold text-slate-800">
                                    Assigned Company
                                </label>
                                {companies.length === 0 && (
                                    <Link href="/companies" className="text-xs font-semibold text-sky-700 hover:underline">
                                        + Create a company first
                                    </Link>
                                )}
                            </div>
                            <SearchableSelect
                                id="c-company"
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

                    {showBranchSelect && (
                        <div className="space-y-1.5">
                            <div className="flex items-center justify-between gap-2">
                                <label htmlFor="c-branch" className="block text-sm font-semibold text-slate-800">
                                    Assigned Branch {form.data.role === 'branch_admin' && <span className="text-rose-600">*</span>}
                                </label>
                                {modalBranches.length === 0 && (
                                    <Link
                                        href={user?.can_view_companies ? '/companies' : '/branches'}
                                        className="text-xs font-semibold text-sky-700 hover:underline"
                                    >
                                        {user?.can_view_companies ? '+ Manage under Companies' : '+ Create a branch first'}
                                    </Link>
                                )}
                            </div>
                            <SearchableSelect
                                id="c-branch"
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
                                    {
                                        value: '',
                                        label:
                                            form.data.role === 'branch_admin'
                                                ? 'Select branch for this Branch Admin…'
                                                : 'HQ / Unassigned Branch',
                                    },
                                    ...modalBranches.map((b) => ({
                                        value: String(b.id),
                                        label: b.name,
                                        sublabel:
                                            !form.data.company_id && b.company_id && companyCodeById[String(b.company_id)]
                                                ? `${b.code} • ${companyCodeById[String(b.company_id)]}`
                                                : b.code,
                                    })),
                                ]}
                                searchPlaceholder="Search branch…"
                                emptyText="No branches found for selected company"
                            />
                            {form.errors.branch_id && <p role="alert" className="text-xs text-rose-600">{form.errors.branch_id}</p>}
                        </div>
                    )}

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <label htmlFor="c-dept" className="block text-sm font-semibold text-slate-800">Department</label>
                            <input id="c-dept" name="department" type="text" value={form.data.department} onChange={(e) => form.setData('department', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5" />
                        </div>
                        <div className="space-y-1.5">
                            <label htmlFor="c-phone" className="block text-sm font-semibold text-slate-800">Phone</label>
                            <input id="c-phone" name="phone" type="tel" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5" />
                        </div>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <PasswordInput
                            id="c-pass"
                            name="password"
                            label="Initial Password"
                            autoComplete="new-password"
                            required
                            minLength={10}
                            hint="Min 10 chars, upper, lower & number."
                            value={form.data.password}
                            onChange={(e) => form.setData('password', e.target.value)}
                            error={form.errors.password}
                        />
                        <PasswordInput
                            id="c-pass-conf"
                            name="password_confirmation"
                            label="Confirm Password"
                            autoComplete="new-password"
                            required
                            minLength={10}
                            value={form.data.password_confirmation}
                            onChange={(e) => form.setData('password_confirmation', e.target.value)}
                        />
                    </div>

                    <div className="flex justify-end gap-3 border-t border-slate-200 pt-4">
                        <button type="button" onClick={() => setShowCreate(false)} className="min-h-[42px] rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700">Cancel</button>
                        <button type="submit" disabled={form.processing} className="min-h-[42px] rounded-xl bg-zinc-950 px-5 text-sm font-semibold text-white hover:bg-zinc-800">
                            {form.processing ? 'Creating…' : isUsersMode ? 'Create User' : 'Create Employee'}
                        </button>
                    </div>
                </form>
            </ModalDialog>

            {/* Suspend Confirmation Modal */}
            <ModalDialog
                open={Boolean(suspendTarget)}
                onClose={() => setSuspendTarget(null)}
                title={`Suspend ${suspendTarget?.name || 'User'}?`}
                description="Suspending immediately blocks central login, terminates active platform & WordPress sessions, and invalidates pending tokens while preserving assigned websites for later unsuspension."
                maxWidth="max-w-md"
            >
                <div className="flex justify-end gap-3 pt-2">
                    <button
                        type="button"
                        autoFocus
                        onClick={() => setSuspendTarget(null)}
                        className="min-h-[40px] rounded-xl border border-zinc-300 px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        onClick={confirmSuspend}
                        className="min-h-[40px] rounded-xl bg-amber-600 px-4 text-xs font-semibold text-white hover:bg-amber-700"
                    >
                        Suspend User
                    </button>
                </div>
            </ModalDialog>

            {/* Delete Confirmation Modal */}
            <ModalDialog
                open={Boolean(deleteTarget)}
                onClose={() => setDeleteTarget(null)}
                title={`Permanently Delete ${deleteTarget?.name || 'User'}?`}
                description="This revokes all WordPress sessions and website permissions, then permanently deletes this user account. Audit log history is preserved."
                maxWidth="max-w-md"
            >
                <div className="space-y-4">
                    <div className="rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs text-rose-900">
                        Deleting <strong>{deleteTarget?.name}</strong> ({deleteTarget?.email}) cannot be undone. Use <strong>Suspend</strong> instead if you may restore this account later.
                    </div>
                    <div className="flex justify-end gap-3">
                        <button
                            type="button"
                            autoFocus
                            onClick={() => setDeleteTarget(null)}
                            className="min-h-[40px] rounded-xl border border-zinc-300 px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            disabled={deleting}
                            onClick={confirmDelete}
                            className="min-h-[40px] rounded-xl bg-rose-600 px-4 text-xs font-semibold text-white hover:bg-rose-700 disabled:opacity-60"
                        >
                            {deleting ? 'Deleting…' : 'Delete Permanently'}
                        </button>
                    </div>
                </div>
            </ModalDialog>

            {/* Way B: Invite Existing User by Email Modal */}
            <ModalDialog
                open={showInvite}
                onClose={() => setShowInvite(false)}
                title="Invite Existing User to Workspace"
                description={`Grant an existing ${brandName} user account access to a company or branch without creating a duplicate account. The user must accept the invitation from their dashboard.`}
                maxWidth="max-w-lg"
            >
                <form onSubmit={handleSendInvite} className="space-y-4">
                    <div className="space-y-1.5">
                        <label htmlFor="inv-email" className="block text-xs font-semibold text-zinc-700">
                            User Email Address *
                        </label>
                        <input
                            id="inv-email"
                            type="email"
                            required
                            autoFocus
                            value={inviteForm.data.email}
                            onChange={(e) => inviteForm.setData('email', e.target.value)}
                            placeholder="employee@company.com"
                            className="min-h-[42px] w-full rounded-xl border border-zinc-200 px-3.5 text-sm"
                        />
                        {inviteForm.errors.email && <p role="alert" className="text-xs text-rose-600">{inviteForm.errors.email}</p>}
                    </div>

                    <div className="space-y-1.5">
                        <label htmlFor="inv-role" className="block text-xs font-semibold text-zinc-700">
                            Workspace Role *
                        </label>
                        <select
                            id="inv-role"
                            value={inviteForm.data.role}
                            onChange={(e) => inviteForm.setData('role', e.target.value)}
                            className="min-h-[42px] w-full rounded-xl border border-zinc-200 bg-white px-3 text-sm"
                        >
                            {Object.entries(inviteRoles).map(([slug, label]) => (
                                <option key={slug} value={slug}>{label}</option>
                            ))}
                        </select>
                        {inviteForm.errors.role && <p role="alert" className="text-xs text-rose-600">{inviteForm.errors.role}</p>}
                    </div>

                    {user?.has_global_company_scope && (
                        <div className="space-y-1.5">
                            <label htmlFor="inv-company" className="block text-xs font-semibold text-zinc-700">
                                Target Company *
                            </label>
                            <SearchableSelect
                                id="inv-company"
                                name="company_id"
                                value={inviteForm.data.company_id}
                                onChange={(val) => inviteForm.setData((prev) => ({ ...prev, company_id: val, branch_id: '' }))}
                                options={[
                                    { value: '', label: 'Select company…' },
                                    ...companies.map((c) => ({ value: String(c.id), label: c.name, sublabel: c.code })),
                                ]}
                                searchPlaceholder="Search company…"
                            />
                            {inviteForm.errors.company_id && <p role="alert" className="text-xs text-rose-600">{inviteForm.errors.company_id}</p>}
                        </div>
                    )}

                    {user?.has_global_branch_scope && inviteRoleScope === 'branch' && (
                        <div className="space-y-1.5">
                            <label htmlFor="inv-branch" className="block text-xs font-semibold text-zinc-700">
                                Target Branch *
                            </label>
                            <SearchableSelect
                                id="inv-branch"
                                name="branch_id"
                                value={inviteForm.data.branch_id}
                                onChange={(val) => inviteForm.setData('branch_id', val)}
                                options={[
                                    { value: '', label: 'Select branch…' },
                                    ...inviteBranches.map((b) => ({ value: String(b.id), label: b.name, sublabel: b.code })),
                                ]}
                                searchPlaceholder="Search branch…"
                                emptyText="Select a company first"
                            />
                            {inviteForm.errors.branch_id && <p role="alert" className="text-xs text-rose-600">{inviteForm.errors.branch_id}</p>}
                        </div>
                    )}

                    <div className="space-y-1.5">
                        <label htmlFor="inv-note" className="block text-xs font-semibold text-zinc-700">
                            Optional Note
                        </label>
                        <input
                            id="inv-note"
                            type="text"
                            value={inviteForm.data.note}
                            onChange={(e) => inviteForm.setData('note', e.target.value)}
                            placeholder="e.g. Support coverage for Q4 WooCommerce launch"
                            className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                        />
                    </div>

                    <div className="flex justify-end gap-2 border-t border-zinc-100 pt-4">
                        <button
                            type="button"
                            onClick={() => setShowInvite(false)}
                            className="min-h-[38px] rounded-xl border border-zinc-200 px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={inviteForm.processing}
                            className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-indigo-600 px-4 text-xs font-semibold text-white hover:bg-indigo-700 disabled:opacity-60"
                        >
                            <Mail className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>{inviteForm.processing ? 'Sending…' : 'Send Workspace Invite'}</span>
                        </button>
                    </div>
                </form>
            </ModalDialog>

            {canManageEmployees && !isBlocked && (
                <CsvImportModal
                    open={showCsvImport}
                    onClose={() => setShowCsvImport(false)}
                    resource={isUsersMode ? 'users' : 'employees'}
                    defaultCompanyId={f.company_id}
                    defaultBranchId={f.branch_id}
                />
            )}
        </AppLayout>
    );
}
