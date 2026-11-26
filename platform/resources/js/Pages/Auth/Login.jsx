import { Head, useForm, usePage } from '@inertiajs/react';
import { Lock, ShieldCheck } from 'lucide-react';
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

    return (
        <>
            <Head title="Sign In" />
            <div className="flex min-h-screen flex-col justify-center bg-gradient-to-br from-slate-950 via-slate-900 to-slate-800 px-4 py-12">
                <div className="mx-auto w-full max-w-md">
                    <div className="mb-8 text-center">
                        <div className="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-sky-600 text-white shadow-lg shadow-sky-600/30">
                            <ShieldCheck className="h-8 w-8" aria-hidden="true" />
                        </div>
                        <p className="text-xs font-bold tracking-[0.18em] text-sky-400 uppercase">Techvizo/RMB</p>
                        <h1 className="mt-1 text-2xl font-bold tracking-tight text-white">{platformName}</h1>
                        <p className="mt-1 text-sm text-slate-400">
                            Centralised Client Website Access &amp; Management
                        </p>
                    </div>

                    <main className="rounded-2xl border border-slate-700/60 bg-white p-8 shadow-2xl">
                        <h2 className="text-lg font-bold text-slate-900">Employee Sign In</h2>
                        <p className="mt-1 text-sm text-slate-500">
                            Sign in with your OneAccess account to launch assigned WordPress websites.
                        </p>

                        {flash?.success && (
                            <div role="status" className="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                                {flash.success}
                            </div>
                        )}
                        {flash?.error && (
                            <div role="alert" className="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                                {flash.error}
                            </div>
                        )}

                        <form onSubmit={handleSubmit} method="POST" action="/login" className="mt-6 space-y-5">
                            <div className="space-y-1.5">
                                <label htmlFor="email" className="block text-sm font-semibold text-slate-800">
                                    Work Email <span className="text-rose-600" aria-hidden="true">*</span>
                                </label>
                                <input
                                    id="email"
                                    name="email"
                                    type="email"
                                    required
                                    autoComplete="username"
                                    autoCorrect="off"
                                    autoCapitalize="none"
                                    spellCheck={false}
                                    enterKeyHint="next"
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    aria-invalid={errors.email ? 'true' : undefined}
                                    aria-describedby={errors.email ? 'email-error' : undefined}
                                    className={`min-h-[46px] w-full rounded-lg border px-3.5 text-slate-900 shadow-xs ${
                                        errors.email ? 'border-rose-500' : 'border-slate-300'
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

                            <div className="flex items-center gap-2.5">
                                <input
                                    id="remember"
                                    name="remember"
                                    type="checkbox"
                                    checked={data.remember}
                                    onChange={(e) => setData('remember', e.target.checked)}
                                    className="h-4 w-4 rounded border-slate-300 accent-sky-600"
                                />
                                <label htmlFor="remember" className="text-sm text-slate-700">
                                    Keep me signed in on this trusted device
                                </label>
                            </div>

                            <button
                                type="submit"
                                disabled={processing}
                                className="flex min-h-[48px] w-full items-center justify-center gap-2 rounded-xl bg-slate-900 px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-600 disabled:opacity-60"
                            >
                                <Lock className="h-4 w-4" aria-hidden="true" />
                                <span>{processing ? 'Signing in…' : 'Sign In to OneAccess'}</span>
                            </button>
                        </form>
                    </main>

                    <p className="mt-6 text-center text-xs text-slate-500">
                        All authentication attempts and website logins are monitored and logged.
                    </p>
                </div>
            </div>
        </>
    );
}
