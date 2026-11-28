import { useEffect, useState } from 'react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Building2,
    CheckCircle2,
    KeyRound,
    MapPin,
    ShieldCheck,
    UserCheck,
    Zap,
} from 'lucide-react';
import BrandLogo from '@/Components/BrandLogo';
import CountryRegionFields from '@/Components/CountryRegionFields';
import PasswordInput from '@/Components/PasswordInput';

const REG_STEPS = [
    { id: 1, label: 'Company', icon: Building2 },
    { id: 2, label: 'Location', icon: MapPin },
    { id: 3, label: 'Admin', icon: KeyRound },
];

const STEP_FIELD_GROUPS = {
    1: ['company_name', 'company_code', 'contact_email', 'website_url'],
    2: ['country', 'region', 'location', 'notes'],
    3: ['admin_name', 'admin_email', 'admin_password', 'admin_password_confirmation'],
};

export default function AuthPortal({
    platformName,
    initialMode = 'login',
    resetToken = '',
    resetEmail = '',
}) {
    const { flash, appName, branding } = usePage().props;
    const brandName = platformName || appName || 'ShieldPass';
    const tagline = branding?.tagline || 'Zero-Password SSO Control Plane';
    const submittedMessage = flash?.registration_submitted || null;

    const [viewMode, setViewMode] = useState(() => {
        if (resetToken) return 'reset';
        if (submittedMessage) return 'register';
        return initialMode;
    });
    const [regStep, setRegStep] = useState(1);
    const [stepError, setStepError] = useState('');

    // Form 1: Sign In
    const loginForm = useForm({
        email: '',
        password: '',
        remember: false,
    });

    // Form 2: Request Password Reset Link
    const forgotForm = useForm({
        email: '',
    });

    // Form 3: Confirm Password Reset via Token Link
    const resetForm = useForm({
        email: resetEmail || '',
        token: resetToken || '',
        password: '',
        password_confirmation: '',
    });

    // Form 4: Multi-Step Company Registration
    const regForm = useForm({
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

    // Keep registration errors visible by jumping to the first step with server-side validation errors
    useEffect(() => {
        const errKeys = Object.keys(regForm.errors || {});
        if (errKeys.length === 0) return;

        for (const stepNum of [1, 2, 3]) {
            if (STEP_FIELD_GROUPS[stepNum].some((k) => errKeys.includes(k))) {
                setRegStep(stepNum);
                break;
            }
        }
    }, [regForm.errors]);

    // Ensure flash registration confirmation switches into the registration success view smoothly
    useEffect(() => {
        if (submittedMessage) {
            setViewMode('register');
        }
    }, [submittedMessage]);

    const switchMode = (nextMode) => {
        setStepError('');
        if (nextMode === 'forgot' && !forgotForm.data.email && loginForm.data.email) {
            forgotForm.setData('email', loginForm.data.email);
        }
        if (nextMode === 'register') {
            setRegStep(1);
        }
        setViewMode(nextMode);
    };

    const validateRegStep = (step) => {
        setStepError('');
        if (step === 1) {
            if (!regForm.data.company_name.trim()) {
                setStepError('Please enter your Company Name.');
                return false;
            }
            const contactEmail = regForm.data.contact_email.trim();
            if (!contactEmail || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(contactEmail)) {
                setStepError('Please enter a valid Company Contact Email.');
                return false;
            }
            const website = regForm.data.website_url.trim();
            if (website && !/^https?:\/\/.+/i.test(website)) {
                setStepError('Company Website must start with http:// or https://.');
                return false;
            }
            return true;
        }
        if (step === 2) {
            if (!regForm.data.country.trim()) {
                setStepError('Please select or enter your Country.');
                return false;
            }
            return true;
        }
        return true;
    };

    const goNextRegStep = () => {
        if (validateRegStep(regStep)) {
            setRegStep((prev) => Math.min(3, prev + 1));
        }
    };

    const handleLoginSubmit = (e) => {
        e.preventDefault();
        loginForm.post('/login', { preserveScroll: true });
    };

    const handleForgotSubmit = (e) => {
        e.preventDefault();
        forgotForm.post('/forgot-password', { preserveScroll: true });
    };

    const handleResetSubmit = (e) => {
        e.preventDefault();
        resetForm.post('/reset-password', {
            preserveScroll: true,
            onFinish: () => resetForm.reset('password', 'password_confirmation'),
        });
    };

    const handleRegSubmit = (e) => {
        e.preventDefault();
        if (regStep < 3) {
            goNextRegStep();
            return;
        }
        regForm.post('/register-company', {
            preserveScroll: true,
            onSuccess: () => {
                regForm.reset();
                setRegStep(1);
            },
        });
    };

    const pageTitle =
        viewMode === 'register'
            ? 'Register Company Workspace'
            : viewMode === 'forgot'
              ? 'Reset Password'
              : viewMode === 'reset'
                ? 'Set New Password'
                : 'Sign In';

    const pillars = [
        {
            icon: KeyRound,
            title: 'Zero Shared Client Passwords',
            body: 'Employees launch WordPress, Shopify, Laravel, and Magento via short-lived, single-use signed tokens without seeing credentials.',
        },
        {
            icon: Zap,
            title: 'Instant Offboarding & Session Kill',
            body: 'Revoking an employee destroys active sessions across every connected website automatically.',
        },
        {
            icon: ShieldCheck,
            title: 'Unified Multi-Platform Audit',
            body: 'Every login, plugin update, role assignment, and security event streams into one searchable central timeline.',
        },
    ];

    return (
        <>
            <Head title={pageTitle} />
            <div className="grid min-h-screen bg-white lg:grid-cols-12">
                {/* Left Unified Auth Area — seamless in-place switching with zero page reloads */}
                <div className="flex flex-col justify-between px-6 py-8 sm:px-12 lg:col-span-5 lg:px-14 lg:py-10">
                    <header className="flex items-center justify-between gap-3">
                        <Link href="/" className="transition hover:opacity-90" aria-label={`Back to ${brandName} Home`}>
                            <BrandLogo
                                name={brandName}
                                size="lg"
                                subtitle={tagline}
                            />
                        </Link>
                        {viewMode === 'login' ? (
                            <button
                                type="button"
                                onClick={() => switchMode('register')}
                                className="inline-flex min-h-[34px] shrink-0 items-center rounded-lg border border-zinc-200 bg-white px-3 text-xs font-semibold text-zinc-700 transition hover:border-zinc-300 hover:bg-zinc-50 hover:text-zinc-950"
                            >
                                Register Company
                            </button>
                        ) : (
                            <button
                                type="button"
                                onClick={() => switchMode('login')}
                                className="inline-flex min-h-[34px] shrink-0 items-center gap-1 rounded-lg border border-zinc-200 bg-white px-3 text-xs font-semibold text-zinc-700 transition hover:border-zinc-300 hover:bg-zinc-50 hover:text-zinc-950"
                            >
                                <ArrowLeft className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Sign In</span>
                            </button>
                        )}
                    </header>

                    <main className="mx-auto my-8 w-full max-w-md">
                        {flash?.success && viewMode !== 'register' && (
                            <div role="status" className="mb-5 rounded-xl border border-emerald-200 bg-emerald-50/80 px-4 py-3 text-sm text-emerald-900">
                                {flash.success}
                            </div>
                        )}
                        {flash?.error && (
                            <div role="alert" className="mb-5 rounded-xl border border-rose-200 bg-rose-50/80 px-4 py-3 text-sm text-rose-900">
                                {flash.error}
                            </div>
                        )}

                        {/* VIEW 1: SIGN IN */}
                        {viewMode === 'login' && (
                            <>
                                <div className="mb-7">
                                    <h1 className="text-2xl font-semibold tracking-tight text-zinc-950">Welcome back</h1>
                                    <p className="mt-1.5 text-sm text-zinc-500">
                                        Sign in to access your authorised websites &amp; workspaces.
                                    </p>
                                </div>

                                <form onSubmit={handleLoginSubmit} method="POST" action="/login" className="space-y-4">
                                    <div className="space-y-1.5">
                                        <label htmlFor="email" className="block text-sm font-medium text-zinc-800">
                                            Work email <span className="text-rose-600" aria-hidden="true">*</span>
                                        </label>
                                        <input
                                            id="email"
                                            name="email"
                                            type="email"
                                            required
                                            autoComplete="username"
                                            spellCheck={false}
                                            enterKeyHint="next"
                                            placeholder="name@company.com"
                                            value={loginForm.data.email}
                                            onChange={(e) => loginForm.setData('email', e.target.value)}
                                            aria-invalid={loginForm.errors.email ? 'true' : undefined}
                                            aria-describedby={loginForm.errors.email ? 'email-error' : undefined}
                                            className={`min-h-[46px] w-full rounded-xl border bg-white px-3.5 text-zinc-950 placeholder:text-zinc-400 transition focus:border-zinc-950 ${
                                                loginForm.errors.email ? 'border-rose-500' : 'border-zinc-200 hover:border-zinc-300'
                                            }`}
                                        />
                                        {loginForm.errors.email && (
                                            <p id="email-error" role="alert" className="text-xs font-medium text-rose-600">
                                                {loginForm.errors.email}
                                            </p>
                                        )}
                                    </div>

                                    <PasswordInput
                                        id="password"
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
                                        <label htmlFor="remember" className="inline-flex cursor-pointer items-center gap-2.5 text-sm text-zinc-600">
                                            <input
                                                id="remember"
                                                name="remember"
                                                type="checkbox"
                                                checked={loginForm.data.remember}
                                                onChange={(e) => loginForm.setData('remember', e.target.checked)}
                                                className="h-4 w-4 rounded border-zinc-300 accent-zinc-950"
                                            />
                                            <span>Keep me signed in</span>
                                        </label>
                                        <button
                                            type="button"
                                            onClick={() => switchMode('forgot')}
                                            className="text-sm font-medium text-sky-700 underline hover:text-sky-900"
                                        >
                                            Forgot password?
                                        </button>
                                    </div>

                                    <button
                                        type="submit"
                                        disabled={loginForm.processing}
                                        className="mt-2 flex min-h-[48px] w-full items-center justify-center gap-2 rounded-xl bg-zinc-950 px-4 text-sm font-semibold text-white transition hover:bg-zinc-800 disabled:opacity-60"
                                    >
                                        <span>{loginForm.processing ? 'Signing in…' : 'Sign In'}</span>
                                        <ArrowRight className="h-4 w-4" aria-hidden="true" />
                                    </button>

                                    <p className="pt-2 text-center text-xs text-zinc-500">
                                        New agency or company?{' '}
                                        <button
                                            type="button"
                                            onClick={() => switchMode('register')}
                                            className="font-semibold text-sky-700 hover:text-sky-800 hover:underline"
                                        >
                                            Register your workspace
                                        </button>
                                    </p>
                                </form>
                            </>
                        )}

                        {/* VIEW 2: INLINE FORGOT PASSWORD (ZERO PAGE RELOAD) */}
                        {viewMode === 'forgot' && (
                            <>
                                <div className="mb-7">
                                    <h1 className="text-2xl font-semibold tracking-tight text-zinc-950">Reset your password</h1>
                                    <p className="mt-1.5 text-sm text-zinc-500">
                                        Enter your work email and we&apos;ll send a secure reset link right away.
                                    </p>
                                </div>

                                <form onSubmit={handleForgotSubmit} method="POST" action="/forgot-password" className="space-y-4">
                                    <div className="space-y-1.5">
                                        <label htmlFor="forgot-email" className="block text-sm font-medium text-zinc-800">
                                            Work email <span className="text-rose-600" aria-hidden="true">*</span>
                                        </label>
                                        <input
                                            id="forgot-email"
                                            name="email"
                                            type="email"
                                            required
                                            autoFocus
                                            autoComplete="username"
                                            spellCheck={false}
                                            placeholder="name@company.com"
                                            value={forgotForm.data.email}
                                            onChange={(e) => forgotForm.setData('email', e.target.value)}
                                            aria-invalid={forgotForm.errors.email ? 'true' : undefined}
                                            aria-describedby={forgotForm.errors.email ? 'forgot-email-error' : undefined}
                                            className={`min-h-[46px] w-full rounded-xl border bg-white px-3.5 text-zinc-950 placeholder:text-zinc-400 transition focus:border-zinc-950 ${
                                                forgotForm.errors.email ? 'border-rose-500' : 'border-zinc-200 hover:border-zinc-300'
                                            }`}
                                        />
                                        {forgotForm.errors.email && (
                                            <p id="forgot-email-error" role="alert" className="text-xs font-medium text-rose-600">
                                                {forgotForm.errors.email}
                                            </p>
                                        )}
                                    </div>

                                    <button
                                        type="submit"
                                        disabled={forgotForm.processing}
                                        className="flex min-h-[48px] w-full items-center justify-center gap-2 rounded-xl bg-zinc-950 px-4 text-sm font-semibold text-white transition hover:bg-zinc-800 disabled:opacity-60"
                                    >
                                        <span>{forgotForm.processing ? 'Sending link…' : 'Send Reset Link'}</span>
                                        <ArrowRight className="h-4 w-4" aria-hidden="true" />
                                    </button>

                                    <div className="flex items-center justify-between pt-2 text-xs">
                                        <button
                                            type="button"
                                            onClick={() => switchMode('login')}
                                            className="inline-flex items-center gap-1 font-semibold text-zinc-700 hover:text-zinc-950 hover:underline"
                                        >
                                            <ArrowLeft className="h-3.5 w-3.5" aria-hidden="true" />
                                            <span>Back to Sign In</span>
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => switchMode('register')}
                                            className="font-semibold text-sky-700 hover:text-sky-800 hover:underline"
                                        >
                                            Register Company
                                        </button>
                                    </div>
                                </form>
                            </>
                        )}

                        {/* VIEW 3: SET NEW PASSWORD (TOKEN LINK FROM EMAIL) */}
                        {viewMode === 'reset' && (
                            <>
                                <div className="mb-7">
                                    <h1 className="text-2xl font-semibold tracking-tight text-zinc-950">Set a new password</h1>
                                    <p className="mt-1.5 text-sm text-zinc-500">
                                        Use at least 10 characters with upper/lower case letters and a number.
                                    </p>
                                </div>

                                <form onSubmit={handleResetSubmit} className="space-y-4">
                                    <div className="space-y-1.5">
                                        <label htmlFor="reset-email" className="block text-sm font-medium text-zinc-800">
                                            Work email
                                        </label>
                                        <input
                                            id="reset-email"
                                            type="email"
                                            required
                                            autoComplete="username"
                                            value={resetForm.data.email}
                                            onChange={(e) => resetForm.setData('email', e.target.value)}
                                            className="min-h-[46px] w-full rounded-xl border border-zinc-200 bg-white px-3.5 text-zinc-950 focus:border-zinc-950"
                                        />
                                        {resetForm.errors.email && (
                                            <p role="alert" className="text-xs font-medium text-rose-600">{resetForm.errors.email}</p>
                                        )}
                                    </div>

                                    <PasswordInput
                                        id="new-password"
                                        label="New password"
                                        autoComplete="new-password"
                                        required
                                        value={resetForm.data.password}
                                        onChange={(e) => resetForm.setData('password', e.target.value)}
                                        error={resetForm.errors.password}
                                    />

                                    <PasswordInput
                                        id="confirm-password"
                                        label="Confirm new password"
                                        autoComplete="new-password"
                                        required
                                        value={resetForm.data.password_confirmation}
                                        onChange={(e) => resetForm.setData('password_confirmation', e.target.value)}
                                    />

                                    <button
                                        type="submit"
                                        disabled={resetForm.processing}
                                        className="flex min-h-[48px] w-full items-center justify-center gap-2 rounded-xl bg-zinc-950 px-4 text-sm font-semibold text-white transition hover:bg-zinc-800 disabled:opacity-60"
                                    >
                                        <span>{resetForm.processing ? 'Updating…' : 'Set Password'}</span>
                                        <ArrowRight className="h-4 w-4" aria-hidden="true" />
                                    </button>

                                    <div className="flex items-center justify-between pt-2 text-xs">
                                        <button
                                            type="button"
                                            onClick={() => switchMode('forgot')}
                                            className="font-semibold text-sky-700 hover:underline"
                                        >
                                            Request a new link
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => switchMode('login')}
                                            className="font-semibold text-zinc-700 hover:underline"
                                        >
                                            Back to Sign In
                                        </button>
                                    </div>
                                </form>
                            </>
                        )}

                        {/* VIEW 4: INLINE MULTI-STEP COMPANY REGISTRATION (3 STEPS, ZERO PAGE RELOAD) */}
                        {viewMode === 'register' && (
                            submittedMessage ? (
                                <div className="space-y-5 rounded-2xl border border-zinc-200/90 bg-zinc-50/60 p-6">
                                    <div className="flex items-start gap-3.5">
                                        <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl border border-emerald-200 bg-emerald-50 text-emerald-600">
                                            <CheckCircle2 className="h-5 w-5" aria-hidden="true" />
                                        </span>
                                        <div>
                                            <h1 className="text-lg font-semibold tracking-tight text-zinc-950">
                                                Registration Submitted
                                            </h1>
                                            <p role="status" className="mt-1 text-xs leading-relaxed text-zinc-600">
                                                {submittedMessage}
                                            </p>
                                        </div>
                                    </div>

                                    <div className="rounded-xl border border-zinc-200/80 bg-white p-3.5 text-xs text-zinc-600">
                                        <p className="font-semibold text-zinc-950">What happens next?</p>
                                        <ul className="mt-1.5 list-disc space-y-1 pl-4">
                                            <li>Confirmation sent to your registered admin email.</li>
                                            <li>A {brandName} Administrator reviews your workspace application.</li>
                                            <li>Once approved, your isolated workspace &amp; Master Admin login activate automatically.</li>
                                        </ul>
                                    </div>

                                    <div className="flex flex-wrap items-center gap-2.5">
                                        <button
                                            type="button"
                                            onClick={() => switchMode('login')}
                                            className="inline-flex min-h-[42px] flex-1 items-center justify-center gap-1.5 rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white transition hover:bg-zinc-800"
                                        >
                                            <span>Go to Sign In</span>
                                            <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
                                        </button>
                                    </div>
                                </div>
                            ) : (
                                <>
                                    <div className="mb-5 flex flex-wrap items-start justify-between gap-2">
                                        <div>
                                            <h1 className="text-2xl font-semibold tracking-tight text-zinc-950">
                                                Register workspace
                                            </h1>
                                            <p className="mt-1 text-sm text-zinc-500">
                                                Complete the 3 steps below to set up your company workspace.
                                            </p>
                                        </div>
                                        <span className="inline-flex items-center gap-1 rounded-full border border-sky-200 bg-sky-50 px-2.5 py-0.5 text-[11px] font-semibold text-sky-800">
                                            <UserCheck className="h-3 w-3" aria-hidden="true" />
                                            <span>Step {regStep} / 3</span>
                                        </span>
                                    </div>

                                    {/* 3-Step Indicator Bar */}
                                    <nav aria-label="Registration steps" className="mb-5 grid grid-cols-3 gap-2">
                                        {REG_STEPS.map((st) => {
                                            const Icon = st.icon;
                                            const active = regStep === st.id;
                                            const completed = regStep > st.id;
                                            return (
                                                <button
                                                    key={st.id}
                                                    type="button"
                                                    onClick={() => {
                                                        if (st.id <= regStep || validateRegStep(regStep)) {
                                                            setStepError('');
                                                            setRegStep(st.id);
                                                        }
                                                    }}
                                                    className={`flex items-center gap-1.5 rounded-xl border px-2.5 py-2 text-left text-xs font-semibold transition ${
                                                        active
                                                            ? 'border-zinc-950 bg-zinc-950 text-white'
                                                            : completed
                                                              ? 'border-emerald-200 bg-emerald-50 text-emerald-800 hover:bg-emerald-100/70'
                                                              : 'border-zinc-200 bg-zinc-50/70 text-zinc-500'
                                                    }`}
                                                >
                                                    <Icon className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                                    <span className="truncate">{st.id}. {st.label}</span>
                                                </button>
                                            );
                                        })}
                                    </nav>

                                    {stepError && (
                                        <div role="alert" className="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-medium text-rose-800">
                                            {stepError}
                                        </div>
                                    )}

                                    <form onSubmit={handleRegSubmit} method="POST" action="/register-company" className="space-y-4">
                                        {/* Silent bot honeypot */}
                                        <div className="hidden" aria-hidden="true">
                                            <label htmlFor="reg-website-confirm">Leave empty</label>
                                            <input
                                                id="reg-website-confirm"
                                                name="website_confirm"
                                                type="text"
                                                tabIndex={-1}
                                                autoComplete="off"
                                                value={regForm.data.website_confirm}
                                                onChange={(e) => regForm.setData('website_confirm', e.target.value)}
                                            />
                                        </div>

                                        {/* Step 1: Company Details */}
                                        {regStep === 1 && (
                                            <div className="space-y-3.5">
                                                <div className="space-y-1.5">
                                                    <label htmlFor="reg-company-name" className="block text-xs font-semibold text-zinc-800">
                                                        Company Name <span className="text-rose-600">*</span>
                                                    </label>
                                                    <input
                                                        id="reg-company-name"
                                                        name="company_name"
                                                        type="text"
                                                        required
                                                        autoFocus
                                                        autoComplete="organization"
                                                        placeholder="Acme Digital Agency"
                                                        value={regForm.data.company_name}
                                                        onChange={(e) => regForm.setData('company_name', e.target.value)}
                                                        className={`min-h-[44px] w-full rounded-xl border bg-white px-3.5 text-sm text-zinc-950 focus:border-zinc-950 ${
                                                            regForm.errors.company_name ? 'border-rose-500' : 'border-zinc-200'
                                                        }`}
                                                    />
                                                    {regForm.errors.company_name && (
                                                        <p role="alert" className="text-xs text-rose-600">{regForm.errors.company_name}</p>
                                                    )}
                                                </div>

                                                <div className="grid gap-3 sm:grid-cols-2">
                                                    <div className="space-y-1.5">
                                                        <label htmlFor="reg-company-code" className="block text-xs font-semibold text-zinc-800">
                                                            Preferred Code <span className="font-normal text-zinc-400">(opt.)</span>
                                                        </label>
                                                        <input
                                                            id="reg-company-code"
                                                            name="company_code"
                                                            type="text"
                                                            spellCheck={false}
                                                            placeholder="ACME"
                                                            value={regForm.data.company_code}
                                                            onChange={(e) => regForm.setData('company_code', e.target.value)}
                                                            className={`min-h-[44px] w-full rounded-xl border bg-white px-3.5 font-mono text-sm uppercase text-zinc-950 focus:border-zinc-950 ${
                                                                regForm.errors.company_code ? 'border-rose-500' : 'border-zinc-200'
                                                            }`}
                                                        />
                                                        {regForm.errors.company_code && (
                                                            <p role="alert" className="text-xs text-rose-600">{regForm.errors.company_code}</p>
                                                        )}
                                                    </div>

                                                    <div className="space-y-1.5">
                                                        <label htmlFor="reg-website-url" className="block text-xs font-semibold text-zinc-800">
                                                            Website <span className="font-normal text-zinc-400">(opt.)</span>
                                                        </label>
                                                        <input
                                                            id="reg-website-url"
                                                            name="website_url"
                                                            type="url"
                                                            spellCheck={false}
                                                            placeholder="https://acme.com"
                                                            value={regForm.data.website_url}
                                                            onChange={(e) => regForm.setData('website_url', e.target.value)}
                                                            className={`min-h-[44px] w-full rounded-xl border bg-white px-3.5 text-sm text-zinc-950 focus:border-zinc-950 ${
                                                                regForm.errors.website_url ? 'border-rose-500' : 'border-zinc-200'
                                                            }`}
                                                        />
                                                        {regForm.errors.website_url && (
                                                            <p role="alert" className="text-xs text-rose-600">{regForm.errors.website_url}</p>
                                                        )}
                                                    </div>
                                                </div>

                                                <div className="space-y-1.5">
                                                    <label htmlFor="reg-contact-email" className="block text-xs font-semibold text-zinc-800">
                                                        Company Contact Email <span className="text-rose-600">*</span>
                                                    </label>
                                                    <input
                                                        id="reg-contact-email"
                                                        name="contact_email"
                                                        type="email"
                                                        required
                                                        autoComplete="email"
                                                        spellCheck={false}
                                                        placeholder="ops@acmedigital.com"
                                                        value={regForm.data.contact_email}
                                                        onChange={(e) => regForm.setData('contact_email', e.target.value)}
                                                        className={`min-h-[44px] w-full rounded-xl border bg-white px-3.5 text-sm text-zinc-950 focus:border-zinc-950 ${
                                                            regForm.errors.contact_email ? 'border-rose-500' : 'border-zinc-200'
                                                        }`}
                                                    />
                                                    {regForm.errors.contact_email && (
                                                        <p role="alert" className="text-xs text-rose-600">{regForm.errors.contact_email}</p>
                                                    )}
                                                </div>
                                            </div>
                                        )}

                                        {/* Step 2: Region & Workspace Notes */}
                                        {regStep === 2 && (
                                            <div className="space-y-3.5">
                                                <CountryRegionFields
                                                    idPrefix="reg-company"
                                                    data={regForm.data}
                                                    setData={regForm.setData}
                                                    errors={regForm.errors}
                                                />
                                                <div className="space-y-1.5">
                                                    <label htmlFor="reg-notes" className="block text-xs font-semibold text-zinc-800">
                                                        Workspace Notes <span className="font-normal text-zinc-400">(optional)</span>
                                                    </label>
                                                    <textarea
                                                        id="reg-notes"
                                                        name="notes"
                                                        rows={2}
                                                        placeholder="e.g., Managing 30 WordPress, Shopify & Laravel sites..."
                                                        value={regForm.data.notes}
                                                        onChange={(e) => regForm.setData('notes', e.target.value)}
                                                        className="w-full rounded-xl border border-zinc-200 bg-white px-3.5 py-2 text-sm text-zinc-950 focus:border-zinc-950"
                                                    />
                                                </div>
                                            </div>
                                        )}

                                        {/* Step 3: Master Admin Account */}
                                        {regStep === 3 && (
                                            <div className="space-y-3.5">
                                                <div className="grid gap-3 sm:grid-cols-2">
                                                    <div className="space-y-1.5">
                                                        <label htmlFor="reg-admin-name" className="block text-xs font-semibold text-zinc-800">
                                                            Master Admin Name <span className="text-rose-600">*</span>
                                                        </label>
                                                        <input
                                                            id="reg-admin-name"
                                                            name="admin_name"
                                                            type="text"
                                                            required
                                                            autoFocus
                                                            autoComplete="name"
                                                            placeholder="Alex Morgan"
                                                            value={regForm.data.admin_name}
                                                            onChange={(e) => regForm.setData('admin_name', e.target.value)}
                                                            className={`min-h-[44px] w-full rounded-xl border bg-white px-3.5 text-sm text-zinc-950 focus:border-zinc-950 ${
                                                                regForm.errors.admin_name ? 'border-rose-500' : 'border-zinc-200'
                                                            }`}
                                                        />
                                                        {regForm.errors.admin_name && (
                                                            <p role="alert" className="text-xs text-rose-600">{regForm.errors.admin_name}</p>
                                                        )}
                                                    </div>

                                                    <div className="space-y-1.5">
                                                        <label htmlFor="reg-admin-email" className="block text-xs font-semibold text-zinc-800">
                                                            Sign-In Email <span className="text-rose-600">*</span>
                                                        </label>
                                                        <input
                                                            id="reg-admin-email"
                                                            name="admin_email"
                                                            type="email"
                                                            required
                                                            autoComplete="username"
                                                            spellCheck={false}
                                                            placeholder="alex@acmedigital.com"
                                                            value={regForm.data.admin_email}
                                                            onChange={(e) => regForm.setData('admin_email', e.target.value)}
                                                            className={`min-h-[44px] w-full rounded-xl border bg-white px-3.5 text-sm text-zinc-950 focus:border-zinc-950 ${
                                                                regForm.errors.admin_email ? 'border-rose-500' : 'border-zinc-200'
                                                            }`}
                                                        />
                                                        {regForm.errors.admin_email && (
                                                            <p role="alert" className="text-xs text-rose-600">{regForm.errors.admin_email}</p>
                                                        )}
                                                    </div>
                                                </div>

                                                <div className="grid gap-3 sm:grid-cols-2">
                                                    <PasswordInput
                                                        id="reg-admin-password"
                                                        name="admin_password"
                                                        label="Password"
                                                        value={regForm.data.admin_password}
                                                        onChange={(e) => regForm.setData('admin_password', e.target.value)}
                                                        autoComplete="new-password"
                                                        required
                                                        placeholder="Min 10 chars + number"
                                                        error={regForm.errors.admin_password}
                                                    />
                                                    <PasswordInput
                                                        id="reg-admin-password-confirm"
                                                        name="admin_password_confirmation"
                                                        label="Confirm Password"
                                                        value={regForm.data.admin_password_confirmation}
                                                        onChange={(e) => regForm.setData('admin_password_confirmation', e.target.value)}
                                                        autoComplete="new-password"
                                                        required
                                                        placeholder="Repeat password"
                                                        error={regForm.errors.admin_password_confirmation}
                                                    />
                                                </div>
                                            </div>
                                        )}

                                        {/* Multi-step Action Footer */}
                                        <div className="flex items-center justify-between gap-2.5 border-t border-zinc-100 pt-4">
                                            {regStep > 1 ? (
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        setStepError('');
                                                        setRegStep((prev) => Math.max(1, prev - 1));
                                                    }}
                                                    className="inline-flex min-h-[44px] items-center gap-1.5 rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                                                >
                                                    <ArrowLeft className="h-3.5 w-3.5" aria-hidden="true" />
                                                    <span>Previous</span>
                                                </button>
                                            ) : (
                                                <button
                                                    type="button"
                                                    onClick={() => switchMode('login')}
                                                    className="text-xs font-semibold text-zinc-600 hover:text-zinc-950 hover:underline"
                                                >
                                                    Already have an account?
                                                </button>
                                            )}

                                            {regStep < 3 ? (
                                                <button
                                                    type="button"
                                                    onClick={goNextRegStep}
                                                    className="inline-flex min-h-[44px] items-center gap-1.5 rounded-xl bg-zinc-950 px-5 text-xs font-semibold text-white transition hover:bg-zinc-800"
                                                >
                                                    <span>Continue</span>
                                                    <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
                                                </button>
                                            ) : (
                                                <button
                                                    type="submit"
                                                    disabled={regForm.processing}
                                                    className="inline-flex min-h-[44px] items-center gap-1.5 rounded-xl bg-zinc-950 px-5 text-xs font-semibold text-white transition hover:bg-zinc-800 disabled:opacity-60"
                                                >
                                                    <span>{regForm.processing ? 'Submitting…' : 'Submit Registration'}</span>
                                                    <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
                                                </button>
                                            )}
                                        </div>
                                    </form>
                                </>
                            )
                        )}
                    </main>

                    <footer className="border-t border-zinc-100 pt-4 text-xs text-zinc-400">
                        Protected by {brandName}. All sign-ins are audited.
                    </footer>
                </div>

                {/* Right Minimalist Architectural Brand Panel */}
                <aside
                    aria-label="Platform security overview"
                    className="relative hidden flex-col justify-between overflow-hidden bg-zinc-950 p-14 text-white lg:col-span-7 lg:flex"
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
                            <span>Centralised Agency Access Control</span>
                        </span>
                    </div>

                    <div className="relative z-10 max-w-lg space-y-8">
                        <div className="space-y-3">
                            <h2 className="text-3xl font-semibold tracking-tight text-white xl:text-4xl">
                                One gateway for every client site &amp; store.
                            </h2>
                            <p className="text-sm leading-relaxed text-zinc-400">
                                Grant least-privilege access roles, approve website requests, monitor plugin updates, and revoke sessions in a single click.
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
                        <span>HMAC-SHA256 Signed Handoff • AES-256 Encrypted Secrets</span>
                        <span className="font-semibold text-zinc-300">{brandName}</span>
                    </div>
                </aside>
            </div>
        </>
    );
}
