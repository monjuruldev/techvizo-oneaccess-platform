import { useMemo, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Activity,
    AlertTriangle,
    ArrowLeft,
    CheckCircle2,
    ChevronRight,
    Download,
    ExternalLink,
    Eye,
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
import ActionIconButton from '@/Components/ActionIconButton';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import BranchBadge from '@/Components/BranchBadge';
import CompanyBadge from '@/Components/CompanyBadge';
import CpanelConfigFields from '@/Components/CpanelConfigFields';
import ClientPaginationBar, { useClientPagination } from '@/Components/ClientPagination';
import { IntegrationDocButton } from '@/Components/IntegrationDocsModal';
import ModalDialog from '@/Components/ModalDialog';
import OneClickLoginButton from '@/Components/OneClickLoginButton';
import PlatformBadge, { getPlatformMeta } from '@/Components/PlatformBadge';
import PlatformConfigFields from '@/Components/PlatformConfigFields';
import ResponsiveTable from '@/Components/ResponsiveTable';
import RotateSecretModal from '@/Components/RotateSecretModal';
import SearchableSelect from '@/Components/SearchableSelect';
import ShowWpPasswordsModal from '@/Components/ShowWpPasswordsModal';
import StatusBadge from '@/Components/StatusBadge';
import TierBadge from '@/Components/TierBadge';
import WordPressUserPicker from '@/Components/WordPressUserPicker';

export default function WebsitesShow({
    website,
    permissions,
    employees,
    projects,
    companies = [],
    branches = [],
    wpRoles,
    platformRoles = {},
    platforms,
    projectTiers = {},
    connectorDownloads = {},
    shopifyApp = {},
}) {
    const { auth } = usePage().props;
    const user = auth?.user;
    const isWpFamily = ['wordpress', 'woocommerce'].includes(website.platform_type);
    const pSummary = website.platform_summary || {};
    const platformMeta = getPlatformMeta(website.platform_type);
    const activeRolesMap = platformRoles[website.platform_type] || wpRoles;

    // Popup Modal states (Plugins, Themes, Assigned Employees; Activity Logs opens dedicated full page)
    const [showPluginsModal, setShowPluginsModal] = useState(false);
    const [showThemesModal, setShowThemesModal] = useState(false);
    const [showEmployeesModal, setShowEmployeesModal] = useState(false);
    const [showGrant, setShowGrant] = useState(false);
    const [showDefaultUserModal, setShowDefaultUserModal] = useState(false);
    const [showCpanelModal, setShowCpanelModal] = useState(false);
    const [showPlatformModal, setShowPlatformModal] = useState(false);
    const [showEdit, setShowEdit] = useState(false);
    const [showRotateSecret, setShowRotateSecret] = useState(false);
    const [showWpPasswords, setShowWpPasswords] = useState(false);
    const [showDisconnect, setShowDisconnect] = useState(false);
    const [showDelete, setShowDelete] = useState(false);

    // Live instant modal filters
    const [pluginQuery, setPluginQuery] = useState('');
    const [pluginUpdatesOnly, setPluginUpdatesOnly] = useState(false);
    const [themeQuery, setThemeQuery] = useState('');
    const [themeUpdatesOnly, setThemeUpdatesOnly] = useState(false);
    const [empQuery, setEmpQuery] = useState('');
    const [deleting, setDeleting] = useState(false);

    const editForm = useForm({
        name: website.name,
        url: website.url,
        project_id: website.project_id || '',
        company_id: website.company_id ? String(website.company_id) : '',
        branch_id: website.branch_id ? String(website.branch_id) : '',
        platform_type: website.platform_type,
        environment: website.environment,
        tier_priority: website.tier_priority || website.project?.tier_priority || 'tier_3',
        admin_path: website.admin_path || '/wp-admin/',
        is_active: website.is_active,
        notes: website.notes || '',
        cpanel_enabled: Boolean(website.cpanel_enabled),
        cpanel_auth_type: website.cpanel_auth_type || 'credentials',
        cpanel_url: website.cpanel_url || '',
        cpanel_username: website.cpanel_username || '',
        cpanel_password: '',
        clear_cpanel_password: false,
        cpanel_whm_url: website.cpanel_whm_url || '',
        cpanel_whm_username: website.cpanel_whm_username || '',
        cpanel_whm_api_token: '',
        clear_cpanel_whm_api_token: false,
        cpanel_allow_employees: Boolean(website.cpanel_allow_employees ?? true),
        shopify_shop_domain: pSummary.shop_domain || '',
        shopify_store_handle: pSummary.store_handle || '',
        shopify_api_version: pSummary.api_version || '2025-01',
        shopify_auth_mode: pSummary.auth_mode || 'admin_api',
        shopify_admin_api_token: '',
        clear_shopify_admin_api_token: false,
        shopify_multipass_secret: '',
        clear_shopify_multipass_secret: false,
        shopify_collaborator_code: pSummary.collaborator_code || '',
        connector_mode: pSummary.connector_mode || 'connector',
        laravel_auth_guard: pSummary.auth_guard || 'web',
        laravel_user_model: pSummary.user_model || 'App\\Models\\User',
        magento_admin_frontname: pSummary.admin_frontname || 'admin',
        magento_edition: pSummary.edition || 'Magento Open Source',
        magento_rest_api_token: '',
        clear_magento_rest_api_token: false,
    });

    const platformForm = useForm({
        admin_path: website.admin_path || platformMeta.defaultAdminPath,
        shopify_shop_domain: pSummary.shop_domain || '',
        shopify_store_handle: pSummary.store_handle || '',
        shopify_api_version: pSummary.api_version || '2025-01',
        shopify_auth_mode: pSummary.auth_mode || 'admin_api',
        shopify_admin_api_token: '',
        clear_shopify_admin_api_token: false,
        shopify_multipass_secret: '',
        clear_shopify_multipass_secret: false,
        shopify_collaborator_code: pSummary.collaborator_code || '',
        connector_mode: pSummary.connector_mode || 'connector',
        laravel_auth_guard: pSummary.auth_guard || 'web',
        laravel_user_model: pSummary.user_model || 'App\\Models\\User',
        magento_admin_frontname: pSummary.admin_frontname || 'admin',
        magento_edition: pSummary.edition || 'Magento Open Source',
        magento_rest_api_token: '',
        clear_magento_rest_api_token: false,
    });

    const submitPlatformConfig = (e) => {
        e.preventDefault();
        platformForm.put(`/websites/${website.id}/platform-config`, {
            preserveScroll: true,
            onSuccess: () => {
                platformForm.setData((prev) => ({
                    ...prev,
                    shopify_admin_api_token: '',
                    clear_shopify_admin_api_token: false,
                    shopify_multipass_secret: '',
                    clear_shopify_multipass_secret: false,
                    magento_rest_api_token: '',
                    clear_magento_rest_api_token: false,
                }));
                setShowPlatformModal(false);
            },
        });
    };

    const cpanelForm = useForm({
        cpanel_enabled: Boolean(website.cpanel_enabled),
        cpanel_auth_type: website.cpanel_auth_type || 'credentials',
        cpanel_url: website.cpanel_url || '',
        cpanel_username: website.cpanel_username || '',
        cpanel_password: '',
        clear_cpanel_password: false,
        cpanel_whm_url: website.cpanel_whm_url || '',
        cpanel_whm_username: website.cpanel_whm_username || '',
        cpanel_whm_api_token: '',
        clear_cpanel_whm_api_token: false,
        cpanel_allow_employees: Boolean(website.cpanel_allow_employees ?? true),
    });

    const submitCpanelConfig = (e) => {
        e.preventDefault();
        cpanelForm.put(`/websites/${website.id}/cpanel`, {
            preserveScroll: true,
            onSuccess: () => {
                cpanelForm.setData((prev) => ({
                    ...prev,
                    cpanel_password: '',
                    clear_cpanel_password: false,
                    cpanel_whm_api_token: '',
                    clear_cpanel_whm_api_token: false,
                }));
                setShowCpanelModal(false);
            },
        });
    };

    const editBranches = useMemo(() => {
        if (!user?.has_global_company_scope || !editForm.data.company_id) return branches;
        return branches.filter((b) => String(b.company_id ?? '') === String(editForm.data.company_id));
    }, [branches, user?.has_global_company_scope, editForm.data.company_id]);

    const editProjects = useMemo(() => {
        return projects.filter((p) => {
            if (user?.has_global_company_scope && editForm.data.company_id && String(p.company_id ?? '') !== String(editForm.data.company_id)) {
                return false;
            }
            if (user?.has_global_branch_scope && editForm.data.branch_id && p.branch_id !== null && p.branch_id !== undefined && String(p.branch_id) !== String(editForm.data.branch_id)) {
                return false;
            }
            return true;
        });
    }, [projects, user?.has_global_company_scope, user?.has_global_branch_scope, editForm.data.company_id, editForm.data.branch_id]);

    const grantForm = useForm({
        user_id: '',
        website_ids: [website.id],
        wp_role: website.default_wp_role && wpRoles[website.default_wp_role] ? website.default_wp_role : 'administrator',
        wp_user_id: website.default_wp_user_id ? String(website.default_wp_user_id) : '',
        use_default_wp_user: true,
        auto_create_wp_user: false,
        expires_at: '',
        notes: '',
    });

    const defaultUserForm = useForm({
        wp_user_id: website.default_wp_user_id ? String(website.default_wp_user_id) : '',
    });

    const submitDefaultWpUser = (e) => {
        e.preventDefault();
        defaultUserForm.put(`/websites/${website.id}/default-wp-user`, {
            preserveScroll: true,
            onSuccess: () => setShowDefaultUserModal(false),
        });
    };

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

    const filteredPermissions = useMemo(() => {
        const q = empQuery.trim().toLowerCase();
        if (!q) return permissions;
        return permissions.filter(
            (p) =>
                String(p.user?.name || '').toLowerCase().includes(q) ||
                String(p.user?.email || '').toLowerCase().includes(q) ||
                String(p.wp_role || '').toLowerCase().includes(q)
        );
    }, [permissions, empQuery]);

    const pluginsPage = useClientPagination(filteredPlugins, 10);
    const themesPage = useClientPagination(filteredThemes, 10);
    const permsPage = useClientPagination(filteredPermissions, 10);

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
            badgeTone: 'bg-zinc-100 text-zinc-700',
            icon: Users,
            iconTone: 'bg-emerald-50 text-emerald-600',
            onClick: () => setShowEmployeesModal(true),
            cta: 'Manage Access',
        },
        {
            id: 'logs',
            title: 'Website & WP Activity Logs',
            count: website.logs_count ?? 0,
            badge: `${website.wp_logs_count ?? 0} from WP`,
            badgeTone: 'bg-indigo-50 text-indigo-800',
            icon: Activity,
            iconTone: 'bg-amber-50 text-amber-600',
            href: `/activity-logs?website_id=${website.id}`,
            cta: 'Open Logs Page',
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
                        className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl border border-zinc-200 bg-white px-3.5 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                    >
                        <ArrowLeft className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Back</span>
                    </Link>

                    <OneClickLoginButton
                        websiteId={website.id}
                        websiteName={website.name}
                        websiteUrl={website.url}
                        platformType={website.platform_type}
                        environment={website.environment}
                        wpRole={website.wp_role}
                        canWpLogin={website.can_login}
                        canCpanelLogin={website.can_cpanel_login}
                        cpanelAuthType={website.cpanel_auth_type}
                        cpanelHostLabel={website.cpanel_host_label}
                        canManage={website.can_manage}
                        onConfigureCpanel={user?.can_manage_websites ? () => setShowCpanelModal(true) : null}
                    />

                    {website.can_reveal_wp_passwords && (
                        <button
                            type="button"
                            onClick={() => setShowWpPasswords(true)}
                            className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl border border-indigo-200 bg-indigo-50 px-3.5 text-xs font-semibold text-indigo-900 hover:bg-indigo-100"
                        >
                            <Eye className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>WordPress Password Vault</span>
                        </button>
                    )}

                    {website.can_manage && (
                        <button
                            type="button"
                            onClick={() => router.post(`/websites/${website.id}/health-check`, { force_refresh: true })}
                            className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl border border-zinc-200 bg-white px-3.5 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            <RefreshCw className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Sync Now</span>
                        </button>
                    )}

                    {user?.can_manage_websites && (
                        <button
                            type="button"
                            onClick={() => setShowEdit(true)}
                            className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl border border-zinc-200 bg-white px-3.5 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            <Pencil className="h-3.5 w-3.5" aria-hidden="true" />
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

            {/* 4 Compact Summary Cards (Activity Logs opens its own dedicated page, never a popup) */}
            <section aria-label="Website quick panels" className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                {summaryCards.map((card) => {
                    const Icon = card.icon;
                    const inner = (
                        <>
                            <div className="flex items-center justify-between gap-2">
                                <span className={`flex h-10 w-10 items-center justify-center rounded-xl ${card.iconTone}`}>
                                    <Icon className="h-5 w-5" aria-hidden="true" />
                                </span>
                                <span className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${card.badgeTone}`}>
                                    {card.badge}
                                </span>
                            </div>
                            <div className="mt-4">
                                <p className="text-2xl font-semibold tracking-tight text-zinc-950 tabular-nums">{card.count}</p>
                                <p className="text-xs font-medium text-zinc-500">{card.title}</p>
                            </div>
                            <div className="mt-3 flex items-center justify-between border-t border-zinc-100 pt-2.5 text-xs font-semibold text-sky-700 group-hover:text-sky-800">
                                <span>{card.cta}</span>
                                <ChevronRight className="h-4 w-4 transition group-hover:translate-x-0.5" aria-hidden="true" />
                            </div>
                        </>
                    );

                    if (card.href) {
                        return (
                            <Link
                                key={card.id}
                                href={card.href}
                                className="group flex flex-col justify-between rounded-2xl border border-zinc-200/80 bg-white p-5 text-left transition hover:border-sky-300 hover:shadow-md"
                            >
                                {inner}
                            </Link>
                        );
                    }

                    return (
                        <button
                            key={card.id}
                            type="button"
                            onClick={card.onClick}
                            className="group flex flex-col justify-between rounded-2xl border border-zinc-200/80 bg-white p-5 text-left transition hover:border-sky-300 hover:shadow-md"
                        >
                            {inner}
                        </button>
                    );
                })}
            </section>

            {/* Compact Connection Info & Connector Controls */}
            <section className="grid gap-5 lg:grid-cols-3">
                <div className="rounded-2xl border border-zinc-200/80 bg-white p-6 lg:col-span-2">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-100 pb-3.5">
                        <h2 className="text-base font-semibold text-zinc-950">Connection &amp; Telemetry Overview</h2>
                        <div className="flex flex-wrap items-center gap-2">
                            <IntegrationDocButton
                                platform={website.platform_type}
                                label={`${platformMeta.shortLabel} Docs`}
                                className="min-h-[28px] rounded-lg px-2.5 text-[11px]"
                            />
                            {(website.company || user?.has_global_company_scope) && <CompanyBadge company={website.company} />}
                            {(website.branch || user?.has_global_branch_scope) && <BranchBadge branch={website.branch} />}
                            <TierBadge tier={website.tier_priority} compact />
                            <StatusBadge status={website.connection_status} />
                        </div>
                    </div>

                    <dl className="mt-4 grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                        <div>
                            <dt className="text-xs font-medium text-zinc-500">Site Key</dt>
                            <dd className="mt-0.5 font-mono text-xs text-zinc-900 break-all">{website.site_key}</dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-zinc-500">Client Project</dt>
                            <dd className="mt-0.5 flex flex-wrap items-center gap-2 font-medium text-zinc-800">
                                <span>{website.project ? `${website.project.name} (${website.project.client_name})` : 'Unassigned'}</span>
                                {website.project && <TierBadge tier={website.project.tier_priority} compact />}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-zinc-500">Platform &amp; Transport</dt>
                            <dd className="mt-1 flex flex-wrap items-center gap-2 text-zinc-800">
                                <PlatformBadge platformType={website.platform_type} compact />
                                <span className="text-xs capitalize text-zinc-600">
                                    {website.environment} • {website.is_https ? 'HTTPS' : 'HTTP'}
                                </span>
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-zinc-500">Platform Runtime &amp; Versions</dt>
                            <dd className="mt-0.5 font-mono text-xs text-zinc-800">
                                {isWpFamily
                                    ? `WP ${website.wp_version || '—'} • PHP ${website.php_version || '—'} • Connect v${website.plugin_version || '—'}`
                                    : `${website.wp_version || platformMeta.label}${website.php_version ? ` • ${website.php_version}` : ''}${website.plugin_version ? ` • ${website.plugin_version}` : ''}`}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-zinc-500">Last Connected</dt>
                            <dd className="mt-0.5 text-xs text-zinc-700">{formatDateTime(website.last_connected_at)}</dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-zinc-500">Last Inventory &amp; Health Sync</dt>
                            <dd className="mt-0.5 text-xs text-zinc-700">
                                {formatDateTime(website.inventory_synced_at || website.last_health_check_at)}
                                {website.last_health_latency_ms ? ` (${website.last_health_latency_ms}ms)` : ''}
                            </dd>
                        </div>
                        {!isWpFamily && (
                            <div className="sm:col-span-2 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-zinc-200/80 bg-zinc-50/70 px-3.5 py-3">
                                <div className="min-w-0 flex-1 space-y-1">
                                    <dt className="flex flex-wrap items-center gap-2 text-xs font-semibold text-zinc-800">
                                        <span>{platformMeta.label} Integration</span>
                                        <span className="rounded-full bg-white px-2 py-0.5 font-mono text-[10.5px] font-semibold text-zinc-700 ring-1 ring-zinc-200">
                                            {pSummary.connector_mode || 'connector'}
                                        </span>
                                    </dt>
                                    <dd className="flex flex-wrap items-center gap-2 text-xs text-zinc-600">
                                        {website.platform_type === 'shopify' && (
                                            <>
                                                {pSummary.shop_domain && <code className="rounded bg-white px-2 py-0.5 font-mono text-[11px] ring-1 ring-zinc-200">{pSummary.shop_domain}</code>}
                                                {pSummary.plan_name && <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-800">{pSummary.plan_name}</span>}
                                                {pSummary.currency && <span>Currency: <strong>{pSummary.currency}</strong></span>}
                                                {pSummary.has_shopify_api_token && <span className="rounded-full bg-emerald-50 px-2 py-0.5 text-[10.5px] font-semibold text-emerald-700 ring-1 ring-emerald-200">Admin API Token Saved</span>}
                                                {pSummary.has_shopify_multipass && <span className="rounded-full bg-sky-50 px-2 py-0.5 text-[10.5px] font-semibold text-sky-700 ring-1 ring-sky-200">Multipass Enabled</span>}
                                                {pSummary.collaborator_code && <span>Collaborator Code: <code className="font-mono font-semibold text-zinc-900">{pSummary.collaborator_code}</code></span>}
                                            </>
                                        )}
                                        {website.platform_type === 'laravel' && (
                                            <>
                                                <span>Guard: <code className="font-mono font-semibold text-zinc-900">{pSummary.auth_guard || 'web'}</code></span>
                                                <span>• Model: <code className="font-mono text-[11px] text-zinc-800">{pSummary.user_model || 'App\\Models\\User'}</code></span>
                                                {pSummary.app_env && <span>• Env: <strong className="uppercase">{pSummary.app_env}</strong></span>}
                                            </>
                                        )}
                                        {website.platform_type === 'magento' && (
                                            <>
                                                <span>Admin Path: <code className="font-mono font-semibold text-zinc-900">/{pSummary.admin_frontname || 'admin'}</code></span>
                                                {pSummary.edition && <span>• Edition: <strong>{pSummary.edition}</strong></span>}
                                                {pSummary.has_magento_rest_token && <span className="rounded-full bg-orange-100 px-2 py-0.5 text-[10.5px] font-semibold text-orange-900">REST Token Saved</span>}
                                            </>
                                        )}
                                    </dd>
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    {website.platform_type === 'shopify' && shopifyApp.configured && pSummary.shop_domain && (
                                        <a
                                            href={`${shopifyApp.install_url}?shop=${encodeURIComponent(pSummary.shop_domain)}`}
                                            className="inline-flex items-center gap-1.5 rounded-lg border border-emerald-300 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-900 hover:bg-emerald-100"
                                        >
                                            <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" />
                                            <span>{pSummary.has_shopify_api_token ? 'Reconnect Shopify App' : '1-Click Install App'}</span>
                                        </a>
                                    )}
                                    {(website.platform_type === 'laravel' || website.platform_type === 'magento' || website.platform_type === 'shopify') && connectorDownloads[website.platform_type] && (
                                        <a
                                            href={connectorDownloads[website.platform_type]}
                                            className="inline-flex items-center gap-1.5 rounded-lg border border-zinc-300 bg-white px-3 py-1.5 text-xs font-semibold text-zinc-800 hover:bg-zinc-100"
                                        >
                                            <Download className="h-3.5 w-3.5" aria-hidden="true" />
                                            <span>{website.platform_type === 'shopify' ? 'Download App Package' : 'Download Connector'}</span>
                                        </a>
                                    )}
                                    <IntegrationDocButton
                                        platform={website.platform_type}
                                        label={`${platformMeta.shortLabel} Guide`}
                                        className="min-h-[30px] rounded-lg px-2.5 text-xs"
                                    />
                                    {user?.can_manage_websites && (
                                        <button
                                            type="button"
                                            onClick={() => setShowPlatformModal(true)}
                                            className="rounded-lg border border-zinc-900 bg-zinc-950 px-3 py-1.5 text-xs font-semibold text-white hover:bg-zinc-800"
                                        >
                                            Configure {platformMeta.shortLabel}
                                        </button>
                                    )}
                                </div>
                            </div>
                        )}
                        {website.platform_type !== 'shopify' && (
                        <div className="sm:col-span-2 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-zinc-200/80 bg-zinc-50/70 px-3.5 py-2.5">
                            <div>
                                <dt className="text-xs font-medium text-zinc-500">Default {platformMeta.shortLabel} SSO User ({(website.wp_users || []).length} synced)</dt>
                                <dd className="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-zinc-900">
                                    {website.default_wp_user_login ? (
                                        <>
                                            <code className="rounded bg-white px-2 py-0.5 font-mono font-semibold text-zinc-900 ring-1 ring-zinc-200">
                                                @{website.default_wp_user_login}
                                            </code>
                                            <span className="rounded-full bg-emerald-50 px-2 py-0.5 font-semibold text-emerald-700">
                                                {activeRolesMap[website.default_wp_role] || website.default_wp_role || 'administrator'}
                                            </span>
                                            {website.default_wp_user_email && (
                                                <span className="text-zinc-500">{website.default_wp_user_email}</span>
                                            )}
                                        </>
                                    ) : (
                                        <span className="text-zinc-500">Run Verify Connection or Health Check to sync {platformMeta.shortLabel} users.</span>
                                    )}
                                </dd>
                            </div>
                            {user?.can_manage_websites && (website.wp_users || []).length > 0 && (
                                <button
                                    type="button"
                                    onClick={() => {
                                        defaultUserForm.setData('wp_user_id', website.default_wp_user_id ? String(website.default_wp_user_id) : '');
                                        setShowDefaultUserModal(true);
                                    }}
                                    className="rounded-lg border border-zinc-300 bg-white px-3 py-1.5 text-xs font-semibold text-zinc-800 hover:bg-zinc-100"
                                >
                                    Change Default User
                                </button>
                            )}
                        </div>
                        )}
                        <div className="sm:col-span-2 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-orange-200/70 bg-orange-50/40 px-3.5 py-2.5">
                            <div>
                                <dt className="flex items-center gap-1.5 text-xs font-medium text-zinc-600">
                                    <Server className="h-3.5 w-3.5 text-[#ff6c2c]" aria-hidden="true" />
                                    <span>cPanel Hosting Login</span>
                                </dt>
                                <dd className="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-zinc-900">
                                    {website.cpanel_enabled ? (
                                        <>
                                            <span className="rounded-full bg-orange-100 px-2 py-0.5 font-semibold text-orange-900">
                                                {website.cpanel_auth_type === 'whm_token'
                                                    ? 'WHM 1-Click SSO'
                                                    : website.cpanel_auth_type === 'url_only'
                                                      ? 'Portal Link'
                                                      : 'Auto-Login'}
                                            </span>
                                            {website.cpanel_host_label && (
                                                <code className="rounded bg-white px-2 py-0.5 font-mono text-[11px] text-zinc-800 ring-1 ring-zinc-200">
                                                    {website.cpanel_host_label}
                                                </code>
                                            )}
                                            {website.cpanel_username && (
                                                <span className="font-mono text-[11px] text-zinc-600">
                                                    user: {website.cpanel_username}
                                                </span>
                                            )}
                                            <span className="text-[11px] text-zinc-500">
                                                {website.cpanel_allow_employees ? '• Employees allowed' : '• Admins & Managers only'}
                                            </span>
                                        </>
                                    ) : (
                                        <span className="text-zinc-500">
                                            Not configured. Add cPanel URL &amp; credentials or WHM API token to enable cPanel login in the website login popup.
                                        </span>
                                    )}
                                </dd>
                            </div>
                            {user?.can_manage_websites && (
                                <button
                                    type="button"
                                    onClick={() => setShowCpanelModal(true)}
                                    className="rounded-lg border border-orange-300 bg-white px-3 py-1.5 text-xs font-semibold text-orange-900 hover:bg-orange-50"
                                >
                                    {website.cpanel_enabled ? 'Edit cPanel Login' : 'Configure cPanel'}
                                </button>
                            )}
                        </div>
                    </dl>

                    {website.notes && (
                        <div className="mt-4 rounded-xl bg-zinc-50 px-3.5 py-2.5 text-xs text-zinc-600">
                            <strong className="text-zinc-800">Notes:</strong> {website.notes}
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
                    <div className="flex flex-col justify-between rounded-2xl border border-zinc-200/80 bg-white p-6">
                        <div>
                            <h2 className="text-base font-semibold text-zinc-950">Connector Controls</h2>
                            <p className="mt-1 text-xs text-zinc-500">
                                {isWpFamily
                                    ? 'Verify connectivity, rotate encrypted credentials, or disconnect to unlock plugin removal in WordPress.'
                                    : `Verify ${platformMeta.label} connectivity, manage encrypted integration tokens, or disconnect access.`}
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

                            {!isWpFamily && (
                                <button
                                    type="button"
                                    onClick={() => setShowPlatformModal(true)}
                                    className="flex min-h-[38px] w-full items-center justify-center gap-2 rounded-xl border border-zinc-300 bg-zinc-50 px-3 text-xs font-semibold text-zinc-900 hover:bg-zinc-100"
                                >
                                    <Pencil className="h-4 w-4" aria-hidden="true" />
                                    <span>Configure {platformMeta.shortLabel} Integration</span>
                                </button>
                            )}

                            {pSummary.uses_signed_connector !== false && (
                                <button
                                    type="button"
                                    onClick={() => setShowRotateSecret(true)}
                                    className="flex min-h-[38px] w-full items-center justify-center gap-2 rounded-xl border border-sky-300 bg-sky-50 px-3 text-xs font-semibold text-sky-900 hover:bg-sky-100"
                                >
                                    <KeyRound className="h-4 w-4" aria-hidden="true" />
                                    <span>Rotate Site Secret</span>
                                </button>
                            )}

                            {isWpFamily && website.can_reveal_wp_passwords && (
                                <button
                                    type="button"
                                    onClick={() => setShowWpPasswords(true)}
                                    className="flex min-h-[38px] w-full items-center justify-center gap-2 rounded-xl border border-indigo-300 bg-indigo-50 px-3 text-xs font-semibold text-indigo-900 hover:bg-indigo-100"
                                >
                                    <Eye className="h-4 w-4" aria-hidden="true" />
                                    <span>
                                        WordPress Password Vault
                                        {website.wp_credentials_count > 0 ? ` (${website.wp_credentials_count})` : ''}
                                    </span>
                                </button>
                            )}

                            <IntegrationDocButton
                                platform={website.platform_type}
                                label={`${platformMeta.shortLabel} Integration Docs`}
                                className="min-h-[38px] w-full justify-center"
                            />

                            <button
                                type="button"
                                onClick={() => setShowCpanelModal(true)}
                                className="flex min-h-[38px] w-full items-center justify-center gap-2 rounded-xl border border-orange-300 bg-orange-50 px-3 text-xs font-semibold text-orange-900 hover:bg-orange-100"
                            >
                                <Server className="h-4 w-4 text-[#ff6c2c]" aria-hidden="true" />
                                <span>{website.cpanel_enabled ? 'Manage cPanel Login' : 'Configure cPanel Login'}</span>
                            </button>

                            <button
                                type="button"
                                onClick={() => setShowDisconnect(true)}
                                className="flex min-h-[38px] w-full items-center justify-center gap-2 rounded-xl border border-amber-300 bg-amber-50 px-3 text-xs font-semibold text-amber-900 hover:bg-amber-100"
                            >
                                <Unplug className="h-4 w-4" aria-hidden="true" />
                                <span>
                                    {isWpFamily
                                        ? website.connection_status === 'disconnected'
                                            ? 'Retry Remote WP Unlock'
                                            : 'Disconnect & Unlock WP Plugin'
                                        : `Disconnect ${platformMeta.shortLabel}`}
                                </span>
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

            {/* POPUP MODAL 1: Installed Plugins & Updates (with pagination) */}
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
                            <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                            <input
                                type="search"
                                value={pluginQuery}
                                onChange={(e) => {
                                    setPluginQuery(e.target.value);
                                    pluginsPage.setPage(1);
                                }}
                                placeholder="Live search plugins…"
                                className="min-h-[38px] w-full border pr-3 pl-9 text-sm"
                            />
                        </div>
                        <label className="inline-flex items-center gap-2 text-xs font-semibold text-zinc-700">
                            <input
                                type="checkbox"
                                checked={pluginUpdatesOnly}
                                onChange={(e) => {
                                    setPluginUpdatesOnly(e.target.checked);
                                    pluginsPage.setPage(1);
                                }}
                            />
                            <span>Updates only ({website.plugins_updates_count})</span>
                        </label>
                        {website.can_manage && (
                            <button
                                type="button"
                                onClick={() => router.post(`/websites/${website.id}/health-check`, { force_refresh: true })}
                                className="inline-flex min-h-[36px] items-center gap-1.5 rounded-xl bg-zinc-950 px-3 text-xs font-semibold text-white hover:bg-zinc-800"
                            >
                                <RefreshCw className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Refresh</span>
                            </button>
                        )}
                    </div>

                    <ResponsiveTable
                        caption="Installed WordPress plugins"
                        headers={['Plugin', 'Version', 'Status', 'Update']}
                        isEmpty={pluginsPage.pagedItems.length === 0}
                        emptyText={installedPlugins.length === 0 ? 'No plugin inventory synced yet. Click Refresh to sync.' : 'No plugins match your filter.'}
                    >
                        {pluginsPage.pagedItems.map((p, idx) => (
                            <tr key={p.slug || idx}>
                                <th scope="row" className="px-4 py-2.5 text-left font-medium text-zinc-900">
                                    <div>{p.name}</div>
                                    {p.author && <div className="text-[11px] font-normal text-zinc-400">{p.author}</div>}
                                </th>
                                <td data-label="Version" className="px-4 py-2.5 font-mono text-xs text-zinc-700">v{p.version || '—'}</td>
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

                    <ClientPaginationBar
                        page={pluginsPage.page}
                        totalPages={pluginsPage.totalPages}
                        total={pluginsPage.total}
                        from={pluginsPage.from}
                        to={pluginsPage.to}
                        onPageChange={pluginsPage.setPage}
                    />
                </div>
            </ModalDialog>

            {/* POPUP MODAL 2: Installed Themes & Updates (with pagination) */}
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
                            <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                            <input
                                type="search"
                                value={themeQuery}
                                onChange={(e) => {
                                    setThemeQuery(e.target.value);
                                    themesPage.setPage(1);
                                }}
                                placeholder="Live search themes…"
                                className="min-h-[38px] w-full border pr-3 pl-9 text-sm"
                            />
                        </div>
                        <label className="inline-flex items-center gap-2 text-xs font-semibold text-zinc-700">
                            <input
                                type="checkbox"
                                checked={themeUpdatesOnly}
                                onChange={(e) => {
                                    setThemeUpdatesOnly(e.target.checked);
                                    themesPage.setPage(1);
                                }}
                            />
                            <span>Updates only ({website.themes_updates_count})</span>
                        </label>
                    </div>

                    <ResponsiveTable
                        caption="Installed WordPress themes"
                        headers={['Theme', 'Version', 'Status', 'Update']}
                        isEmpty={themesPage.pagedItems.length === 0}
                        emptyText={installedThemes.length === 0 ? 'No theme inventory synced yet.' : 'No themes match your filter.'}
                    >
                        {themesPage.pagedItems.map((t, idx) => (
                            <tr key={t.slug || idx}>
                                <th scope="row" className="px-4 py-2.5 text-left font-medium text-zinc-900">
                                    <div>{t.name}</div>
                                    {t.author && <div className="text-[11px] font-normal text-zinc-400">{t.author}</div>}
                                </th>
                                <td data-label="Version" className="px-4 py-2.5 font-mono text-xs text-zinc-700">v{t.version || '—'}</td>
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

                    <ClientPaginationBar
                        page={themesPage.page}
                        totalPages={themesPage.totalPages}
                        total={themesPage.total}
                        from={themesPage.from}
                        to={themesPage.to}
                        onPageChange={themesPage.setPage}
                    />
                </div>
            </ModalDialog>

            {/* POPUP MODAL 3: Assigned Employees (with search + pagination) */}
            <ModalDialog
                open={showEmployeesModal}
                onClose={() => setShowEmployeesModal(false)}
                title={`Assigned Employees (${activeEmployeesCount} active)`}
                description={`Employees authorised for one-click WordPress login on ${website.name}.`}
                maxWidth="max-w-3xl"
            >
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="relative min-w-[200px] flex-1">
                            <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                            <input
                                type="search"
                                value={empQuery}
                                onChange={(e) => {
                                    setEmpQuery(e.target.value);
                                    permsPage.setPage(1);
                                }}
                                placeholder="Live search assigned employees…"
                                className="min-h-[38px] w-full border pr-3 pl-9 text-sm"
                            />
                        </div>
                        {website.can_manage && (
                            <button
                                type="button"
                                onClick={() => {
                                    setShowEmployeesModal(false);
                                    setShowGrant(true);
                                }}
                                className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-zinc-950 px-3.5 text-xs font-semibold text-white hover:bg-zinc-800"
                            >
                                <UserPlus className="h-4 w-4" aria-hidden="true" />
                                <span>Assign Employee</span>
                            </button>
                        )}
                    </div>

                    <ResponsiveTable
                        caption="Employees assigned to this website"
                        headers={['Employee', 'WP Role', 'Status', 'Expires', 'Actions']}
                        isEmpty={permsPage.pagedItems.length === 0}
                        emptyText="No employees are assigned to this website yet."
                    >
                        {permsPage.pagedItems.map((perm) => (
                            <tr key={perm.id}>
                                <th scope="row" className="px-4 py-2.5 text-left font-medium text-zinc-900">
                                    <div>{perm.user?.name || 'Deleted User'}</div>
                                    <div className="text-xs font-normal text-zinc-500">{perm.user?.email}</div>
                                </th>
                                <td data-label="WP Role" className="px-4 py-2.5">
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        <span className="rounded-md bg-sky-50 px-2 py-0.5 font-mono text-xs font-semibold text-sky-800">{perm.wp_role}</span>
                                        {perm.wp_user_login && (
                                            <span className="rounded-md bg-zinc-100 px-2 py-0.5 font-mono text-[11px] text-zinc-700">@{perm.wp_user_login}</span>
                                        )}
                                    </div>
                                </td>
                                <td data-label="Status" className="px-4 py-2.5">
                                    <StatusBadge status={perm.is_active ? 'active' : 'revoked'} />
                                </td>
                                <td data-label="Expires" className="px-4 py-2.5 text-xs text-zinc-500">
                                    {perm.expires_at ? formatDateTime(perm.expires_at) : 'No expiry'}
                                </td>
                                <td data-label="Actions" className="px-4 py-2.5 text-right">
                                    {website.can_manage && perm.is_active && (
                                        <ActionIconButton
                                            icon={ShieldOff}
                                            label={`Revoke access for ${perm.user?.name || 'user'}`}
                                            onClick={() => router.post(`/permissions/${perm.id}/revoke`)}
                                            variant="danger"
                                        />
                                    )}
                                </td>
                            </tr>
                        ))}
                    </ResponsiveTable>

                    <ClientPaginationBar
                        page={permsPage.page}
                        totalPages={permsPage.totalPages}
                        total={permsPage.total}
                        from={permsPage.from}
                        to={permsPage.to}
                        onPageChange={permsPage.setPage}
                    />
                </div>
            </ModalDialog>

            {/* Grant Employee Access Modal */}
            <ModalDialog
                open={showGrant}
                onClose={() => setShowGrant(false)}
                title={`Assign Employee to ${website.name}`}
                description="Select an active employee and pick an existing WordPress user (with role) to sign into without creating extra WP accounts."
            >
                <form onSubmit={handleGrant} method="POST" action="/permissions" className="space-y-4">
                    <div className="space-y-1.5">
                        <label htmlFor="grant-emp" className="block text-sm font-semibold text-zinc-800">
                            Employee / User <span className="text-rose-600">*</span>
                        </label>
                        <SearchableSelect
                            id="grant-emp"
                            name="user_id"
                            value={grantForm.data.user_id}
                            onChange={(val) => grantForm.setData('user_id', val)}
                            options={[
                                { value: '', label: 'Select user…' },
                                ...employees.map((emp) => ({ value: String(emp.id), label: emp.name, sublabel: emp.email })),
                            ]}
                            searchPlaceholder="Search employee or user…"
                        />
                        {grantForm.errors.user_id && <p role="alert" className="text-xs text-rose-600">{grantForm.errors.user_id}</p>}
                    </div>

                    <WordPressUserPicker
                        idPrefix="ws-grant"
                        users={website.wp_users || []}
                        defaultUserId={website.default_wp_user_id}
                        selectedUserId={grantForm.data.wp_user_id}
                        selectedRole={grantForm.data.wp_role}
                        wpRoles={wpRoles}
                        allowCreateRole
                        autoCreateWpUser={grantForm.data.auto_create_wp_user}
                        onToggleAutoCreate={(next) => {
                            if (next) {
                                grantForm.setData((prev) => ({
                                    ...prev,
                                    auto_create_wp_user: true,
                                    wp_user_id: '',
                                    use_default_wp_user: false,
                                    wp_role: prev.wp_role || 'editor',
                                }));
                            } else {
                                grantForm.setData((prev) => ({
                                    ...prev,
                                    auto_create_wp_user: false,
                                    wp_user_id: website.default_wp_user_id ? String(website.default_wp_user_id) : '',
                                    use_default_wp_user: Boolean(website.default_wp_user_id),
                                }));
                            }
                        }}
                        onSelectUser={(wpUser) => {
                            if (!wpUser) {
                                grantForm.setData((prev) => ({ ...prev, wp_user_id: '', use_default_wp_user: false, auto_create_wp_user: false }));
                                return;
                            }
                            grantForm.setData((prev) => ({
                                ...prev,
                                wp_user_id: String(wpUser.id),
                                wp_role: wpRoles[wpUser.wp_role] ? wpUser.wp_role : prev.wp_role,
                                use_default_wp_user: Number(wpUser.id) === Number(website.default_wp_user_id),
                                auto_create_wp_user: false,
                            }));
                        }}
                        onSelectRoleFallback={(role) => grantForm.setData((prev) => ({ ...prev, wp_role: role, wp_user_id: '', use_default_wp_user: false }))}
                    />

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <label htmlFor="grant-exp" className="block text-sm font-semibold text-zinc-800">
                                Access Expiry (Optional)
                            </label>
                            <input
                                id="grant-exp"
                                name="expires_at"
                                type="datetime-local"
                                value={grantForm.data.expires_at}
                                onChange={(e) => grantForm.setData('expires_at', e.target.value)}
                                className="min-h-[44px] w-full border px-3"
                            />
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="grant-notes" className="block text-sm font-semibold text-zinc-800">Notes</label>
                            <input
                                id="grant-notes"
                                name="notes"
                                type="text"
                                value={grantForm.data.notes}
                                onChange={(e) => grantForm.setData('notes', e.target.value)}
                                className="min-h-[44px] w-full border px-3.5"
                            />
                        </div>
                    </div>

                    <div className="flex justify-end gap-3 border-t border-zinc-200 pt-4">
                        <button type="button" onClick={() => setShowGrant(false)} className="min-h-[42px] rounded-xl border border-zinc-300 px-4 text-sm font-semibold text-zinc-700">
                            Cancel
                        </button>
                        <button type="submit" disabled={grantForm.processing} className="min-h-[42px] rounded-xl bg-zinc-950 px-5 text-sm font-semibold text-white hover:bg-zinc-800">
                            {grantForm.processing ? 'Saving…' : 'Grant Access'}
                        </button>
                    </div>
                </form>
            </ModalDialog>

            {/* Change Default Connected WP User Modal */}
            <ModalDialog
                open={showDefaultUserModal}
                onClose={() => setShowDefaultUserModal(false)}
                title={`Default WordPress Login User — ${website.name}`}
                description="Choose which existing WordPress account Administrators log into by default (and preselect when assigning this site)."
            >
                <form onSubmit={submitDefaultWpUser} className="space-y-4">
                    <WordPressUserPicker
                        idPrefix="ws-default-user"
                        users={website.wp_users || []}
                        defaultUserId={website.default_wp_user_id}
                        selectedUserId={defaultUserForm.data.wp_user_id}
                        wpRoles={wpRoles}
                        onSelectUser={(wpUser) => {
                            if (wpUser) {
                                defaultUserForm.setData('wp_user_id', String(wpUser.id));
                            }
                        }}
                    />
                    {defaultUserForm.errors.wp_user_id && (
                        <p role="alert" className="text-xs text-rose-600">{defaultUserForm.errors.wp_user_id}</p>
                    )}
                    <div className="flex justify-end gap-3 border-t border-zinc-200 pt-4">
                        <button type="button" onClick={() => setShowDefaultUserModal(false)} className="min-h-[40px] rounded-xl border border-zinc-300 px-4 text-xs font-semibold text-zinc-700">
                            Cancel
                        </button>
                        <button type="submit" disabled={defaultUserForm.processing || !defaultUserForm.data.wp_user_id} className="min-h-[40px] rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800 disabled:opacity-50">
                            Save Default User
                        </button>
                    </div>
                </form>
            </ModalDialog>

            {/* Edit Website Modal */}
            <ModalDialog open={showEdit} onClose={() => setShowEdit(false)} title="Edit Client Website" maxWidth="max-w-2xl">
                <form onSubmit={handleEdit} className="space-y-4">
                    <div className="space-y-1.5">
                        <label htmlFor="edit-name" className="block text-sm font-semibold text-zinc-800">Name</label>
                        <input id="edit-name" type="text" required value={editForm.data.name} onChange={(e) => editForm.setData('name', e.target.value)} className="min-h-[44px] w-full border px-3.5" />
                    </div>
                    <div className="space-y-1.5">
                        <label htmlFor="edit-url" className="block text-sm font-semibold text-zinc-800">URL</label>
                        <input id="edit-url" type="url" required value={editForm.data.url} onChange={(e) => editForm.setData('url', e.target.value)} className="min-h-[44px] w-full border px-3.5" />
                        {editForm.errors.url && <p role="alert" className="text-xs text-rose-600">{editForm.errors.url}</p>}
                    </div>
                    {user?.has_global_company_scope && (
                        <div className="space-y-1.5">
                            <label htmlFor="edit-company" className="block text-sm font-semibold text-zinc-800">Company</label>
                            <SearchableSelect
                                id="edit-company"
                                name="company_id"
                                value={editForm.data.company_id}
                                onChange={(val) =>
                                    editForm.setData((prev) => ({
                                        ...prev,
                                        company_id: val,
                                        branch_id: '',
                                        project_id: '',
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
                    {user?.has_global_branch_scope && (
                        <div className="space-y-1.5">
                            <label htmlFor="edit-branch" className="block text-sm font-semibold text-zinc-800">Branch</label>
                            <SearchableSelect
                                id="edit-branch"
                                name="branch_id"
                                value={editForm.data.branch_id}
                                onChange={(val) => {
                                    const picked = branches.find((b) => String(b.id) === String(val));
                                    editForm.setData((prev) => {
                                        const currentProj = projects.find((p) => String(p.id) === String(prev.project_id));
                                        const keepProject =
                                            currentProj &&
                                            (!val || !currentProj.branch_id || String(currentProj.branch_id) === String(val));
                                        return {
                                            ...prev,
                                            company_id:
                                                !prev.company_id && picked?.company_id
                                                    ? String(picked.company_id)
                                                    : prev.company_id,
                                            branch_id: val,
                                            project_id: keepProject ? prev.project_id : '',
                                        };
                                    });
                                }}
                                options={[
                                    { value: '', label: 'HQ / Unassigned Branch (or inherit from Project)' },
                                    ...editBranches.map((b) => ({ value: String(b.id), label: b.name, sublabel: b.code })),
                                ]}
                                searchPlaceholder="Search branch…"
                                emptyText="No branches found for selected company"
                            />
                        </div>
                    )}
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <label htmlFor="edit-platform" className="block text-sm font-semibold text-zinc-800">Platform</label>
                            <select id="edit-platform" value={editForm.data.platform_type} onChange={(e) => editForm.setData('platform_type', e.target.value)} className="min-h-[44px] w-full border px-3">
                                {Object.entries(platforms).map(([val, label]) => (
                                    <option key={val} value={val}>{label}</option>
                                ))}
                            </select>
                        </div>
                        <div className="space-y-1.5">
                            <label htmlFor="edit-project" className="block text-sm font-semibold text-zinc-800">Project</label>
                            <SearchableSelect
                                id="edit-project"
                                name="project_id"
                                value={editForm.data.project_id}
                                onChange={(val) => {
                                    const picked = projects.find((p) => String(p.id) === String(val));
                                    editForm.setData((prev) => ({
                                        ...prev,
                                        project_id: val,
                                        company_id:
                                            !prev.company_id && picked?.company_id
                                                ? String(picked.company_id)
                                                : prev.company_id,
                                        branch_id:
                                            !prev.branch_id && picked?.branch_id
                                                ? String(picked.branch_id)
                                                : prev.branch_id,
                                    }));
                                }}
                                options={[
                                    { value: '', label: 'None' },
                                    ...editProjects.map((p) => ({ value: String(p.id), label: p.name, sublabel: p.client_name })),
                                ]}
                                searchPlaceholder="Search project…"
                                emptyText="No projects found for selected scope"
                            />
                        </div>
                    </div>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="space-y-1.5">
                            <label htmlFor="edit-env" className="block text-sm font-semibold text-zinc-800">Environment</label>
                            <select id="edit-env" value={editForm.data.environment} onChange={(e) => editForm.setData('environment', e.target.value)} className="min-h-[44px] w-full border px-3">
                                <option value="production">Production</option>
                                <option value="staging">Staging</option>
                                <option value="development">Development</option>
                            </select>
                        </div>
                        <div className="space-y-1.5">
                            <label htmlFor="edit-tier" className="block text-sm font-semibold text-zinc-800">Tier Priority</label>
                            <select id="edit-tier" value={editForm.data.tier_priority} onChange={(e) => editForm.setData('tier_priority', e.target.value)} className="min-h-[44px] w-full border bg-white px-3 text-sm">
                                {Object.entries(projectTiers).map(([val, label]) => (
                                    <option key={val} value={val}>{label}</option>
                                ))}
                            </select>
                        </div>
                        <div className="space-y-1.5">
                            <label htmlFor="edit-admin" className="block text-sm font-semibold text-zinc-800">Admin Path</label>
                            <input id="edit-admin" type="text" value={editForm.data.admin_path} onChange={(e) => editForm.setData('admin_path', e.target.value)} className="min-h-[44px] w-full border px-3.5" />
                        </div>
                    </div>
                    <PlatformConfigFields
                        platformType={editForm.data.platform_type}
                        data={editForm.data}
                        setData={editForm.setData}
                        errors={editForm.errors}
                        isEdit
                        hasSavedShopifyToken={Boolean(pSummary.has_shopify_api_token)}
                        hasSavedShopifyMultipass={Boolean(pSummary.has_shopify_multipass)}
                        hasSavedMagentoToken={Boolean(pSummary.has_magento_rest_token)}
                    />
                    <label className="flex items-center gap-2.5 text-sm text-zinc-700">
                        <input type="checkbox" checked={editForm.data.is_active} onChange={(e) => editForm.setData('is_active', e.target.checked)} />
                        <span>Website is active and enabled for one-click login</span>
                    </label>
                    <CpanelConfigFields
                        idPrefix="edit-cp"
                        data={editForm.data}
                        setData={editForm.setData}
                        errors={editForm.errors}
                        hasPassword={Boolean(website.cpanel_has_password)}
                        hasWhmToken={Boolean(website.cpanel_has_whm_token)}
                    />
                    <div className="flex justify-end gap-3 border-t border-zinc-200 pt-4">
                        <button type="button" onClick={() => setShowEdit(false)} className="min-h-[42px] rounded-xl border border-zinc-300 px-4 text-sm font-semibold text-zinc-700">Cancel</button>
                        <button type="submit" disabled={editForm.processing} className="min-h-[42px] rounded-xl bg-zinc-950 px-5 text-sm font-semibold text-white">Save Changes</button>
                    </div>
                </form>
            </ModalDialog>

            {/* Quick Configure cPanel Login Modal */}
            <ModalDialog
                open={showCpanelModal}
                onClose={() => setShowCpanelModal(false)}
                title={`cPanel Hosting Login — ${website.name}`}
                description="Configure encrypted cPanel auto-login, WHM 1-click SSO, or a direct cPanel portal link."
                maxWidth="max-w-xl"
            >
                <form onSubmit={submitCpanelConfig} className="space-y-4">
                    <CpanelConfigFields
                        idPrefix="quick-cp"
                        data={cpanelForm.data}
                        setData={cpanelForm.setData}
                        errors={cpanelForm.errors}
                        hasPassword={Boolean(website.cpanel_has_password)}
                        hasWhmToken={Boolean(website.cpanel_has_whm_token)}
                    />
                    <div className="flex justify-end gap-3 border-t border-zinc-200 pt-4">
                        <button
                            type="button"
                            onClick={() => setShowCpanelModal(false)}
                            className="min-h-[40px] rounded-xl border border-zinc-300 px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={cpanelForm.processing}
                            className="inline-flex min-h-[40px] items-center gap-2 rounded-xl bg-zinc-950 px-5 text-xs font-semibold text-white hover:bg-zinc-800 disabled:opacity-60"
                        >
                            <Server className="h-3.5 w-3.5 text-[#ff8a54]" aria-hidden="true" />
                            <span>{cpanelForm.processing ? 'Saving…' : 'Save cPanel Settings'}</span>
                        </button>
                    </div>
                </form>
            </ModalDialog>

            {/* Rotate Site Secret (Super Admin Password Required, No Disconnect) */}
            <RotateSecretModal
                open={showRotateSecret}
                onClose={() => setShowRotateSecret(false)}
                postUrl={`/websites/${website.id}/regenerate-credentials`}
                title={`Rotate Secret for ${website.name}?`}
                description="Generates a new AES-encrypted HMAC signing secret for this website."
                safeNote={
                    website.connection_status === 'connected'
                        ? 'Zero-downtime rotation: ShieldPass pushes the new secret to WordPress first so your site stays connected. If WordPress cannot accept the update, the old secret is preserved safely.'
                        : 'Generates updated pairing credentials while preserving your website status.'
                }
                submitLabel="Rotate Site Secret"
            />

            {/* Disconnect & Unlock Confirmation Modal */}
            <ModalDialog
                open={showDisconnect}
                onClose={() => setShowDisconnect(false)}
                title={website.connection_status === 'disconnected' ? `Retry Remote Unlock on ${website.name}?` : `Disconnect ${website.name}?`}
                description="This marks the site disconnected in ShieldPass, revokes active one-click login tokens, and sends a signed unlock command to WordPress (via REST API and fallback query endpoint). If the site is behind a firewall, WordPress will also auto-unlock on its next Sync or heartbeat."
                maxWidth="max-w-md"
            >
                <div className="flex justify-end gap-3 pt-2">
                    <button type="button" autoFocus onClick={() => setShowDisconnect(false)} className="min-h-[42px] rounded-xl border border-zinc-300 px-4 text-sm font-semibold text-zinc-700">Cancel</button>
                    <button
                        type="button"
                        onClick={() =>
                            router.post(`/websites/${website.id}/disconnect`, {}, {
                                onSuccess: () => setShowDisconnect(false),
                            })
                        }
                        className="min-h-[42px] rounded-xl bg-amber-600 px-4 text-sm font-semibold text-white hover:bg-amber-700"
                    >
                        {website.connection_status === 'disconnected' ? 'Retry Remote Unlock' : 'Disconnect & Unlock'}
                    </button>
                </div>
            </ModalDialog>

            {/* Delete Confirmation Modal */}
            <ModalDialog
                open={showDelete}
                onClose={() => setShowDelete(false)}
                title={`Delete ${website.name}?`}
                description="This removes the client website, its permissions, and notifies WordPress to disconnect."
                maxWidth="max-w-md"
            >
                <div className="flex justify-end gap-3 pt-2">
                    <button type="button" autoFocus onClick={() => setShowDelete(false)} className="min-h-[42px] rounded-xl border border-zinc-300 px-4 text-sm font-semibold text-zinc-700">Cancel</button>
                    <button
                        type="button"
                        disabled={deleting}
                        onClick={() => {
                            if (deleting) return;
                            router.delete(`/websites/${website.id}`, {
                                onStart: () => setDeleting(true),
                                onFinish: () => setDeleting(false),
                            });
                        }}
                        className="min-h-[42px] rounded-xl bg-rose-600 px-4 text-sm font-semibold text-white hover:bg-rose-700 disabled:opacity-60"
                    >
                        {deleting ? 'Deleting…' : 'Delete Website'}
                    </button>
                </div>
            </ModalDialog>

            {/* Dedicated Platform Integration Modal (Shopify / Laravel / Magento) */}
            {!isWpFamily && (
                <ModalDialog
                    open={showPlatformModal}
                    onClose={() => setShowPlatformModal(false)}
                    title={`Configure ${platformMeta.label} — ${website.name}`}
                    description={`Update encrypted API tokens, SSO settings, and admin routing for this ${platformMeta.label} site.`}
                    maxWidth="max-w-2xl"
                >
                    <form onSubmit={submitPlatformConfig} method="POST" action={`/websites/${website.id}/platform-config`} className="space-y-4">
                        <PlatformConfigFields
                            platformType={website.platform_type}
                            data={platformForm.data}
                            setData={platformForm.setData}
                            errors={platformForm.errors}
                            isEdit
                            hasSavedShopifyToken={Boolean(pSummary.has_shopify_api_token)}
                            hasSavedShopifyMultipass={Boolean(pSummary.has_shopify_multipass)}
                            hasSavedMagentoToken={Boolean(pSummary.has_magento_rest_token)}
                        />
                        <div className="space-y-1.5">
                            <label htmlFor="plat-admin-path" className="block text-xs font-semibold text-zinc-800">
                                Admin Path
                            </label>
                            <input
                                id="plat-admin-path"
                                name="admin_path"
                                type="text"
                                autoCorrect="off"
                                autoCapitalize="none"
                                spellCheck={false}
                                value={platformForm.data.admin_path}
                                onChange={(e) => platformForm.setData('admin_path', e.target.value)}
                                className="min-h-[42px] w-full rounded-xl border border-zinc-300 px-3 font-mono text-xs"
                            />
                        </div>
                        <div className="flex justify-end gap-3 border-t border-zinc-100 pt-3">
                            <button
                                type="button"
                                onClick={() => setShowPlatformModal(false)}
                                className="min-h-[42px] rounded-xl border border-zinc-300 px-4 text-sm font-semibold text-zinc-700"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                disabled={platformForm.processing}
                                className="min-h-[42px] rounded-xl bg-zinc-950 px-5 text-sm font-semibold text-white hover:bg-zinc-800 disabled:opacity-60"
                            >
                                {platformForm.processing ? 'Saving…' : 'Save Platform Settings'}
                            </button>
                        </div>
                    </form>
                </ModalDialog>
            )}

            {/* Encrypted WordPress Password Vault (Server Super Admin, Server Admin, Owning Company Admin only) */}
            {isWpFamily && website.can_reveal_wp_passwords && (
                <ShowWpPasswordsModal
                    open={showWpPasswords}
                    onClose={() => setShowWpPasswords(false)}
                    website={website}
                    wpRoles={wpRoles}
                />
            )}
        </AppLayout>
    );
}
