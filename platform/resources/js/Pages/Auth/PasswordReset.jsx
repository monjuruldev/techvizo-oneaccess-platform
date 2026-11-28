import { Head, Link, useForm, usePage } from '@inertiajs/react';
import BrandLogo from '@/Components/BrandLogo';
import PasswordInput from '@/Components/PasswordInput';

export default function PasswordReset({ token = '', email = '' }) {
    const { flash, appName } = usePage().props;
    const brandName = appName || 'ShieldPass';
    const resetting = token !== '';
    const title = resetting ? 'Set a new password' : 'Reset your password';
    const { data, setData, post, processing, errors, reset } = useForm({
        email,
        token,
        password: '',
        password_confirmation: '',
    });

    function submit(event) {
        event.preventDefault();
        post(resetting ? '/reset-password' : '/forgot-password', {
            onFinish: () => reset('password', 'password_confirmation'),
        });
    }

    return (
        <main className="mx-auto w-full max-w-md px-6 py-10">
            <Head title={title} />
            <Link href="/login" className="inline-block" aria-label={`Back to ${brandName} sign in`}>
                <BrandLogo name={brandName} size="lg" />
            </Link>
            <h1 className="mb-2 mt-9 text-2xl font-semibold tracking-tight text-zinc-950">{title}</h1>
            <p className="mb-6 text-sm text-zinc-600">
                {resetting ? 'Use at least ten characters with mixed case and a number.' : 'We’ll send a reset link to your work email.'}
            </p>
            {flash?.success && <p role="status" className="mb-5 rounded-xl bg-emerald-50 p-3 text-sm text-emerald-900">{flash.success}</p>}
            <form onSubmit={submit} className="space-y-4">
                <div>
                    <label htmlFor="reset-email" className="mb-1.5 block text-sm font-medium text-zinc-800">Work email</label>
                    <input
                        id="reset-email"
                        type="email"
                        autoComplete="username"
                        required
                        aria-invalid={Boolean(errors.email)}
                        aria-describedby={errors.email ? 'reset-email-error' : undefined}
                        value={data.email}
                        onChange={(event) => setData('email', event.target.value)}
                        className="min-h-[44px] w-full rounded-xl border border-zinc-300 px-3 text-zinc-950"
                    />
                    {errors.email && <p id="reset-email-error" role="alert" className="mt-1 text-xs text-rose-700">{errors.email}</p>}
                </div>
                {resetting && (
                    <>
                        <PasswordInput id="new-password" label="New password" autoComplete="new-password" required
                            value={data.password} onChange={(event) => setData('password', event.target.value)} error={errors.password} />
                        <PasswordInput id="confirm-password" label="Confirm new password" autoComplete="new-password" required
                            value={data.password_confirmation} onChange={(event) => setData('password_confirmation', event.target.value)} />
                        <Link href="/forgot-password" className="block text-sm font-medium text-sky-700 underline">Request a new link</Link>
                    </>
                )}
                <button disabled={processing} className="min-h-[44px] w-full rounded-xl bg-zinc-950 px-4 text-sm font-semibold text-white disabled:opacity-60">
                    {resetting ? 'Set password' : 'Send reset link'}
                </button>
            </form>
            <Link href="/login" className="mt-6 inline-block text-sm font-medium text-sky-700 underline">Back to sign in</Link>
        </main>
    );
}
