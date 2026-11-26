import { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import {
    Activity,
    AlertTriangle,
    Check,
    CheckCircle2,
    Copy,
    FolderKanban,
    Globe,
    KeyRound,
    LayoutDashboard,
    LogOut,
    Menu,
    Plug,
    Settings,
    Shield,
    ShieldCheck,
    User as UserIcon,
    Users,
    X,
} from 'lucide-react';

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
    const { appName, auth, flash, alerts } = usePage().props;
    const user = auth?.user;
    const currentUrl = usePage().url;
    const [mobileNavOpen, setMobileNavOpen] = useState(false);
    const [copiedField, setCopiedField] = useState(null);

    const navItems = [
        { label: 'Dashboard', href: '/dashboard', icon: LayoutDashboard, show: true },
        { label: 'Client Websites', href: '/websites', icon: Globe, show: true },
        { label: 'Employee Management', href: '/employees', icon: Users, show: user?.can_manage_employees },
        { label: 'Project Management', href: '/projects', icon: FolderKanban, show: user?.can_manage_projects },
        { label: 'Website Permissions', href: '/permissions', icon: KeyRound, show: user?.can_manage_permissions },
        { label: 'Activity Logs', href: '/activity-logs', icon: Activity, show: true },
        {
            label: 'Security & Audit',
            href: '/security-audit',
            icon: Shield,
            show: user?.can_manage_security,
            badge: alerts?.pending_revocations > 0 ? alerts.pending_revocations : null,
        },
        { label: 'Integration Settings', href: '/integrations', icon: Plug, show: user?.can_manage_integrations },
        { label: 'My Profile', href: '/profile', icon: UserIcon, show: true },
        { label: 'System Settings', href: '/settings', icon: Settings, show: user?.can_manage_settings },
    ].filter((item) => item.show);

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

    const renderNavLinks = (onNavigate) => (
        <nav aria-label="Main navigation" className="flex-1 space-y-1 overflow-y-auto px-3 py-4">
            {navItems.map((item) => {
                const Icon = item.icon;
                const active = currentUrl === item.href || currentUrl.startsWith(`${item.href}/`) || currentUrl.startsWith(`${item.href}?`);
                return (
                    <Link
                        key={item.href}
                        href={item.href}
                        onClick={onNavigate}
                        aria-current={active ? 'page' : undefined}
                        className={`flex items-center justify-between rounded-xl px-3.5 py-2.5 text-sm font-medium transition ${
                            active
                                ? 'bg-sky-600 text-white shadow-sm'
                                : 'text-slate-300 hover:bg-slate-800 hover:text-white'
                        }`}
                    >
                        <span className="flex items-center gap-3">
                            <Icon className="h-4 w-4 shrink-0" aria-hidden="true" />
                            <span>{item.label}</span>
                        </span>
                        {item.badge && (
                            <span className="rounded-full bg-rose-500 px-2 py-0.5 text-[11px] font-bold text-white">
                                {item.badge}
                            </span>
                        )}
                    </Link>
                );
            })}
        </nav>
    );

    return (
        <div className="min-h-screen bg-slate-50 lg:flex">
            {/* Desktop Sidebar */}
            <aside className="hidden w-68 shrink-0 flex-col bg-slate-900 text-slate-100 lg:flex">
                <div className="flex items-center gap-3 border-b border-slate-800 px-5 py-5">
                    <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-sky-600 text-white shadow-sm">
                        <ShieldCheck className="h-6 w-6" aria-hidden="true" />
                    </div>
                    <div className="min-w-0">
                        <p className="truncate text-sm font-bold tracking-tight text-white">{appName}</p>
                        <p className="truncate text-xs text-slate-400">Access &amp; SSO Platform</p>
                    </div>
                </div>

                {renderNavLinks()}

                <div className="border-t border-slate-800 p-4">
                    <div className="mb-3 rounded-xl bg-slate-800/70 p-3">
                        <p className="truncate text-sm font-semibold text-white">{user?.name}</p>
                        <p className="truncate text-xs text-slate-400">{user?.email}</p>
                        <span className="mt-1.5 inline-block rounded-md bg-sky-500/20 px-2 py-0.5 text-[11px] font-semibold text-sky-300">
                            {user?.role_label}
                        </span>
                    </div>
                    <button
                        type="button"
                        onClick={handleLogout}
                        className="flex min-h-[40px] w-full items-center justify-center gap-2 rounded-xl border border-slate-700 bg-slate-800 px-3 text-xs font-semibold text-slate-200 transition hover:bg-rose-600 hover:border-rose-600 hover:text-white"
                    >
                        <LogOut className="h-4 w-4" aria-hidden="true" />
                        <span>Sign Out</span>
                    </button>
                </div>
            </aside>

            {/* Mobile Header + Drawer */}
            <div className="sticky top-0 z-30 flex items-center justify-between border-b border-slate-200 bg-slate-900 px-4 py-3 text-white lg:hidden">
                <div className="flex items-center gap-2.5">
                    <ShieldCheck className="h-6 w-6 text-sky-400" aria-hidden="true" />
                    <span className="text-sm font-bold">{appName}</span>
                </div>
                <button
                    type="button"
                    onClick={() => setMobileNavOpen((o) => !o)}
                    aria-label={mobileNavOpen ? 'Close navigation menu' : 'Open navigation menu'}
                    aria-expanded={mobileNavOpen}
                    className="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-slate-800 text-slate-200"
                >
                    {mobileNavOpen ? <X className="h-5 w-5" /> : <Menu className="h-5 w-5" />}
                </button>
            </div>

            {mobileNavOpen && (
                <div className="fixed inset-0 z-40 flex lg:hidden">
                    <div className="flex w-72 max-w-[85vw] flex-col bg-slate-900 text-white shadow-2xl">
                        <div className="flex items-center justify-between border-b border-slate-800 px-5 py-4">
                            <span className="font-bold">{appName}</span>
                            <button
                                type="button"
                                onClick={() => setMobileNavOpen(false)}
                                aria-label="Close navigation"
                                className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-800 hover:text-white"
                            >
                                <X className="h-5 w-5" />
                            </button>
                        </div>
                        {renderNavLinks(() => setMobileNavOpen(false))}
                        <div className="border-t border-slate-800 p-4">
                            <button
                                type="button"
                                onClick={handleLogout}
                                className="flex min-h-[42px] w-full items-center justify-center gap-2 rounded-xl bg-slate-800 text-sm font-semibold text-white hover:bg-rose-600"
                            >
                                <LogOut className="h-4 w-4" aria-hidden="true" />
                                <span>Sign Out</span>
                            </button>
                        </div>
                    </div>
                    <button
                        type="button"
                        aria-label="Close navigation overlay"
                        className="flex-1 bg-slate-950/60"
                        onClick={() => setMobileNavOpen(false)}
                    />
                </div>
            )}

            {/* Main Workspace */}
            <div className="flex min-w-0 flex-1 flex-col">
                <header className="border-b border-slate-200 bg-white px-4 py-5 sm:px-8">
                    <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4">
                        <div>
                            <h1 className="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">{title}</h1>
                            {subtitle && <p className="mt-0.5 text-sm text-slate-500">{subtitle}</p>}
                        </div>
                        {actions && <div className="flex flex-wrap items-center gap-2.5">{actions}</div>}
                    </div>
                </header>

                <main className="mx-auto w-full max-w-7xl flex-1 space-y-6 px-4 py-6 sm:px-8">
                    {/* Flash Messages */}
                    {flash?.success && (
                        <div role="status" className="flex items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3.5 text-sm text-emerald-900">
                            <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0 text-emerald-600" aria-hidden="true" />
                            <span>{flash.success}</span>
                        </div>
                    )}
                    {flash?.warning && (
                        <div role="status" className="flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3.5 text-sm text-amber-900">
                            <AlertTriangle className="mt-0.5 h-5 w-5 shrink-0 text-amber-600" aria-hidden="true" />
                            <span>{flash.warning}</span>
                        </div>
                    )}
                    {flash?.error && (
                        <div role="alert" className="flex items-start gap-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3.5 text-sm text-rose-900">
                            <AlertTriangle className="mt-0.5 h-5 w-5 shrink-0 text-rose-600" aria-hidden="true" />
                            <span>{flash.error}</span>
                        </div>
                    )}

                    {/* One-Time Generated WordPress Integration Credentials Banner */}
                    {flash?.credentials && (
                        <section
                            aria-label="Generated integration credentials"
                            className="rounded-2xl border-2 border-sky-300 bg-sky-50/90 p-5 shadow-xs"
                        >
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h2 className="text-base font-bold text-slate-900">
                                        One-Time WordPress Integration Credentials — {flash.credentials.website_name}
                                    </h2>
                                    <p className="mt-0.5 text-xs text-slate-600">
                                        Copy these values into WordPress Admin &rarr; Settings &rarr; Techvizo/RMB Connect now. The Site Secret is encrypted in OneAccess and will not be displayed again.
                                    </p>
                                </div>
                                <a
                                    href="/integrations/plugin/download"
                                    className="inline-flex min-h-[38px] items-center gap-1.5 rounded-lg bg-slate-900 px-3.5 text-xs font-semibold text-white hover:bg-sky-700"
                                >
                                    <Plug className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>Download WP Plugin (.zip)</span>
                                </a>
                            </div>

                            <div className="mt-4 grid gap-3 md:grid-cols-2">
                                {[
                                    ['Platform URL', 'platform_url', flash.credentials.platform_url],
                                    ['Site Key', 'site_key', flash.credentials.site_key],
                                    ['One-Time Pairing Token (Quick Setup)', 'pairing_token', flash.credentials.pairing_token],
                                    ['Site Secret (Manual Setup)', 'site_secret', flash.credentials.site_secret],
                                ].map(([label, key, val]) => (
                                    <div key={key} className="rounded-xl border border-sky-200 bg-white p-3">
                                        <div className="flex items-center justify-between">
                                            <span className="text-xs font-semibold text-slate-500">{label}</span>
                                            <button
                                                type="button"
                                                onClick={() => copyText(key, val)}
                                                className="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-semibold text-sky-700 hover:bg-sky-50"
                                            >
                                                {copiedField === key ? <Check className="h-3.5 w-3.5" /> : <Copy className="h-3.5 w-3.5" />}
                                                <span>{copiedField === key ? 'Copied' : 'Copy'}</span>
                                            </button>
                                        </div>
                                        <code className="mt-1 block break-all font-mono text-xs text-slate-900">{val}</code>
                                    </div>
                                ))}
                            </div>
                        </section>
                    )}

                    {/* One-Time 2FA Recovery Codes Banner */}
                    {flash?.recovery_codes && (
                        <section
                            aria-label="Two-factor recovery codes"
                            className="rounded-2xl border-2 border-amber-300 bg-amber-50 p-5"
                        >
                            <h2 className="text-base font-bold text-amber-950">Save Your Single-Use 2FA Recovery Codes</h2>
                            <p className="mt-0.5 text-xs text-amber-800">
                                Store these codes safely in a password manager. They are hashed in the database and cannot be viewed again.
                            </p>
                            <div className="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
                                {flash.recovery_codes.map((code) => (
                                    <code
                                        key={code}
                                        className="rounded-lg border border-amber-200 bg-white px-3 py-2 text-center font-mono text-xs font-bold text-slate-900"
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
