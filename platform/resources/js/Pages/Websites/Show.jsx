import { useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, CheckCircle2, KeyRound, Package, Palette, Pencil, RefreshCw, ShieldOff, Trash2, Unplug, UserPlus } from 'lucide-react';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import ModalDialog from '@/Components/ModalDialog';
import OneClickLoginButton from '@/Components/OneClickLoginButton';
import ResponsiveTable from '@/Components/ResponsiveTable';
import StatusBadge from '@/Components/StatusBadge';

export default function WebsitesShow({ website, permissions, logs, employees, projects, wpRoles, platforms }) {
    const { auth } = usePage().props;
    const user = auth?.user;
    const [showEdit, setShowEdit] = useState(false);
    const [showDelete, setShowDelete] = useState(false);
    const [showGrant, setShowGrant] = useState(false);

    const editForm = useForm({
        name: website.name,
        url: website.url,
        project_id: website.project_id || '',
        platform_type: website.platform_type,
        environment: website.environment,
        admin_path: website.admin_path || '/wp-admin/',
        is_active: website.is_active,
        notes: website.notes || '',
    });

    const grantForm = useForm({
        user_id: '',
        website_ids: [website.id],
        wp_role: 'administrator',
        expires_at: '',
        notes: '',
    });

    const handleEdit = (e) => {
        e.preventDefault();
        editForm.put(`/websites/${website.id}`, {
            onSuccess: () => setShowEdit(false),
        });
    };

    const handleGrant = (e) => {
        e.preventDefault();
        grantForm.post('/permissions', {
            onSuccess: () => {
                grantForm.reset('user_id', 'expires_at', 'notes');
                setShowGrant(false);
            },
        });
    };

    return (
        <AppLayout
            title={website.name}
            subtitle={website.url}
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <Link
                        href="/websites"
                        className="inline-flex min-h-[40px] items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        <ArrowLeft className="h-4 w-4" aria-hidden="true" />
                        <span>Back</span>
                    </Link>

                    <OneClickLoginButton websiteId={website.id} websiteName={website.name} disabled={!website.can_login} />

                    {user?.can_manage_websites && (
                        <>
                            <button
                                type="button"
                                onClick={() => router.post(`/websites/${website.id}/verify`)}
                                className="inline-flex min-h-[40px] items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 text-sm font-semibold text-white hover:bg-emerald-700"
                            >
                                <CheckCircle2 className="h-4 w-4" aria-hidden="true" />
                                <span>Verify Connection</span>
                            </button>
                            <button
                                type="button"
                                onClick={() => router.post(`/websites/${website.id}/health-check`)}
                                className="inline-flex min-h-[40px] items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3.5 text-sm font-semibold text-slate-700 hover:bg-slate-100"
                            >
                                <RefreshCw className="h-4 w-4" aria-hidden="true" />
                                <span>Health Check</span>
                            </button>
                            <button
                                type="button"
                                onClick={() => setShowEdit(true)}
                                className="inline-flex min-h-[40px] items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3.5 text-sm font-semibold text-slate-700 hover:bg-slate-100"
                            >
                                <Pencil className="h-4 w-4" aria-hidden="true" />
                                <span>Edit</span>
                            </button>
                        </>
                    )}
                </div>
            }
        >
            <Head title={website.name} />

            {/* Connection & Telemetry Summary */}
            <section className="grid gap-4 md:grid-cols-3">
                <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs md:col-span-2">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="text-base font-bold text-slate-900">Connection &amp; Integration Status</h2>
                        <StatusBadge status={website.connection_status} />
                    </div>

                    <dl className="mt-4 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                        <div>
                            <dt className="text-xs font-semibold text-slate-500">Site Key</dt>
                            <dd className="mt-0.5 font-mono text-xs text-slate-900 break-all">{website.site_key}</dd>
                        </div>
                        <div>
                            <dt className="text-xs font-semibold text-slate-500">Project</dt>
                            <dd className="mt-0.5 font-medium text-slate-800">
                                {website.project ? `${website.project.name} (${website.project.client_name})` : 'Unassigned'}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-semibold text-slate-500">Platform &amp; Environment</dt>
                            <dd className="mt-0.5 capitalize text-slate-800">
                                {website.platform_type} • {website.environment} • {website.is_https ? 'HTTPS' : 'HTTP'}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-semibold text-slate-500">Telemetry</dt>
                            <dd className="mt-0.5 text-slate-800">
                                WP {website.wp_version || '—'} • PHP {website.php_version || '—'} • Plugin {website.plugin_version || '—'}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-semibold text-slate-500">Last Connected</dt>
                            <dd className="mt-0.5 text-slate-700">{formatDateTime(website.last_connected_at)}</dd>
                        </div>
                        <div>
                            <dt className="text-xs font-semibold text-slate-500">Last Health Check</dt>
                            <dd className="mt-0.5 text-slate-700">
                                {formatDateTime(website.last_health_check_at)}
                                {website.last_health_latency_ms ? ` (${website.last_health_latency_ms}ms)` : ''}
                            </dd>
                        </div>
                    </dl>

                    {website.last_error && (
                        <div role="alert" className="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-800">
                            <strong>Last error:</strong> {website.last_error}
                        </div>
                    )}
                </div>

                {user?.can_manage_websites && (
                    <div className="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <div>
                            <h2 className="text-base font-bold text-slate-900">Connector Controls</h2>
                            <p className="mt-1 text-xs text-slate-500">
                                Rotate encrypted integration secrets, issue a new pairing token, or cleanly disconnect this WordPress site.
                            </p>
                        </div>

                        <div className="mt-4 space-y-2.5">
                            <button
                                type="button"
                                onClick={() => router.post(`/websites/${website.id}/regenerate-credentials`)}
                                className="flex min-h-[40px] w-full items-center justify-center gap-2 rounded-xl border border-sky-300 bg-sky-50 px-3 text-xs font-semibold text-sky-900 hover:bg-sky-100"
                            >
                                <KeyRound className="h-4 w-4" aria-hidden="true" />
                                <span>Rotate Credentials &amp; Pairing Token</span>
                            </button>

                            <button
                                type="button"
                                onClick={() => router.post(`/websites/${website.id}/disconnect`)}
                                className="flex min-h-[40px] w-full items-center justify-center gap-2 rounded-xl border border-amber-300 bg-amber-50 px-3 text-xs font-semibold text-amber-900 hover:bg-amber-100"
                            >
                                <Unplug className="h-4 w-4" aria-hidden="true" />
                                <span>Disconnect Website</span>
                            </button>

                            <button
                                type="button"
                                onClick={() => setShowDelete(true)}
                                className="flex min-h-[40px] w-full items-center justify-center gap-2 rounded-xl border border-rose-300 bg-rose-50 px-3 text-xs font-semibold text-rose-800 hover:bg-rose-100"
                            >
                                <Trash2 className="h-4 w-4" aria-hidden="true" />
                                <span>Delete Website Record</span>
                            </button>
                        </div>
                    </div>
                )}
            </section>

            {/* WordPress Core Update Alert */}
            {website.wp_new_version && website.wp_version && website.wp_new_version !== website.wp_version && (
                <div role="status" className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-300 bg-amber-50 px-5 py-4 text-sm text-amber-950">
                    <div className="flex items-center gap-2.5">
                        <AlertTriangle className="h-5 w-5 shrink-0 text-amber-600" aria-hidden="true" />
                        <span>
                            <strong>WordPress Core Update Available:</strong> Installed <code>v{website.wp_version}</code> &rarr; Latest <code>v{website.wp_new_version}</code>
                        </span>
                    </div>
                    {website.can_manage && (
                        <button
                            type="button"
                            onClick={() => router.post(`/websites/${website.id}/health-check`, { force_refresh: true })}
                            className="inline-flex min-h-[36px] items-center gap-1.5 rounded-lg border border-amber-300 bg-white px-3 text-xs font-semibold text-amber-900 hover:bg-amber-100"
                        >
                            <RefreshCw className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Re-check Updates</span>
                        </button>
                    )}
                </div>
            )}

            {/* Installed Plugins & Themes Inventory + Available Updates */}
            <section className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 className="text-lg font-bold text-slate-900">
                            Installed Plugins &amp; Themes
                            {website.total_updates_count > 0 && (
                                <span className="ml-2 rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-bold text-amber-900">
                                    {website.total_updates_count} update(s) available
                                </span>
                            )}
                        </h2>
                        <p className="text-xs text-slate-500">
                            Synced directly from WordPress via Techvizo/RMB Connect.
                            {website.inventory_synced_at ? ` Last synced: ${formatDateTime(website.inventory_synced_at)}.` : ' Click Sync Inventory to fetch installed plugins and themes.'}
                        </p>
                    </div>
                    {website.can_manage && (
                        <button
                            type="button"
                            onClick={() => router.post(`/websites/${website.id}/health-check`, { force_refresh: true })}
                            className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3.5 text-xs font-semibold text-slate-800 hover:bg-slate-100"
                        >
                            <RefreshCw className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Sync Plugins &amp; Themes Now</span>
                        </button>
                    )}
                </div>

                <div className="grid gap-6 xl:grid-cols-2">
                    {/* Plugins Table */}
                    <div className="space-y-2">
                        <div className="flex items-center justify-between">
                            <h3 className="flex items-center gap-2 text-sm font-bold text-slate-800">
                                <Package className="h-4 w-4 text-sky-600" aria-hidden="true" />
                                <span>Installed Plugins ({(website.installed_plugins || []).length})</span>
                            </h3>
                            <span className="text-xs font-semibold text-slate-500">
                                {website.plugins_updates_count} update(s)
                            </span>
                        </div>
                        <ResponsiveTable
                            caption="Installed WordPress plugins and update status"
                            headers={['Plugin', 'Version', 'Status', 'Update']}
                            isEmpty={(website.installed_plugins || []).length === 0}
                            emptyText="No plugin inventory synced yet. Connect or click Sync Plugins & Themes Now."
                        >
                            {(website.installed_plugins || []).map((p, idx) => (
                                <tr key={p.slug || idx}>
                                    <th scope="row" className="px-4 py-2.5 text-left font-medium text-slate-900">
                                        <div>{p.name}</div>
                                        {p.author && <div className="text-[11px] font-normal text-slate-400">{p.author}</div>}
                                    </th>
                                    <td data-label="Version" className="px-4 py-2.5 font-mono text-xs text-slate-700">
                                        v{p.version || '—'}
                                    </td>
                                    <td data-label="Status" className="px-4 py-2.5">
                                        <StatusBadge status={p.is_active ? 'active' : 'inactive'} label={p.is_active ? 'Active' : 'Inactive'} />
                                    </td>
                                    <td data-label="Update" className="px-4 py-2.5 whitespace-nowrap">
                                        {p.update_available ? (
                                            <span className="inline-flex items-center rounded-full border border-amber-300 bg-amber-50 px-2.5 py-0.5 font-mono text-xs font-bold text-amber-900">
                                                Update &rarr; v{p.new_version}
                                            </span>
                                        ) : (
                                            <span className="text-xs font-medium text-emerald-700">Up to date</span>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </ResponsiveTable>
                    </div>

                    {/* Themes Table */}
                    <div className="space-y-2">
                        <div className="flex items-center justify-between">
                            <h3 className="flex items-center gap-2 text-sm font-bold text-slate-800">
                                <Palette className="h-4 w-4 text-indigo-600" aria-hidden="true" />
                                <span>Installed Themes ({(website.installed_themes || []).length})</span>
                            </h3>
                            <span className="text-xs font-semibold text-slate-500">
                                {website.themes_updates_count} update(s)
                            </span>
                        </div>
                        <ResponsiveTable
                            caption="Installed WordPress themes and update status"
                            headers={['Theme', 'Version', 'Status', 'Update']}
                            isEmpty={(website.installed_themes || []).length === 0}
                            emptyText="No theme inventory synced yet. Connect or click Sync Plugins & Themes Now."
                        >
                            {(website.installed_themes || []).map((t, idx) => (
                                <tr key={t.slug || idx}>
                                    <th scope="row" className="px-4 py-2.5 text-left font-medium text-slate-900">
                                        <div>{t.name}</div>
                                        {t.author && <div className="text-[11px] font-normal text-slate-400">{t.author}</div>}
                                    </th>
                                    <td data-label="Version" className="px-4 py-2.5 font-mono text-xs text-slate-700">
                                        v{t.version || '—'}
                                    </td>
                                    <td data-label="Status" className="px-4 py-2.5">
                                        <StatusBadge status={t.is_active ? 'active' : 'inactive'} label={t.is_active ? 'Active Theme' : 'Installed'} />
                                    </td>
                                    <td data-label="Update" className="px-4 py-2.5 whitespace-nowrap">
                                        {t.update_available ? (
                                            <span className="inline-flex items-center rounded-full border border-amber-300 bg-amber-50 px-2.5 py-0.5 font-mono text-xs font-bold text-amber-900">
                                                Update &rarr; v{t.new_version}
                                            </span>
                                        ) : (
                                            <span className="text-xs font-medium text-emerald-700">Up to date</span>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </ResponsiveTable>
                    </div>
                </div>
            </section>

            {/* Assigned Employees */}
            <section className="space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 className="text-lg font-bold text-slate-900">Assigned Employees &amp; WordPress Roles</h2>
                        <p className="text-xs text-slate-500">
                            Only employees listed as Active below can perform one-click login into this website.
                        </p>
                    </div>
                    {website.can_manage && (
                        <button
                            type="button"
                            onClick={() => setShowGrant(true)}
                            className="inline-flex min-h-[40px] items-center gap-2 rounded-xl bg-slate-900 px-3.5 text-sm font-semibold text-white hover:bg-sky-600"
                        >
                            <UserPlus className="h-4 w-4" aria-hidden="true" />
                            <span>Assign Employee</span>
                        </button>
                    )}
                </div>

                <ResponsiveTable
                    caption="Employees assigned to this website"
                    headers={['Employee', 'WP Role', 'Status', 'Expires', 'Granted By', 'Actions']}
                    isEmpty={permissions.length === 0}
                    emptyText="No employees are assigned to this website yet."
                >
                    {permissions.map((perm) => (
                        <tr key={perm.id}>
                            <th scope="row" className="px-4 py-3 text-left font-medium text-slate-900">
                                <div>{perm.user?.name || 'Deleted User'}</div>
                                <div className="text-xs font-normal text-slate-500">{perm.user?.email}</div>
                            </th>
                            <td data-label="WP Role" className="px-4 py-3">
                                <span className="rounded-md bg-sky-50 px-2 py-0.5 font-mono text-xs font-semibold text-sky-800">
                                    {perm.wp_role}
                                </span>
                            </td>
                            <td data-label="Status" className="px-4 py-3">
                                <StatusBadge status={perm.is_active ? 'active' : 'revoked'} />
                            </td>
                            <td data-label="Expires" className="px-4 py-3 text-xs text-slate-500">
                                {perm.expires_at ? formatDateTime(perm.expires_at) : 'No expiry'}
                            </td>
                            <td data-label="Granted By" className="px-4 py-3 text-xs text-slate-600">
                                {perm.granted_by || '—'}
                            </td>
                            <td data-label="Actions" className="px-4 py-3">
                                {website.can_manage && perm.is_active && (
                                    <button
                                        type="button"
                                        onClick={() => router.post(`/permissions/${perm.id}/revoke`)}
                                        className="inline-flex min-h-[34px] items-center gap-1 rounded-lg border border-rose-300 bg-rose-50 px-2.5 text-xs font-semibold text-rose-700 hover:bg-rose-100"
                                    >
                                        <ShieldOff className="h-3.5 w-3.5" aria-hidden="true" />
                                        <span>Revoke</span>
                                    </button>
                                )}
                            </td>
                        </tr>
                    ))}
                </ResponsiveTable>
            </section>

            {/* Website Login & Event History */}
            <section className="space-y-3">
                <h2 className="text-lg font-bold text-slate-900">Website Login &amp; Connection History</h2>
                <ResponsiveTable
                    caption="Website login and security history"
                    headers={['Time', 'Actor', 'Event', 'Status', 'IP', 'Message']}
                    isEmpty={logs.length === 0}
                    emptyText="No activity logged for this website yet."
                >
                    {logs.map((log) => (
                        <tr key={log.id}>
                            <th scope="row" className="px-4 py-3 text-left text-xs font-medium text-slate-500 whitespace-nowrap">
                                {formatDateTime(log.created_at)}
                            </th>
                            <td data-label="Actor" className="px-4 py-3 text-xs text-slate-800">{log.actor?.name || 'System'}</td>
                            <td data-label="Event" className="px-4 py-3 font-mono text-xs text-slate-600">{log.event}</td>
                            <td data-label="Status" className="px-4 py-3"><StatusBadge status={log.status} /></td>
                            <td data-label="IP" className="px-4 py-3 font-mono text-xs text-slate-500">{log.ip_address || '—'}</td>
                            <td data-label="Message" className="px-4 py-3 text-xs text-slate-600">{log.message}</td>
                        </tr>
                    ))}
                </ResponsiveTable>
            </section>

            {/* Grant Employee Access Modal */}
            <ModalDialog
                open={showGrant}
                onClose={() => setShowGrant(false)}
                title={`Assign Employee to ${website.name}`}
                description="Select an active employee and their permitted WordPress role."
            >
                <form onSubmit={handleGrant} method="POST" action="/permissions" className="space-y-4">
                    <div className="space-y-1.5">
                        <label htmlFor="grant-emp" className="block text-sm font-semibold text-slate-800">
                            Employee <span className="text-rose-600">*</span>
                        </label>
                        <select
                            id="grant-emp"
                            name="user_id"
                            required
                            autoFocus
                            value={grantForm.data.user_id}
                            onChange={(e) => grantForm.setData('user_id', e.target.value)}
                            className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3"
                        >
                            <option value="">Select employee…</option>
                            {employees.map((emp) => (
                                <option key={emp.id} value={emp.id}>{emp.name} ({emp.email})</option>
                            ))}
                        </select>
                        {grantForm.errors.user_id && <p role="alert" className="text-xs text-rose-600">{grantForm.errors.user_id}</p>}
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <label htmlFor="grant-role" className="block text-sm font-semibold text-slate-800">
                                Permitted WordPress Role <span className="text-rose-600">*</span>
                            </label>
                            <select
                                id="grant-role"
                                name="wp_role"
                                value={grantForm.data.wp_role}
                                onChange={(e) => grantForm.setData('wp_role', e.target.value)}
                                className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3"
                            >
                                {Object.entries(wpRoles).map(([val, label]) => (
                                    <option key={val} value={val}>{label}</option>
                                ))}
                            </select>
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="grant-exp" className="block text-sm font-semibold text-slate-800">
                                Access Expiry (Optional)
                            </label>
                            <input
                                id="grant-exp"
                                name="expires_at"
                                type="datetime-local"
                                value={grantForm.data.expires_at}
                                onChange={(e) => grantForm.setData('expires_at', e.target.value)}
                                className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3"
                            />
                        </div>
                    </div>

                    <div className="space-y-1.5">
                        <label htmlFor="grant-notes" className="block text-sm font-semibold text-slate-800">Notes</label>
                        <input
                            id="grant-notes"
                            name="notes"
                            type="text"
                            value={grantForm.data.notes}
                            onChange={(e) => grantForm.setData('notes', e.target.value)}
                            className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5"
                        />
                    </div>

                    <div className="flex justify-end gap-3 border-t border-slate-200 pt-4">
                        <button type="button" onClick={() => setShowGrant(false)} className="min-h-[42px] rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700">
                            Cancel
                        </button>
                        <button type="submit" disabled={grantForm.processing} className="min-h-[42px] rounded-xl bg-sky-600 px-5 text-sm font-semibold text-white hover:bg-sky-700">
                            {grantForm.processing ? 'Saving…' : 'Grant Access'}
                        </button>
                    </div>
                </form>
            </ModalDialog>

            {/* Edit Website Modal */}
            <ModalDialog open={showEdit} onClose={() => setShowEdit(false)} title="Edit Client Website">
                <form onSubmit={handleEdit} className="space-y-4">
                    <div className="space-y-1.5">
                        <label htmlFor="edit-name" className="block text-sm font-semibold text-slate-800">Name</label>
                        <input id="edit-name" type="text" required value={editForm.data.name} onChange={(e) => editForm.setData('name', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5" />
                    </div>
                    <div className="space-y-1.5">
                        <label htmlFor="edit-url" className="block text-sm font-semibold text-slate-800">URL</label>
                        <input id="edit-url" type="url" required value={editForm.data.url} onChange={(e) => editForm.setData('url', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5" />
                        {editForm.errors.url && <p role="alert" className="text-xs text-rose-600">{editForm.errors.url}</p>}
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <label htmlFor="edit-platform" className="block text-sm font-semibold text-slate-800">Platform</label>
                            <select id="edit-platform" value={editForm.data.platform_type} onChange={(e) => editForm.setData('platform_type', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3">
                                {Object.entries(platforms).map(([val, label]) => (
                                    <option key={val} value={val}>{label}</option>
                                ))}
                            </select>
                        </div>
                        <div className="space-y-1.5">
                            <label htmlFor="edit-project" className="block text-sm font-semibold text-slate-800">Project</label>
                            <select id="edit-project" value={editForm.data.project_id} onChange={(e) => editForm.setData('project_id', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3">
                                <option value="">None</option>
                                {projects.map((p) => (
                                    <option key={p.id} value={p.id}>{p.name}</option>
                                ))}
                            </select>
                        </div>
                    </div>
                    <div className="flex items-center gap-2.5">
                        <input id="edit-active" type="checkbox" checked={editForm.data.is_active} onChange={(e) => editForm.setData('is_active', e.target.checked)} className="h-4 w-4 accent-sky-600" />
                        <label htmlFor="edit-active" className="text-sm font-medium text-slate-700">Website active for one-click logins</label>
                    </div>
                    <div className="flex justify-end gap-3 border-t border-slate-200 pt-4">
                        <button type="button" onClick={() => setShowEdit(false)} className="min-h-[42px] rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700">Cancel</button>
                        <button type="submit" disabled={editForm.processing} className="min-h-[42px] rounded-xl bg-sky-600 px-5 text-sm font-semibold text-white">Save Changes</button>
                    </div>
                </form>
            </ModalDialog>

            {/* Destructive Delete Confirmation Modal (autofocus on Cancel per dialog guide) */}
            <ModalDialog
                open={showDelete}
                onClose={() => setShowDelete(false)}
                title="Delete Client Website?"
                description={`This will disconnect ${website.name} and permanently remove its website permissions and integration credentials.`}
                maxWidth="max-w-md"
            >
                <div className="flex justify-end gap-3 pt-2">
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
                        onClick={() => router.delete(`/websites/${website.id}`)}
                        className="min-h-[42px] rounded-xl bg-rose-600 px-4 text-sm font-semibold text-white hover:bg-rose-700"
                    >
                        Delete Website
                    </button>
                </div>
            </ModalDialog>
        </AppLayout>
    );
}
