import { useMemo, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Activity,
    AlertTriangle,
    ArrowLeft,
    CheckCircle2,
    ChevronRight,
    Globe,
    KeyRound,
    Package,
    Palette,
    Pencil,
    RefreshCw,
    Search,
    Server,
    ShieldOff,
    Trash2,
    Unplug,
    UserPlus,
    Users,
} from 'lucide-react';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import ModalDialog from '@/Components/ModalDialog';
import OneClickLoginButton from '@/Components/OneClickLoginButton';
import ResponsiveTable from '@/Components/ResponsiveTable';
import StatusBadge from '@/Components/StatusBadge';

export default function WebsitesShow({ website, permissions, logs, employees, projects, wpRoles, platforms }) {
    const { auth } = usePage().props;
    const user = auth?.user;

    // Popup Modal states
    const [showPluginsModal, setShowPluginsModal] = useState(false);
    const [showThemesModal, setShowThemesModal] = useState(false);
    const [showEmployeesModal, setShowEmployeesModal] = useState(false);
    const [showLogsModal, setShowLogsModal] = useState(false);
    const [showGrant, setShowGrant] = useState(false);
    const [showEdit, setShowEdit] = useState(false);
    const [showDelete, setShowDelete] = useState(false);

    // Lightweight modal filters
    const [pluginQuery, setPluginQuery] = useState('');
    const [pluginUpdatesOnly, setPluginUpdatesOnly] = useState(false);
    const [themeQuery, setThemeQuery] = useState('');
    const [themeUpdatesOnly, setThemeUpdatesOnly] = useState(false);
    const [logSourceFilter, setLogSourceFilter] = useState('');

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

    const installedPlugins = website.installed_plugins || [];
    const installedThemes = website.installed_themes || [];
    const activeEmployeesCount = permissions.filter((p) => p.is_active).length;

    const filteredPlugins = useMemo(() => {
        const q = pluginQuery.trim().toLowerCase();
        return installedPlugins.filter((p) => {
            if (pluginUpdatesOnly && !p.update_available) return false;
            if (q && !String(p.name || '').toLowerCase().includes(q) && !String(p.author || '').toLowerCase().includes(q)) return false;
            return true;
        });
    }, [installedPlugins, pluginQuery, pluginUpdatesOnly]);

    const filteredThemes = useMemo(() => {
        const q = themeQuery.trim().toLowerCase();
        return installedThemes.filter((t) => {
            if (themeUpdatesOnly && !t.update_available) return false;
            if (q && !String(t.name || '').toLowerCase().includes(q) && !String(t.author || '').toLowerCase().includes(q)) return false;
            return true;
        });
    }, [installedThemes, themeQuery, themeUpdatesOnly]);

    const filteredLogs = useMemo(() => {
        if (!logSourceFilter) return logs;
        return logs.filter((l) => l.source === logSourceFilter);
    }, [logs, logSourceFilter]);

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

    const summaryCards = [
        {
            id: 'plugins',
            title: 'Installed Plugins',
            count: installedPlugins.length,
            badge: website.plugins_updates_count > 0 ? `${website.plugins_updates_count} update(s)` : 'Up to date',
            badgeTone: website.plugins_updates_count > 0 ? 'bg-amber-100 text-amber-900' : 'bg-emerald-50 text-emerald-800',
            icon: Package,
            iconTone: 'bg-sky-50 text-sky-600',
            onClick: () => setShowPluginsModal(true),
            cta: 'Inspect Plugins',
        },
        {
            id: 'themes',
            title: 'Installed Themes',
            count: installedThemes.length,
            badge: website.themes_updates_count > 0 ? `${website.themes_updates_count} update(s)` : 'Up to date',
            badgeTone: website.themes_updates_count > 0 ? 'bg-amber-100 text-amber-900' : 'bg-emerald-50 text-emerald-800',
            icon: Palette,
            iconTone: 'bg-indigo-50 text-indigo-600',
            onClick: () => setShowThemesModal(true),
            cta: 'Inspect Themes',
        },
        {
            id: 'employees',
            title: 'Assigned Employees',
            count: activeEmployeesCount,
            badge: `${permissions.length} total record(s)`,
            badgeTone: 'bg-slate-100 text-slate-700',
            icon: Users,
            iconTone: 'bg-emerald-50 text-emerald-600',
            onClick: () => setShowEmployeesModal(true),
            cta: 'Manage Access',
        },
        {
            id: 'logs',
            title: 'Website & WP Logs',
            count: logs.length,
            badge: `${logs.filter((l) => l.source === 'wordpress').length} from WP`,
            badgeTone: 'bg-indigo-50 text-indigo-800',
            icon: Activity,
            iconTone: 'bg-amber-50 text-amber-600',
            onClick: () => setShowLogsModal(true),
            cta: 'View Activity',
        },
    ];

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

                    {website.can_manage && (
                        <button
                            type="button"
                            onClick={() => router.post(`/websites/${website.id}/health-check`, { force_refresh: true })}
                            className="inline-flex min-h-[40px] items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3.5 text-sm font-semibold text-slate-700 hover:bg-slate-100"
                        >
                            <RefreshCw className="h-4 w-4" aria-hidden="true" />
                            <span>Sync Now</span>
                        </button>
                    )}

                    {user?.can_manage_websites && (
                        <button
                            type="button"
                            onClick={() => setShowEdit(true)}
                            className="inline-flex min-h-[40px] items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3.5 text-sm font-semibold text-slate-700 hover:bg-slate-100"
                        >
                            <Pencil className="h-4 w-4" aria-hidden="true" />
                            <span>Edit</span>
                        </button>
                    )}
                </div>
            }
        >
            <Head title={website.name} />

            {/* WordPress Core Update Alert */}
            {website.wp_new_version && website.wp_version && website.wp_new_version !== website.wp_version && (
                <div role="status" className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-300 bg-amber-50 px-5 py-3.5 text-sm text-amber-950">
                    <div className="flex items-center gap-2.5">
                        <AlertTriangle className="h-5 w-5 shrink-0 text-amber-600" aria-hidden="true" />
                        <span>
                            <strong>WordPress Core Update Available:</strong> <code>v{website.wp_version}</code> &rarr; <code>v{website.wp_new_version}</code>
                        </span>
                    </div>
                    {website.can_manage && (
                        <button
                            type="button"
                            onClick={() => router.post(`/websites/${website.id}/health-check`, { force_refresh: true })}
                            className="inline-flex min-h-[34px] items-center gap-1.5 rounded-lg border border-amber-300 bg-white px-3 text-xs font-semibold text-amber-900 hover:bg-amber-100"
                        >
                            <RefreshCw className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Re-check</span>
                        </button>
                    )}
                </div>
            )}

            {/* 4 Compact Interactive Popup Launcher Cards */}
            <section aria-label="Website quick panels" className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                {summaryCards.map((card) => {
                    const Icon = card.icon;
                    return (
                        <button
                            key={card.id}
                            type="button"
                            onClick={card.onClick}
                            className="group flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-5 text-left shadow-xs transition hover:border-sky-300 hover:shadow-md"
                        >
                            <div className="flex items-center justify-between gap-2">
                                <span className={`flex h-10 w-10 items-center justify-center rounded-xl ${card.iconTone}`}>
                                    <Icon className="h-5 w-5" aria-hidden="true" />
                                </span>
                                <span className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${card.badgeTone}`}>
                                    {card.badge}
                                </span>
                            </div>
                            <div className="mt-4">
                                <p className="text-2xl font-bold tracking-tight text-slate-900">{card.count}</p>
                                <p className="text-xs font-semibold text-slate-500">{card.title}</p>
                            </div>
                            <div className="mt-3 flex items-center justify-between border-t border-slate-100 pt-2.5 text-xs font-semibold text-sky-700 group-hover:text-sky-800">
                                <span>{card.cta}</span>
                                <ChevronRight className="h-4 w-4 transition group-hover:translate-x-0.5" aria-hidden="true" />
                            </div>
                        </button>
                    );
                })}
            </section>

            {/* Compact Connection Info & Connector Controls */}
            <section className="grid gap-5 lg:grid-cols-3">
                <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs lg:col-span-2">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3.5">
                        <h2 className="text-base font-bold text-slate-900">Connection &amp; Telemetry Overview</h2>
                        <StatusBadge status={website.connection_status} />
                    </div>

                    <dl className="mt-4 grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                        <div>
                            <dt className="text-xs font-semibold text-slate-500">Site Key</dt>
                            <dd className="mt-0.5 font-mono text-xs text-slate-900 break-all">{website.site_key}</dd>
                        </div>
                        <div>
                            <dt className="text-xs font-semibold text-slate-500">Client Project</dt>
                            <dd className="mt-0.5 font-medium text-slate-800">
                                {website.project ? `${website.project.name} (${website.project.client_name})` : 'Unassigned'}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-semibold text-slate-500">Platform &amp; Transport</dt>
                            <dd className="mt-0.5 capitalize text-slate-800">
                                {website.platform_type} • {website.environment} • {website.is_https ? 'HTTPS' : 'HTTP'}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-semibold text-slate-500">Server Versions</dt>
                            <dd className="mt-0.5 font-mono text-xs text-slate-800">
                                WP {website.wp_version || '—'} • PHP {website.php_version || '—'} • Connect v{website.plugin_version || '—'}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-semibold text-slate-500">Last Connected</dt>
                            <dd className="mt-0.5 text-xs text-slate-700">{formatDateTime(website.last_connected_at)}</dd>
                        </div>
                        <div>
                            <dt className="text-xs font-semibold text-slate-500">Last Inventory &amp; Health Sync</dt>
                            <dd className="mt-0.5 text-xs text-slate-700">
                                {formatDateTime(website.inventory_synced_at || website.last_health_check_at)}
                                {website.last_health_latency_ms ? ` (${website.last_health_latency_ms}ms)` : ''}
                            </dd>
                        </div>
                    </dl>

                    {website.notes && (
                        <div className="mt-4 rounded-xl bg-slate-50 px-3.5 py-2.5 text-xs text-slate-600">
                            <strong className="text-slate-800">Notes:</strong> {website.notes}
                        </div>
                    )}

                    {website.last_error && (
                        <div role="alert" className="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-800">
                            <strong>Last error:</strong> {website.last_error}
                        </div>
                    )}
                </div>

                {/* Compact Connector Controls */}
                {user?.can_manage_websites && (
                    <div className="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-6 shadow-xs">
                        <div>
                            <h2 className="text-base font-bold text-slate-900">Connector Controls</h2>
                            <p className="mt-1 text-xs text-slate-500">
                                Verify connectivity, rotate encrypted credentials, or disconnect to unlock plugin removal in WordPress.
                            </p>
                        </div>

                        <div className="mt-4 space-y-2">
                            <button
                                type="button"
                                onClick={() => router.post(`/websites/${website.id}/verify`)}
                                className="flex min-h-[38px] w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 px-3 text-xs font-semibold text-white hover:bg-emerald-700"
                            >
                                <CheckCircle2 className="h-4 w-4" aria-hidden="true" />
                                <span>Verify Connection</span>
                            </button>

                            <button
                                type="button"
                                onClick={() => router.post(`/websites/${website.id}/regenerate-credentials`)}
                                className="flex min-h-[38px] w-full items-center justify-center gap-2 rounded-xl border border-sky-300 bg-sky-50 px-3 text-xs font-semibold text-sky-900 hover:bg-sky-100"
                            >
                                <KeyRound className="h-4 w-4" aria-hidden="true" />
                                <span>Rotate Site Secret</span>
                            </button>

                            <button
                                type="button"
                                onClick={() => router.post(`/websites/${website.id}/disconnect`)}
                                className="flex min-h-[38px] w-full items-center justify-center gap-2 rounded-xl border border-amber-300 bg-amber-50 px-3 text-xs font-semibold text-amber-900 hover:bg-amber-100"
                            >
                                <Unplug className="h-4 w-4" aria-hidden="true" />
                                <span>Disconnect &amp; Unlock WP Plugin</span>
                            </button>

                            <button
                                type="button"
                                onClick={() => setShowDelete(true)}
                                className="flex min-h-[38px] w-full items-center justify-center gap-2 rounded-xl border border-rose-300 bg-rose-50 px-3 text-xs font-semibold text-rose-800 hover:bg-rose-100"
                            >
                                <Trash2 className="h-4 w-4" aria-hidden="true" />
                                <span>Delete Website Record</span>
                            </button>
                        </div>
                    </div>
                )}
            </section>

            {/* POPUP MODAL 1: Installed Plugins & Updates */}
            <ModalDialog
                open={showPluginsModal}
                onClose={() => setShowPluginsModal(false)}
                title={`Installed Plugins (${installedPlugins.length})`}
                description={`${website.plugins_updates_count} update(s) available on ${website.name}.`}
                maxWidth="max-w-3xl"
            >
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="relative min-w-[200px] flex-1">
                            <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                            <input
                                type="search"
                                value={pluginQuery}
                                onChange={(e) => setPluginQuery(e.target.value)}
                                placeholder="Search plugins…"
                                className="min-h-[38px] w-full rounded-lg border border-slate-300 pr-3 pl-9 text-sm"
                            />
                        </div>
                        <label className="inline-flex items-center gap-2 text-xs font-semibold text-slate-700">
                            <input
                                type="checkbox"
                                checked={pluginUpdatesOnly}
                                onChange={(e) => setPluginUpdatesOnly(e.target.checked)}
                                className="h-4 w-4 accent-sky-600"
                            />
                            <span>Updates only ({website.plugins_updates_count})</span>
                        </label>
                        {website.can_manage && (
                            <button
                                type="button"
                                onClick={() => router.post(`/websites/${website.id}/health-check`, { force_refresh: true })}
                                className="inline-flex min-h-[36px] items-center gap-1.5 rounded-lg bg-slate-900 px-3 text-xs font-semibold text-white hover:bg-sky-600"
                            >
                                <RefreshCw className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Refresh</span>
                            </button>
                        )}
                    </div>

                    <ResponsiveTable
                        caption="Installed WordPress plugins"
                        headers={['Plugin', 'Version', 'Status', 'Update']}
                        isEmpty={filteredPlugins.length === 0}
                        emptyText={installedPlugins.length === 0 ? 'No plugin inventory synced yet. Click Refresh to sync.' : 'No plugins match your filter.'}
                    >
                        {filteredPlugins.map((p, idx) => (
                            <tr key={p.slug || idx}>
                                <th scope="row" className="px-4 py-2.5 text-left font-medium text-slate-900">
                                    <div>{p.name}</div>
                                    {p.author && <div className="text-[11px] font-normal text-slate-400">{p.author}</div>}
                                </th>
                                <td data-label="Version" className="px-4 py-2.5 font-mono text-xs text-slate-700">v{p.version || '—'}</td>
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
            </ModalDialog>

            {/* POPUP MODAL 2: Installed Themes & Updates */}
            <ModalDialog
                open={showThemesModal}
                onClose={() => setShowThemesModal(false)}
                title={`Installed Themes (${installedThemes.length})`}
                description={`${website.themes_updates_count} theme update(s) available on ${website.name}.`}
                maxWidth="max-w-3xl"
            >
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="relative min-w-[200px] flex-1">
                            <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                            <input
                                type="search"
                                value={themeQuery}
                                onChange={(e) => setThemeQuery(e.target.value)}
                                placeholder="Search themes…"
                                className="min-h-[38px] w-full rounded-lg border border-slate-300 pr-3 pl-9 text-sm"
                            />
                        </div>
                        <label className="inline-flex items-center gap-2 text-xs font-semibold text-slate-700">
                            <input
                                type="checkbox"
                                checked={themeUpdatesOnly}
                                onChange={(e) => setThemeUpdatesOnly(e.target.checked)}
                                className="h-4 w-4 accent-sky-600"
                            />
                            <span>Updates only ({website.themes_updates_count})</span>
                        </label>
                    </div>

                    <ResponsiveTable
                        caption="Installed WordPress themes"
                        headers={['Theme', 'Version', 'Status', 'Update']}
                        isEmpty={filteredThemes.length === 0}
                        emptyText={installedThemes.length === 0 ? 'No theme inventory synced yet.' : 'No themes match your filter.'}
                    >
                        {filteredThemes.map((t, idx) => (
                            <tr key={t.slug || idx}>
                                <th scope="row" className="px-4 py-2.5 text-left font-medium text-slate-900">
                                    <div>{t.name}</div>
                                    {t.author && <div className="text-[11px] font-normal text-slate-400">{t.author}</div>}
                                </th>
                                <td data-label="Version" className="px-4 py-2.5 font-mono text-xs text-slate-700">v{t.version || '—'}</td>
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
            </ModalDialog>

            {/* POPUP MODAL 3: Assigned Employees */}
            <ModalDialog
                open={showEmployeesModal}
                onClose={() => setShowEmployeesModal(false)}
                title={`Assigned Employees (${activeEmployeesCount} active)`}
                description={`Employees authorised for one-click WordPress login on ${website.name}.`}
                maxWidth="max-w-3xl"
            >
                <div className="space-y-4">
                    {website.can_manage && (
                        <div className="flex justify-end">
                            <button
                                type="button"
                                onClick={() => {
                                    setShowEmployeesModal(false);
                                    setShowGrant(true);
                                }}
                                className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-slate-900 px-3.5 text-xs font-semibold text-white hover:bg-sky-600"
                            >
                                <UserPlus className="h-4 w-4" aria-hidden="true" />
                                <span>Assign Employee</span>
                            </button>
                        </div>
                    )}

                    <ResponsiveTable
                        caption="Employees assigned to this website"
                        headers={['Employee', 'WP Role', 'Status', 'Expires', 'Actions']}
                        isEmpty={permissions.length === 0}
                        emptyText="No employees are assigned to this website yet."
                    >
                        {permissions.map((perm) => (
                            <tr key={perm.id}>
                                <th scope="row" className="px-4 py-2.5 text-left font-medium text-slate-900">
                                    <div>{perm.user?.name || 'Deleted User'}</div>
                                    <div className="text-xs font-normal text-slate-500">{perm.user?.email}</div>
                                </th>
                                <td data-label="WP Role" className="px-4 py-2.5">
                                    <span className="rounded-md bg-sky-50 px-2 py-0.5 font-mono text-xs font-semibold text-sky-800">{perm.wp_role}</span>
                                </td>
                                <td data-label="Status" className="px-4 py-2.5">
                                    <StatusBadge status={perm.is_active ? 'active' : 'revoked'} />
                                </td>
                                <td data-label="Expires" className="px-4 py-2.5 text-xs text-slate-500">
                                    {perm.expires_at ? formatDateTime(perm.expires_at) : 'No expiry'}
                                </td>
                                <td data-label="Actions" className="px-4 py-2.5">
                                    {website.can_manage && perm.is_active && (
                                        <button
                                            type="button"
                                            onClick={() => router.post(`/permissions/${perm.id}/revoke`)}
                                            className="inline-flex min-h-[32px] items-center gap-1 rounded-lg border border-rose-300 bg-rose-50 px-2.5 text-xs font-semibold text-rose-700 hover:bg-rose-100"
                                        >
                                            <ShieldOff className="h-3.5 w-3.5" aria-hidden="true" />
                                            <span>Revoke</span>
                                        </button>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </ResponsiveTable>
                </div>
            </ModalDialog>

            {/* POPUP MODAL 4: Website & WordPress Activity Logs */}
            <ModalDialog
                open={showLogsModal}
                onClose={() => setShowLogsModal(false)}
                title={`Website & WordPress Activity (${logs.length})`}
                description={`Recent central & WordPress activity logs recorded for ${website.name}.`}
                maxWidth="max-w-4xl"
            >
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex items-center gap-2">
                            {[
                                ['', 'All Sources'],
                                ['wordpress', 'WordPress Only'],
                                ['platform', 'Platform Only'],
                            ].map(([val, label]) => (
                                <button
                                    key={val}
                                    type="button"
                                    onClick={() => setLogSourceFilter(val)}
                                    className={`min-h-[34px] rounded-lg border px-3 text-xs font-semibold ${
                                        logSourceFilter === val
                                            ? 'border-sky-600 bg-sky-600 text-white'
                                            : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'
                                    }`}
                                >
                                    {label}
                                </button>
                            ))}
                        </div>
                        <Link
                            href={`/activity-logs?website_id=${website.id}`}
                            className="text-xs font-semibold text-sky-700 hover:underline"
                        >
                            Open full Activity Logs &rarr;
                        </Link>
                    </div>

                    <ResponsiveTable
                        caption="Website and WordPress activity logs"
                        headers={['Time', 'Source', 'Actor', 'Event', 'Status', 'Message']}
                        isEmpty={filteredLogs.length === 0}
                        emptyText="No logs recorded for this website yet."
                    >
                        {filteredLogs.map((log) => (
                            <tr key={log.id}>
                                <th scope="row" className="px-3 py-2.5 text-left text-xs font-medium text-slate-500 whitespace-nowrap">
                                    {formatDateTime(log.created_at)}
                                </th>
                                <td data-label="Source" className="px-3 py-2.5">
                                    {log.source === 'wordpress' ? (
                                        <span className="inline-flex items-center gap-1 rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-semibold text-indigo-800">
                                            <Globe className="h-3 w-3" aria-hidden="true" /> WP
                                        </span>
                                    ) : (
                                        <span className="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-700">
                                            <Server className="h-3 w-3" aria-hidden="true" /> Platform
                                        </span>
                                    )}
                                </td>
                                <td data-label="Actor" className="px-3 py-2.5 text-xs text-slate-800">
                                    {log.actor?.name || log.metadata?.wp_actor_email || 'System'}
                                </td>
                                <td data-label="Event" className="px-3 py-2.5 font-mono text-xs text-slate-600 whitespace-nowrap">{log.event}</td>
                                <td data-label="Status" className="px-3 py-2.5"><StatusBadge status={log.status} /></td>
                                <td data-label="Message" className="px-3 py-2.5 text-xs text-slate-600">{log.message}</td>
                            </tr>
                        ))}
                    </ResponsiveTable>
                </div>
            </ModalDialog>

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

            {/* Destructive Delete Confirmation Modal */}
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
