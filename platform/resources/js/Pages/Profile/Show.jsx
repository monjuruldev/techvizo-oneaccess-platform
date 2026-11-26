import { Head, router, useForm } from '@inertiajs/react';
import { KeyRound, ShieldCheck, ShieldOff } from 'lucide-react';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import PasswordInput from '@/Components/PasswordInput';
import ResponsiveTable from '@/Components/ResponsiveTable';
import StatusBadge from '@/Components/StatusBadge';

export default function ProfileShow({ profile, pendingTwoFactor, recentLogins }) {
    const profileForm = useForm({
        name: profile.name,
        email: profile.email,
        job_title: profile.job_title || '',
        department: profile.department || '',
        phone: profile.phone || '',
    });

    const passwordForm = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const confirm2faForm = useForm({
        code: '',
    });

    const disable2faForm = useForm({
        password: '',
    });

    return (
        <AppLayout
            title="My Profile & Security"
            subtitle="Manage your personal details, password, and two-factor authentication (TOTP)."
        >
            <Head title="My Profile" />

            <div className="grid gap-6 lg:grid-cols-2">
                {/* Profile Details */}
                <section className="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs">
                    <h2 className="text-base font-bold text-slate-900">Account Information</h2>
                    <p className="mt-0.5 text-xs text-slate-500">Platform Role: <strong>{profile.role_label}</strong></p>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            profileForm.put('/profile');
                        }}
                        className="mt-4 space-y-4"
                    >
                        <div className="space-y-1.5">
                            <label htmlFor="pr-name" className="block text-sm font-semibold text-slate-800">Full Name *</label>
                            <input id="pr-name" type="text" required value={profileForm.data.name} onChange={(e) => profileForm.setData('name', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5" />
                            {profileForm.errors.name && <p role="alert" className="text-xs text-rose-600">{profileForm.errors.name}</p>}
                        </div>
                        <div className="space-y-1.5">
                            <label htmlFor="pr-email" className="block text-sm font-semibold text-slate-800">Work Email *</label>
                            <input id="pr-email" type="email" required value={profileForm.data.email} onChange={(e) => profileForm.setData('email', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5" />
                            {profileForm.errors.email && <p role="alert" className="text-xs text-rose-600">{profileForm.errors.email}</p>}
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <label htmlFor="pr-title" className="block text-sm font-semibold text-slate-800">Job Title</label>
                                <input id="pr-title" type="text" value={profileForm.data.job_title} onChange={(e) => profileForm.setData('job_title', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5" />
                            </div>
                            <div className="space-y-1.5">
                                <label htmlFor="pr-dept" className="block text-sm font-semibold text-slate-800">Department</label>
                                <input id="pr-dept" type="text" value={profileForm.data.department} onChange={(e) => profileForm.setData('department', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5" />
                            </div>
                        </div>
                        <button type="submit" disabled={profileForm.processing} className="min-h-[42px] rounded-xl bg-slate-900 px-5 text-sm font-semibold text-white hover:bg-sky-600">
                            Save Profile
                        </button>
                    </form>
                </section>

                {/* Change Password */}
                <section className="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs">
                    <h2 className="text-base font-bold text-slate-900">Change Central Password</h2>
                    <p className="mt-0.5 text-xs text-slate-500">Use a strong unique password of at least 10 characters.</p>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            passwordForm.put('/profile/password', { onSuccess: () => passwordForm.reset() });
                        }}
                        className="mt-4 space-y-4"
                    >
                        <PasswordInput
                            id="pw-curr"
                            name="current_password"
                            label="Current Password"
                            autoComplete="current-password"
                            required
                            value={passwordForm.data.current_password}
                            onChange={(e) => passwordForm.setData('current_password', e.target.value)}
                            error={passwordForm.errors.current_password}
                        />
                        <PasswordInput
                            id="pw-new"
                            name="password"
                            label="New Password"
                            autoComplete="new-password"
                            required
                            minLength={10}
                            hint="Min 10 characters with uppercase, lowercase, and numbers."
                            value={passwordForm.data.password}
                            onChange={(e) => passwordForm.setData('password', e.target.value)}
                            error={passwordForm.errors.password}
                        />
                        <PasswordInput
                            id="pw-conf"
                            name="password_confirmation"
                            label="Confirm New Password"
                            autoComplete="new-password"
                            required
                            minLength={10}
                            value={passwordForm.data.password_confirmation}
                            onChange={(e) => passwordForm.setData('password_confirmation', e.target.value)}
                        />
                        <button type="submit" disabled={passwordForm.processing} className="min-h-[42px] rounded-xl bg-slate-900 px-5 text-sm font-semibold text-white hover:bg-sky-600">
                            Update Password
                        </button>
                    </form>
                </section>
            </div>

            {/* Two-Factor Authentication (FR-11) */}
            <section className="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 className="text-lg font-bold text-slate-900">Two-Factor Authentication (TOTP)</h2>
                        <p className="text-xs text-slate-500">
                            Protects your central OneAccess account with a time-based 6-digit authenticator code and single-use recovery codes.
                        </p>
                    </div>
                    <StatusBadge
                        status={profile.two_factor_enabled ? 'active' : 'pending'}
                        label={profile.two_factor_enabled ? '2FA Active' : 'Not Enabled'}
                    />
                </div>

                {profile.two_factor_enabled ? (
                    <div className="mt-5 grid gap-6 md:grid-cols-2">
                        <div className="rounded-xl border border-emerald-200 bg-emerald-50/70 p-4 text-sm text-emerald-900">
                            <div className="flex items-center gap-2 font-semibold">
                                <ShieldCheck className="h-5 w-5 text-emerald-600" aria-hidden="true" />
                                <span>Two-factor authentication is protecting your account</span>
                            </div>
                            <p className="mt-2 text-xs text-emerald-800">
                                Enabled on {formatDateTime(profile.two_factor_confirmed_at)} • {profile.recovery_codes_remaining} recovery code(s) remaining.
                            </p>
                            <button
                                type="button"
                                onClick={() => router.post('/profile/2fa/recovery-codes')}
                                className="mt-4 inline-flex min-h-[38px] items-center gap-1.5 rounded-lg border border-emerald-300 bg-white px-3.5 text-xs font-semibold text-emerald-900 hover:bg-emerald-100"
                            >
                                <KeyRound className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Regenerate Recovery Codes</span>
                            </button>
                        </div>

                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                disable2faForm.post('/profile/2fa/disable', { onSuccess: () => disable2faForm.reset() });
                            }}
                            className="space-y-3 rounded-xl border border-slate-200 p-4"
                        >
                            <h3 className="text-sm font-bold text-slate-900">Disable 2FA</h3>
                            <PasswordInput
                                id="dis-2fa-pw"
                                name="password"
                                label="Confirm Current Password"
                                autoComplete="current-password"
                                required
                                value={disable2faForm.data.password}
                                onChange={(e) => disable2faForm.setData('password', e.target.value)}
                                error={disable2faForm.errors.disable_password}
                            />
                            <button
                                type="submit"
                                disabled={disable2faForm.processing}
                                className="inline-flex min-h-[40px] items-center gap-1.5 rounded-lg border border-rose-300 bg-rose-50 px-4 text-xs font-semibold text-rose-700 hover:bg-rose-100"
                            >
                                <ShieldOff className="h-4 w-4" aria-hidden="true" />
                                <span>Disable 2FA</span>
                            </button>
                        </form>
                    </div>
                ) : pendingTwoFactor ? (
                    <div className="mt-5 grid gap-6 md:grid-cols-2">
                        <div className="flex flex-col items-center rounded-xl border border-slate-200 bg-slate-50 p-5 text-center">
                            <div
                                className="rounded-xl bg-white p-3 shadow-xs"
                                dangerouslySetInnerHTML={{ __html: pendingTwoFactor.qr_svg }}
                            />
                            <p className="mt-3 text-xs text-slate-600">Manual setup key:</p>
                            <code className="mt-1 rounded-md bg-white px-3 py-1 font-mono text-xs font-bold text-slate-900">
                                {pendingTwoFactor.secret}
                            </code>
                        </div>

                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                confirm2faForm.post('/profile/2fa/confirm', { onSuccess: () => confirm2faForm.reset() });
                            }}
                            className="flex flex-col justify-center space-y-4"
                        >
                            <div className="space-y-1.5">
                                <label htmlFor="tfa-confirm" className="block text-sm font-semibold text-slate-800">
                                    Enter 6-Digit Verification Code *
                                </label>
                                <input
                                    id="tfa-confirm"
                                    name="code"
                                    type="text"
                                    inputMode="numeric"
                                    autoComplete="one-time-code"
                                    maxLength={6}
                                    pattern="[0-9]{6}"
                                    required
                                    value={confirm2faForm.data.code}
                                    onChange={(e) => confirm2faForm.setData('code', e.target.value.replace(/\D/g, '').slice(0, 6))}
                                    className="min-h-[46px] w-full rounded-lg border border-slate-300 px-4 font-mono text-lg tracking-[0.3em]"
                                />
                                {confirm2faForm.errors.code && <p role="alert" className="text-xs text-rose-600">{confirm2faForm.errors.code}</p>}
                            </div>

                            <button type="submit" disabled={confirm2faForm.processing} className="min-h-[44px] rounded-xl bg-sky-600 px-5 text-sm font-semibold text-white hover:bg-sky-700">
                                Confirm &amp; Activate 2FA
                            </button>
                        </form>
                    </div>
                ) : (
                    <div className="mt-4">
                        <button
                            type="button"
                            onClick={() => router.post('/profile/2fa/init')}
                            className="inline-flex min-h-[44px] items-center gap-2 rounded-xl bg-sky-600 px-5 text-sm font-semibold text-white hover:bg-sky-700"
                        >
                            <ShieldCheck className="h-4 w-4" aria-hidden="true" />
                            <span>Enable Two-Factor Authentication</span>
                        </button>
                    </div>
                )}
            </section>

            {/* Personal Login History */}
            <section className="space-y-3">
                <h2 className="text-lg font-bold text-slate-900">Your Recent Login Activity</h2>
                <ResponsiveTable
                    caption="Your recent login events"
                    headers={['Time', 'Website', 'Event', 'Status', 'IP', 'Details']}
                    isEmpty={recentLogins.length === 0}
                    emptyText="No login events recorded yet."
                >
                    {recentLogins.map((log) => (
                        <tr key={log.id}>
                            <th scope="row" className="px-4 py-3 text-left text-xs text-slate-500 whitespace-nowrap">{formatDateTime(log.created_at)}</th>
                            <td data-label="Website" className="px-4 py-3 text-xs text-slate-800">{log.website?.name || 'Central Platform'}</td>
                            <td data-label="Event" className="px-4 py-3 font-mono text-xs text-slate-600">{log.event}</td>
                            <td data-label="Status" className="px-4 py-3"><StatusBadge status={log.status} /></td>
                            <td data-label="IP" className="px-4 py-3 font-mono text-xs text-slate-500">{log.ip_address || '—'}</td>
                            <td data-label="Details" className="px-4 py-3 text-xs text-slate-600">{log.message}</td>
                        </tr>
                    ))}
                </ResponsiveTable>
            </section>
        </AppLayout>
    );
}
