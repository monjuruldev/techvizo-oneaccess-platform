import { useEffect, useState } from 'react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    Activity,
    ArrowRight,
    Building2,
    CheckCircle2,
    Clock,
    ExternalLink,
    FileSpreadsheet,
    Globe,
    KeyRound,
    Layers,
    Lock,
    Menu,
    RefreshCw,
    Server,
    Shield,
    ShieldAlert,
    ShieldCheck,
    UserCheck,
    UserX,
    X,
    Zap,
} from 'lucide-react';
import BrandLogo, { BrandMark } from '@/Components/BrandLogo';
import CountryRegionFields from '@/Components/CountryRegionFields';
import ModalDialog from '@/Components/ModalDialog';
import PasswordInput from '@/Components/PasswordInput';

const NAV_LINKS = [
    { label: 'Features', href: '#features' },
    { label: 'WP Shield', href: '#wp-shield' },
    { label: 'How It Works', href: '#how-it-works' },
    { label: 'FAQ', href: '#faq' },
];

const PREVIEW_SITES = [
    {
        name: 'Acme Storefront',
        domain: 'shop.acmecorp.com',
        env: 'Production',
        envCls: 'border-emerald-500/30 bg-emerald-500/15 text-emerald-300',
        wp: 'WP 6.8 • Woo',
        shield: 'WP Shield Active',
        cpanel: true,
    },
    {
        name: 'Acme Shopify Plus',
        domain: 'acme-brand.myshopify.com',
        env: 'Production',
        envCls: 'border-emerald-500/30 bg-emerald-500/15 text-emerald-300',
        wp: 'Shopify Plus • API',
        shield: 'Multipass SSO',
        cpanel: false,
    },
    {
        name: 'Northstar SaaS Portal',
        domain: 'portal.northstar.agency',
        env: 'Production',
        envCls: 'border-emerald-500/30 bg-emerald-500/15 text-emerald-300',
        wp: 'Laravel 12',
        shield: 'HMAC SSO Active',
        cpanel: true,
    },
    {
        name: 'Enterprise B2B Store',
        domain: 'b2b.acmecorp.com',
        env: 'Staging',
        envCls: 'border-amber-500/30 bg-amber-500/15 text-amber-300',
        wp: 'Adobe Commerce 2.4',
        shield: 'Module SSO',
        cpanel: false,
    },
];

const FEATURES = [
    {
        icon: Zap,
        accent: 'bg-sky-50 text-sky-700',
        title: '1-Click Multi-Platform SSO',
        body: 'Launch WordPress, WooCommerce, Shopify (Admin API & Plus Multipass), Laravel, and Magento / Adobe Commerce with passwordless, audited sessions.',
    },
    {
        icon: Server,
        accent: 'bg-orange-50 text-orange-700',
        title: 'Direct cPanel & WHM Launch',
        body: 'Connect WHM API 1-click sessions, AES-256 encrypted auto-login credentials, or quick hosting portal links alongside every website.',
    },
    {
        icon: Layers,
        accent: 'bg-indigo-50 text-indigo-700',
        title: 'Multi-Tenant Company Isolation',
        body: 'Clean Company → Branch → Project → Role hierarchy ensures every agency or enterprise team accesses only its assigned sites.',
    },
    {
        icon: UserX,
        accent: 'bg-rose-50 text-rose-700',
        title: 'Instant Offboarding & Session Kill',
        body: 'Deactivate an employee or revoke access once — ShieldPass automatically terminates active WordPress sessions across all connected sites.',
    },
    {
        icon: FileSpreadsheet,
        accent: 'bg-emerald-50 text-emerald-700',
        title: 'Bulk CSV Onboarding & Preflight',
        body: 'Import companies, branches, teams, projects, websites, and role matrices in bulk with live preflight checks and demo CSV templates.',
    },
    {
        icon: Activity,
        accent: 'bg-zinc-100 text-zinc-800',
        title: 'Unified Live Audit Timeline',
        body: 'Stream central logins, WordPress plugin edits, role updates, and security alerts into one searchable ledger with automated log retention.',
    },
];

const WP_SHIELD_CONTROLS = [
    {
        icon: ShieldAlert,
        title: 'Direct wp-login.php Blocker',
        body: 'Blocks brute-force and direct WordPress login attempts with a customizable ShieldPass portal notice while keeping SSO & emergency bypass intact.',
    },
    {
        icon: RefreshCw,
        title: 'Scheduled Password Rotation',
        body: 'Automatically rotates WordPress user passwords on your schedule (1 hr up to 6 months or custom intervals) and stores encrypted vaults centrally.',
    },
    {
        icon: Clock,
        title: 'Ephemeral Single-Use Sessions',
        body: 'Every 1-click SSO session can auto-expire after a configured TTL and rotate credentials immediately upon logout.',
    },
    {
        icon: Lock,
        title: 'WordPress User Management Lock',
        body: 'Prevents unauthorized user creation, promotion, editing, or deletion inside WP Admin and REST API while connected to ShieldPass.',
    },
];

const WORKFLOW_STEPS = [
    {
        step: '01',
        title: 'Register or Sign In',
        body: 'Request a dedicated company workspace from this portal (approved by a platform administrator) or sign in to your existing account.',
    },
    {
        step: '02',
        title: 'Connect WordPress in 10 Seconds',
        body: 'Install ShieldPass Connect on any WordPress site and paste your Company or Branch API Auto-Connect Key — zero manual config.',
    },
    {
        step: '03',
        title: 'Launch Audited Sessions',
        body: 'Assign least-privilege roles per project or site, enforce WP Shield protections, and launch WordPress & cPanel in one click.',
    },
];

const FAQS = [
    {
        q: 'How does company registration and approval work?',
        a: 'Click "Register Company" to submit your organization details and Master Admin account. Platform Super Admins and Server Admins review pending registrations, approve or reject them with optional notes, and activate your isolated company workspace automatically.',
    },
    {
        q: 'Do employees ever see WordPress or cPanel passwords?',
        a: 'No. WordPress logins use single-use HMAC-SHA256 signed handoff tokens that expire within seconds. cPanel credentials and WHM tokens are encrypted at rest with AES-256 and launched directly through a secure server-side handoff.',
    },
    {
        q: 'How do we connect client WordPress sites to ShieldPass?',
        a: 'Once your company is active, download the ShieldPass Connect WordPress plugin from your dashboard, activate it on the client site, and paste your Company or Branch API Key for one-click verified pairing.',
    },
    {
        q: 'Can we enforce Two-Factor Authentication (2FA) across our team?',
        a: 'Yes. ShieldPass supports both Authenticator App (TOTP) and Email OTP two-factor verification with backup recovery codes and configurable admin enforcement policies.',
    },
];

export default function HomeIndex({
    platformName = 'ShieldPass',
    pluginVersion = '1.3.0',
    initialModal = null,
    isAuthenticated = false,
}) {
    const { flash, auth, errors: pageErrors = {} } = usePage().props;
    const brandName = platformName || 'ShieldPass';
    const user = auth?.user || null;
    const signedIn = Boolean(isAuthenticated || user);

    const [loginOpen, setLoginOpen] = useState(initialModal === 'login');
    const [registerOpen, setRegisterOpen] = useState(initialModal === 'register');
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
    const [previewFilter, setPreviewFilter] = useState('All');
    const [registrationSuccessMsg, setRegistrationSuccessMsg] = useState(flash?.registration_submitted || null);

    const loginForm = useForm({
        email: '',
        password: '',
        remember: false,
    });

    const registerForm = useForm({
        company_name: '',
        company_code: '',
        contact_email: '',
        website_url: '',
        country: '',
        region: '',
        location: '',
        admin_name: '',
        admin_email: '',
        admin_password: '',
        admin_password_confirmation: '',
        notes: '',
        website_confirm: '',
    });

    // Keep registration success message synced with Inertia flash responses
    useEffect(() => {
        if (flash?.registration_submitted) {
            setRegistrationSuccessMsg(flash.registration_submitted);
            setRegisterOpen(true);
            setLoginOpen(false);
        }
    }, [flash?.registration_submitted]);

    // If a validation error comes back from a direct POST /login or /register-company, keep the corresponding popup open
    useEffect(() => {
        if (pageErrors?.email || pageErrors?.password) {
            setLoginOpen(true);
            setRegisterOpen(false);
        } else if (
            pageErrors?.company_name ||
            pageErrors?.company_code ||
            pageErrors?.contact_email ||
            pageErrors?.admin_name ||
            pageErrors?.admin_email ||
            pageErrors?.admin_password
        ) {
            setRegisterOpen(true);
            setLoginOpen(false);
        }
    }, [pageErrors]);

    const openLoginModal = () => {
        setMobileMenuOpen(false);
        setRegisterOpen(false);
        loginForm.clearErrors();
        setLoginOpen(true);
    };

    const openRegisterModal = () => {
        setMobileMenuOpen(false);
        setLoginOpen(false);
        setRegistrationSuccessMsg(null);
        registerForm.clearErrors();
        setRegisterOpen(true);
    };

    const handleLoginSubmit = (e) => {
        e.preventDefault();
        loginForm.post('/login', {
            preserveScroll: true,
        });
    };

    const handleRegisterSubmit = (e) => {
        e.preventDefault();
        registerForm.post('/register-company', {
            preserveScroll: true,
            onSuccess: () => {
                registerForm.reset();
            },
        });
    };

    const filteredPreviewSites =
        previewFilter === 'All'
            ? PREVIEW_SITES
            : PREVIEW_SITES.filter((site) => site.env === previewFilter);

    return (
        <div className="min-h-screen bg-white text-zinc-950 selection:bg-sky-600 selection:text-white">
            <Head title={`${brandName} — Passwordless WordPress, WooCommerce & cPanel SSO`} />

            {/* Accessible Semantic Navbar (modern-web-guidance: navbar) */}
            <header className="sticky top-0 z-30 border-b border-zinc-200/80 bg-white/92 backdrop-blur-md">
                <div className="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3.5 sm:px-6 lg:px-8">
                    <Link
                        href="/"
                        aria-current="page"
                        aria-label={`${brandName} Home`}
                        className="shrink-0 transition hover:opacity-90"
                    >
                        <BrandLogo name={brandName} size="md" />
                    </Link>

                    <nav aria-label="Primary" className="hidden items-center gap-1 md:flex">
                        <ul className="flex items-center gap-1">
                            {NAV_LINKS.map((item) => (
                                <li key={item.href}>
                                    <a
                                        href={item.href}
                                        className="inline-flex min-h-[38px] items-center rounded-lg px-3.5 text-sm font-medium text-zinc-600 transition hover:bg-zinc-100 hover:text-zinc-950"
                                    >
                                        {item.label}
                                    </a>
                                </li>
                            ))}
                        </ul>
                    </nav>

                    <div className="hidden items-center gap-2.5 md:flex">
                        {signedIn ? (
                            <Link
                                href="/dashboard"
                                className="inline-flex min-h-[40px] items-center gap-2 rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white shadow-xs transition hover:bg-zinc-800"
                            >
                                <span>Open Dashboard</span>
                                <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
                            </Link>
                        ) : (
                            <>
                                <button
                                    type="button"
                                    onClick={openRegisterModal}
                                    className="inline-flex min-h-[40px] items-center gap-1.5 rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-800 transition hover:border-zinc-300 hover:bg-zinc-50 hover:text-zinc-950"
                                >
                                    <Building2 className="h-3.5 w-3.5 text-sky-600" aria-hidden="true" />
                                    <span>Register Company</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={openLoginModal}
                                    className="inline-flex min-h-[40px] items-center gap-2 rounded-xl bg-zinc-950 px-4.5 text-xs font-semibold text-white shadow-xs transition hover:bg-zinc-800"
                                >
                                    <span>Sign In</span>
                                    <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
                                </button>
                            </>
                        )}
                    </div>

                    <div className="flex items-center gap-2 md:hidden">
                        {signedIn ? (
                            <Link
                                href="/dashboard"
                                className="inline-flex min-h-[36px] items-center gap-1.5 rounded-xl bg-zinc-950 px-3 text-xs font-semibold text-white"
                            >
                                <span>Dashboard</span>
                                <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
                            </Link>
                        ) : (
                            <button
                                type="button"
                                onClick={openLoginModal}
                                className="inline-flex min-h-[36px] items-center rounded-xl bg-zinc-950 px-3.5 text-xs font-semibold text-white"
                            >
                                Sign In
                            </button>
                        )}
                        <button
                            type="button"
                            onClick={() => setMobileMenuOpen((v) => !v)}
                            aria-expanded={mobileMenuOpen}
                            aria-controls="home-mobile-menu"
                            aria-label={mobileMenuOpen ? 'Close navigation menu' : 'Open navigation menu'}
                            className="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-zinc-200 bg-white text-zinc-700 hover:bg-zinc-50"
                        >
                            {mobileMenuOpen ? <X className="h-4.5 w-4.5" aria-hidden="true" /> : <Menu className="h-4.5 w-4.5" aria-hidden="true" />}
                        </button>
                    </div>
                </div>

                {/* Responsive Mobile Navigation Disclosure */}
                {mobileMenuOpen && (
                    <div id="home-mobile-menu" className="border-t border-zinc-200/80 bg-white px-4 py-4 md:hidden">
                        <ul className="space-y-1">
                            {NAV_LINKS.map((item) => (
                                <li key={item.href}>
                                    <a
                                        href={item.href}
                                        onClick={() => setMobileMenuOpen(false)}
                                        className="block rounded-xl px-3 py-2.5 text-sm font-medium text-zinc-700 hover:bg-zinc-100 hover:text-zinc-950"
                                    >
                                        {item.label}
                                    </a>
                                </li>
                            ))}
                        </ul>
                        {!signedIn && (
                            <div className="mt-3 grid grid-cols-2 gap-2 border-t border-zinc-100 pt-3">
                                <button
                                    type="button"
                                    onClick={openRegisterModal}
                                    className="inline-flex min-h-[40px] items-center justify-center gap-1.5 rounded-xl border border-zinc-200 bg-white px-3 text-xs font-semibold text-zinc-800"
                                >
                                    <Building2 className="h-3.5 w-3.5 text-sky-600" aria-hidden="true" />
                                    <span>Register Company</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={openLoginModal}
                                    className="inline-flex min-h-[40px] items-center justify-center gap-1.5 rounded-xl bg-zinc-950 px-3 text-xs font-semibold text-white"
                                >
                                    <span>Sign In</span>
                                    <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
                                </button>
                            </div>
                        )}
                    </div>
                )}
            </header>

            <main>
                {/* Hero Section */}
                <section className="relative overflow-hidden border-b border-zinc-200/80 bg-gradient-to-b from-slate-50/90 via-white to-white">
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute inset-0 opacity-[0.45]"
                        style={{
                            backgroundImage:
                                'radial-gradient(circle at 80% 10%, rgba(14, 165, 233, 0.14), transparent 40%), radial-gradient(circle at 12% 30%, rgba(15, 23, 42, 0.05), transparent 36%)',
                        }}
                    />

                    <div className="relative mx-auto grid max-w-7xl items-center gap-12 px-4 py-16 sm:px-6 sm:py-20 lg:grid-cols-12 lg:gap-10 lg:px-8 lg:py-24">
                        <div className="space-y-6 lg:col-span-6">
                            <div className="inline-flex items-center gap-2 rounded-full border border-sky-200 bg-sky-50/90 px-3.5 py-1.5 text-xs font-semibold text-sky-900">
                                <span className="h-2 w-2 rounded-full bg-sky-500" aria-hidden="true" />
                                <span>{brandName} Connect v{pluginVersion} • Zero-Password SSO Control Plane</span>
                            </div>

                            <h1 className="text-4xl font-extrabold tracking-tight text-zinc-950 sm:text-5xl lg:text-[3.25rem] lg:leading-[1.08]">
                                One-click access to every client site.{' '}
                                <span className="text-sky-600">Zero shared passwords.</span>
                            </h1>

                            <p className="max-w-xl text-base leading-relaxed text-zinc-600 sm:text-lg">
                                Manage WordPress, WooCommerce, and cPanel access for agencies and multi-branch teams from one audited security gateway — with automated WP Shield lockdown and instant employee offboarding.
                            </p>

                            <div className="flex flex-wrap items-center gap-3 pt-1">
                                {signedIn ? (
                                    <Link
                                        href="/dashboard"
                                        className="inline-flex min-h-[48px] items-center gap-2 rounded-xl bg-zinc-950 px-6 text-sm font-semibold text-white shadow-sm transition hover:bg-zinc-800"
                                    >
                                        <span>Open Dashboard</span>
                                        <ArrowRight className="h-4 w-4" aria-hidden="true" />
                                    </Link>
                                ) : (
                                    <>
                                        <button
                                            type="button"
                                            onClick={openLoginModal}
                                            className="inline-flex min-h-[48px] items-center gap-2 rounded-xl bg-zinc-950 px-6 text-sm font-semibold text-white shadow-sm transition hover:bg-zinc-800"
                                        >
                                            <span>Sign In to Portal</span>
                                            <ArrowRight className="h-4 w-4" aria-hidden="true" />
                                        </button>
                                        <button
                                            type="button"
                                            onClick={openRegisterModal}
                                            className="inline-flex min-h-[48px] items-center gap-2 rounded-xl border border-zinc-300 bg-white px-5 text-sm font-semibold text-zinc-900 shadow-2xs transition hover:border-sky-300 hover:bg-sky-50/50 hover:text-sky-900"
                                        >
                                            <Building2 className="h-4 w-4 text-sky-600" aria-hidden="true" />
                                            <span>Register Your Company</span>
                                        </button>
                                    </>
                                )}
                            </div>

                            <div className="grid grid-cols-2 gap-3 border-t border-zinc-200/80 pt-6 sm:grid-cols-4">
                                {[
                                    { label: 'HMAC-SHA256', sub: 'Signed SSO' },
                                    { label: 'AES-256', sub: 'Encrypted Vault' },
                                    { label: 'TOTP + Email', sub: 'Native 2FA' },
                                    { label: '1-Click Kill', sub: 'Session Revoke' },
                                ].map((stat) => (
                                    <div key={stat.label}>
                                        <p className="text-xs font-bold tracking-tight text-zinc-950">{stat.label}</p>
                                        <p className="text-[11px] text-zinc-500">{stat.sub}</p>
                                    </div>
                                ))}
                            </div>
                        </div>

                        {/* Interactive Control Plane Preview Showcase */}
                        <div className="lg:col-span-6">
                            <div className="relative overflow-hidden rounded-3xl border border-zinc-800 bg-zinc-950 p-5 text-white shadow-2xl sm:p-6">
                                <div
                                    aria-hidden="true"
                                    className="pointer-events-none absolute -top-20 -right-20 h-64 w-64 rounded-full bg-sky-500/20 blur-3xl"
                                />

                                <div className="relative flex flex-wrap items-center justify-between gap-3 border-b border-white/10 pb-4">
                                    <BrandLogo name={brandName} size="sm" dark />
                                    <div className="flex items-center gap-1 rounded-xl border border-white/10 bg-white/5 p-1">
                                        {['All', 'Production', 'Staging'].map((env) => (
                                            <button
                                                key={env}
                                                type="button"
                                                onClick={() => setPreviewFilter(env)}
                                                className={`rounded-lg px-2.5 py-1 text-[11px] font-semibold transition ${
                                                    previewFilter === env
                                                        ? 'bg-sky-500 text-white shadow-xs'
                                                        : 'text-zinc-400 hover:text-white'
                                                }`}
                                            >
                                                {env}
                                            </button>
                                        ))}
                                    </div>
                                </div>

                                <div className="relative mt-4 space-y-2.5">
                                    {filteredPreviewSites.map((site) => (
                                        <div
                                            key={site.domain}
                                            className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-white/10 bg-white/[0.04] px-4 py-3 transition hover:border-sky-500/40 hover:bg-white/[0.07]"
                                        >
                                            <div className="min-w-0">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <p className="text-sm font-semibold text-white">{site.name}</p>
                                                    <span className={`inline-flex rounded-full border px-2 py-0.5 text-[10px] font-semibold ${site.envCls}`}>
                                                        {site.env}
                                                    </span>
                                                </div>
                                                <p className="mt-0.5 flex flex-wrap items-center gap-2 text-[11px] text-zinc-400">
                                                    <span className="font-mono">{site.domain}</span>
                                                    <span>•</span>
                                                    <span>{site.wp}</span>
                                                    <span>•</span>
                                                    <span className="text-sky-400">{site.shield}</span>
                                                </p>
                                            </div>
                                            <div className="flex items-center gap-1.5">
                                                {site.cpanel && (
                                                    <span className="inline-flex items-center gap-1 rounded-lg border border-orange-500/30 bg-orange-500/15 px-2.5 py-1.5 text-[11px] font-semibold text-orange-300">
                                                        cPanel
                                                    </span>
                                                )}
                                                <button
                                                    type="button"
                                                    onClick={signedIn ? undefined : openLoginModal}
                                                    className="inline-flex items-center gap-1.5 rounded-lg bg-sky-500 px-3 py-1.5 text-[11px] font-semibold text-white transition hover:bg-sky-400"
                                                >
                                                    <Zap className="h-3 w-3" aria-hidden="true" />
                                                    <span>WP Login</span>
                                                </button>
                                            </div>
                                        </div>
                                    ))}
                                </div>

                                <div className="relative mt-4 flex items-center justify-between gap-3 rounded-2xl border border-emerald-500/25 bg-emerald-500/10 px-4 py-3 text-xs">
                                    <div className="flex items-center gap-2.5 text-emerald-200">
                                        <ShieldCheck className="h-4 w-4 shrink-0 text-emerald-400" aria-hidden="true" />
                                        <span>
                                            <strong className="text-white">Live Audit Stream:</strong> Direct wp-login blocked • 0 shared passwords exposed
                                        </span>
                                    </div>
                                    <span className="shrink-0 rounded-full bg-emerald-500/20 px-2 py-0.5 text-[10px] font-bold text-emerald-300">
                                        VERIFIED
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                {/* Features Bento Grid */}
                <section id="features" className="mx-auto max-w-7xl px-4 py-20 sm:px-6 lg:px-8">
                    <div className="max-w-2xl">
                        <p className="text-xs font-bold tracking-[0.14em] text-sky-700 uppercase">Core Capabilities</p>
                        <h2 className="mt-2 text-3xl font-bold tracking-tight text-zinc-950 sm:text-4xl">
                            Built for agencies managing dozens or thousands of client sites
                        </h2>
                        <p className="mt-3 text-sm leading-relaxed text-zinc-600 sm:text-base">
                            Replace spreadsheets, shared password vaults, and risky admin accounts with one centralized control plane engineered for speed and compliance.
                        </p>
                    </div>

                    <div className="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        {FEATURES.map((item) => {
                            const Icon = item.icon;
                            return (
                                <article
                                    key={item.title}
                                    className="rounded-2xl border border-zinc-200/85 bg-white p-6 shadow-2xs transition hover:border-zinc-300 hover:shadow-md"
                                >
                                    <span className={`inline-flex h-10 w-10 items-center justify-center rounded-xl ${item.accent}`}>
                                        <Icon className="h-5 w-5" aria-hidden="true" />
                                    </span>
                                    <h3 className="mt-4 text-base font-semibold tracking-tight text-zinc-950">{item.title}</h3>
                                    <p className="mt-2 text-sm leading-relaxed text-zinc-600">{item.body}</p>
                                </article>
                            );
                        })}
                    </div>
                </section>

                {/* WP Shield Deep-Dive Section */}
                <section id="wp-shield" className="border-y border-zinc-800 bg-zinc-950 text-white">
                    <div className="mx-auto max-w-7xl px-4 py-20 sm:px-6 lg:px-8">
                        <div className="grid items-start gap-12 lg:grid-cols-12">
                            <div className="space-y-4 lg:col-span-5">
                                <span className="inline-flex items-center gap-2 rounded-full border border-sky-400/30 bg-sky-500/10 px-3 py-1 text-xs font-semibold text-sky-300">
                                    <Shield className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>WP Shield Active Protection</span>
                                </span>
                                <h2 className="text-3xl font-bold tracking-tight text-white sm:text-4xl">
                                    Enforce WordPress security policies directly from one dashboard
                                </h2>
                                <p className="text-sm leading-relaxed text-zinc-400 sm:text-base">
                                    Configure global defaults or per-company overrides. Every connected site running <strong className="text-white">{brandName} Connect</strong> syncs your WP Shield policies automatically.
                                </p>
                                <div className="pt-2">
                                    {signedIn ? (
                                        <Link
                                            href="/dashboard"
                                            className="inline-flex min-h-[44px] items-center gap-2 rounded-xl bg-sky-500 px-5 text-sm font-semibold text-white transition hover:bg-sky-400"
                                        >
                                            <span>Manage WP Shield</span>
                                            <ArrowRight className="h-4 w-4" aria-hidden="true" />
                                        </Link>
                                    ) : (
                                        <button
                                            type="button"
                                            onClick={openRegisterModal}
                                            className="inline-flex min-h-[44px] items-center gap-2 rounded-xl bg-sky-500 px-5 text-sm font-semibold text-white transition hover:bg-sky-400"
                                        >
                                            <span>Request Company Workspace</span>
                                            <ArrowRight className="h-4 w-4" aria-hidden="true" />
                                        </button>
                                    )}
                                </div>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2 lg:col-span-7">
                                {WP_SHIELD_CONTROLS.map((ctrl) => {
                                    const Icon = ctrl.icon;
                                    return (
                                        <div
                                            key={ctrl.title}
                                            className="rounded-2xl border border-white/10 bg-white/[0.04] p-5 transition hover:border-sky-500/40"
                                        >
                                            <span className="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-sky-500/15 text-sky-400">
                                                <Icon className="h-4.5 w-4.5" aria-hidden="true" />
                                            </span>
                                            <h3 className="mt-3.5 text-sm font-semibold text-white">{ctrl.title}</h3>
                                            <p className="mt-1.5 text-xs leading-relaxed text-zinc-400">{ctrl.body}</p>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>
                    </div>
                </section>

                {/* 3-Step Workflow */}
                <section id="how-it-works" className="mx-auto max-w-7xl px-4 py-20 sm:px-6 lg:px-8">
                    <div className="text-center">
                        <p className="text-xs font-bold tracking-[0.14em] text-sky-700 uppercase">How It Works</p>
                        <h2 className="mt-2 text-3xl font-bold tracking-tight text-zinc-950 sm:text-4xl">
                            From registration to 1-click site access in minutes
                        </h2>
                    </div>

                    <div className="mt-12 grid gap-6 md:grid-cols-3">
                        {WORKFLOW_STEPS.map((item) => (
                            <div
                                key={item.step}
                                className="relative rounded-2xl border border-zinc-200/85 bg-zinc-50/50 p-6"
                            >
                                <span className="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-zinc-950 font-mono text-sm font-bold text-sky-400">
                                    {item.step}
                                </span>
                                <h3 className="mt-4 text-base font-semibold text-zinc-950">{item.title}</h3>
                                <p className="mt-2 text-sm leading-relaxed text-zinc-600">{item.body}</p>
                            </div>
                        ))}
                    </div>
                </section>

                {/* FAQ Section using semantic native <details> accordion */}
                <section id="faq" className="border-t border-zinc-200/80 bg-zinc-50/60">
                    <div className="mx-auto max-w-4xl px-4 py-20 sm:px-6 lg:px-8">
                        <div className="text-center">
                            <p className="text-xs font-bold tracking-[0.14em] text-sky-700 uppercase">FAQ</p>
                            <h2 className="mt-2 text-3xl font-bold tracking-tight text-zinc-950">
                                Frequently asked questions
                            </h2>
                        </div>

                        <div className="oa-accordion mt-10 space-y-3">
                            {FAQS.map((item) => (
                                <details
                                    key={item.q}
                                    className="rounded-2xl border border-zinc-200/90 bg-white px-5 py-4 shadow-2xs"
                                >
                                    <summary className="text-sm font-semibold text-zinc-950">{item.q}</summary>
                                    <p className="mt-3 pl-6.5 text-sm leading-relaxed text-zinc-600">{item.a}</p>
                                </details>
                            ))}
                        </div>
                    </div>
                </section>

                {/* Closing CTA Banner */}
                <section className="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
                    <div className="relative overflow-hidden rounded-3xl bg-zinc-950 px-6 py-12 text-white shadow-xl sm:px-12 sm:py-14">
                        <div
                            aria-hidden="true"
                            className="pointer-events-none absolute -right-24 -bottom-24 h-72 w-72 rounded-full bg-sky-500/20 blur-3xl"
                        />
                        <div className="relative flex flex-col items-start justify-between gap-6 lg:flex-row lg:items-center">
                            <div className="max-w-2xl">
                                <h2 className="text-2xl font-bold tracking-tight sm:text-3xl">
                                    Ready to secure every WordPress &amp; cPanel login?
                                </h2>
                                <p className="mt-2 text-sm text-zinc-400 sm:text-base">
                                    Sign in to your workspace or submit a new company registration for rapid administrator approval.
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center gap-3">
                                {signedIn ? (
                                    <Link
                                        href="/dashboard"
                                        className="inline-flex min-h-[46px] items-center gap-2 rounded-xl bg-sky-500 px-6 text-sm font-semibold text-white transition hover:bg-sky-400"
                                    >
                                        <span>Go to Dashboard</span>
                                        <ArrowRight className="h-4 w-4" aria-hidden="true" />
                                    </Link>
                                ) : (
                                    <>
                                        <button
                                            type="button"
                                            onClick={openRegisterModal}
                                            className="inline-flex min-h-[46px] items-center gap-2 rounded-xl border border-white/20 bg-white/10 px-5 text-sm font-semibold text-white transition hover:bg-white/15"
                                        >
                                            <Building2 className="h-4 w-4 text-sky-400" aria-hidden="true" />
                                            <span>Register Company</span>
                                        </button>
                                        <button
                                            type="button"
                                            onClick={openLoginModal}
                                            className="inline-flex min-h-[46px] items-center gap-2 rounded-xl bg-sky-500 px-6 text-sm font-semibold text-white transition hover:bg-sky-400"
                                        >
                                            <span>Sign In</span>
                                            <ArrowRight className="h-4 w-4" aria-hidden="true" />
                                        </button>
                                    </>
                                )}
                            </div>
                        </div>
                    </div>
                </section>
            </main>

            {/* Footer with Full Dark Logo Image */}
            <footer className="border-t border-zinc-800 bg-zinc-950 text-zinc-400">
                <div className="mx-auto flex max-w-7xl flex-col items-start justify-between gap-8 px-4 py-12 sm:px-6 md:flex-row md:items-center lg:px-8">
                    <div className="space-y-2.5">
                        <BrandLogo name={brandName} size="md" dark />
                        <p className="max-w-sm text-xs leading-relaxed text-zinc-400">
                            Passwordless WordPress, WooCommerce &amp; cPanel SSO Control Plane with WP Shield lockdown and multi-tenant auditability.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-5 text-xs font-medium">
                        {NAV_LINKS.map((item) => (
                            <a key={item.href} href={item.href} className="transition hover:text-white">
                                {item.label}
                            </a>
                        ))}
                        {!signedIn && (
                            <>
                                <button type="button" onClick={openRegisterModal} className="transition hover:text-white">
                                    Register Company
                                </button>
                                <button type="button" onClick={openLoginModal} className="font-semibold text-sky-400 transition hover:text-sky-300">
                                    Sign In
                                </button>
                            </>
                        )}
                    </div>
                </div>
                <div className="border-t border-white/10">
                    <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-2 px-4 py-4 text-[11px] text-zinc-500 sm:px-6 lg:px-8">
                        <span>&copy; {new Date().getFullYear()} {brandName}. All rights reserved.</span>
                        <span>HMAC-SHA256 Signed SSO • AES-256 Vault • {brandName} Connect v{pluginVersion}</span>
                    </div>
                </div>
            </footer>

            {/* Popup Sign-In Modal (modern-web-guidance: dialog, light-dismiss-a-dialog, autofill-sign-in-form) */}
            <ModalDialog
                open={loginOpen}
                onClose={() => setLoginOpen(false)}
                title={`Sign in to ${brandName}`}
                description="Access your authorized WordPress, WooCommerce & cPanel workspaces."
                maxWidth="max-w-md"
            >
                <div className="mb-5 flex items-center justify-between gap-3 rounded-xl border border-zinc-200/80 bg-zinc-50/70 px-3.5 py-2.5">
                    <BrandLogo name={brandName} size="sm" />
                    <span className="inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-800">
                        <Lock className="h-3 w-3" aria-hidden="true" />
                        <span>2FA Ready</span>
                    </span>
                </div>

                {flash?.success && (
                    <div role="status" className="mb-4 rounded-xl border border-emerald-200 bg-emerald-50/80 px-3.5 py-2.5 text-xs font-medium text-emerald-900">
                        {flash.success}
                    </div>
                )}
                {flash?.error && (
                    <div role="alert" className="mb-4 rounded-xl border border-rose-200 bg-rose-50/80 px-3.5 py-2.5 text-xs font-medium text-rose-900">
                        {flash.error}
                    </div>
                )}

                <form onSubmit={handleLoginSubmit} method="POST" action="/login" className="space-y-4">
                    <div className="space-y-1.5">
                        <label htmlFor="home-login-email" className="block text-sm font-medium text-zinc-800">
                            Work email <span className="text-rose-600" aria-hidden="true">*</span>
                        </label>
                        <input
                            id="home-login-email"
                            name="email"
                            type="email"
                            required
                            autoFocus
                            autoComplete="username"
                            spellCheck={false}
                            enterKeyHint="next"
                            placeholder="name@company.com"
                            value={loginForm.data.email}
                            onChange={(e) => loginForm.setData('email', e.target.value)}
                            aria-invalid={loginForm.errors.email ? 'true' : undefined}
                            aria-describedby={loginForm.errors.email ? 'home-login-email-error' : undefined}
                            className={`min-h-[44px] w-full rounded-xl border bg-white px-3.5 text-sm text-zinc-950 placeholder:text-zinc-400 transition focus:border-zinc-950 ${
                                loginForm.errors.email ? 'border-rose-500' : 'border-zinc-200 hover:border-zinc-300'
                            }`}
                        />
                        {loginForm.errors.email && (
                            <p id="home-login-email-error" role="alert" className="text-xs font-medium text-rose-600">
                                {loginForm.errors.email}
                            </p>
                        )}
                    </div>

                    <PasswordInput
                        id="home-login-password"
                        name="password"
                        label="Password"
                        value={loginForm.data.password}
                        onChange={(e) => loginForm.setData('password', e.target.value)}
                        autoComplete="current-password"
                        required
                        enterKeyHint="done"
                        error={loginForm.errors.password}
                    />

                    <div className="flex items-center justify-between pt-0.5">
                        <label htmlFor="home-login-remember" className="inline-flex cursor-pointer items-center gap-2 text-xs font-medium text-zinc-600">
                            <input
                                id="home-login-remember"
                                name="remember"
                                type="checkbox"
                                checked={loginForm.data.remember}
                                onChange={(e) => loginForm.setData('remember', e.target.checked)}
                            />
                            <span>Keep me signed in</span>
                        </label>
                        <Link href="/login" className="inline-flex items-center gap-1 text-xs font-medium text-zinc-500 hover:text-zinc-900">
                            <span>Full login page</span>
                            <ExternalLink className="h-3 w-3" aria-hidden="true" />
                        </Link>
                    </div>

                    <button
                        type="submit"
                        disabled={loginForm.processing}
                        className="flex min-h-[46px] w-full items-center justify-center gap-2 rounded-xl bg-zinc-950 px-4 text-sm font-semibold text-white transition hover:bg-zinc-800 disabled:opacity-60"
                    >
                        <span>{loginForm.processing ? 'Signing in…' : 'Sign In'}</span>
                        <ArrowRight className="h-4 w-4" aria-hidden="true" />
                    </button>

                    <div className="border-t border-zinc-100 pt-3.5 text-center text-xs text-zinc-500">
                        Need a new company workspace?{' '}
                        <button
                            type="button"
                            onClick={openRegisterModal}
                            className="font-semibold text-sky-700 hover:text-sky-800 hover:underline"
                        >
                            Register Company
                        </button>
                    </div>
                </form>
            </ModalDialog>

            {/* Popup Company Registration Modal (Self-Service — Reviewed by Super Admin & Server Admin) */}
            <ModalDialog
                open={registerOpen}
                onClose={() => setRegisterOpen(false)}
                title="Register Company Workspace"
                description="Create an isolated multi-tenant workspace. Your request will be reviewed and approved by a platform administrator."
                maxWidth="max-w-2xl"
            >
                <div className="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-zinc-200/80 bg-zinc-50/70 px-3.5 py-2.5">
                    <BrandLogo name={brandName} size="sm" />
                    <span className="inline-flex items-center gap-1.5 rounded-full border border-sky-200 bg-sky-50 px-2.5 py-0.5 text-[11px] font-semibold text-sky-800">
                        <UserCheck className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Admin Approval Required</span>
                    </span>
                </div>

                {registrationSuccessMsg ? (
                    <div className="space-y-5 py-4 text-center">
                        <div className="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl border border-emerald-200 bg-emerald-50 text-emerald-600">
                            <CheckCircle2 className="h-7 w-7" aria-hidden="true" />
                        </div>
                        <div className="space-y-2">
                            <h2 className="text-lg font-bold tracking-tight text-zinc-950">Registration Request Submitted</h2>
                            <p role="status" className="mx-auto max-w-md text-sm leading-relaxed text-zinc-600">
                                {registrationSuccessMsg}
                            </p>
                        </div>
                        <div className="mx-auto max-w-md rounded-xl border border-zinc-200 bg-zinc-50 px-4 py-3 text-left text-xs text-zinc-600">
                            <p className="font-semibold text-zinc-900">What happens next?</p>
                            <ul className="mt-1.5 list-disc space-y-1 pl-4">
                                <li>A Super Admin or Platform Admin reviews your company application.</li>
                                <li>Once approved, your isolated company workspace &amp; WordPress API auto-connect key are provisioned automatically.</li>
                                <li>You can sign in immediately using the Master Admin email and password you registered.</li>
                            </ul>
                        </div>
                        <div className="flex flex-wrap items-center justify-center gap-2.5 pt-2">
                            <button
                                type="button"
                                onClick={() => setRegisterOpen(false)}
                                className="min-h-[42px] rounded-xl border border-zinc-200 bg-white px-5 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                            >
                                Back to Home
                            </button>
                            <button
                                type="button"
                                onClick={openLoginModal}
                                className="inline-flex min-h-[42px] items-center gap-1.5 rounded-xl bg-zinc-950 px-5 text-xs font-semibold text-white hover:bg-zinc-800"
                            >
                                <span>Sign In</span>
                                <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
                            </button>
                        </div>
                    </div>
                ) : (
                    <form onSubmit={handleRegisterSubmit} method="POST" action="/register-company" className="space-y-5">
                        {/* Silent bot honeypot */}
                        <div className="hidden" aria-hidden="true">
                            <label htmlFor="reg-website-confirm">Leave empty</label>
                            <input
                                id="reg-website-confirm"
                                name="website_confirm"
                                type="text"
                                tabIndex={-1}
                                autoComplete="off"
                                value={registerForm.data.website_confirm}
                                onChange={(e) => registerForm.setData('website_confirm', e.target.value)}
                            />
                        </div>

                        {/* Section 1: Company Profile */}
                        <div className="space-y-3.5">
                            <div className="flex items-center gap-2 border-b border-zinc-100 pb-2">
                                <Building2 className="h-4 w-4 text-sky-600" aria-hidden="true" />
                                <h2 className="text-xs font-bold tracking-wider text-zinc-700 uppercase">Company Details</h2>
                            </div>

                            <div className="grid gap-3.5 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <label htmlFor="reg-company-name" className="block text-xs font-semibold text-zinc-700">
                                        Company Name <span className="text-rose-600">*</span>
                                    </label>
                                    <input
                                        id="reg-company-name"
                                        name="company_name"
                                        type="text"
                                        required
                                        autoFocus
                                        placeholder="Acme Digital Agency"
                                        value={registerForm.data.company_name}
                                        onChange={(e) => registerForm.setData('company_name', e.target.value)}
                                        className="min-h-[42px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                                    />
                                    {registerForm.errors.company_name && (
                                        <p role="alert" className="text-xs font-medium text-rose-600">
                                            {registerForm.errors.company_name}
                                        </p>
                                    )}
                                </div>

                                <div className="space-y-1">
                                    <label htmlFor="reg-company-code" className="block text-xs font-semibold text-zinc-700">
                                        Preferred Company Code <span className="font-normal text-zinc-400">(optional)</span>
                                    </label>
                                    <input
                                        id="reg-company-code"
                                        name="company_code"
                                        type="text"
                                        placeholder="Auto-generated if blank (e.g. ACME)"
                                        value={registerForm.data.company_code}
                                        onChange={(e) => registerForm.setData('company_code', e.target.value)}
                                        className="min-h-[42px] w-full rounded-xl border border-zinc-200 px-3 font-mono text-sm uppercase"
                                    />
                                    {registerForm.errors.company_code && (
                                        <p role="alert" className="text-xs font-medium text-rose-600">
                                            {registerForm.errors.company_code}
                                        </p>
                                    )}
                                </div>
                            </div>

                            <div className="grid gap-3.5 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <label htmlFor="reg-contact-email" className="block text-xs font-semibold text-zinc-700">
                                        Company Contact Email <span className="text-rose-600">*</span>
                                    </label>
                                    <input
                                        id="reg-contact-email"
                                        name="contact_email"
                                        type="email"
                                        required
                                        autoComplete="email"
                                        placeholder="ops@acmedigital.com"
                                        value={registerForm.data.contact_email}
                                        onChange={(e) => registerForm.setData('contact_email', e.target.value)}
                                        className="min-h-[42px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                                    />
                                    {registerForm.errors.contact_email && (
                                        <p role="alert" className="text-xs font-medium text-rose-600">
                                            {registerForm.errors.contact_email}
                                        </p>
                                    )}
                                </div>

                                <div className="space-y-1">
                                    <label htmlFor="reg-website-url" className="block text-xs font-semibold text-zinc-700">
                                        Company Website <span className="font-normal text-zinc-400">(optional)</span>
                                    </label>
                                    <input
                                        id="reg-website-url"
                                        name="website_url"
                                        type="url"
                                        placeholder="https://acmedigital.com"
                                        value={registerForm.data.website_url}
                                        onChange={(e) => registerForm.setData('website_url', e.target.value)}
                                        className="min-h-[42px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                                    />
                                    {registerForm.errors.website_url && (
                                        <p role="alert" className="text-xs font-medium text-rose-600">
                                            {registerForm.errors.website_url}
                                        </p>
                                    )}
                                </div>
                            </div>

                            <CountryRegionFields
                                idPrefix="reg-company"
                                data={registerForm.data}
                                setData={registerForm.setData}
                                errors={registerForm.errors}
                            />
                        </div>

                        {/* Section 2: Master Admin Account */}
                        <div className="space-y-3.5">
                            <div className="flex items-center gap-2 border-b border-zinc-100 pb-2">
                                <KeyRound className="h-4 w-4 text-sky-600" aria-hidden="true" />
                                <h2 className="text-xs font-bold tracking-wider text-zinc-700 uppercase">Company Master Admin Account</h2>
                            </div>

                            <div className="grid gap-3.5 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <label htmlFor="reg-admin-name" className="block text-xs font-semibold text-zinc-700">
                                        Full Name <span className="text-rose-600">*</span>
                                    </label>
                                    <input
                                        id="reg-admin-name"
                                        name="admin_name"
                                        type="text"
                                        required
                                        autoComplete="name"
                                        placeholder="Alex Morgan"
                                        value={registerForm.data.admin_name}
                                        onChange={(e) => registerForm.setData('admin_name', e.target.value)}
                                        className="min-h-[42px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                                    />
                                    {registerForm.errors.admin_name && (
                                        <p role="alert" className="text-xs font-medium text-rose-600">
                                            {registerForm.errors.admin_name}
                                        </p>
                                    )}
                                </div>

                                <div className="space-y-1">
                                    <label htmlFor="reg-admin-email" className="block text-xs font-semibold text-zinc-700">
                                        Sign-In Work Email <span className="text-rose-600">*</span>
                                    </label>
                                    <input
                                        id="reg-admin-email"
                                        name="admin_email"
                                        type="email"
                                        required
                                        autoComplete="username"
                                        spellCheck={false}
                                        placeholder="alex@acmedigital.com"
                                        value={registerForm.data.admin_email}
                                        onChange={(e) => registerForm.setData('admin_email', e.target.value)}
                                        className="min-h-[42px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                                    />
                                    {registerForm.errors.admin_email && (
                                        <p role="alert" className="text-xs font-medium text-rose-600">
                                            {registerForm.errors.admin_email}
                                        </p>
                                    )}
                                </div>
                            </div>

                            <div className="grid gap-3.5 sm:grid-cols-2">
                                <PasswordInput
                                    id="reg-admin-password"
                                    name="admin_password"
                                    label="Password"
                                    value={registerForm.data.admin_password}
                                    onChange={(e) => registerForm.setData('admin_password', e.target.value)}
                                    autoComplete="new-password"
                                    required
                                    placeholder="Min. 10 chars, upper/lower & number"
                                    error={registerForm.errors.admin_password}
                                />
                                <PasswordInput
                                    id="reg-admin-password-confirm"
                                    name="admin_password_confirmation"
                                    label="Confirm Password"
                                    value={registerForm.data.admin_password_confirmation}
                                    onChange={(e) => registerForm.setData('admin_password_confirmation', e.target.value)}
                                    autoComplete="new-password"
                                    required
                                    placeholder="Repeat password"
                                    error={registerForm.errors.admin_password_confirmation}
                                />
                            </div>

                            <div className="space-y-1">
                                <label htmlFor="reg-notes" className="block text-xs font-semibold text-zinc-700">
                                    Workspace Notes / Estimated Sites <span className="font-normal text-zinc-400">(optional)</span>
                                </label>
                                <textarea
                                    id="reg-notes"
                                    name="notes"
                                    rows={2}
                                    placeholder="e.g., Managing 35 client WooCommerce stores across 2 regional branches…"
                                    value={registerForm.data.notes}
                                    onChange={(e) => registerForm.setData('notes', e.target.value)}
                                    className="w-full rounded-xl border border-zinc-200 px-3 py-2 text-sm"
                                />
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-100 pt-4">
                            <p className="text-xs text-zinc-500">
                                Already approved?{' '}
                                <button
                                    type="button"
                                    onClick={openLoginModal}
                                    className="font-semibold text-sky-700 hover:underline"
                                >
                                    Sign In
                                </button>
                            </p>
                            <div className="flex items-center gap-2">
                                <button
                                    type="button"
                                    onClick={() => setRegisterOpen(false)}
                                    className="min-h-[42px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    disabled={registerForm.processing}
                                    className="inline-flex min-h-[42px] items-center gap-2 rounded-xl bg-zinc-950 px-5 text-xs font-semibold text-white transition hover:bg-zinc-800 disabled:opacity-60"
                                >
                                    <span>{registerForm.processing ? 'Submitting…' : 'Submit Company Registration'}</span>
                                    <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
                                </button>
                            </div>
                        </div>
                    </form>
                )}
            </ModalDialog>
        </div>
    );
}
