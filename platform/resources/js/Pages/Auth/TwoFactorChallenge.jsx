import { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { KeyRound, ShieldCheck } from 'lucide-react';

export default function TwoFactorChallenge({ email }) {
    const [useRecovery, setUseRecovery] = useState(false);
    const { data, setData, post, processing, errors, reset } = useForm({
        code: '',
        recovery_code: '',
    });

    const handleSubmit = (e) => {
        e.preventDefault();
        post('/two-factor-challenge');
    };

    const toggleMode = () => {
        setUseRecovery((prev) => !prev);
        reset();
    };

    return (
        <>
            <Head title="Two-Factor Verification" />
            <div className="flex min-h-screen flex-col justify-center bg-gradient-to-br from-slate-950 via-slate-900 to-slate-800 px-4 py-12">
                <div className="mx-auto w-full max-w-md">
                    <div className="mb-6 text-center">
                        <div className="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-sky-600 text-white">
                            <ShieldCheck className="h-8 w-8" aria-hidden="true" />
                        </div>
                        <h1 className="text-2xl font-bold text-white">Two-Factor Verification</h1>
                        <p className="mt-1 text-sm text-slate-400">Signing in as {email}</p>
                    </div>

                    <main className="rounded-2xl bg-white p-8 shadow-2xl">
                        <form onSubmit={handleSubmit} method="POST" action="/two-factor-challenge" className="space-y-5">
                            {!useRecovery ? (
                                <div className="space-y-1.5">
                                    <label htmlFor="code" className="block text-sm font-semibold text-slate-800">
                                        6-Digit Authenticator Code <span className="text-rose-600" aria-hidden="true">*</span>
                                    </label>
                                    <input
                                        id="code"
                                        name="code"
                                        type="text"
                                        inputMode="numeric"
                                        autoComplete="one-time-code"
                                        autoCorrect="off"
                                        autoCapitalize="none"
                                        spellCheck={false}
                                        maxLength={6}
                                        pattern="[0-9]{6}"
                                        required
                                        autoFocus
                                        enterKeyHint="done"
                                        value={data.code}
                                        onChange={(e) => setData('code', e.target.value.replace(/\D/g, '').slice(0, 6))}
                                        aria-invalid={errors.code ? 'true' : undefined}
                                        aria-describedby="otp-hint"
                                        className="min-h-[48px] w-full rounded-lg border border-slate-300 px-4 text-center font-mono text-xl tracking-[0.35em] text-slate-900"
                                    />
                                    <p id="otp-hint" className="text-xs text-slate-500">
                                        Enter the 6-digit code from Google Authenticator, Authy, or 1Password.
                                    </p>
                                    {errors.code && (
                                        <p role="alert" className="text-xs font-medium text-rose-600">
                                            {errors.code}
                                        </p>
                                    )}
                                </div>
                            ) : (
                                <div className="space-y-1.5">
                                    <label htmlFor="recovery_code" className="block text-sm font-semibold text-slate-800">
                                        Single-Use Recovery Code <span className="text-rose-600" aria-hidden="true">*</span>
                                    </label>
                                    <input
                                        id="recovery_code"
                                        name="recovery_code"
                                        type="text"
                                        autoComplete="off"
                                        autoCorrect="off"
                                        autoCapitalize="characters"
                                        spellCheck={false}
                                        required
                                        autoFocus
                                        enterKeyHint="done"
                                        value={data.recovery_code}
                                        onChange={(e) => setData('recovery_code', e.target.value.toUpperCase())}
                                        aria-invalid={errors.recovery_code ? 'true' : undefined}
                                        className="min-h-[48px] w-full rounded-lg border border-slate-300 px-4 text-center font-mono text-base tracking-widest text-slate-900"
                                    />
                                    {errors.recovery_code && (
                                        <p role="alert" className="text-xs font-medium text-rose-600">
                                            {errors.recovery_code}
                                        </p>
                                    )}
                                </div>
                            )}

                            <button
                                type="submit"
                                disabled={processing}
                                className="flex min-h-[48px] w-full items-center justify-center gap-2 rounded-xl bg-sky-600 px-4 text-sm font-semibold text-white hover:bg-sky-700 disabled:opacity-60"
                            >
                                <KeyRound className="h-4 w-4" aria-hidden="true" />
                                <span>{processing ? 'Verifying…' : 'Verify & Continue'}</span>
                            </button>
                        </form>

                        <div className="mt-5 flex items-center justify-between border-t border-slate-200 pt-4 text-xs">
                            <button
                                type="button"
                                onClick={toggleMode}
                                className="font-semibold text-sky-700 hover:underline"
                            >
                                {useRecovery ? 'Use authenticator app code' : 'Use a recovery code instead'}
                            </button>
                            <button
                                type="button"
                                onClick={() => router.post('/logout')}
                                className="font-medium text-slate-500 hover:text-slate-900"
                            >
                                Sign out
                            </button>
                        </div>
                    </main>
                </div>
            </div>
        </>
    );
}
