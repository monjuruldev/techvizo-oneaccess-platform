import { useMemo, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Ban, Eye, Loader2, Lock, Search, ShieldCheck, Trash2, Upload, UserCheck, UserPlus } from 'lucide-react';
import ActionIconButton from '@/Components/ActionIconButton';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import BranchBadge, { buildBranchFilterOptions } from '@/Components/BranchBadge';
import CompanyBadge, { buildCompanyFilterOptions } from '@/Components/CompanyBadge';
import CsvImportModal from '@/Components/CsvImportModal';
import ModalDialog from '@/Components/ModalDialog';
import Pagination from '@/Components/Pagination';
import PasswordInput from '@/Components/PasswordInput';
import ResponsiveTable from '@/Components/ResponsiveTable';
import SearchableSelect from '@/Components/SearchableSelect';
import StatusBadge from '@/Components/StatusBadge';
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
    userManagementPolicy,
    filters = {},
}) {
    const { auth } = usePage().props;
    const user = auth?.user;
    const isUsersMode = directoryMode === 'users';
    const [showCreate, setShowCreate] = useState(false);
    const [showCsvImport, setShowCsvImport] = useState(false);
    const [suspendTarget, setSuspendTarget] = useState(null);
    const [deleteTarget, setDeleteTarget] = useState(null);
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
        if (!suspendTarget) return;
        router.post(
            `/employees/${suspendTarget.id}/suspend`,
            { reason: 'user_suspended' },
            {
                preserveScroll: true,
                onSuccess: () => setSuspendTarget(null),
            }
        );
    };

    const confirmDelete = () => {
        if (!deleteTarget) return;
        router.delete(`/employees/${deleteTarget.id}`, {
            preserveScroll: true,
            onSuccess: () => setDeleteTarget(null),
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
                    !isBlocked ? (
                        <div className="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                onClick={() => setShowCsvImport(true)}
                                className="inline-flex min-h-[42px] items-center gap-2 rounded-xl border border-zinc-200 bg-white px-3.5 text-sm font-semibold text-zinc-700 hover:bg-zinc-50"
                            >
                                <Upload className="h-4 w-4" aria-hidden="true" />
                                <span>CSV Import</span>
                            </button>
                            <button
                                type="button"
                                onClick={openCreateModal}
                                className="inline-flex min-h-[42px] items-center gap-2 rounded-xl bg-zinc-950 px-4 text-sm font-semibold text-white hover:bg-zinc-800"
                            >
                                <UserPlus className="h-4 w-4" aria-hidden="true" />
                                <span>{isUsersMode ? 'Add User' : 'Add Employee'}</span>
                            </button>
                        </div>
                    ) : (
                        <span className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl border border-amber-200 bg-amber-50 px-3.5 text-xs font-semibold text-amber-900">
                            <Lock className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>User Creation Blocked by Policy</span>
                        </span>
                    )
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

            <search>
                <form
                    onSubmit={handleFilter}
                    method="GET"
                    action={basePath}
                    className="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs"
                >
                    <div className="min-w-[220px] flex-1 space-y-1">
                        <label htmlFor="emp-search" className="block text-xs font-semibold text-slate-600">
                            Search Name, Email, or Department
                        </label>
                        <div className="relative">
                            {isFiltering ? (
                                <Loader2 className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 animate-spin text-sky-600" aria-hidden="true" />
                            ) : (
                                <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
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
                                placeholder={isUsersMode ? 'Live search all users…' : 'Live search employees…'}
                                className="min-h-[42px] w-full rounded-lg border border-slate-300 pr-3 pl-9 text-sm"
                            />
                        </div>
                    </div>

                    {user?.has_global_company_scope && (
                        <div className="w-48 space-y-1">
                            <label htmlFor="emp-company" className="block text-xs font-semibold text-slate-600">Company</label>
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
                        <div className="w-48 space-y-1">
                            <label htmlFor="emp-branch" className="block text-xs font-semibold text-slate-600">Branch</label>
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
                        <div className="w-48 space-y-1">
                            <label htmlFor="emp-role" className="block text-xs font-semibold text-slate-600">Role</label>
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

                    <div className="w-44 space-y-1">
                        <label htmlFor="emp-status" className="block text-xs font-semibold text-slate-600">Account Status</label>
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

                    {(f.search || f.role || f.status || f.company_id || f.branch_id) && (
                        <button
                            type="button"
                            onClick={() => reset({ search: '', role: '', status: '', company_id: '', branch_id: '' })}
                            className="min-h-[42px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            Reset
                        </button>
                    )}
                </form>
            </search>

            <ResponsiveTable
                caption={isUsersMode ? 'All OneAccess users directory' : 'OneAccess employees directory'}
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
                            <Link href={`/employees/${emp.id}`} className="font-semibold text-slate-900 hover:text-sky-700">
                                {emp.name}
                            </Link>
                            <div className="text-xs font-normal text-slate-500">{emp.email}</div>
                            {(emp.job_title || emp.department) && (
                                <div className="text-[11px] font-normal text-slate-400">
                                    {[emp.job_title, emp.department].filter(Boolean).join(' • ')}
                                </div>
                            )}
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
                        ? 'Provision a OneAccess user account and assign their role, company, and branch.'
                        : 'Provision a branch employee account in OneAccess.'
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
                            onClick={confirmDelete}
                            className="min-h-[40px] rounded-xl bg-rose-600 px-4 text-xs font-semibold text-white hover:bg-rose-700"
                        >
                            Delete Permanently
                        </button>
                    </div>
                </div>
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
