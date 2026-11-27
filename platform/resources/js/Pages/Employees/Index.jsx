import { useState } from 'react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Loader2, Lock, Search, ShieldCheck, UserPlus } from 'lucide-react';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import BranchBadge from '@/Components/BranchBadge';
import ModalDialog from '@/Components/ModalDialog';
import Pagination from '@/Components/Pagination';
import PasswordInput from '@/Components/PasswordInput';
import ResponsiveTable from '@/Components/ResponsiveTable';
import StatusBadge from '@/Components/StatusBadge';
import useLiveFilter from '@/hooks/useLiveFilter';

export default function EmployeesIndex({
    employees,
    roles = {},
    allRoles = {},
    roleScopesBySlug = {},
    branches = [],
    canManageEmployees = true,
    userManagementPolicy,
    filters = {},
}) {
    const { auth } = usePage().props;
    const [showCreate, setShowCreate] = useState(false);
    const isBlocked = Boolean(userManagementPolicy?.blocked);
    const defaultRole = roles.employee ? 'employee' : Object.keys(roles)[0] || 'employee';

    const { values: f, isFiltering, updateInstant, updateDebounced, reset, dispatch } = useLiveFilter('/employees', {
        search: filters.search || '',
        role: filters.role || '',
        status: filters.status || '',
        branch_id: filters.branch_id || '',
    });

    const form = useForm({
        name: '',
        email: '',
        role: defaultRole,
        branch_id: '',
        job_title: '',
        department: '',
        phone: '',
        password: '',
        password_confirmation: '',
    });

    const selectedRoleScope = roleScopesBySlug[form.data.role] || 'branch';
    const showBranchSelect = branches.length > 0 && selectedRoleScope === 'branch';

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

    return (
        <AppLayout
            title="Employee Management"
            subtitle="Create employee accounts, enforce role-based access, and execute immediate offboarding revocation."
            actions={
                canManageEmployees ? (
                    !isBlocked ? (
                        <button
                            type="button"
                            onClick={() => setShowCreate(true)}
                            className="inline-flex min-h-[42px] items-center gap-2 rounded-xl bg-zinc-950 px-4 text-sm font-semibold text-white hover:bg-zinc-800"
                        >
                            <UserPlus className="h-4 w-4" aria-hidden="true" />
                            <span>Add Employee</span>
                        </button>
                    ) : (
                        <span className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl border border-amber-200 bg-amber-50 px-3.5 text-xs font-semibold text-amber-900">
                            <Lock className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>User Creation Blocked by Policy</span>
                        </span>
                    )
                ) : null
            }
        >
            <Head title="Employee Management" />

            {isBlocked && (
                <div role="status" className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-200 bg-amber-50/90 px-5 py-3 text-xs text-amber-950">
                    <div className="flex items-center gap-2.5">
                        <Lock className="h-4 w-4 shrink-0 text-amber-600" aria-hidden="true" />
                        <span>{userManagementPolicy?.message}</span>
                    </div>
                    {auth?.user?.role === 'super_admin' && (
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
                    action="/employees"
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
                                value={f.search}
                                onChange={(e) => updateDebounced({ search: e.target.value })}
                                placeholder="Live search employees…"
                                className="min-h-[42px] w-full rounded-lg border border-slate-300 pr-3 pl-9 text-sm"
                            />
                        </div>
                    </div>

                    <div className="w-48 space-y-1">
                        <label htmlFor="emp-role" className="block text-xs font-semibold text-slate-600">Role</label>
                        <select id="emp-role" name="role" value={f.role} onChange={(e) => updateInstant({ role: e.target.value })} className="min-h-[42px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm">
                            <option value="">All Roles</option>
                            {Object.entries(allRoles).map(([val, label]) => (
                                <option key={val} value={val}>{label}</option>
                            ))}
                        </select>
                    </div>

                    {branches.length > 0 && (
                        <div className="w-44 space-y-1">
                            <label htmlFor="emp-branch" className="block text-xs font-semibold text-slate-600">Branch</label>
                            <select
                                id="emp-branch"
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

                    <div className="w-36 space-y-1">
                        <label htmlFor="emp-status" className="block text-xs font-semibold text-slate-600">Account</label>
                        <select id="emp-status" name="status" value={f.status} onChange={(e) => updateInstant({ status: e.target.value })} className="min-h-[42px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm">
                            <option value="">All</option>
                            <option value="active">Active</option>
                            <option value="inactive">Deactivated</option>
                        </select>
                    </div>

                    {(f.search || f.role || f.status || f.branch_id) && (
                        <button
                            type="button"
                            onClick={() => reset({ search: '', role: '', status: '', branch_id: '' })}
                            className="min-h-[42px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            Reset
                        </button>
                    )}
                </form>
            </search>

            <ResponsiveTable
                caption="OneAccess employee directory"
                headers={[
                    'Employee',
                    'Role',
                    ...(branches.length > 0 ? ['Branch'] : []),
                    'Status',
                    '2FA',
                    'Assigned Sites',
                    'Last Login',
                    'Actions',
                ]}
                isEmpty={employees.data.length === 0}
                emptyText="No employees match your filter."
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
                        <td data-label="Role" className="px-4 py-3.5 text-xs font-semibold text-slate-700">
                            {emp.role_label}
                        </td>
                        {branches.length > 0 && (
                            <td data-label="Branch" className="px-4 py-3.5">
                                <BranchBadge branch={emp.branch} fallback={emp.branch_id ? 'Branch' : 'Global / HQ'} />
                            </td>
                        )}
                        <td data-label="Status" className="px-4 py-3.5">
                            <StatusBadge status={emp.is_active ? 'active' : 'inactive'} label={emp.is_active ? 'Active' : 'Offboarded'} />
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
                            <Link
                                href={`/employees/${emp.id}`}
                                className="inline-flex min-h-[36px] items-center rounded-lg border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                            >
                                Manage
                            </Link>
                        </td>
                    </tr>
                ))}
            </ResponsiveTable>

            <Pagination paginator={employees} />

            {/* Create Employee Modal */}
            <ModalDialog
                open={showCreate}
                onClose={() => setShowCreate(false)}
                title="Create Employee Account"
                description="Provision a central OneAccess user. Website access permissions are assigned explicitly after creation."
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

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <label htmlFor="c-role" className="block text-sm font-semibold text-slate-800">Platform Role *</label>
                            <select
                                id="c-role"
                                name="role"
                                value={form.data.role}
                                onChange={(e) => {
                                    const nextRole = e.target.value;
                                    const nextScope = roleScopesBySlug[nextRole] || 'branch';
                                    form.setData((prev) => ({
                                        ...prev,
                                        role: nextRole,
                                        branch_id: nextScope === 'branch' ? prev.branch_id : '',
                                    }));
                                }}
                                className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3"
                            >
                                {Object.entries(roles).map(([val, label]) => (
                                    <option key={val} value={val}>{label}</option>
                                ))}
                            </select>
                            {form.errors.role && <p role="alert" className="text-xs text-rose-600">{form.errors.role}</p>}
                        </div>
                        <div className="space-y-1.5">
                            <label htmlFor="c-title" className="block text-sm font-semibold text-slate-800">Job Title</label>
                            <input id="c-title" name="job_title" type="text" value={form.data.job_title} onChange={(e) => form.setData('job_title', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5" />
                        </div>
                    </div>

                    {showBranchSelect && (
                        <div className="space-y-1.5">
                            <label htmlFor="c-branch" className="block text-sm font-semibold text-slate-800">
                                Assigned Branch {form.data.role === 'branch_admin' && <span className="text-rose-600">*</span>}
                            </label>
                            <select
                                id="c-branch"
                                name="branch_id"
                                required={form.data.role === 'branch_admin'}
                                value={form.data.branch_id}
                                onChange={(e) => form.setData('branch_id', e.target.value)}
                                className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3"
                            >
                                <option value="">
                                    {form.data.role === 'branch_admin'
                                        ? 'Select branch for this Branch Admin…'
                                        : 'HQ / Unassigned Branch'}
                                </option>
                                {branches.map((b) => (
                                    <option key={b.id} value={String(b.id)}>
                                        {b.name} ({b.code})
                                    </option>
                                ))}
                            </select>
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
                        <button type="submit" disabled={form.processing} className="min-h-[42px] rounded-xl bg-sky-600 px-5 text-sm font-semibold text-white hover:bg-sky-700">
                            {form.processing ? 'Creating…' : 'Create Employee'}
                        </button>
                    </div>
                </form>
            </ModalDialog>
        </AppLayout>
    );
}
