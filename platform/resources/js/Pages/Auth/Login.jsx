import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowRight, KeyRound, Lock, ShieldCheck, Zap } from 'lucide-react';
import BrandLogo from '@/Components/BrandLogo';
import PasswordInput from '@/Components/PasswordInput';

export default function Login({ platformName }) {
    const { flash } = usePage().props;
    const { data, setData, post, processing, errors } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    const handleSubmit = (e) => {
        e.preventDefault();
        post('/login');
    };

    const pillars = [
        {
            icon: KeyRound,
            title: 'Zero Shared WordPress Passwords',
            body: 'Employees launch wp-admin via short-lived, single-use HMAC-SHA256 tokens without ever seeing client credentials.',
        },
        {
            icon: Zap,
            title: 'Instant Offboarding & Session Kill',
            body: 'Revoking an employee destroys active WordPress sessions across every connected website automatically.',
        },
        {
            icon: ShieldCheck,
            title: 'Unified WordPress & Platform Audit',
            body: 'Every login, plugin change, role update, and content event streams into one searchable central timeline.',
        },
    ];

    return (
        <>
            <Head title="Sign In" />
            <div className="grid min-h-screen bg-white lg:grid-cols-12">
                {/* Primary Sign-In Sheet (top-positioned for mobile keyboard visibility) */}
                <div className="flex flex-col justify-between px-6 py-8 sm:px-12 lg:col-span-5 lg:px-14 lg:py-10">
                    <header className="flex items-center justify-between gap-3">
                        <Link href="/" className="transition hover:opacity-90" aria-label="Back to ShieldPass Home">
                            <BrandLogo
                                name={platformName || 'ShieldPass'}
                                size="lg"
                                subtitle="Zero-Password SSO Control Plane"
                            />
                        </Link>
                        <Link
                            href="/?register=1"
                            className="inline-flex min-h-[34px] shrink-0 items-center rounded-lg border border-zinc-200 bg-white px-3 text-xs font-semibold text-zinc-700 transition hover:border-zinc-300 hover:bg-zinc-50 hover:text-zinc-950"
                        >
                            Register Company
                        </Link>
                    </header>

                    <main className="mx-auto my-8 w-full max-w-sm">
                        <div className="mb-7">
                            <h1 className="text-2xl font-semibold tracking-tight text-zinc-950">Welcome back</h1>
                            <p className="mt-1.5 text-sm text-zinc-500">
                                Sign in to access your authorised WordPress &amp; WooCommerce websites.
                            </p>
                        </div>

                        {flash?.success && (
                            <div role="status" className="mb-5 rounded-xl border border-emerald-200 bg-emerald-50/80 px-4 py-3 text-sm text-emerald-900">
                                {flash.success}
                            </div>
                        )}
                        {flash?.error && (
                            <div role="alert" className="mb-5 rounded-xl border border-rose-200 bg-rose-50/80 px-4 py-3 text-sm text-rose-900">
                                {flash.error}
                            </div>
                        )}

                        <form onSubmit={handleSubmit} method="POST" action="/login" className="space-y-4">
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
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    aria-invalid={errors.email ? 'true' : undefined}
                                    aria-describedby={errors.email ? 'email-error' : undefined}
                                    className={`min-h-[46px] w-full rounded-xl border bg-white px-3.5 text-zinc-950 placeholder:text-zinc-400 transition focus:border-zinc-950 ${
                                        errors.email ? 'border-rose-500' : 'border-zinc-200 hover:border-zinc-300'
                                    }`}
                                />
                                {errors.email && (
                                    <p id="email-error" role="alert" className="text-xs font-medium text-rose-600">
                                        {errors.email}
                                    </p>
                                )}
                            </div>

                            <PasswordInput
                                id="password"
                                name="password"
                                label="Password"
                                value={data.password}
                                onChange={(e) => setData('password', e.target.value)}
                                autoComplete="current-password"
                                required
                                enterKeyHint="done"
                                error={errors.password}
                            />

                            <div className="flex items-center justify-between pt-0.5">
                                <label htmlFor="remember" className="inline-flex cursor-pointer items-center gap-2.5 text-sm text-zinc-600">
                                    <input
                                        id="remember"
                                        name="remember"
                                        type="checkbox"
                                        checked={data.remember}
                                        onChange={(e) => setData('remember', e.target.checked)}
                                        className="h-4 w-4 rounded border-zinc-300 accent-zinc-950"
                                    />
                                    <span>Keep me signed in</span>
                                </label>
                                <span className="inline-flex items-center gap-1 text-xs text-zinc-400">
                                    <Lock className="h-3 w-3" aria-hidden="true" />
                                    <span>2FA Ready</span>
                                </span>
                            </div>

                            <button
                                type="submit"
                                disabled={processing}
                                className="mt-2 flex min-h-[48px] w-full items-center justify-center gap-2 rounded-xl bg-zinc-950 px-4 text-sm font-semibold text-white transition hover:bg-zinc-800 disabled:opacity-60"
                            >
                                <span>{processing ? 'Signing in…' : 'Sign In'}</span>
                                <ArrowRight className="h-4 w-4" aria-hidden="true" />
                            </button>

                            <p className="pt-2 text-center text-xs text-zinc-500">
                                New agency or company?{' '}
                                <Link href="/?register=1" className="font-semibold text-sky-700 hover:text-sky-800 hover:underline">
                                    Register your workspace
                                </Link>
                            </p>
                        </form>
                    </main>

                    <footer className="border-t border-zinc-100 pt-4 text-xs text-zinc-400">
                        Protected by {platformName || 'ShieldPass'}. All sign-ins are audited.
                    </footer>
                </div>

                {/* Right Minimalist Architectural Brand Panel */}
                <aside
                    aria-label="Platform security overview"
                    className="relative hidden flex-col justify-between overflow-hidden bg-zinc-950 p-14 text-white lg:col-span-7 lg:flex"
                >
                    {/* Subtle architectural hairline grid & soft monochrome light */}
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
                        <BrandLogo name={platformName || 'ShieldPass'} size="md" dark />
                        <span className="inline-flex items-center gap-2 rounded-full border border-white/10 bg-white/5 px-3 py-1 text-xs font-medium text-zinc-300">
                            <span className="h-1.5 w-1.5 rounded-full bg-sky-400" aria-hidden="true" />
                            <span>Centralised Agency Access Control</span>
                        </span>
                    </div>

                    <div className="relative z-10 max-w-lg space-y-8">
                        <div className="space-y-3">
                            <h2 className="text-3xl font-semibold tracking-tight text-white xl:text-4xl">
                                One gateway for every client WordPress site.
                            </h2>
                            <p className="text-sm leading-relaxed text-zinc-400">
                                Grant least-privilege WordPress roles, approve website access requests, monitor plugin updates, and revoke sessions in a single click.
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
                        <span className="font-semibold text-zinc-300">{platformName || 'ShieldPass'}</span>
                    </div>
                </aside>
            </div>
        </>
    );
}
