import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowRight, Building2, CheckCircle2, KeyRound, ShieldCheck, UserCheck, Zap } from 'lucide-react';
import BrandLogo from '@/Components/BrandLogo';
import CountryRegionFields from '@/Components/CountryRegionFields';
import PasswordInput from '@/Components/PasswordInput';

export default function Register({ platformName }) {
    const { flash, appName, branding } = usePage().props;
    const brandName = platformName || appName || 'ShieldPass';
    const tagline = branding?.tagline || 'Zero-Password SSO Control Plane';
    const submittedMessage = flash?.registration_submitted || null;

    const { data, setData, post, processing, errors, reset } = useForm({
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

    const handleSubmit = (e) => {
        e.preventDefault();
        post('/register-company', {
            preserveScroll: true,
            onSuccess: () => {
                reset();
            },
        });
    };

    const pillars = [
        {
            icon: Building2,
            title: 'Isolated Multi-Tenant Workspace',
            body: 'Your company receives its own private client websites, branches, employees, API keys, and audit trail.',
        },
        {
            icon: KeyRound,
            title: 'One Gateway Across 4 Platforms',
            body: 'Passwordless HMAC-SHA256 SSO and centralized session revocation for WordPress, Shopify, Laravel, and Magento.',
        },
        {
            icon: Zap,
            title: 'Instant Email & 2FA Onboarding',
            body: 'Receive confirmation immediately upon registration and approval, protected by native TOTP & Email OTP 2FA.',
        },
    ];

    return (
        <>
            <Head title="Register Company Workspace" />
            <div className="grid min-h-screen bg-white lg:grid-cols-12">
                {/* Primary Registration Sheet (same architectural structure as Sign In page) */}
                <div className="flex flex-col justify-between px-6 py-8 sm:px-10 lg:col-span-7 lg:px-14 lg:py-10">
                    <header className="flex items-center justify-between gap-3">
                        <Link href="/" className="transition hover:opacity-90" aria-label={`Back to ${brandName} Home`}>
                            <BrandLogo
                                name={brandName}
                                size="lg"
                                subtitle={tagline}
                            />
                        </Link>
                        <Link
                            href="/login"
                            className="inline-flex min-h-[36px] shrink-0 items-center gap-1.5 rounded-xl border border-zinc-200 bg-white px-3.5 text-xs font-semibold text-zinc-800 transition hover:border-zinc-300 hover:bg-zinc-50 hover:text-zinc-950"
                        >
                            <span>Sign In</span>
                            <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
                        </Link>
                    </header>

                    <main className="mx-auto my-8 w-full max-w-xl">
                        {submittedMessage ? (
                            <div className="space-y-6 rounded-2xl border border-zinc-200/90 bg-zinc-50/50 p-6 sm:p-8">
                                <div className="flex items-start gap-4">
                                    <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl border border-emerald-200 bg-emerald-50 text-emerald-600">
                                        <CheckCircle2 className="h-6 w-6" aria-hidden="true" />
                                    </span>
                                    <div>
                                        <h1 className="text-xl font-semibold tracking-tight text-zinc-950">
                                            Registration Request Submitted
                                        </h1>
                                        <p role="status" className="mt-1.5 text-sm leading-relaxed text-zinc-600">
                                            {submittedMessage}
                                        </p>
                                    </div>
                                </div>

                                <div className="rounded-xl border border-zinc-200/80 bg-white p-4 text-xs text-zinc-600">
                                    <p className="font-semibold text-zinc-950">What happens next?</p>
                                    <ul className="mt-2 list-disc space-y-1.5 pl-4 leading-relaxed">
                                        <li>A confirmation email has been sent to your registered admin email address.</li>
                                        <li>A {brandName} Administrator reviews and approves your company workspace application.</li>
                                        <li>Once approved, your isolated company workspace, WordPress/platform auto-connect key, and Master Admin login are activated automatically.</li>
                                    </ul>
                                </div>

                                <div className="flex flex-wrap items-center gap-3 pt-1">
                                    <Link
                                        href="/"
                                        className="inline-flex min-h-[44px] items-center rounded-xl border border-zinc-200 bg-white px-5 text-xs font-semibold text-zinc-800 transition hover:bg-zinc-50"
                                    >
                                        Back to Home
                                    </Link>
                                    <Link
                                        href="/login"
                                        className="inline-flex min-h-[44px] items-center gap-2 rounded-xl bg-zinc-950 px-5 text-xs font-semibold text-white transition hover:bg-zinc-800"
                                    >
                                        <span>Go to Sign In</span>
                                        <ArrowRight className="h-4 w-4" aria-hidden="true" />
                                    </Link>
                                </div>
                            </div>
                        ) : (
                            <>
                                <div className="mb-6 flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <h1 className="text-2xl font-semibold tracking-tight text-zinc-950">
                                            Register your company workspace
                                        </h1>
                                        <p className="mt-1.5 text-sm text-zinc-500">
                                            Create an isolated multi-tenant workspace and Master Admin account.
                                        </p>
                                    </div>
                                    <span className="inline-flex items-center gap-1.5 rounded-full border border-sky-200 bg-sky-50 px-2.5 py-1 text-[11px] font-semibold text-sky-800">
                                        <UserCheck className="h-3.5 w-3.5" aria-hidden="true" />
                                        <span>Admin Approval</span>
                                    </span>
                                </div>

                                {flash?.error && (
                                    <div role="alert" className="mb-5 rounded-xl border border-rose-200 bg-rose-50/80 px-4 py-3 text-sm text-rose-900">
                                        {flash.error}
                                    </div>
                                )}

                                <form onSubmit={handleSubmit} method="POST" action="/register-company" className="space-y-6">
                                    {/* Silent bot honeypot */}
                                    <div className="hidden" aria-hidden="true">
                                        <label htmlFor="reg-website-confirm">Leave empty</label>
                                        <input
                                            id="reg-website-confirm"
                                            name="website_confirm"
                                            type="text"
                                            tabIndex={-1}
                                            autoComplete="off"
                                            value={data.website_confirm}
                                            onChange={(e) => setData('website_confirm', e.target.value)}
                                        />
                                    </div>

                                    {/* Section 1: Company Details */}
                                    <fieldset className="space-y-3.5">
                                        <legend className="flex w-full items-center gap-2 border-b border-zinc-100 pb-2 text-xs font-bold tracking-wider text-zinc-700 uppercase">
                                            <Building2 className="h-4 w-4 text-sky-600" aria-hidden="true" />
                                            <span>Company Details</span>
                                        </legend>

                                        <div className="grid gap-3.5 sm:grid-cols-2">
                                            <div className="space-y-1.5">
                                                <label htmlFor="reg-company-name" className="block text-xs font-semibold text-zinc-800">
                                                    Company Name <span className="text-rose-600" aria-hidden="true">*</span>
                                                </label>
                                                <input
                                                    id="reg-company-name"
                                                    name="company_name"
                                                    type="text"
                                                    required
                                                    autoFocus
                                                    autoComplete="organization"
                                                    placeholder="Acme Digital Agency"
                                                    value={data.company_name}
                                                    onChange={(e) => setData('company_name', e.target.value)}
                                                    aria-invalid={errors.company_name ? 'true' : undefined}
                                                    aria-describedby={errors.company_name ? 'reg-company-name-error' : undefined}
                                                    className={`min-h-[44px] w-full rounded-xl border bg-white px-3.5 text-sm text-zinc-950 placeholder:text-zinc-400 transition focus:border-zinc-950 ${
                                                        errors.company_name ? 'border-rose-500' : 'border-zinc-200 hover:border-zinc-300'
                                                    }`}
                                                />
                                                {errors.company_name && (
                                                    <p id="reg-company-name-error" role="alert" className="text-xs font-medium text-rose-600">
                                                        {errors.company_name}
                                                    </p>
                                                )}
                                            </div>

                                            <div className="space-y-1.5">
                                                <label htmlFor="reg-company-code" className="block text-xs font-semibold text-zinc-800">
                                                    Preferred Code <span className="font-normal text-zinc-400">(optional)</span>
                                                </label>
                                                <input
                                                    id="reg-company-code"
                                                    name="company_code"
                                                    type="text"
                                                    autoCorrect="off"
                                                    autoCapitalize="none"
                                                    spellCheck={false}
                                                    placeholder="Auto-generated if blank (e.g. ACME)"
                                                    value={data.company_code}
                                                    onChange={(e) => setData('company_code', e.target.value)}
                                                    aria-invalid={errors.company_code ? 'true' : undefined}
                                                    aria-describedby={errors.company_code ? 'reg-company-code-error' : undefined}
                                                    className={`min-h-[44px] w-full rounded-xl border bg-white px-3.5 font-mono text-sm uppercase text-zinc-950 placeholder:text-zinc-400 transition focus:border-zinc-950 ${
                                                        errors.company_code ? 'border-rose-500' : 'border-zinc-200 hover:border-zinc-300'
                                                    }`}
                                                />
                                                {errors.company_code && (
                                                    <p id="reg-company-code-error" role="alert" className="text-xs font-medium text-rose-600">
                                                        {errors.company_code}
                                                    </p>
                                                )}
                                            </div>
                                        </div>

                                        <div className="grid gap-3.5 sm:grid-cols-2">
                                            <div className="space-y-1.5">
                                                <label htmlFor="reg-contact-email" className="block text-xs font-semibold text-zinc-800">
                                                    Company Contact Email <span className="text-rose-600" aria-hidden="true">*</span>
                                                </label>
                                                <input
                                                    id="reg-contact-email"
                                                    name="contact_email"
                                                    type="email"
                                                    required
                                                    autoComplete="email"
                                                    autoCorrect="off"
                                                    autoCapitalize="none"
                                                    spellCheck={false}
                                                    placeholder="ops@acmedigital.com"
                                                    value={data.contact_email}
                                                    onChange={(e) => setData('contact_email', e.target.value)}
                                                    aria-invalid={errors.contact_email ? 'true' : undefined}
                                                    aria-describedby={errors.contact_email ? 'reg-contact-email-error' : undefined}
                                                    className={`min-h-[44px] w-full rounded-xl border bg-white px-3.5 text-sm text-zinc-950 placeholder:text-zinc-400 transition focus:border-zinc-950 ${
                                                        errors.contact_email ? 'border-rose-500' : 'border-zinc-200 hover:border-zinc-300'
                                                    }`}
                                                />
                                                {errors.contact_email && (
                                                    <p id="reg-contact-email-error" role="alert" className="text-xs font-medium text-rose-600">
                                                        {errors.contact_email}
                                                    </p>
                                                )}
                                            </div>

                                            <div className="space-y-1.5">
                                                <label htmlFor="reg-website-url" className="block text-xs font-semibold text-zinc-800">
                                                    Company Website <span className="font-normal text-zinc-400">(optional)</span>
                                                </label>
                                                <input
                                                    id="reg-website-url"
                                                    name="website_url"
                                                    type="url"
                                                    autoCorrect="off"
                                                    autoCapitalize="none"
                                                    spellCheck={false}
                                                    placeholder="https://acmedigital.com"
                                                    value={data.website_url}
                                                    onChange={(e) => setData('website_url', e.target.value)}
                                                    aria-invalid={errors.website_url ? 'true' : undefined}
                                                    aria-describedby={errors.website_url ? 'reg-website-url-error' : undefined}
                                                    className={`min-h-[44px] w-full rounded-xl border bg-white px-3.5 text-sm text-zinc-950 placeholder:text-zinc-400 transition focus:border-zinc-950 ${
                                                        errors.website_url ? 'border-rose-500' : 'border-zinc-200 hover:border-zinc-300'
                                                    }`}
                                                />
                                                {errors.website_url && (
                                                    <p id="reg-website-url-error" role="alert" className="text-xs font-medium text-rose-600">
                                                        {errors.website_url}
                                                    </p>
                                                )}
                                            </div>
                                        </div>

                                        <CountryRegionFields
                                            idPrefix="reg-company"
                                            data={data}
                                            setData={setData}
                                            errors={errors}
                                        />
                                    </fieldset>

                                    {/* Section 2: Master Admin Account */}
                                    <fieldset className="space-y-3.5">
                                        <legend className="flex w-full items-center gap-2 border-b border-zinc-100 pb-2 text-xs font-bold tracking-wider text-zinc-700 uppercase">
                                            <KeyRound className="h-4 w-4 text-sky-600" aria-hidden="true" />
                                            <span>Company Master Admin Account</span>
                                        </legend>

                                        <div className="grid gap-3.5 sm:grid-cols-2">
                                            <div className="space-y-1.5">
                                                <label htmlFor="reg-admin-name" className="block text-xs font-semibold text-zinc-800">
                                                    Full Name <span className="text-rose-600" aria-hidden="true">*</span>
                                                </label>
                                                <input
                                                    id="reg-admin-name"
                                                    name="admin_name"
                                                    type="text"
                                                    required
                                                    autoComplete="name"
                                                    placeholder="Alex Morgan"
                                                    value={data.admin_name}
                                                    onChange={(e) => setData('admin_name', e.target.value)}
                                                    aria-invalid={errors.admin_name ? 'true' : undefined}
                                                    aria-describedby={errors.admin_name ? 'reg-admin-name-error' : undefined}
                                                    className={`min-h-[44px] w-full rounded-xl border bg-white px-3.5 text-sm text-zinc-950 placeholder:text-zinc-400 transition focus:border-zinc-950 ${
                                                        errors.admin_name ? 'border-rose-500' : 'border-zinc-200 hover:border-zinc-300'
                                                    }`}
                                                />
                                                {errors.admin_name && (
                                                    <p id="reg-admin-name-error" role="alert" className="text-xs font-medium text-rose-600">
                                                        {errors.admin_name}
                                                    </p>
                                                )}
                                            </div>

                                            <div className="space-y-1.5">
                                                <label htmlFor="reg-admin-email" className="block text-xs font-semibold text-zinc-800">
                                                    Sign-In Work Email <span className="text-rose-600" aria-hidden="true">*</span>
                                                </label>
                                                <input
                                                    id="reg-admin-email"
                                                    name="admin_email"
                                                    type="email"
                                                    required
                                                    autoComplete="username"
                                                    autoCorrect="off"
                                                    autoCapitalize="none"
                                                    spellCheck={false}
                                                    placeholder="alex@acmedigital.com"
                                                    value={data.admin_email}
                                                    onChange={(e) => setData('admin_email', e.target.value)}
                                                    aria-invalid={errors.admin_email ? 'true' : undefined}
                                                    aria-describedby={errors.admin_email ? 'reg-admin-email-error' : undefined}
                                                    className={`min-h-[44px] w-full rounded-xl border bg-white px-3.5 text-sm text-zinc-950 placeholder:text-zinc-400 transition focus:border-zinc-950 ${
                                                        errors.admin_email ? 'border-rose-500' : 'border-zinc-200 hover:border-zinc-300'
                                                    }`}
                                                />
                                                {errors.admin_email && (
                                                    <p id="reg-admin-email-error" role="alert" className="text-xs font-medium text-rose-600">
                                                        {errors.admin_email}
                                                    </p>
                                                )}
                                            </div>
                                        </div>

                                        <div className="grid gap-3.5 sm:grid-cols-2">
                                            <PasswordInput
                                                id="reg-admin-password"
                                                name="admin_password"
                                                label="Password"
                                                value={data.admin_password}
                                                onChange={(e) => setData('admin_password', e.target.value)}
                                                autoComplete="new-password"
                                                required
                                                placeholder="Min. 10 chars, upper/lower & number"
                                                error={errors.admin_password}
                                            />
                                            <PasswordInput
                                                id="reg-admin-password-confirm"
                                                name="admin_password_confirmation"
                                                label="Confirm Password"
                                                value={data.admin_password_confirmation}
                                                onChange={(e) => setData('admin_password_confirmation', e.target.value)}
                                                autoComplete="new-password"
                                                required
                                                placeholder="Repeat password"
                                                error={errors.admin_password_confirmation}
                                            />
                                        </div>

                                        <div className="space-y-1.5">
                                            <label htmlFor="reg-notes" className="block text-xs font-semibold text-zinc-800">
                                                Workspace Notes / Estimated Sites <span className="font-normal text-zinc-400">(optional)</span>
                                            </label>
                                            <textarea
                                                id="reg-notes"
                                                name="notes"
                                                rows={2}
                                                placeholder="e.g., Managing 35 client WordPress, WooCommerce & Shopify stores across 2 regional branches…"
                                                value={data.notes}
                                                onChange={(e) => setData('notes', e.target.value)}
                                                className="w-full rounded-xl border border-zinc-200 bg-white px-3.5 py-2.5 text-sm text-zinc-950 placeholder:text-zinc-400 transition hover:border-zinc-300 focus:border-zinc-950"
                                            />
                                        </div>
                                    </fieldset>

                                    <button
                                        type="submit"
                                        disabled={processing}
                                        className="flex min-h-[48px] w-full items-center justify-center gap-2 rounded-xl bg-zinc-950 px-4 text-sm font-semibold text-white transition hover:bg-zinc-800 disabled:opacity-60"
                                    >
                                        <span>{processing ? 'Submitting registration…' : 'Submit Company Registration'}</span>
                                        <ArrowRight className="h-4 w-4" aria-hidden="true" />
                                    </button>

                                    <p className="text-center text-xs text-zinc-500">
                                        Already have an approved workspace?{' '}
                                        <Link href="/login" className="font-semibold text-sky-700 hover:text-sky-800 hover:underline">
                                            Sign in to your account
                                        </Link>
                                    </p>
                                </form>
                            </>
                        )}
                    </main>

                    <footer className="border-t border-zinc-100 pt-4 text-xs text-zinc-400">
                        Protected by {brandName}. Every registration request is reviewed and audited.
                    </footer>
                </div>

                {/* Right Minimalist Architectural Brand Panel (matches Auth/Login.jsx) */}
                <aside
                    aria-label="Workspace onboarding overview"
                    className="relative hidden flex-col justify-between overflow-hidden bg-zinc-950 p-12 text-white lg:col-span-5 lg:flex xl:p-14"
                >
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute inset-0 opacity-[0.07]"
                        style={{
                            backgroundImage:
                                'linear-gradient(to right, #ffffff 1px, transparent 1px), linear-gradient(to bottom, #ffffff 1px, transparent 1px)',
                            backgroundSize: '48px 48px',
                        }}
                    />
                    <div
                        aria-hidden="true"
                        className="pointer-events-none absolute -top-24 -right-24 h-96 w-96 rounded-full bg-sky-500/20 blur-3xl"
                    />

                    <div className="relative z-10 flex items-center justify-between gap-4">
                        <BrandLogo name={brandName} size="md" dark />
                        <span className="inline-flex items-center gap-2 rounded-full border border-white/10 bg-white/5 px-3 py-1 text-xs font-medium text-zinc-300">
                            <span className="h-1.5 w-1.5 rounded-full bg-sky-400" aria-hidden="true" />
                            <span>Multi-Tenant Onboarding</span>
                        </span>
                    </div>

                    <div className="relative z-10 max-w-md space-y-8">
                        <div className="space-y-3">
                            <h2 className="text-3xl font-semibold tracking-tight text-white">
                                Launch an isolated SSO control plane for your agency.
                            </h2>
                            <p className="text-sm leading-relaxed text-zinc-400">
                                Provision least-privilege team access, one-click platform logins, and instant offboarding across every client store and application.
                            </p>
                        </div>

                        <div className="space-y-4 border-t border-white/10 pt-8">
                            {pillars.map((item) => {
                                const Icon = item.icon;
                                return (
                                    <div key={item.title} className="flex items-start gap-4">
                                        <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-white/10 bg-white/5 text-sky-400">
                                            <Icon className="h-4 w-4" aria-hidden="true" />
                                        </span>
                                        <div>
                                            <h3 className="text-sm font-semibold text-white">{item.title}</h3>
                                            <p className="mt-0.5 text-xs leading-relaxed text-zinc-400">{item.body}</p>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </div>

                    <div className="relative z-10 flex items-center justify-between border-t border-white/10 pt-6 text-xs text-zinc-500">
                        <span className="inline-flex items-center gap-1.5">
                            <ShieldCheck className="h-3.5 w-3.5 text-sky-400" aria-hidden="true" />
                            <span>HMAC-SHA256 Signed SSO • AES-256 Vault</span>
                        </span>
                        <span className="font-semibold text-zinc-300">{brandName}</span>
                    </div>
                </aside>
            </div>
        </>
    );
}
