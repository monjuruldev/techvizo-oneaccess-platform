import { useEffect, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import {
    Activity,
    AlertTriangle,
    ArrowLeftRight,
    ArrowUpRight,
    Briefcase,
    Building2,
    Check,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Copy,
    Download,
    FolderKanban,
    Globe,
    Inbox,
    KeyRound,
    LayoutDashboard,
    LifeBuoy,
    LogOut,
    Mail,
    Menu,
    Plug,
    Settings,
    Shield,
    ShieldCheck,
    SlidersHorizontal,
    User as UserIcon,
    UserCog,
    Users,
    X,
} from 'lucide-react';
import BrandLogo, { BrandMark } from '@/Components/BrandLogo';
import UserAvatar from '@/Components/UserAvatar';

const SIDEBAR_STORAGE_KEY = 'shieldpass_sidebar_collapsed';

function readInitialSidebarCollapsed() {
    if (typeof window === 'undefined') return false;
    try {
        return window.localStorage.getItem(SIDEBAR_STORAGE_KEY) === '1';
    } catch {
        return false;
    }
}

export function formatDateTime(iso) {
    if (!iso) return '—';
    try {
        return new Date(iso).toLocaleString(undefined, {
            year: 'numeric',
            month: 'short',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
        });
    } catch {
        return iso;
    }
}

export default function AppLayout({ title, subtitle, actions, children }) {
    const { appName, organisationName, branding, maintenance, auth, flash, alerts, csrf_token: csrfToken } = usePage().props;
    const brandName = appName || 'ShieldPass';
    const orgSubtitle = branding?.tagline || (organisationName && organisationName !== brandName ? organisationName : 'Access & SSO Control');
    const user = auth?.user;
    const currentUrl = usePage().url;
    const [mobileNavOpen, setMobileNavOpen] = useState(false);
    const [copiedField, setCopiedField] = useState(null);
    const [sidebarCollapsed, setSidebarCollapsed] = useState(readInitialSidebarCollapsed);
    const [tooltip, setTooltip] = useState(null);

    // Keep <meta name="csrf-token"> synchronized across Inertia SPA navigations & session regenerations
    useEffect(() => {
        if (!csrfToken || typeof document === 'undefined') return;
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta && meta.getAttribute('content') !== csrfToken) {
            meta.setAttribute('content', csrfToken);
        }
    }, [csrfToken]);

    const toggleSidebar = () => {
        setTooltip(null);
        setSidebarCollapsed((prev) => {
            const next = !prev;
            try {
                window.localStorage.setItem(SIDEBAR_STORAGE_KEY, next ? '1' : '0');
            } catch {
                // Storage unavailable
            }
            return next;
        });
    };

    const showTooltip = (e, label, sublabel = null, badge = null) => {
        const rect = e.currentTarget.getBoundingClientRect();
        setTooltip({
            label,
            sublabel,
            badge,
            top: rect.top + rect.height / 2,
            left: rect.right + 12,
        });
    };

    const hideTooltip = () => setTooltip(null);

    const navGroups = [
        {
            heading: 'Workspace',
            items: [
                { label: 'Dashboard', href: '/dashboard', icon: LayoutDashboard, show: true },
                { label: 'Client Websites', href: '/websites', icon: Globe, show: true },
                {
                    label: 'Access Requests',
                    href: '/access-requests',
                    icon: Inbox,
                    show: true,
                    badge: alerts?.pending_access_requests > 0 ? alerts.pending_access_requests : null,
                    badgeTone: 'bg-amber-500 text-white',
                },
                { label: 'Activity Logs', href: '/activity-logs', icon: Activity, show: true },
            ],
        },
        {
            heading: 'Management',
            items: [
                {
                    label: 'Companies',
                    href: '/companies',
                    icon: Briefcase,
                    show: user?.can_view_companies,
                    badge: alerts?.pending_company_registrations > 0 ? alerts.pending_company_registrations : null,
                    badgeTone: 'bg-amber-500 text-white',
                },
                {
                    label: 'Branches',
                    href: '/branches',
                    icon: Building2,
                    show: Boolean(user?.can_view_branches && !user?.can_view_companies),
                },
                { label: 'Employees', href: '/employees', icon: Users, show: user?.can_manage_employees },
                { label: 'Users', href: '/users', icon: UserCog, show: user?.can_manage_employees },
                { label: 'Projects', href: '/projects', icon: FolderKanban, show: user?.can_manage_projects },
                { label: 'Website Permissions', href: '/permissions', icon: KeyRound, show: user?.can_manage_permissions },
                {
                    label: 'Security & Audit',
                    href: '/security-audit',
                    icon: Shield,
                    show: user?.can_manage_security,
                    badge: alerts?.pending_revocations > 0 ? alerts.pending_revocations : null,
                    badgeTone: 'bg-rose-500 text-white',
                },
            ],
        },
        {
            heading: 'Configuration',
            items: [
                { label: 'WP Plugin', href: '/wp-plugin', icon: Download, show: !user?.is_server_admin },
                {
                    label: 'Support & Feedback',
                    href: '/support',
                    icon: LifeBuoy,
                    show: true,
                    badge: alerts?.open_support_tickets > 0 ? alerts.open_support_tickets : null,
                    badgeTone: 'bg-sky-600 text-white',
                },
                { label: 'Integrations', href: '/integrations', icon: Plug, show: user?.can_manage_integrations },
                { label: 'Company Settings', href: '/company-settings', icon: Settings, show: user?.can_manage_company_settings },
                { label: 'My Profile', href: '/profile', icon: UserIcon, show: true },
                { label: 'Role Manager', href: '/roles', icon: SlidersHorizontal, show: user?.can_manage_roles },
                { label: 'Email & Templates', href: '/email-settings', icon: Mail, show: user?.can_manage_emails },
                { label: 'System Settings', href: '/settings', icon: Settings, show: user?.can_manage_settings },
            ],
        },
    ]
        .map((group) => ({ ...group, items: group.items.filter((i) => i.show) }))
        .filter((group) => group.items.length > 0);

    const copyText = async (key, text) => {
        try {
            await navigator.clipboard.writeText(text);
            setCopiedField(key);
            setTimeout(() => setCopiedField(null), 2000);
        } catch {
            // Clipboard fallback handled manually
        }
    };

    const handleLogout = () => {
        router.post('/logout');
    };

    const userWorkspaces = Array.isArray(user?.workspaces) ? user.workspaces : [];
    const pendingWorkspaceInvitations = Array.isArray(user?.pending_workspace_invitations)
        ? user.pending_workspace_invitations
        : [];
    const activeWorkspaceId = user?.active_workspace_id ?? 'all';

    const handleWorkspaceSwitch = (nextId) => {
        router.post('/workspace/switch', { workspace_id: nextId }, { preserveScroll: true });
    };

    const renderWorkspaceSwitcher = (idPrefix = 'desktop', collapsed = false) => {
        if (userWorkspaces.length <= 1) return null;

        if (collapsed) {
            return (
                <div className="flex justify-center border-b border-zinc-100 bg-zinc-50/70 py-2.5">
                    <button
                        type="button"
                        onClick={() => {
                            hideTooltip();
                            setSidebarCollapsed(false);
                            try {
                                window.localStorage.setItem(SIDEBAR_STORAGE_KEY, '0');
                            } catch {
                                // ignore
                            }
                        }}
                        onMouseEnter={(e) => showTooltip(e, `Switch Workspace (${userWorkspaces.length})`, 'Click to expand sidebar')}
                        onMouseLeave={hideTooltip}
                        onFocus={(e) => showTooltip(e, `Switch Workspace (${userWorkspaces.length})`, 'Click to expand sidebar')}
                        onBlur={hideTooltip}
                        aria-label={`Switch Workspace (${userWorkspaces.length})`}
                        className="relative flex h-10 w-10 items-center justify-center rounded-xl border border-zinc-200 bg-white text-sky-700 transition hover:border-zinc-300 hover:bg-zinc-50"
                    >
                        <ArrowLeftRight className="h-4 w-4" aria-hidden="true" />
                        <span className="absolute -top-1 -right-1 flex h-4 min-w-[16px] items-center justify-center rounded-full bg-sky-600 px-1 text-[9px] font-bold text-white">
                            {userWorkspaces.length}
                        </span>
                    </button>
                </div>
            );
        }

        return (
            <div className="border-b border-zinc-100 bg-zinc-50/70 px-3.5 py-2.5">
                <label
                    htmlFor={`${idPrefix}-workspace-switcher`}
                    className="mb-1 flex items-center gap-1.5 text-[10px] font-semibold tracking-wider text-zinc-500 uppercase"
                >
                    <ArrowLeftRight className="h-3 w-3 text-sky-600" aria-hidden="true" />
                    <span>Switch Workspace ({userWorkspaces.length})</span>
                </label>
                <select
                    id={`${idPrefix}-workspace-switcher`}
                    value={String(activeWorkspaceId)}
                    onChange={(e) => handleWorkspaceSwitch(e.target.value)}
                    className="min-h-[34px] w-full rounded-lg border border-zinc-200 bg-white px-2.5 text-xs font-semibold text-zinc-900 focus:border-zinc-950 focus:outline-none"
                >
                    <option value="all">All Assigned Workspaces ({userWorkspaces.length})</option>
                    {userWorkspaces.map((ws) => (
                        <option key={ws.id} value={String(ws.id)}>
                            {ws.company_name || 'HQ'}
                            {ws.branch_name ? ` — ${ws.branch_name}` : ' — All Branches'} ({ws.role_label})
                        </option>
                    ))}
                </select>
            </div>
        );
    };

    const renderNavLinks = (onNavigate, collapsed = false) => (
        <nav
            aria-label="Main navigation"
            onScroll={hideTooltip}
            className={`flex-1 overflow-y-auto py-4 ${collapsed ? 'space-y-2.5 px-2' : 'space-y-5 px-3'}`}
        >
            {navGroups.map((group, groupIdx) => (
                <div key={group.heading}>
                    {collapsed ? (
                        groupIdx > 0 && <div className="mx-2 mb-2.5 border-t border-zinc-100" aria-hidden="true" />
                    ) : (
                        <p className="mb-1.5 px-3 text-[11px] font-semibold tracking-wider text-zinc-400 uppercase">
                            {group.heading}
                        </p>
                    )}
                    <ul className={collapsed ? 'space-y-1' : 'space-y-0.5'}>
                        {group.items.map((item) => {
                            const Icon = item.icon;
                            const active =
                                currentUrl === item.href ||
                                currentUrl.startsWith(`${item.href}/`) ||
                                currentUrl.startsWith(`${item.href}?`) ||
                                (item.href === '/companies' &&
                                    Boolean(user?.can_view_companies) &&
                                    (currentUrl === '/branches' ||
                                        currentUrl.startsWith('/branches/') ||
                                        currentUrl.startsWith('/branches?')));
                            return (
                                <li key={item.href}>
                                    <Link
                                        href={item.href}
                                        onClick={() => {
                                            hideTooltip();
                                            if (onNavigate) onNavigate();
                                        }}
                                        onMouseEnter={collapsed ? (e) => showTooltip(e, item.label, null, item.badge) : undefined}
                                        onMouseLeave={collapsed ? hideTooltip : undefined}
                                        onFocus={collapsed ? (e) => showTooltip(e, item.label, null, item.badge) : undefined}
                                        onBlur={collapsed ? hideTooltip : undefined}
                                        aria-label={collapsed ? item.label : undefined}
                                        aria-current={active ? 'page' : undefined}
                                        className={
                                            collapsed
                                                ? 'oa-nav-link group relative mx-auto flex h-10 w-10 items-center justify-center rounded-xl text-zinc-600 transition hover:bg-zinc-100/80 hover:text-zinc-950 aria-[current=page]:bg-zinc-950 aria-[current=page]:text-white'
                                                : 'oa-nav-link group relative flex items-center justify-between rounded-xl px-3 py-2 text-[13.5px] font-medium text-zinc-600 transition hover:bg-zinc-100/80 hover:text-zinc-950 aria-[current=page]:bg-zinc-950 aria-[current=page]:font-semibold aria-[current=page]:text-white'
                                        }
                                    >
                                        {collapsed ? (
                                            <>
                                                <Icon className="h-4.5 w-4.5 shrink-0" aria-hidden="true" />
                                                {item.badge && (
                                                    <span
                                                        className={`absolute -top-0.5 -right-0.5 flex h-4 min-w-[16px] items-center justify-center rounded-full px-1 text-[9px] font-bold ring-2 ring-white ${
                                                            item.badgeTone || 'bg-rose-500 text-white'
                                                        }`}
                                                    >
                                                        {item.badge}
                                                    </span>
                                                )}
                                            </>
                                        ) : (
                                            <>
                                                <span className="flex items-center gap-2.5 truncate">
                                                    <Icon className="h-4 w-4 shrink-0 opacity-80" aria-hidden="true" />
                                                    <span className="truncate">{item.label}</span>
                                                </span>
                                                {item.badge && (
                                                    <span
                                                        className={`rounded-full px-1.5 py-0.5 text-[10px] font-bold ${
                                                            item.badgeTone || 'bg-rose-500 text-white'
                                                        }`}
                                                    >
                                                        {item.badge}
                                                    </span>
                                                )}
                                            </>
                                        )}
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                </div>
            ))}
        </nav>
    );

    return (
        <div className="min-h-screen bg-[#f8f9fb] text-zinc-900 lg:flex">
            {/* Collapsible Minimalist Desktop Left Sidebar */}
            <aside
                aria-label="Sidebar navigation"
                className={`relative z-30 hidden shrink-0 flex-col border-r border-zinc-200/80 bg-white transition-[width] duration-200 ease-in-out lg:sticky lg:top-0 lg:flex lg:h-screen ${
                    sidebarCollapsed ? 'w-[72px]' : 'w-64'
                }`}
            >
                {/* Edge Collapse / Expand Toggle Button (anchored cleanly on header divider intersection) */}
                <button
                    type="button"
                    onClick={toggleSidebar}
                    onMouseEnter={(e) => showTooltip(e, sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar')}
                    onMouseLeave={hideTooltip}
                    onFocus={(e) => showTooltip(e, sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar')}
                    onBlur={hideTooltip}
                    aria-label={sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'}
                    aria-expanded={!sidebarCollapsed}
                    className="absolute top-[60px] -right-3 z-40 flex h-6 w-6 items-center justify-center rounded-full border border-zinc-200 bg-white text-zinc-500 shadow-sm transition hover:border-zinc-400 hover:bg-zinc-50 hover:text-zinc-950 focus:outline-none focus-visible:ring-2 focus-visible:ring-zinc-900 focus-visible:ring-offset-1"
                >
                    {sidebarCollapsed ? (
                        <ChevronRight className="h-3.5 w-3.5" aria-hidden="true" />
                    ) : (
                        <ChevronLeft className="h-3.5 w-3.5" aria-hidden="true" />
                    )}
                </button>

                <div
                    onMouseEnter={
                        sidebarCollapsed
                            ? (e) =>
                                  showTooltip(
                                      e,
                                      user?.company ? user.company.name : brandName,
                                      user?.company ? `${brandName} • ${user.company.code}` : orgSubtitle
                                  )
                            : undefined
                    }
                    onMouseLeave={sidebarCollapsed ? hideTooltip : undefined}
                    className={`flex items-center border-b border-zinc-100 py-4 ${
                        sidebarCollapsed ? 'justify-center px-2' : 'px-4.5'
                    }`}
                >
                    {sidebarCollapsed ? (
                        <Link
                            href="/dashboard"
                            aria-label={user?.company ? user.company.name : brandName}
                            className="shrink-0 transition hover:opacity-90"
                        >
                            <BrandMark className="h-9 w-9 shadow-2xs" alt={brandName} />
                        </Link>
                    ) : (
                        <Link
                            href="/dashboard"
                            aria-label={user?.company ? `${brandName} — ${user.company.name}` : brandName}
                            className="block min-w-0 flex-1 transition hover:opacity-90"
                        >
                            <BrandLogo
                                name={brandName}
                                size="md"
                                subtitle={
                                    user?.company
                                        ? `${user.company.name} • ${user.company.code}`
                                        : orgSubtitle
                                }
                            />
                        </Link>
                    )}
                </div>

                {renderWorkspaceSwitcher('desktop', sidebarCollapsed)}

                {renderNavLinks(undefined, sidebarCollapsed)}

                <div className={`border-t border-zinc-100 ${sidebarCollapsed ? 'flex flex-col items-center gap-2 p-2.5' : 'p-3.5'}`}>
                    {sidebarCollapsed ? (
                        <>
                            <Link
                                href="/profile"
                                onMouseEnter={(e) => showTooltip(e, user?.name || 'My Profile', user?.role_label || null)}
                                onMouseLeave={hideTooltip}
                                onFocus={(e) => showTooltip(e, user?.name || 'My Profile', user?.role_label || null)}
                                onBlur={hideTooltip}
                                aria-label={`Profile — ${user?.name || 'Account'}`}
                                className="flex h-10 w-10 items-center justify-center rounded-xl bg-zinc-50 transition hover:bg-zinc-100"
                            >
                                <UserAvatar user={user} size="sm" />
                            </Link>
                            <button
                                type="button"
                                onClick={handleLogout}
                                onMouseEnter={(e) => showTooltip(e, 'Sign Out')}
                                onMouseLeave={hideTooltip}
                                onFocus={(e) => showTooltip(e, 'Sign Out')}
                                onBlur={hideTooltip}
                                aria-label="Sign Out"
                                className="flex h-10 w-10 items-center justify-center rounded-xl border border-zinc-200 bg-white text-zinc-600 transition hover:border-rose-200 hover:bg-rose-50 hover:text-rose-700"
                            >
                                <LogOut className="h-4 w-4" aria-hidden="true" />
                            </button>
                        </>
                    ) : (
                        <>
                            <Link
                                href="/profile"
                                className="mb-2.5 flex items-center gap-2.5 rounded-xl bg-zinc-50 px-3 py-2.5 transition hover:bg-zinc-100/80"
                            >
                                <UserAvatar user={user} size="sm" />
                                <div className="min-w-0">
                                    <p className="truncate text-xs font-semibold text-zinc-900">{user?.name}</p>
                                    <p className="truncate text-[11px] text-zinc-500">{user?.role_label}</p>
                                    <div className="mt-1 flex flex-wrap items-center gap-1">
                                        {user?.company && (
                                            <span className="inline-flex max-w-full items-center gap-1 rounded-md border border-sky-200/80 bg-sky-50 px-1.5 py-0.5 text-[10px] font-semibold text-sky-900">
                                                <Briefcase className="h-2.5 w-2.5 shrink-0 text-sky-600" aria-hidden="true" />
                                                <span className="truncate">{user.company.name}</span>
                                            </span>
                                        )}
                                        {(user?.branch || user?.has_global_branch_scope) && (
                                            <span className="inline-flex max-w-full items-center gap-1 rounded-md border border-zinc-200/80 bg-white px-1.5 py-0.5 text-[10px] font-semibold text-zinc-600">
                                                <Building2 className="h-2.5 w-2.5 shrink-0 text-zinc-400" aria-hidden="true" />
                                                <span className="truncate">
                                                    {user?.branch
                                                        ? user.branch.name
                                                        : user?.has_global_company_scope
                                                          ? 'Server Global'
                                                          : 'All Branches'}
                                                </span>
                                            </span>
                                        )}
                                    </div>
                                </div>
                            </Link>
                            <button
                                type="button"
                                onClick={handleLogout}
                                className="flex min-h-[36px] w-full items-center justify-center gap-2 rounded-xl border border-zinc-200 bg-white px-3 text-xs font-medium text-zinc-600 transition hover:border-rose-200 hover:bg-rose-50 hover:text-rose-700"
                            >
                                <LogOut className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Sign Out</span>
                            </button>
                        </>
                    )}
                </div>
            </aside>

            {/* Floating Fixed Tooltip for Collapsed Sidebar (never clipped by nav overflow) */}
            {tooltip && (
                <div
                    role="tooltip"
                    style={{ top: `${tooltip.top}px`, left: `${tooltip.left}px` }}
                    className="pointer-events-none fixed z-50 -translate-y-1/2 rounded-lg bg-zinc-950 px-2.5 py-1.5 text-xs font-semibold text-white shadow-lg ring-1 ring-white/10"
                >
                    <span
                        aria-hidden="true"
                        className="absolute top-1/2 -left-1 h-2 w-2 -translate-y-1/2 rotate-45 bg-zinc-950"
                    />
                    <div className="flex items-center gap-2 whitespace-nowrap">
                        <span>{tooltip.label}</span>
                        {tooltip.badge && (
                            <span className="rounded-full bg-white/20 px-1.5 py-0.5 text-[10px] font-bold">
                                {tooltip.badge}
                            </span>
                        )}
                    </div>
                    {tooltip.sublabel && (
                        <p className="mt-0.5 whitespace-nowrap text-[10px] font-normal text-zinc-300">
                            {tooltip.sublabel}
                        </p>
                    )}
                </div>
            )}

            {/* Mobile Header + Drawer */}
            <div className="sticky top-0 z-30 flex items-center justify-between border-b border-zinc-200/80 bg-white/95 px-4 py-3 backdrop-blur-md lg:hidden">
                <Link href="/dashboard" className="min-w-0 transition hover:opacity-90" aria-label={brandName}>
                    <BrandLogo name={brandName} size="sm" />
                </Link>
                <button
                    type="button"
                    onClick={() => setMobileNavOpen((o) => !o)}
                    aria-label={mobileNavOpen ? 'Close navigation menu' : 'Open navigation menu'}
                    aria-expanded={mobileNavOpen}
                    className="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-zinc-200 bg-white text-zinc-700"
                >
                    {mobileNavOpen ? <X className="h-4.5 w-4.5" /> : <Menu className="h-4.5 w-4.5" />}
                </button>
            </div>

            {mobileNavOpen && (
                <div className="fixed inset-0 z-40 flex lg:hidden">
                    <div className="flex w-72 max-w-[85vw] flex-col border-r border-zinc-200 bg-white shadow-2xl">
                        <div className="flex items-center justify-between border-b border-zinc-100 px-4.5 py-3.5">
                            <BrandLogo
                                name={brandName}
                                size="sm"
                                subtitle={user?.company ? `${user.company.name} • ${user.company.code}` : orgSubtitle}
                            />
                            <button
                                type="button"
                                onClick={() => setMobileNavOpen(false)}
                                aria-label="Close navigation"
                                className="rounded-lg p-1.5 text-zinc-400 hover:bg-zinc-100 hover:text-zinc-900"
                            >
                                <X className="h-5 w-5" />
                            </button>
                        </div>
                        {renderWorkspaceSwitcher('mobile')}
                        {renderNavLinks(() => setMobileNavOpen(false))}
                        <div className="border-t border-zinc-100 p-4">
                            <button
                                type="button"
                                onClick={handleLogout}
                                className="flex min-h-[40px] w-full items-center justify-center gap-2 rounded-xl border border-zinc-200 bg-white text-xs font-semibold text-zinc-700 hover:bg-rose-50 hover:text-rose-700"
                            >
                                <LogOut className="h-4 w-4" aria-hidden="true" />
                                <span>Sign Out</span>
                            </button>
                        </div>
                    </div>
                    <button
                        type="button"
                        aria-label="Close navigation overlay"
                        className="flex-1 bg-zinc-950/35 backdrop-blur-[1px]"
                        onClick={() => setMobileNavOpen(false)}
                    />
                </div>
            )}

            {/* Main Workspace */}
            <div className="flex min-w-0 flex-1 flex-col">
                <header className="sticky top-0 z-20 hidden border-b border-zinc-200/70 bg-white/85 px-8 py-4 backdrop-blur-md lg:block">
                    <div className="mx-auto flex max-w-7xl flex-nowrap items-center justify-between gap-6">
                        <div className="min-w-0 flex-1">
                            <h1 className="truncate text-xl font-semibold tracking-tight text-zinc-950">{title}</h1>
                            {subtitle && <p className="mt-0.5 truncate text-xs text-zinc-500">{subtitle}</p>}
                        </div>
                        {actions && (
                            <div className="flex shrink-0 items-center justify-end gap-2">
                                {actions}
                            </div>
                        )}
                    </div>
                </header>

                {/* Mobile Page Title */}
                <div className="border-b border-zinc-200/70 bg-white px-4 py-4 lg:hidden">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="min-w-0 flex-1">
                            <h1 className="wrap-anywhere text-lg font-semibold tracking-tight text-zinc-950">{title}</h1>
                            {subtitle && <p className="mt-0.5 wrap-anywhere text-xs text-zinc-500">{subtitle}</p>}
                        </div>
                        {actions && <div className="flex w-full min-w-0 flex-wrap items-center gap-2">{actions}</div>}
                    </div>
                </div>

                <main className="mx-auto w-full max-w-7xl flex-1 space-y-6 px-4 py-6 sm:px-8">
                    {/* Active / Scheduled Maintenance Notice Banner */}
                    {user?.is_super_admin && (maintenance?.is_active || maintenance?.is_scheduled) && (
                        <div
                            role="status"
                            className={`flex flex-wrap items-center justify-between gap-3 rounded-xl border px-4 py-3 text-xs ${
                                maintenance.is_active
                                    ? 'border-amber-300 bg-amber-50 text-amber-950'
                                    : 'border-sky-200 bg-sky-50 text-sky-950'
                            }`}
                        >
                            <div className="flex items-center gap-2.5">
                                <AlertTriangle
                                    className={`h-4 w-4 shrink-0 ${maintenance.is_active ? 'text-amber-600' : 'text-sky-600'}`}
                                    aria-hidden="true"
                                />
                                <span>
                                    {maintenance.is_active ? (
                                        <>
                                            <strong>Maintenance Mode is ACTIVE:</strong> Visitors receive an HTTP 503 countdown page
                                            {maintenance.ends_at_formatted ? ` until ${maintenance.ends_at_formatted}` : ''}.
                                        </>
                                    ) : (
                                        <>
                                            <strong>Scheduled Maintenance Upcoming:</strong>{' '}
                                            {maintenance.starts_at_formatted} &rarr; {maintenance.ends_at_formatted}.
                                        </>
                                    )}
                                </span>
                            </div>
                            <Link
                                href="/settings"
                                className="inline-flex items-center gap-1 rounded-lg border border-current/20 bg-white/80 px-2.5 py-1 font-semibold hover:bg-white"
                            >
                                <span>Manage Maintenance</span>
                                <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
                            </Link>
                        </div>
                    )}

                    {/* Flash Messages */}
                    {flash?.success && (
                        <div role="status" className="flex items-start gap-3 rounded-xl border border-emerald-200/80 bg-emerald-50/90 px-4 py-3 text-sm text-emerald-900">
                            <CheckCircle2 className="mt-0.5 h-4.5 w-4.5 shrink-0 text-emerald-600" aria-hidden="true" />
                            <span>{flash.success}</span>
                        </div>
                    )}
                    {flash?.warning && (
                        <div role="status" className="flex items-start gap-3 rounded-xl border border-amber-200/80 bg-amber-50/90 px-4 py-3 text-sm text-amber-900">
                            <AlertTriangle className="mt-0.5 h-4.5 w-4.5 shrink-0 text-amber-600" aria-hidden="true" />
                            <span>{flash.warning}</span>
                        </div>
                    )}
                    {flash?.error && (
                        <div role="alert" className="flex items-start gap-3 rounded-xl border border-rose-200/80 bg-rose-50/90 px-4 py-3 text-sm text-rose-900">
                            <AlertTriangle className="mt-0.5 h-4.5 w-4.5 shrink-0 text-rose-600" aria-hidden="true" />
                            <span>{flash.error}</span>
                        </div>
                    )}

                    {/* Pending Multi-Company / Multi-Branch Workspace Invitations (Way B) */}
                    {pendingWorkspaceInvitations.length > 0 && (
                        <section
                            aria-label="Pending workspace invitations"
                            className="space-y-2.5 rounded-2xl border border-indigo-200 bg-indigo-50/80 p-4"
                        >
                            <div className="flex items-center gap-2 text-xs font-semibold text-indigo-950">
                                <Mail className="h-4 w-4 text-indigo-600" aria-hidden="true" />
                                <span>
                                    You have {pendingWorkspaceInvitations.length} pending workspace invitation(s)
                                </span>
                            </div>
                            <div className="space-y-2">
                                {pendingWorkspaceInvitations.map((inv) => (
                                    <div
                                        key={inv.id}
                                        className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-indigo-200/80 bg-white px-4 py-3 text-xs"
                                    >
                                        <div className="min-w-0 flex-1 space-y-0.5">
                                            <p className="font-semibold text-zinc-950">
                                                {inv.company_name}
                                                {inv.branch_name ? ` — ${inv.branch_name}` : ' (All Branches)'}
                                                <span className="ml-2 rounded-full bg-indigo-50 px-2 py-0.5 text-[10px] font-semibold text-indigo-800">
                                                    {inv.role_label}
                                                </span>
                                            </p>
                                            <p className="text-zinc-500">
                                                Invited by <strong className="font-medium text-zinc-700">{inv.inviter_name}</strong>
                                                {inv.note ? ` • "${inv.note}"` : ''}
                                            </p>
                                        </div>
                                        <div className="flex shrink-0 items-center gap-2">
                                            <button
                                                type="button"
                                                onClick={() => router.post(`/workspace-invitations/${inv.id}/decline`, {}, { preserveScroll: true })}
                                                className="min-h-[34px] rounded-lg border border-zinc-200 bg-white px-3 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                                            >
                                                Decline
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => router.post(`/workspace-invitations/${inv.id}/accept`, {}, { preserveScroll: true })}
                                                className="inline-flex min-h-[34px] items-center gap-1 rounded-lg bg-indigo-600 px-3.5 text-xs font-semibold text-white hover:bg-indigo-700"
                                            >
                                                <Check className="h-3.5 w-3.5" aria-hidden="true" />
                                                <span>Accept &amp; Link Account</span>
                                            </button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </section>
                    )}

                    {/* One-Time Generated WordPress Integration Credentials Banner */}
                    {flash?.credentials && (
                        <section
                            aria-label="Generated integration credentials"
                            className="rounded-2xl border border-sky-200 bg-sky-50/70 p-5"
                        >
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h2 className="text-sm font-semibold text-zinc-950">
                                        One-Time WordPress Integration Credentials — {flash.credentials.website_name}
                                    </h2>
                                    <p className="mt-0.5 text-xs text-zinc-600">
                                        Paste this code into the ShieldPass Connect plugin on the registered WordPress site.
                                    </p>
                                </div>
                                <a
                                    href="/wp-plugin/download"
                                    className="inline-flex min-h-[36px] items-center gap-1.5 rounded-xl bg-zinc-950 px-3.5 text-xs font-semibold text-white hover:bg-zinc-800"
                                >
                                    <Plug className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>Download WP Plugin (.zip)</span>
                                </a>
                            </div>

                            <div className="mt-4 grid gap-3 md:grid-cols-2">
                                {[
                                    ['Pairing Code', 'pairing_code', flash.credentials.pairing_code],
                                ].map(([label, key, val]) => (
                                    <div key={key} className="rounded-xl border border-sky-200/70 bg-white p-3">
                                        <div className="flex items-center justify-between">
                                            <span className="text-xs font-medium text-zinc-500">{label}</span>
                                            <button
                                                type="button"
                                                onClick={() => copyText(key, val)}
                                                className="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-semibold text-sky-700 hover:bg-sky-50"
                                            >
                                                {copiedField === key ? <Check className="h-3.5 w-3.5" /> : <Copy className="h-3.5 w-3.5" />}
                                                <span>{copiedField === key ? 'Copied' : 'Copy'}</span>
                                            </button>
                                        </div>
                                        <code className="mt-1 block break-all font-mono text-xs text-zinc-900">{val}</code>
                                    </div>
                                ))}
                            </div>
                        </section>
                    )}

                    {/* One-Time 2FA Recovery Codes Banner */}
                    {flash?.recovery_codes && (
                        <section
                            aria-label="Two-factor recovery codes"
                            className="rounded-2xl border border-amber-200 bg-amber-50/90 p-5"
                        >
                            <h2 className="text-sm font-semibold text-amber-950">Save Your Single-Use 2FA Recovery Codes</h2>
                            <p className="mt-0.5 text-xs text-amber-800">
                                Store these codes safely in a password manager. They are hashed in the database and cannot be viewed again.
                            </p>
                            <div className="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
                                {flash.recovery_codes.map((code) => (
                                    <code
                                        key={code}
                                        className="rounded-lg border border-amber-200 bg-white px-3 py-2 text-center font-mono text-xs font-bold text-zinc-900"
                                    >
                                        {code}
                                    </code>
                                ))}
                            </div>
                        </section>
                    )}

                    {children}
                </main>
            </div>
        </div>
    );
}
