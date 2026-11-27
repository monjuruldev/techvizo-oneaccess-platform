import { useEffect, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    Activity,
    CheckCircle2,
    KeyRound,
    Lock,
    Mail,
    RefreshCw,
    ShieldAlert,
    ShieldCheck,
    Smartphone,
    User as UserIcon,
} from 'lucide-react';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import ModalDialog from '@/Components/ModalDialog';
import PasswordInput from '@/Components/PasswordInput';
import ResponsiveTable from '@/Components/ResponsiveTable';
import SettingsTabsLayout from '@/Components/SettingsTabsLayout';
import StatusBadge from '@/Components/StatusBadge';
import ToggleSwitch from '@/Components/ToggleSwitch';

export default function ProfileShow({ profile, pendingTwoFactor, pendingEmailTwoFactor, serverTwoFactor, recentLogins }) {
    const { recoveryCodes } = usePage().props;

    const [activeTab, setActiveTab] = useState(
        pendingTwoFactor || pendingEmailTwoFactor || (Array.isArray(recoveryCodes) && recoveryCodes.length > 0)
            ? 'two_factor'
            : 'profile',
    );
    const [disableModalMode, setDisableModalMode] = useState(null); // 'app' | 'email' | null
    const [emailCooldown, setEmailCooldown] = useState(Number(pendingEmailTwoFactor?.cooldown || 0));

    useEffect(() => {
        if (pendingTwoFactor || pendingEmailTwoFactor || (Array.isArray(recoveryCodes) && recoveryCodes.length > 0)) {
            setActiveTab('two_factor');
        }
    }, [pendingTwoFactor, pendingEmailTwoFactor, recoveryCodes]);

    useEffect(() => {
        setEmailCooldown(Number(pendingEmailTwoFactor?.cooldown || 0));
    }, [pendingEmailTwoFactor?.cooldown]);

    useEffect(() => {
        if (emailCooldown <= 0) return;
        const timer = setInterval(() => {
            setEmailCooldown((prev) => (prev > 1 ? prev - 1 : 0));
        }, 1000);
        return () => clearInterval(timer);
    }, [emailCooldown]);

    const profileForm = useForm({
        name: profile.name,
        job_title: profile.job_title || '',
        department: profile.department || '',
        phone: profile.phone || '',
    });

    const passwordForm = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const confirmAppForm = useForm({ code: '' });
    const confirmEmailForm = useForm({ code: '' });
    const disableForm = useForm({ password: '' });

    const serverEnabled = Boolean(serverTwoFactor?.server_enabled ?? true);
    const allowApp = serverEnabled && Boolean(serverTwoFactor?.allow_app ?? true);
    const allowEmail = serverEnabled && Boolean(serverTwoFactor?.allow_email ?? true);
    const appOn = Boolean(profile.two_factor_app_enabled);
    const emailOn = Boolean(profile.two_factor_email_enabled);
    const pendingApp = Boolean(pendingTwoFactor && !appOn);
    const pendingEmail = Boolean(pendingEmailTwoFactor && !emailOn);

    const activeMethodSummary = !serverEnabled
        ? 'Suspended Server-Wide'
        : appOn && emailOn
          ? 'App + Email Active'
          : appOn
            ? 'Authenticator App Active'
            : emailOn
              ? 'Email OTP Active'
              : 'Not Configured';

    const saveProfile = (e) => {
        e.preventDefault();
        profileForm.put('/profile', { preserveScroll: true });
    };

    const savePassword = (e) => {
        e.preventDefault();
        passwordForm.put('/profile/password', {
            preserveScroll: true,
            onSuccess: () => passwordForm.reset(),
        });
    };

    const handleToggleApp = (next) => {
        if (!allowApp) return;
        if (next) {
            if (!pendingApp && !appOn) {
                router.post('/profile/2fa/init', {}, { preserveScroll: true });
            }
            return;
        }
        if (pendingApp) {
            router.post('/profile/2fa/cancel', {}, { preserveScroll: true });
            return;
        }
        if (appOn) {
            disableForm.reset();
            disableForm.clearErrors();
            setDisableModalMode('app');
        }
    };

    const handleToggleEmail = (next) => {
        if (!allowEmail) return;
        if (next) {
            if (!pendingEmail && !emailOn) {
                router.post('/profile/2fa/email/init', {}, { preserveScroll: true });
            }
            return;
        }
        if (pendingEmail) {
            router.post('/profile/2fa/email/cancel', {}, { preserveScroll: true });
            return;
        }
        if (emailOn) {
            disableForm.reset();
            disableForm.clearErrors();
            setDisableModalMode('email');
        }
    };

    const handleConfirmApp = (e) => {
        e.preventDefault();
        confirmAppForm.post('/profile/2fa/confirm', {
            preserveScroll: true,
            onSuccess: () => confirmAppForm.reset(),
        });
    };

    const handleConfirmEmail = (e) => {
        e.preventDefault();
        confirmEmailForm.post('/profile/2fa/email/confirm', {
            preserveScroll: true,
            onSuccess: () => confirmEmailForm.reset(),
        });
    };

    const handleDisableSubmit = (e) => {
        e.preventDefault();
        const url = disableModalMode === 'email' ? '/profile/2fa/email/disable' : '/profile/2fa/disable';
        disableForm.post(url, {
            preserveScroll: true,
            onSuccess: () => {
                disableForm.reset();
                setDisableModalMode(null);
            },
        });
    };

    const tabs = [
        {
            id: 'profile',
            label: 'Personal Details',
            description: 'Name, role & contact info',
            icon: UserIcon,
        },
        {
            id: 'password',
            label: 'Password',
            description: 'Change login password',
            icon: Lock,
        },
        {
            id: 'two_factor',
            label: 'Two-Factor Auth',
            description: 'App TOTP & Email OTP',
            icon: ShieldCheck,
            badge: profile.two_factor_enabled ? 'On' : 'Off',
        },
        {
            id: 'activity',
            label: 'Sign-In Activity',
            description: 'Recent security events',
            icon: Activity,
            badge: (recentLogins || []).length || null,
        },
    ];

    return (
        <AppLayout
            title="Account & Security Settings"
            subtitle="Manage your profile, password, Authenticator App (TOTP), Email Verification 2FA, and recent sign-in activity."
        >
            <Head title="My Profile" />

            <SettingsTabsLayout tabs={tabs} activeTab={activeTab} onChangeTab={setActiveTab}>
                {/* TAB 1: PERSONAL DETAILS */}
                {activeTab === 'profile' && (
                    <section className="rounded-2xl border border-zinc-200/80 bg-white p-6">
                        <div className="border-b border-zinc-100 pb-3.5">
                            <h2 className="text-sm font-semibold text-zinc-950">Personal Details</h2>
                            <p className="text-xs text-zinc-500">Your work identity across the OneAccess workspace.</p>
                        </div>
                        <form onSubmit={saveProfile} className="mt-4 space-y-4">
                            <div className="grid gap-3.5 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <label htmlFor="p-name" className="block text-xs font-medium text-zinc-700">Full Name</label>
                                    <input
                                        id="p-name"
                                        type="text"
                                        required
                                        value={profileForm.data.name}
                                        onChange={(e) => profileForm.setData('name', e.target.value)}
                                        className="min-h-[38px] w-full rounded-lg border border-zinc-300 px-3 text-sm"
                                    />
                                </div>
                                <div className="space-y-1">
                                    <label htmlFor="p-email" className="block text-xs font-medium text-zinc-700">Work Email</label>
                                    <input
                                        id="p-email"
                                        type="email"
                                        disabled
                                        value={profile.email}
                                        className="min-h-[38px] w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 text-sm text-zinc-500"
                                    />
                                </div>
                                <div className="space-y-1">
                                    <label htmlFor="p-title" className="block text-xs font-medium text-zinc-700">Job Title</label>
                                    <input
                                        id="p-title"
                                        type="text"
                                        value={profileForm.data.job_title}
                                        onChange={(e) => profileForm.setData('job_title', e.target.value)}
                                        className="min-h-[38px] w-full rounded-lg border border-zinc-300 px-3 text-sm"
                                    />
                                </div>
                                <div className="space-y-1">
                                    <label htmlFor="p-dept" className="block text-xs font-medium text-zinc-700">Department</label>
                                    <input
                                        id="p-dept"
                                        type="text"
                                        value={profileForm.data.department}
                                        onChange={(e) => profileForm.setData('department', e.target.value)}
                                        className="min-h-[38px] w-full rounded-lg border border-zinc-300 px-3 text-sm"
                                    />
                                </div>
                                <div className="space-y-1 sm:col-span-2">
                                    <label htmlFor="p-phone" className="block text-xs font-medium text-zinc-700">Phone Number</label>
                                    <input
                                        id="p-phone"
                                        type="text"
                                        value={profileForm.data.phone}
                                        onChange={(e) => profileForm.setData('phone', e.target.value)}
                                        className="min-h-[38px] w-full max-w-sm rounded-lg border border-zinc-300 px-3 text-sm"
                                    />
                                </div>
                            </div>

                            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-100 pt-4">
                                <span className="text-xs text-zinc-500">
                                    Role: <strong className="text-zinc-900">{profile.role_label}</strong>
                                </span>
                                <button
                                    type="submit"
                                    disabled={profileForm.processing}
                                    className="min-h-[38px] rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800"
                                >
                                    Save Profile
                                </button>
                            </div>
                        </form>
                    </section>
                )}

                {/* TAB 2: UPDATE PASSWORD */}
                {activeTab === 'password' && (
                    <section className="rounded-2xl border border-zinc-200/80 bg-white p-6">
                        <div className="border-b border-zinc-100 pb-3.5">
                            <h2 className="text-sm font-semibold text-zinc-950">Update Password</h2>
                            <p className="text-xs text-zinc-500">Use at least 10 characters with mixed case and numbers.</p>
                        </div>
                        <form onSubmit={savePassword} className="mt-4 space-y-4">
                            <PasswordInput
                                id="cp-cur"
                                label="Current Password"
                                autoComplete="current-password"
                                required
                                value={passwordForm.data.current_password}
                                onChange={(e) => passwordForm.setData('current_password', e.target.value)}
                                error={passwordForm.errors.current_password}
                            />
                            <div className="grid gap-3.5 sm:grid-cols-2">
                                <PasswordInput
                                    id="cp-new"
                                    label="New Password"
                                    autoComplete="new-password"
                                    required
                                    minLength={10}
                                    value={passwordForm.data.password}
                                    onChange={(e) => passwordForm.setData('password', e.target.value)}
                                    error={passwordForm.errors.password}
                                />
                                <PasswordInput
                                    id="cp-conf"
                                    label="Confirm Password"
                                    autoComplete="new-password"
                                    required
                                    minLength={10}
                                    value={passwordForm.data.password_confirmation}
                                    onChange={(e) => passwordForm.setData('password_confirmation', e.target.value)}
                                />
                            </div>
                            <div className="flex justify-end border-t border-zinc-100 pt-4">
                                <button
                                    type="submit"
                                    disabled={passwordForm.processing}
                                    className="min-h-[38px] rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800"
                                >
                                    Update Password
                                </button>
                            </div>
                        </form>
                    </section>
                )}

                {/* TAB 3: TWO-FACTOR AUTHENTICATION */}
                {activeTab === 'two_factor' && (
                    <section className="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white">
                        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 px-6 py-4">
                            <div className="flex items-center gap-3">
                                <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-zinc-950 text-white">
                                    <ShieldCheck className="h-4.5 w-4.5" aria-hidden="true" />
                                </span>
                                <div>
                                    <h2 className="text-sm font-semibold text-zinc-950">Two-Factor Authentication</h2>
                                    <p className="text-xs text-zinc-500">
                                        Enable Authenticator App, Email Verification Code, or both for maximum account security.
                                    </p>
                                </div>
                            </div>

                            <StatusBadge
                                status={profile.two_factor_enabled ? 'active' : 'pending'}
                                label={activeMethodSummary}
                            />
                        </div>

                        {!serverEnabled && (
                            <div className="mx-6 mt-5 flex items-center gap-2.5 rounded-xl border border-zinc-200 bg-zinc-50 px-4 py-3 text-xs text-zinc-600">
                                <ShieldAlert className="h-4 w-4 shrink-0 text-zinc-500" aria-hidden="true" />
                                <span>Two-Factor Authentication is currently turned Off globally by your Super Administrator in System Settings.</span>
                            </div>
                        )}

                        {serverTwoFactor?.policy_enforced && !profile.two_factor_enabled && (
                            <div className="mx-6 mt-5 flex items-center gap-2.5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900">
                                <ShieldAlert className="h-4 w-4 shrink-0 text-amber-600" aria-hidden="true" />
                                <span>Organisation security policy requires at least one 2FA method active on your account.</span>
                            </div>
                        )}

                        {Array.isArray(recoveryCodes) && recoveryCodes.length > 0 && (
                            <div role="region" aria-label="One-time recovery codes" className="mx-6 mt-5 rounded-xl border border-amber-200 bg-amber-50/90 p-4">
                                <p className="text-xs font-semibold text-amber-950">
                                    Save these backup recovery codes now — they will not be shown again:
                                </p>
                                <div className="mt-2.5 grid grid-cols-2 gap-2 sm:grid-cols-4">
                                    {recoveryCodes.map((c) => (
                                        <code key={c} className="rounded-lg border border-amber-200 bg-white px-2.5 py-1.5 text-center font-mono text-xs font-semibold text-zinc-900">
                                            {c}
                                        </code>
                                    ))}
                                </div>
                            </div>
                        )}

                        <div className="grid gap-5 p-6 lg:grid-cols-2">
                            {/* METHOD 1: AUTHENTICATOR APP (TOTP) */}
                            <div className={`flex flex-col justify-between rounded-2xl border p-5 transition ${appOn || pendingApp ? 'border-zinc-900/20 bg-zinc-50/40' : 'border-zinc-200 bg-white'}`}>
                                <div className="space-y-4">
                                    <div className="flex items-start gap-3">
                                        <span className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-sky-50 text-sky-700 ring-1 ring-sky-200">
                                            <Smartphone className="h-4 w-4" aria-hidden="true" />
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <ToggleSwitch
                                                id="profile-toggle-app"
                                                checked={appOn || pendingApp}
                                                disabled={!allowApp}
                                                onChange={handleToggleApp}
                                                checkedLabel={pendingApp ? 'Setup' : 'On'}
                                                label="Authenticator App (TOTP)"
                                                description="Verify logins using Google Authenticator, 1Password, or Authy."
                                            />
                                        </div>
                                    </div>

                                    {!allowApp && (
                                        <p className="rounded-lg bg-zinc-100 px-3 py-2 text-xs text-zinc-500">
                                            Authenticator App 2FA is disabled in Server Settings.
                                        </p>
                                    )}

                                    {pendingApp && pendingTwoFactor && (
                                        <div className="space-y-4 rounded-xl border border-zinc-200 bg-white p-4">
                                            <div className="flex flex-col items-center gap-4 sm:flex-row">
                                                <div
                                                    className="shrink-0 rounded-xl border border-zinc-200 bg-white p-2 [&>svg]:h-32 [&>svg]:w-32"
                                                    dangerouslySetInnerHTML={{ __html: pendingTwoFactor.qr_svg }}
                                                />
                                                <div className="min-w-0 space-y-2 text-xs">
                                                    <p className="font-semibold text-zinc-900">Scan QR Code</p>
                                                    <p className="text-zinc-500">Or enter this setup key manually into your authenticator app:</p>
                                                    <code className="block rounded-lg bg-zinc-100 px-2.5 py-1.5 font-mono text-[11px] font-semibold text-zinc-900 break-all">
                                                        {pendingTwoFactor.secret}
                                                    </code>
                                                </div>
                                            </div>

                                            <form onSubmit={handleConfirmApp} className="flex flex-wrap items-end gap-2.5 border-t border-zinc-100 pt-3">
                                                <div className="flex-1 min-w-[160px] space-y-1">
                                                    <label htmlFor="totp-verify" className="block text-xs font-medium text-zinc-700">6-Digit Code</label>
                                                    <input
                                                        id="totp-verify"
                                                        type="text"
                                                        inputMode="numeric"
                                                        autoComplete="one-time-code"
                                                        required
                                                        maxLength={10}
                                                        placeholder="123456"
                                                        value={confirmAppForm.data.code}
                                                        onChange={(e) => confirmAppForm.setData('code', e.target.value)}
                                                        className="min-h-[38px] w-full rounded-lg border border-zinc-300 px-3 font-mono text-sm tracking-widest"
                                                    />
                                                    {confirmAppForm.errors.code && (
                                                        <p role="alert" className="text-xs text-rose-600">{confirmAppForm.errors.code}</p>
                                                    )}
                                                </div>
                                                <button
                                                    type="submit"
                                                    disabled={confirmAppForm.processing}
                                                    className="min-h-[38px] rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800"
                                                >
                                                    {confirmAppForm.processing ? 'Verifying…' : 'Activate App 2FA'}
                                                </button>
                                            </form>
                                        </div>
                                    )}

                                    {appOn && (
                                        <div className="space-y-3 rounded-xl border border-emerald-200/80 bg-emerald-50/50 p-4 text-xs">
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="inline-flex items-center gap-1.5 font-semibold text-emerald-800">
                                                    <CheckCircle2 className="h-4 w-4 text-emerald-600" aria-hidden="true" />
                                                    Authenticator App Active
                                                </span>
                                                <span className="text-emerald-700">
                                                    {profile.recovery_codes_remaining} backup code(s) left
                                                </span>
                                            </div>
                                            <div className="flex flex-wrap items-center justify-between gap-2 border-t border-emerald-200/60 pt-2.5">
                                                <span className="text-zinc-600">Need fresh recovery codes?</span>
                                                <button
                                                    type="button"
                                                    onClick={() => router.post('/profile/2fa/recovery-codes', {}, { preserveScroll: true })}
                                                    className="inline-flex items-center gap-1 rounded-lg border border-zinc-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-zinc-800 hover:bg-zinc-50"
                                                >
                                                    <RefreshCw className="h-3 w-3" aria-hidden="true" />
                                                    <span>Regenerate Codes</span>
                                                </button>
                                            </div>
                                        </div>
                                    )}
                                </div>
                            </div>

                            {/* METHOD 2: EMAIL VERIFICATION CODE (OTP) */}
                            <div className={`flex flex-col justify-between rounded-2xl border p-5 transition ${emailOn || pendingEmail ? 'border-zinc-900/20 bg-zinc-50/40' : 'border-zinc-200 bg-white'}`}>
                                <div className="space-y-4">
                                    <div className="flex items-start gap-3">
                                        <span className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-violet-50 text-violet-700 ring-1 ring-violet-200">
                                            <Mail className="h-4 w-4" aria-hidden="true" />
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <ToggleSwitch
                                                id="profile-toggle-email"
                                                checked={emailOn || pendingEmail}
                                                disabled={!allowEmail}
                                                onChange={handleToggleEmail}
                                                checkedLabel={pendingEmail ? 'Verify' : 'On'}
                                                label="Email Verification Code (OTP)"
                                                description={`Receive a single-use 6-digit verification code at ${profile.two_factor_email_masked}.`}
                                            />
                                        </div>
                                    </div>

                                    {!allowEmail && (
                                        <p className="rounded-lg bg-zinc-100 px-3 py-2 text-xs text-zinc-500">
                                            Email OTP 2FA is disabled in Server Settings.
                                        </p>
                                    )}

                                    {pendingEmail && pendingEmailTwoFactor && (
                                        <div className="space-y-3 rounded-xl border border-zinc-200 bg-white p-4">
                                            <p className="text-xs text-zinc-600">
                                                Enter the 6-digit verification code sent to <strong className="text-zinc-900">{pendingEmailTwoFactor.masked_email}</strong>.
                                            </p>

                                            <form onSubmit={handleConfirmEmail} className="flex flex-wrap items-end gap-2.5">
                                                <div className="flex-1 min-w-[160px] space-y-1">
                                                    <label htmlFor="email-otp-verify" className="block text-xs font-medium text-zinc-700">Email 6-Digit Code</label>
                                                    <input
                                                        id="email-otp-verify"
                                                        type="text"
                                                        inputMode="numeric"
                                                        autoComplete="one-time-code"
                                                        required
                                                        maxLength={10}
                                                        placeholder="123456"
                                                        value={confirmEmailForm.data.code}
                                                        onChange={(e) => confirmEmailForm.setData('code', e.target.value)}
                                                        className="min-h-[38px] w-full rounded-lg border border-zinc-300 px-3 font-mono text-sm tracking-widest"
                                                    />
                                                    {confirmEmailForm.errors.email_code && (
                                                        <p role="alert" className="text-xs text-rose-600">{confirmEmailForm.errors.email_code}</p>
                                                    )}
                                                </div>
                                                <button
                                                    type="submit"
                                                    disabled={confirmEmailForm.processing}
                                                    className="min-h-[38px] rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800"
                                                >
                                                    {confirmEmailForm.processing ? 'Verifying…' : 'Activate Email 2FA'}
                                                </button>
                                            </form>

                                            <div className="flex items-center justify-between border-t border-zinc-100 pt-2.5 text-xs">
                                                <span className="text-zinc-400">Code expires in 10 minutes</span>
                                                <button
                                                    type="button"
                                                    disabled={emailCooldown > 0}
                                                    onClick={() => router.post('/profile/2fa/email/init', {}, { preserveScroll: true })}
                                                    className="font-semibold text-zinc-800 hover:underline disabled:text-zinc-400 disabled:no-underline"
                                                >
                                                    {emailCooldown > 0 ? `Resend in ${emailCooldown}s` : 'Resend Code'}
                                                </button>
                                            </div>
                                        </div>
                                    )}

                                    {emailOn && (
                                        <div className="space-y-2 rounded-xl border border-emerald-200/80 bg-emerald-50/50 p-4 text-xs">
                                            <div className="flex items-center gap-1.5 font-semibold text-emerald-800">
                                                <CheckCircle2 className="h-4 w-4 text-emerald-600" aria-hidden="true" />
                                                Email OTP Active
                                            </div>
                                            <p className="text-zinc-600">
                                                Sign-in verification codes are delivered to <strong className="text-zinc-900">{profile.two_factor_email_masked}</strong>.
                                            </p>
                                        </div>
                                    )}
                                </div>
                            </div>
                        </div>
                    </section>
                )}

                {/* TAB 4: RECENT SIGN-IN ACTIVITY */}
                {activeTab === 'activity' && (
                    <section className="space-y-3">
                        <div className="rounded-2xl border border-zinc-200/80 bg-white px-5 py-4">
                            <h2 className="text-sm font-semibold text-zinc-950">Recent Sign-In &amp; Security Events</h2>
                            <p className="text-xs text-zinc-500">Your latest authentication and one-click WordPress access events.</p>
                        </div>
                        <ResponsiveTable
                            caption="Your recent OneAccess authentication activity"
                            headers={['Time', 'Event', 'Status', 'IP Address', 'Details']}
                            isEmpty={!recentLogins || recentLogins.length === 0}
                        >
                            {(recentLogins || []).map((log) => (
                                <tr key={log.id} className="hover:bg-zinc-50/70">
                                    <th scope="row" className="px-4 py-3 text-left text-xs text-zinc-500 whitespace-nowrap">
                                        {formatDateTime(log.created_at)}
                                    </th>
                                    <td data-label="Event" className="px-4 py-3 font-mono text-xs text-zinc-700">{log.event}</td>
                                    <td data-label="Status" className="px-4 py-3"><StatusBadge status={log.status} /></td>
                                    <td data-label="IP" className="px-4 py-3 font-mono text-xs text-zinc-500">{log.ip_address || '—'}</td>
                                    <td data-label="Details" className="px-4 py-3 text-xs text-zinc-700">{log.message}</td>
                                </tr>
                            ))}
                        </ResponsiveTable>
                    </section>
                )}
            </SettingsTabsLayout>

            {/* Modal: Password Confirmation to Turn Off a 2FA Method */}
            <ModalDialog
                open={Boolean(disableModalMode)}
                onClose={() => setDisableModalMode(null)}
                title={disableModalMode === 'email' ? 'Disable Email 2FA' : 'Disable Authenticator App 2FA'}
                description="Confirm your OneAccess account password to turn off this Two-Factor Authentication method."
                maxWidth="max-w-md"
            >
                <form onSubmit={handleDisableSubmit} className="space-y-4">
                    <PasswordInput
                        id="disable-2fa-pass"
                        label="Account Password"
                        autoComplete="current-password"
                        required
                        autoFocus
                        value={disableForm.data.password}
                        onChange={(e) => disableForm.setData('password', e.target.value)}
                        error={disableForm.errors.password}
                    />
                    <div className="flex justify-end gap-2 border-t border-zinc-100 pt-4">
                        <button
                            type="button"
                            onClick={() => setDisableModalMode(null)}
                            className="min-h-[38px] rounded-xl border border-zinc-300 px-4 text-xs font-semibold text-zinc-700"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={disableForm.processing}
                            className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-rose-600 px-4 text-xs font-semibold text-white hover:bg-rose-700"
                        >
                            <KeyRound className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>{disableForm.processing ? 'Disabling…' : 'Confirm Disable'}</span>
                        </button>
                    </div>
                </form>
            </ModalDialog>
        </AppLayout>
    );
}
