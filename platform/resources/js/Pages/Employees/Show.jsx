import { useMemo, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Ban, Building2, KeyRound, Lock, Pencil, Plus, Search, ShieldOff, Trash2, UserCheck, UserX } from 'lucide-react';
import ActionIconButton from '@/Components/ActionIconButton';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import BranchBadge from '@/Components/BranchBadge';
import CompanyBadge from '@/Components/CompanyBadge';
import ModalDialog from '@/Components/ModalDialog';
import Pagination from '@/Components/Pagination';
import PasswordInput from '@/Components/PasswordInput';
import ResponsiveTable from '@/Components/ResponsiveTable';
import SearchableSelect from '@/Components/SearchableSelect';
import StatusBadge from '@/Components/StatusBadge';
import UserAvatar from '@/Components/UserAvatar';
import WordPressUserPicker from '@/Components/WordPressUserPicker';

export default function EmployeesShow({
    employee,
    workspaces = [],
    isSharedMultiCompany = false,
    canAssignWorkspaces = false,
    workspaceRoles = {},
    permissions,
    projects,
    revocations,
    logs,
    availableWebsites,
    availableProjects,
    roles = {},
    roleScopesBySlug = {},
    companies = [],
    branches = [],
    wpRoles,
    canManageEmployee = true,
    userManagementPolicy,
}) {
    const { auth, appName } = usePage().props;
    const brandName = appName || 'ShieldPass';
    const isBlocked = Boolean(userManagementPolicy?.blocked);
    const isSelf = Number(auth?.user?.id) === Number(employee.id);
    const [showEdit, setShowEdit] = useState(false);
    const [showAssignWorkspace, setShowAssignWorkspace] = useState(false);
    const [showSuspend, setShowSuspend] = useState(false);
    const [showOffboard, setShowOffboard] = useState(false);
    const [showDelete, setShowDelete] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [showGrant, setShowGrant] = useState(false);
    const [siteFilter, setSiteFilter] = useState('');

    const defaultWsRole = workspaceRoles.employee ? 'employee' : Object.keys(workspaceRoles)[0] || 'employee';
    const wsForm = useForm({
        company_id: auth?.user?.has_global_company_scope ? '' : (auth?.user?.company_id ? String(auth.user.company_id) : ''),
        branch_id: '',
        role: defaultWsRole,
    });

    const wsRoleScope = roleScopesBySlug[wsForm.data.role] || 'branch';
    const wsBranches = useMemo(() => {
        if (!auth?.user?.has_global_company_scope || !wsForm.data.company_id) return branches;
        return branches.filter((b) => String(b.company_id ?? '') === String(wsForm.data.company_id));
    }, [branches, auth?.user?.has_global_company_scope, wsForm.data.company_id]);

    const handleAssignWorkspace = (e) => {
        e.preventDefault();
        wsForm.post(`/employees/${employee.id}/workspaces`, {
            preserveScroll: true,
            onSuccess: () => {
                wsForm.reset('branch_id');
                setShowAssignWorkspace(false);
            },
        });
    };

    const editForm = useForm({
        name: employee.name,
        email: employee.email,
        role: employee.role,
        company_id: employee.company_id ? String(employee.company_id) : '',
        branch_id: employee.branch_id ? String(employee.branch_id) : '',
        job_title: employee.job_title || '',
        department: employee.department || '',
        phone: employee.phone || '',
        password: '',
        password_confirmation: '',
    });

    const editRoleScope = roleScopesBySlug[editForm.data.role] || 'branch';
    const showEditCompanySelect = Boolean(auth?.user?.has_global_company_scope) && editRoleScope !== 'server';
    const showEditBranchSelect = Boolean(auth?.user?.has_global_branch_scope) && editRoleScope === 'branch';

    const editBranches = useMemo(() => {
        if (!auth?.user?.has_global_company_scope || !editForm.data.company_id) return branches;
        return branches.filter((b) => String(b.company_id ?? '') === String(editForm.data.company_id));
    }, [branches, auth?.user?.has_global_company_scope, editForm.data.company_id]);

    const grantForm = useForm({
        user_id: employee.id,
        website_ids: [],
        project_id: '',
        wp_role: 'administrator',
        wp_user_id: '',
        use_default_wp_user: true,
        expires_at: '',
        notes: '',
    });

    const filteredSites = useMemo(() => {
        const q = siteFilter.trim().toLowerCase();
        if (!q) return availableWebsites;
        return availableWebsites.filter(
            (s) => String(s.name || '').toLowerCase().includes(q) || String(s.url || '').toLowerCase().includes(q)
        );
    }, [availableWebsites, siteFilter]);

    const selectedSingleSite = useMemo(() => {
        if (grantForm.data.website_ids.length !== 1 || grantForm.data.project_id) return null;
        return availableWebsites.find((w) => Number(w.id) === Number(grantForm.data.website_ids[0])) || null;
    }, [grantForm.data.website_ids, grantForm.data.project_id, availableWebsites]);

    const toggleSiteId = (id) => {
        const exists = grantForm.data.website_ids.includes(id);
        const nextIds = exists
            ? grantForm.data.website_ids.filter((x) => x !== id)
            : [...grantForm.data.website_ids, id];

        if (nextIds.length === 1 && !grantForm.data.project_id) {
            const site = availableWebsites.find((w) => Number(w.id) === Number(nextIds[0]));
            grantForm.setData((prev) => ({
                ...prev,
                website_ids: nextIds,
                wp_user_id: site?.default_wp_user_id ? String(site.default_wp_user_id) : '',
                wp_role: site?.default_wp_role && wpRoles[site.default_wp_role] ? site.default_wp_role : prev.wp_role,
                use_default_wp_user: true,
            }));
        } else {
            grantForm.setData((prev) => ({
                ...prev,
                website_ids: nextIds,
                wp_user_id: '',
            }));
        }
    };

    const handleEdit = (e) => {
        e.preventDefault();
        editForm.put(`/employees/${employee.id}`, {
            onSuccess: () => {
                editForm.reset('password', 'password_confirmation');
                setShowEdit(false);
            },
        });
    };

    const handleGrant = (e) => {
        e.preventDefault();
        grantForm.post('/permissions', {
            onSuccess: () => {
                grantForm.reset('website_ids', 'project_id', 'expires_at', 'notes');
                setShowGrant(false);
            },
        });
    };

    return (
        <AppLayout
            title={employee.name}
            subtitle={`${employee.email} • ${employee.role_label}`}
            actions={
                <div className="flex flex-wrap items-center justify-end gap-2">
                    <Link
                        href={employee.role === 'employee' || employee.role === 'developer' ? '/employees' : '/users'}
                        className="inline-flex min-h-[38px] items-center gap-1.5 whitespace-nowrap rounded-xl border border-zinc-200 bg-white px-3.5 text-xs font-semibold text-zinc-700 shadow-2xs transition hover:bg-zinc-50"
                    >
                        <ArrowLeft className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Back</span>
                    </Link>

                    {canManageEmployee && !isBlocked && (
                        <button
                            type="button"
                            onClick={() => setShowEdit(true)}
                            className="inline-flex min-h-[38px] items-center gap-1.5 whitespace-nowrap rounded-xl border border-zinc-200 bg-white px-3.5 text-xs font-semibold text-zinc-700 shadow-2xs transition hover:bg-zinc-50"
                        >
                            <Pencil className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Edit</span>
                        </button>
                    )}

                    {canManageEmployee && !isSelf && (
                        employee.is_active ? (
                            <>
                                <button
                                    type="button"
                                    onClick={() => setShowSuspend(true)}
                                    className="inline-flex min-h-[38px] items-center gap-1.5 whitespace-nowrap rounded-xl border border-amber-300 bg-amber-50 px-3.5 text-xs font-semibold text-amber-900 transition hover:bg-amber-100"
                                >
                                    <Ban className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>Suspend</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setShowOffboard(true)}
                                    className="inline-flex min-h-[38px] items-center gap-1.5 whitespace-nowrap rounded-xl border border-rose-300 bg-white px-3.5 text-xs font-semibold text-rose-700 transition hover:bg-rose-50"
                                >
                                    <UserX className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>Offboard</span>
                                </button>
                            </>
                        ) : (
                            <button
                                type="button"
                                onClick={() => router.post(`/employees/${employee.id}/activate`)}
                                className="inline-flex min-h-[38px] items-center gap-1.5 whitespace-nowrap rounded-xl bg-emerald-600 px-3.5 text-xs font-semibold text-white shadow-xs transition hover:bg-emerald-700"
                            >
                                <UserCheck className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Unsuspend / Reactivate</span>
                            </button>
                        )
                    )}

                    {canManageEmployee && !isSelf && (
                        <button
                            type="button"
                            onClick={() => setShowDelete(true)}
                            className="inline-flex min-h-[38px] items-center gap-1.5 whitespace-nowrap rounded-xl bg-rose-600 px-3.5 text-xs font-semibold text-white shadow-xs transition hover:bg-rose-700"
                        >
                            <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Delete</span>
                        </button>
                    )}
                </div>
            }
        >
            <Head title={employee.name} />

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

            {isSharedMultiCompany && (
                <div role="status" className="flex items-start gap-2.5 rounded-2xl border border-indigo-200 bg-indigo-50/80 px-5 py-3 text-xs text-indigo-950">
                    <Building2 className="mt-0.5 h-4 w-4 shrink-0 text-indigo-600" aria-hidden="true" />
                    <span>
                        <strong>Shared Multi-Company Account:</strong> This user belongs to multiple companies with a single {brandName} login. Global account settings (password, 2FA, suspension, deletion) are managed by Server Admins; you can safely manage or revoke this user&apos;s workspaces and website access inside your company below.
                    </span>
                </div>
            )}

            <section className="grid gap-4 md:grid-cols-3">
                <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs md:col-span-2">
                    <div className="flex items-center justify-between gap-3">
                        <div className="flex items-center gap-3">
                            <UserAvatar user={employee} size="md" />
                            <div>
                                <h2 className="text-base font-bold text-slate-900">Employee Profile &amp; Security State</h2>
                                <p className="text-xs text-slate-500">{employee.email}</p>
                            </div>
                        </div>
                        <StatusBadge status={employee.is_active ? 'active' : 'inactive'} label={employee.is_active ? 'Active' : 'Deactivated / Offboarded'} />
                    </div>
                    <dl className="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                        <div>
                            <dt className="text-xs font-semibold text-slate-500">Platform Role</dt>
                            <dd className="mt-0.5 flex flex-wrap items-center gap-2 font-medium text-slate-900">
                                <span>{employee.role_label}</span>
                                {(employee.company || auth?.user?.has_global_company_scope) && (
                                    <CompanyBadge company={employee.company} fallback="Server / Global" />
                                )}
                                <BranchBadge branch={employee.branch} fallback="Global / HQ" />
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-semibold text-slate-500">Job Title / Department</dt>
                            <dd className="mt-0.5 text-slate-800">{[employee.job_title, employee.department].filter(Boolean).join(' • ') || '—'}</dd>
                        </div>
                        <div>
                            <dt className="text-xs font-semibold text-slate-500">Two-Factor Authentication</dt>
                            <dd className="mt-0.5 font-medium text-slate-800">
                                {employee.two_factor_enabled
                                    ? employee.two_factor_app_enabled && employee.two_factor_email_enabled
                                        ? 'Enabled (App + Email)'
                                        : employee.two_factor_email_enabled
                                          ? 'Enabled (Email OTP)'
                                          : 'Enabled (Authenticator App)'
                                    : 'Not configured'}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-semibold text-slate-500">Last Central Login</dt>
                            <dd className="mt-0.5 text-slate-700">
                                {formatDateTime(employee.last_login_at)} {employee.last_login_ip ? `(${employee.last_login_ip})` : ''}
                            </dd>
                        </div>
                    </dl>
                </div>

                <div className="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                    <div>
                        <h2 className="text-base font-bold text-slate-900">Account Controls</h2>
                        <p className="mt-1 text-xs text-slate-500">
                            Assign client websites or perform break-glass 2FA reset if the employee lost their authenticator device.
                        </p>
                    </div>
                    <div className="mt-4 space-y-2.5">
                        {employee.is_active && (
                            <button
                                type="button"
                                onClick={() => setShowGrant(true)}
                                className="flex min-h-[40px] w-full items-center justify-center gap-2 rounded-xl bg-sky-600 px-3 text-xs font-semibold text-white hover:bg-sky-700"
                            >
                                <KeyRound className="h-4 w-4" aria-hidden="true" />
                                <span>Assign Websites / Project</span>
                            </button>
                        )}
                        {canManageEmployee && employee.two_factor_enabled && (
                            <button
                                type="button"
                                onClick={() => router.post(`/employees/${employee.id}/reset-2fa`)}
                                className="flex min-h-[40px] w-full items-center justify-center gap-2 rounded-xl border border-amber-300 bg-amber-50 px-3 text-xs font-semibold text-amber-900 hover:bg-amber-100"
                            >
                                <ShieldOff className="h-4 w-4" aria-hidden="true" />
                                <span>Reset 2FA</span>
                            </button>
                        )}
                    </div>
                </div>
            </section>

            {/* Way A: Assigned Company & Branch Workspaces Section */}
            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3.5">
                    <div>
                        <h2 className="text-base font-bold text-slate-900">
                            Assigned Company &amp; Branch Workspaces ({workspaces.length})
                        </h2>
                        <p className="mt-0.5 text-xs text-slate-500">
                            Single-account multi-workspace access. Employees switch seamlessly between assigned companies and branches using the sidebar Workspace Switcher.
                        </p>
                    </div>
                    {canAssignWorkspaces && (
                        <button
                            type="button"
                            onClick={() => setShowAssignWorkspace(true)}
                            className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-zinc-950 px-3.5 text-xs font-semibold text-white hover:bg-zinc-800"
                        >
                            <Plus className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Assign Workspace</span>
                        </button>
                    )}
                </div>

                {workspaces.length === 0 ? (
                    <p className="pt-4 text-xs text-slate-500">No company or branch workspace memberships recorded.</p>
                ) : (
                    <div className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {workspaces.map((ws) => (
                            <div
                                key={ws.id}
                                className="flex flex-col justify-between gap-3 rounded-xl border border-slate-200/90 bg-slate-50/60 p-3.5"
                            >
                                <div className="space-y-1.5">
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        {ws.company && <CompanyBadge company={ws.company} />}
                                        {ws.branch ? (
                                            <BranchBadge branch={ws.branch} />
                                        ) : (
                                            <span className="rounded-md border border-slate-200 bg-white px-2 py-0.5 text-[11px] font-semibold text-slate-600">
                                                All Branches
                                            </span>
                                        )}
                                        {ws.is_primary && (
                                            <span className="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700">
                                                Primary
                                            </span>
                                        )}
                                    </div>
                                    <p className="text-xs font-semibold text-slate-800">{ws.role_label}</p>
                                    {ws.granted_by && (
                                        <p className="text-[11px] text-slate-500">Assigned by {ws.granted_by}</p>
                                    )}
                                </div>
                                {ws.can_remove && (
                                    <div className="flex justify-end border-t border-slate-200/70 pt-2">
                                        <button
                                            type="button"
                                            onClick={() => router.delete(`/employees/${employee.id}/workspaces/${ws.id}`, { preserveScroll: true })}
                                            className="inline-flex items-center gap-1 rounded-lg border border-rose-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-rose-700 hover:bg-rose-50"
                                        >
                                            <Trash2 className="h-3 w-3" aria-hidden="true" />
                                            <span>Remove Access</span>
                                        </button>
                                    </div>
                                )}
                            </div>
                        ))}
                    </div>
                )}
            </section>

            {/* Assigned Websites */}
            <section className="space-y-3">
                <h2 className="text-lg font-bold text-slate-900">Website Access Permissions ({permissions?.total ?? 0})</h2>
                <ResponsiveTable
                    caption="Employee website permissions"
                    headers={['Website', 'Project', 'WP Role', 'Status', 'Expires', 'Actions']}
                    isEmpty={(permissions?.data || []).length === 0}
                    emptyText="No websites assigned to this employee."
                >
                    {(permissions?.data || []).map((perm) => (
                        <tr key={perm.id}>
                            <th scope="row" className="px-4 py-3 text-left font-medium">
                                <Link href={`/websites/${perm.website_id}`} className="font-semibold text-slate-900 hover:text-sky-700">
                                    {perm.website?.name || 'Website'}
                                </Link>
                                <div className="text-xs font-normal text-slate-500">{perm.website?.url}</div>
                            </th>
                            <td data-label="Project" className="px-4 py-3 text-xs text-slate-600">{perm.website?.project_name || '—'}</td>
                            <td data-label="WP Role" className="px-4 py-3">
                                <div className="flex flex-wrap items-center gap-1.5">
                                    <span className="rounded-md bg-sky-50 px-2 py-0.5 font-mono text-xs font-semibold text-sky-800">{perm.wp_role}</span>
                                    {perm.wp_user_login && (
                                        <span className="rounded-md bg-zinc-100 px-2 py-0.5 font-mono text-[11px] text-zinc-700">@{perm.wp_user_login}</span>
                                    )}
                                </div>
                            </td>
                            <td data-label="Status" className="px-4 py-3"><StatusBadge status={perm.is_active ? 'active' : 'revoked'} /></td>
                            <td data-label="Expires" className="px-4 py-3 text-xs text-slate-500">{perm.expires_at ? formatDateTime(perm.expires_at) : 'No expiry'}</td>
                            <td data-label="Actions" className="px-4 py-3 text-right">
                                {perm.is_active && (
                                    <ActionIconButton
                                        icon={ShieldOff}
                                        label={`Revoke access to ${perm.website?.name || 'website'}`}
                                        onClick={() => router.post(`/permissions/${perm.id}/revoke`)}
                                        variant="danger"
                                    />
                                )}
                            </td>
                        </tr>
                    ))}
                </ResponsiveTable>
                <Pagination paginator={permissions} />
            </section>

            {/* Remote Revocation Audit */}
            {(revocations?.total ?? 0) > 0 && (
                <section className="space-y-3">
                    <h2 className="text-lg font-bold text-slate-900">Remote WordPress Session Revocations ({revocations?.total ?? 0})</h2>
                    <ResponsiveTable
                        caption="Remote WordPress session revocation tasks"
                        headers={['Website', 'Reason', 'Status', 'Attempts', 'Completed / Error']}
                    >
                        {(revocations?.data || []).map((task) => (
                            <tr key={task.id}>
                                <th scope="row" className="px-4 py-3 text-left font-medium text-slate-900">{task.website?.name || 'Website'}</th>
                                <td data-label="Reason" className="px-4 py-3 font-mono text-xs text-slate-600">{task.reason}</td>
                                <td data-label="Status" className="px-4 py-3"><StatusBadge status={task.status} /></td>
                                <td data-label="Attempts" className="px-4 py-3 text-xs text-slate-700">{task.attempts}</td>
                                <td data-label="Details" className="px-4 py-3 text-xs text-slate-600">
                                    {task.completed_at ? formatDateTime(task.completed_at) : task.last_error || 'Queued for retry'}
                                </td>
                            </tr>
                        ))}
                    </ResponsiveTable>
                    <Pagination paginator={revocations} />
                </section>
            )}

            {/* Employee Login Activity */}
            <section className="space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 className="text-lg font-bold text-slate-900">Employee Login &amp; Audit History ({logs?.total ?? 0})</h2>
                    <Link href={`/activity-logs?employee_id=${employee.id}`} className="text-xs font-semibold text-sky-700 hover:underline">
                        Open in full Activity Logs page &rarr;
                    </Link>
                </div>
                <ResponsiveTable
                    caption="Employee login activity logs"
                    headers={['Time', 'Website', 'Event', 'Status', 'IP', 'Message']}
                    isEmpty={(logs?.data || []).length === 0}
                    emptyText="No activity recorded for this employee yet."
                >
                    {(logs?.data || []).map((log) => (
                        <tr key={log.id}>
                            <th scope="row" className="px-4 py-3 text-left text-xs text-slate-500 whitespace-nowrap">{formatDateTime(log.created_at)}</th>
                            <td data-label="Website" className="px-4 py-3 text-xs text-slate-800">{log.website?.name || '—'}</td>
                            <td data-label="Event" className="px-4 py-3 font-mono text-xs text-slate-600">{log.event}</td>
                            <td data-label="Status" className="px-4 py-3"><StatusBadge status={log.status} /></td>
                            <td data-label="IP" className="px-4 py-3 font-mono text-xs text-slate-500">{log.ip_address || '—'}</td>
                            <td data-label="Message" className="px-4 py-3 text-xs text-slate-600">{log.message}</td>
                        </tr>
                    ))}
                </ResponsiveTable>
                <Pagination paginator={logs} />
            </section>

            {/* Assign Websites Modal */}
            <ModalDialog
                open={showGrant}
                onClose={() => setShowGrant(false)}
                title={`Assign Website Access — ${employee.name}`}
                description="Select website(s) or an entire project and choose the synced WordPress user or role."
            >
                <form onSubmit={handleGrant} className="space-y-4">
                    <fieldset className="space-y-2 rounded-xl border border-slate-200 p-3">
                        <legend className="px-1 text-xs font-semibold text-slate-600 uppercase">Individual Client Websites</legend>
                        <div className="relative">
                            <Search className="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                            <input
                                type="search"
                                value={siteFilter}
                                onChange={(e) => setSiteFilter(e.target.value)}
                                placeholder="Search client websites…"
                                className="min-h-[36px] w-full rounded-lg border border-slate-200 bg-white pr-3 pl-8 text-xs"
                            />
                        </div>
                        <div className="max-h-44 space-y-1.5 overflow-y-auto pt-1">
                            {filteredSites.map((site) => (
                                <label key={site.id} className="flex items-center justify-between gap-2 rounded-lg p-1.5 text-sm hover:bg-slate-50">
                                    <span className="flex min-w-0 items-center gap-2.5">
                                        <input
                                            type="checkbox"
                                            checked={grantForm.data.website_ids.includes(site.id)}
                                            onChange={() => toggleSiteId(site.id)}
                                            className="h-4 w-4 accent-zinc-900"
                                        />
                                        <span className="truncate font-medium text-slate-900">{site.name}</span>
                                        <span className="truncate text-xs text-slate-500">({site.url})</span>
                                    </span>
                                    {site.default_wp_user_login && (
                                        <span className="shrink-0 rounded bg-emerald-50 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-emerald-700">
                                            @{site.default_wp_user_login} ({site.default_wp_role || 'admin'})
                                        </span>
                                    )}
                                </label>
                            ))}
                            {filteredSites.length === 0 && <p className="text-xs text-slate-500">No matching websites.</p>}
                        </div>
                    </fieldset>

                    {selectedSingleSite ? (
                        <WordPressUserPicker
                            idPrefix="eg-wp"
                            users={selectedSingleSite.wp_users || []}
                            defaultUserId={selectedSingleSite.default_wp_user_id}
                            selectedUserId={grantForm.data.wp_user_id}
                            selectedRole={grantForm.data.wp_role}
                            wpRoles={wpRoles}
                            onSelectUser={(wpUser) => {
                                if (!wpUser) {
                                    grantForm.setData((prev) => ({ ...prev, wp_user_id: '', use_default_wp_user: false }));
                                    return;
                                }
                                grantForm.setData((prev) => ({
                                    ...prev,
                                    wp_user_id: String(wpUser.id),
                                    wp_role: wpRoles[wpUser.wp_role] ? wpUser.wp_role : prev.wp_role,
                                    use_default_wp_user: Number(wpUser.id) === Number(selectedSingleSite.default_wp_user_id),
                                }));
                            }}
                            onSelectRoleFallback={(role) => grantForm.setData((prev) => ({ ...prev, wp_role: role, wp_user_id: '', use_default_wp_user: false }))}
                        />
                    ) : (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <label htmlFor="eg-role" className="block text-sm font-semibold text-slate-800">Fallback WP Role *</label>
                                <select id="eg-role" value={grantForm.data.wp_role} onChange={(e) => grantForm.setData('wp_role', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3">
                                    {Object.entries(wpRoles).map(([val, label]) => (
                                        <option key={val} value={val}>{label}</option>
                                    ))}
                                </select>
                            </div>
                            <div className="space-y-1.5">
                                <label htmlFor="eg-proj" className="block text-sm font-semibold text-slate-800">Or Assign Entire Project</label>
                                <select id="eg-proj" value={grantForm.data.project_id} onChange={(e) => grantForm.setData('project_id', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3">
                                    <option value="">Select project (optional)…</option>
                                    {availableProjects.map((p) => (
                                        <option key={p.id} value={p.id}>{p.name} ({p.client_name})</option>
                                    ))}
                                </select>
                            </div>
                            <label className="sm:col-span-2 flex items-center gap-2 rounded-xl border border-zinc-200 bg-zinc-50 px-3.5 py-2.5 text-xs font-medium text-zinc-700">
                                <input
                                    type="checkbox"
                                    checked={grantForm.data.use_default_wp_user}
                                    onChange={(e) => grantForm.setData('use_default_wp_user', e.target.checked)}
                                />
                                <span>Automatically map each selected website to its connected Default WordPress User when available</span>
                            </label>
                        </div>
                    )}

                    <div className="flex justify-end gap-3 border-t border-slate-200 pt-4">
                        <button type="button" onClick={() => setShowGrant(false)} className="min-h-[42px] rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700">Cancel</button>
                        <button type="submit" disabled={grantForm.processing} className="min-h-[42px] rounded-xl bg-zinc-950 px-5 text-sm font-semibold text-white hover:bg-zinc-800">Save Permissions</button>
                    </div>
                </form>
            </ModalDialog>

            {/* Edit Employee Modal */}
            <ModalDialog open={showEdit} onClose={() => setShowEdit(false)} title={`Edit ${employee.name}`}>
                <form onSubmit={handleEdit} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <label htmlFor="ee-name" className="block text-sm font-semibold text-slate-800">Full Name *</label>
                            <input id="ee-name" type="text" required value={editForm.data.name} onChange={(e) => editForm.setData('name', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5" />
                        </div>
                        <div className="space-y-1.5">
                            <label htmlFor="ee-email" className="block text-sm font-semibold text-slate-800">Email *</label>
                            <input id="ee-email" type="email" required value={editForm.data.email} onChange={(e) => editForm.setData('email', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5" />
                        </div>
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <label htmlFor="ee-role" className="block text-sm font-semibold text-slate-800">Platform Role</label>
                            <SearchableSelect
                                id="ee-role"
                                name="role"
                                value={editForm.data.role}
                                onChange={(nextRole) => {
                                    const nextScope = roleScopesBySlug[nextRole] || 'branch';
                                    editForm.setData((prev) => ({
                                        ...prev,
                                        role: nextRole,
                                        company_id: nextScope === 'server' ? '' : prev.company_id,
                                        branch_id: nextScope === 'branch' ? prev.branch_id : '',
                                    }));
                                }}
                                options={[
                                    ...Object.entries(roles).map(([val, label]) => ({ value: val, label })),
                                    ...(!roles[employee.role] ? [{ value: employee.role, label: employee.role_label }] : []),
                                ]}
                                searchPlaceholder="Search role…"
                            />
                        </div>
                        <div className="space-y-1.5">
                            <label htmlFor="ee-dept" className="block text-sm font-semibold text-slate-800">Department</label>
                            <input id="ee-dept" type="text" value={editForm.data.department} onChange={(e) => editForm.setData('department', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5" />
                        </div>
                    </div>
                    {showEditCompanySelect && (
                        <div className="space-y-1.5">
                            <label htmlFor="ee-company" className="block text-sm font-semibold text-slate-800">
                                Assigned Company
                            </label>
                            <SearchableSelect
                                id="ee-company"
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
                            {editForm.errors.company_id && <p role="alert" className="text-xs text-rose-600">{editForm.errors.company_id}</p>}
                        </div>
                    )}
                    {showEditBranchSelect && (
                        <div className="space-y-1.5">
                            <label htmlFor="ee-branch" className="block text-sm font-semibold text-slate-800">
                                Assigned Branch {editForm.data.role === 'branch_admin' && <span className="text-rose-600">*</span>}
                            </label>
                            <SearchableSelect
                                id="ee-branch"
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
                                    {
                                        value: '',
                                        label:
                                            editForm.data.role === 'branch_admin'
                                                ? 'Select branch for this Branch Admin…'
                                                : 'HQ / Unassigned Branch',
                                    },
                                    ...editBranches.map((b) => ({ value: String(b.id), label: b.name, sublabel: b.code })),
                                ]}
                                searchPlaceholder="Search branch…"
                                emptyText="No branches found for selected company"
                            />
                            {editForm.errors.branch_id && <p role="alert" className="text-xs text-rose-600">{editForm.errors.branch_id}</p>}
                        </div>
                    )}
                    <div className="grid gap-4 sm:grid-cols-2">
                        <PasswordInput
                            id="ee-pass"
                            name="password"
                            label="New Password (optional)"
                            autoComplete="new-password"
                            value={editForm.data.password}
                            onChange={(e) => editForm.setData('password', e.target.value)}
                            error={editForm.errors.password}
                        />
                        <PasswordInput
                            id="ee-pass-c"
                            name="password_confirmation"
                            label="Confirm New Password"
                            autoComplete="new-password"
                            value={editForm.data.password_confirmation}
                            onChange={(e) => editForm.setData('password_confirmation', e.target.value)}
                        />
                    </div>
                    <div className="flex justify-end gap-3 border-t border-slate-200 pt-4">
                        <button type="button" onClick={() => setShowEdit(false)} className="min-h-[42px] rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700">Cancel</button>
                        <button type="submit" disabled={editForm.processing} className="min-h-[42px] rounded-xl bg-sky-600 px-5 text-sm font-semibold text-white">Save Changes</button>
                    </div>
                </form>
            </ModalDialog>

            {/* Suspend Confirmation Modal */}
            <ModalDialog
                open={showSuspend}
                onClose={() => setShowSuspend(false)}
                title={`Suspend ${employee.name}?`}
                description="This immediately blocks login, terminates central & WordPress sessions, and invalidates pending tokens while keeping assigned websites intact for reactivation."
                maxWidth="max-w-lg"
            >
                <div className="flex justify-end gap-3 pt-2">
                    <button
                        type="button"
                        autoFocus
                        onClick={() => setShowSuspend(false)}
                        className="min-h-[42px] rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        onClick={() => router.post(`/employees/${employee.id}/suspend`, { reason: 'user_suspended' }, { onSuccess: () => setShowSuspend(false) })}
                        className="min-h-[42px] rounded-xl bg-amber-600 px-4 text-sm font-semibold text-white hover:bg-amber-700"
                    >
                        Confirm Suspend
                    </button>
                </div>
            </ModalDialog>

            {/* Offboard Confirmation Modal (autofocus on Cancel) */}
            <ModalDialog
                open={showOffboard}
                onClose={() => setShowOffboard(false)}
                title={`Offboard & Revoke ${employee.name}?`}
                description={`This immediately deactivates their central ${brandName} account, destroys active central sessions, invalidates unused login tokens, revokes all website permissions, and terminates active WordPress sessions across connected client websites.`}
                maxWidth="max-w-lg"
            >
                <div className="flex justify-end gap-3 pt-2">
                    <button
                        type="button"
                        autoFocus
                        onClick={() => setShowOffboard(false)}
                        className="min-h-[42px] rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        onClick={() => router.post(`/employees/${employee.id}/deactivate`, { reason: 'employee_offboarded' }, { onSuccess: () => setShowOffboard(false) })}
                        className="min-h-[42px] rounded-xl bg-rose-600 px-4 text-sm font-semibold text-white hover:bg-rose-700"
                    >
                        Confirm Immediate Offboarding
                    </button>
                </div>
            </ModalDialog>

            {/* Way A: Assign Additional Workspace Modal */}
            <ModalDialog
                open={showAssignWorkspace}
                onClose={() => setShowAssignWorkspace(false)}
                title={`Assign Workspace — ${employee.name}`}
                description={
                    auth?.user?.has_global_company_scope
                        ? 'Grant this single account direct access to an additional company and branch.'
                        : 'Assign an additional branch inside your company to this account.'
                }
                maxWidth="max-w-lg"
            >
                <form onSubmit={handleAssignWorkspace} className="space-y-4">
                    <div className="space-y-1.5">
                        <label htmlFor="ws-role" className="block text-xs font-semibold text-zinc-700">
                            Workspace Role *
                        </label>
                        <select
                            id="ws-role"
                            value={wsForm.data.role}
                            onChange={(e) => wsForm.setData('role', e.target.value)}
                            className="min-h-[42px] w-full rounded-xl border border-zinc-200 bg-white px-3 text-sm"
                        >
                            {Object.entries(workspaceRoles).map(([slug, label]) => (
                                <option key={slug} value={slug}>{label}</option>
                            ))}
                        </select>
                        {wsForm.errors.role && <p role="alert" className="text-xs text-rose-600">{wsForm.errors.role}</p>}
                    </div>

                    {auth?.user?.has_global_company_scope && (
                        <div className="space-y-1.5">
                            <label htmlFor="ws-company" className="block text-xs font-semibold text-zinc-700">
                                Company *
                            </label>
                            <SearchableSelect
                                id="ws-company"
                                name="company_id"
                                value={wsForm.data.company_id}
                                onChange={(val) => wsForm.setData((prev) => ({ ...prev, company_id: val, branch_id: '' }))}
                                options={[
                                    { value: '', label: 'Select company…' },
                                    ...companies.map((c) => ({ value: String(c.id), label: c.name, sublabel: c.code })),
                                ]}
                                searchPlaceholder="Search company…"
                            />
                            {wsForm.errors.company_id && <p role="alert" className="text-xs text-rose-600">{wsForm.errors.company_id}</p>}
                        </div>
                    )}

                    {wsRoleScope === 'branch' && (
                        <div className="space-y-1.5">
                            <label htmlFor="ws-branch" className="block text-xs font-semibold text-zinc-700">
                                Branch *
                            </label>
                            <SearchableSelect
                                id="ws-branch"
                                name="branch_id"
                                value={wsForm.data.branch_id}
                                onChange={(val) => wsForm.setData('branch_id', val)}
                                options={[
                                    { value: '', label: 'Select branch…' },
                                    ...wsBranches.map((b) => ({ value: String(b.id), label: b.name, sublabel: b.code })),
                                ]}
                                searchPlaceholder="Search branch…"
                                emptyText="Select a company first"
                            />
                            {wsForm.errors.branch_id && <p role="alert" className="text-xs text-rose-600">{wsForm.errors.branch_id}</p>}
                        </div>
                    )}

                    <div className="flex justify-end gap-2 border-t border-zinc-100 pt-4">
                        <button
                            type="button"
                            onClick={() => setShowAssignWorkspace(false)}
                            className="min-h-[38px] rounded-xl border border-zinc-200 px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={wsForm.processing}
                            className="min-h-[38px] rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800 disabled:opacity-60"
                        >
                            {wsForm.processing ? 'Assigning…' : 'Assign Workspace'}
                        </button>
                    </div>
                </form>
            </ModalDialog>

            {/* Permanent Delete Confirmation Modal */}
            <ModalDialog
                open={showDelete}
                onClose={() => setShowDelete(false)}
                title={`Permanently Delete ${employee.name}?`}
                description="This revokes all WordPress sessions and website permissions, then permanently removes this user account. Audit log history is preserved."
                maxWidth="max-w-md"
            >
                <div className="space-y-4">
                    <div className="rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs text-rose-900">
                        This action cannot be undone. Use <strong>Suspend</strong> if you want to temporarily block access and reactivate later.
                    </div>
                    <div className="flex justify-end gap-3">
                        <button
                            type="button"
                            autoFocus
                            onClick={() => setShowDelete(false)}
                            className="min-h-[42px] rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            disabled={deleting}
                            onClick={() => {
                                if (deleting) return;
                                router.delete(`/employees/${employee.id}`, {
                                    onStart: () => setDeleting(true),
                                    onFinish: () => setDeleting(false),
                                });
                            }}
                            className="min-h-[42px] rounded-xl bg-rose-600 px-4 text-sm font-semibold text-white hover:bg-rose-700 disabled:opacity-60"
                        >
                            {deleting ? 'Deleting…' : 'Delete Permanently'}
                        </button>
                    </div>
                </div>
            </ModalDialog>
        </AppLayout>
    );
}
