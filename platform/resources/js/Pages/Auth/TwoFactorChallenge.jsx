import { useEffect, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { KeyRound, Mail, RefreshCw, ShieldCheck, Smartphone } from 'lucide-react';

export default function TwoFactorChallenge({ email, maskedEmail, methods = { app: true, email: false }, cooldown = 0, emailStatus = null }) {
    const { flash } = usePage().props;
    const hasApp = Boolean(methods?.app);
    const hasEmail = Boolean(methods?.email);

    const [activeTab, setActiveTab] = useState(hasApp ? 'app' : 'email'); // 'app' | 'email' | 'recovery'
    const [remaining, setRemaining] = useState(Number(cooldown || 0));

    useEffect(() => {
        setRemaining(Number(cooldown || 0));
    }, [cooldown]);

    useEffect(() => {
        if (remaining <= 0) return;
        const timer = setInterval(() => {
            setRemaining((prev) => (prev > 1 ? prev - 1 : 0));
        }, 1000);
        return () => clearInterval(timer);
    }, [remaining]);

    const form = useForm({
        method: hasApp ? 'app' : 'email',
        code: '',
        recovery_code: '',
    });

    const switchTab = (tab) => {
        setActiveTab(tab);
        form.clearErrors();
        form.setData((prev) => ({
            ...prev,
            method: tab === 'email' ? 'email' : 'app',
            code: '',
            recovery_code: '',
        }));

        if (tab === 'email' && remaining <= 0) {
            router.post('/two-factor-challenge/email', {}, { preserveState: true, preserveScroll: true });
        }
    };

    const submit = (e) => {
        e.preventDefault();
        form.post('/two-factor-challenge');
    };

    return (
        <div className="min-h-screen bg-zinc-50 flex flex-col justify-center px-4 py-12">
            <Head title="Two-Factor Verification" />

            <main className="mx-auto w-full max-w-md space-y-6">
                <div className="text-center space-y-2">
                    <span className="mx-auto inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-zinc-950 text-white shadow-sm">
                        <ShieldCheck className="h-6 w-6" aria-hidden="true" />
                    </span>
                    <h1 className="text-xl font-semibold tracking-tight text-zinc-950">Two-Factor Verification</h1>
                    <p className="text-xs text-zinc-500">
                        Signing in as <strong className="text-zinc-900">{email}</strong>
                    </p>
                </div>

                <div className="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-xs">
                    {/* Method Switcher */}
                    {(hasApp || hasEmail) && (
                        <div className="flex border-b border-zinc-100 bg-zinc-50/70 p-1.5 gap-1">
                            {hasApp && (
                                <button
                                    type="button"
                                    onClick={() => switchTab('app')}
                                    className={`flex-1 inline-flex items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-xs font-semibold transition ${
                                        activeTab === 'app'
                                            ? 'bg-white text-zinc-950 shadow-xs ring-1 ring-zinc-200/80'
                                            : 'text-zinc-500 hover:text-zinc-900'
                                    }`}
                                >
                                    <Smartphone className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>Authenticator App</span>
                                </button>
                            )}
                            {hasEmail && (
                                <button
                                    type="button"
                                    onClick={() => switchTab('email')}
                                    className={`flex-1 inline-flex items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-xs font-semibold transition ${
                                        activeTab === 'email'
                                            ? 'bg-white text-zinc-950 shadow-xs ring-1 ring-zinc-200/80'
                                            : 'text-zinc-500 hover:text-zinc-900'
                                    }`}
                                >
                                    <Mail className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>Email Code</span>
                                </button>
                            )}
                            {hasApp && (
                                <button
                                    type="button"
                                    onClick={() => switchTab('recovery')}
                                    className={`inline-flex items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-xs font-semibold transition ${
                                        activeTab === 'recovery'
                                            ? 'bg-white text-zinc-950 shadow-xs ring-1 ring-zinc-200/80'
                                            : 'text-zinc-500 hover:text-zinc-900'
                                    }`}
                                >
                                    <KeyRound className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>Backup</span>
                                </button>
                            )}
                        </div>
                    )}

                    <form onSubmit={submit} className="p-6 space-y-5">
                        {(flash?.success || emailStatus) && activeTab === 'email' && (
                            <div role="status" className="rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs text-emerald-800">
                                {flash?.success || emailStatus}
                            </div>
                        )}
                        {flash?.error && (
                            <div role="alert" className="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-700">
                                {flash.error}
                            </div>
                        )}

                        {activeTab === 'recovery' ? (
                            <div className="space-y-2">
                                <label htmlFor="recovery_code" className="block text-xs font-semibold text-zinc-800">
                                    Single-Use Recovery Code
                                </label>
                                <input
                                    id="recovery_code"
                                    type="text"
                                    required
                                    autoFocus
                                    placeholder="ABCD-EFGH"
                                    value={form.data.recovery_code}
                                    onChange={(e) => form.setData('recovery_code', e.target.value)}
                                    className="min-h-[44px] w-full rounded-xl border border-zinc-300 px-3.5 text-center font-mono text-base tracking-widest uppercase"
                                />
                                <p className="text-[11px] text-zinc-500">
                                    Enter one of your saved 8-character recovery codes.
                                </p>
                            </div>
                        ) : (
                            <div className="space-y-2">
                                <label htmlFor="otp_code" className="block text-xs font-semibold text-zinc-800">
                                    {activeTab === 'email'
                                        ? `6-Digit Code Sent to ${maskedEmail || email}`
                                        : '6-Digit Authenticator Code'}
                                </label>
                                <input
                                    id="otp_code"
                                    type="text"
                                    inputMode="numeric"
                                    autoComplete="one-time-code"
                                    required
                                    autoFocus
                                    maxLength={10}
                                    placeholder="000000"
                                    value={form.data.code}
                                    onChange={(e) => form.setData('code', e.target.value)}
                                    className="min-h-[48px] w-full rounded-xl border border-zinc-300 px-3.5 text-center font-mono text-xl font-semibold tracking-[0.35em]"
                                />
                                {activeTab === 'email' && (
                                    <div className="flex items-center justify-between pt-1 text-xs">
                                        <span className="text-zinc-500">Valid for 10 minutes</span>
                                        <button
                                            type="button"
                                            disabled={remaining > 0}
                                            onClick={() => router.post('/two-factor-challenge/email', {}, { preserveState: true, preserveScroll: true })}
                                            className="inline-flex items-center gap-1 font-semibold text-zinc-900 hover:underline disabled:text-zinc-400 disabled:no-underline"
                                        >
                                            <RefreshCw className="h-3 w-3" aria-hidden="true" />
                                            <span>{remaining > 0 ? `Resend in ${remaining}s` : 'Send / Resend Code'}</span>
                                        </button>
                                    </div>
                                )}
                            </div>
                        )}

                        {form.errors.code && (
                            <p role="alert" className="text-xs font-medium text-rose-600">{form.errors.code}</p>
                        )}

                        <button
                            type="submit"
                            disabled={form.processing}
                            className="min-h-[44px] w-full rounded-xl bg-zinc-950 px-4 text-sm font-semibold text-white hover:bg-zinc-800 disabled:opacity-60"
                        >
                            {form.processing ? 'Verifying…' : 'Verify & Continue'}
                        </button>
                    </form>
                </div>

                <div className="text-center">
                    <Link
                        href="/logout"
                        method="post"
                        as="button"
                        className="text-xs font-medium text-zinc-500 hover:text-zinc-900"
                    >
                        Sign out and use another account
                    </Link>
                </div>
            </main>
        </div>
    );
}
