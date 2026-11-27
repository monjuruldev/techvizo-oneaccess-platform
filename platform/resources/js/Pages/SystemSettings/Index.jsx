import { useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    Copy,
    GitBranch,
    KeyRound,
    Lock,
    Mail,
    RefreshCw,
    RotateCcw,
    Save,
    Send,
    Server,
    Shield,
    ShieldCheck,
    Smartphone,
    Trash2,
    Unlock,
    UserX,
} from 'lucide-react';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import ModalDialog from '@/Components/ModalDialog';
import PasswordInput from '@/Components/PasswordInput';
import ToggleSwitch from '@/Components/ToggleSwitch';
import WpSecurityPolicyCard from '@/Components/WpSecurityPolicyCard';

export default function SystemSettingsIndex({ settings, wpRoles = {}, github, githubStatus, diagnostics }) {
    const { auth } = usePage().props;
    const [showWebhookModal, setShowWebhookModal] = useState(false);
    const [copiedWebhook, setCopiedWebhook] = useState(false);

    const policyForm = useForm({
        platform_name: settings?.platform_name || 'Techvizo/RMB OneAccess',
        organisation_name: settings?.organisation_name || 'Techvizo/RMB',
        support_email: settings?.support_email || '',
        audit_retention_days: settings?.audit_retention_days ?? 365,
        two_factor_server_enabled: Boolean(settings?.two_factor_server_enabled ?? true),
        allow_2fa_app: Boolean(settings?.allow_2fa_app ?? true),
        allow_2fa_email: Boolean(settings?.allow_2fa_email ?? true),
        enforce_2fa_admins: Boolean(settings?.enforce_2fa_admins ?? true),
        enforce_2fa_all: Boolean(settings?.enforce_2fa_all ?? false),
        block_user_mgmt_admin: Boolean(settings?.block_user_mgmt_admin ?? true),
        block_user_mgmt_super_admin: Boolean(settings?.block_user_mgmt_super_admin ?? true),
        wp_password_rotation_enabled: Boolean(settings?.wp_password_rotation_enabled ?? false),
        wp_password_rotation_roles: Array.isArray(settings?.wp_password_rotation_roles)
            ? settings.wp_password_rotation_roles
            : ['administrator', 'editor', 'author', 'contributor'],
        wp_password_rotation_interval_minutes: settings?.wp_password_rotation_interval_minutes ?? 60,
        wp_session_destroy_after_login: Boolean(settings?.wp_session_destroy_after_login ?? false),
        wp_session_ttl_minutes: settings?.wp_session_ttl_minutes ?? 60,
        mail_mailer: settings?.mail_mailer || 'env',
        mail_host: settings?.mail_host || '',
        mail_port: settings?.mail_port ?? 587,
        mail_encryption: settings?.mail_encryption || 'tls',
        mail_username: settings?.mail_username || '',
        mail_password: '',
        clear_mail_password: false,
        mail_from_address: settings?.mail_from_address || '',
        mail_from_name: settings?.mail_from_name || '',
    });

    const testMailForm = useForm({
        test_email: auth?.user?.email || '',
    });

    const ghForm = useForm({
        github_repo: github?.repo || '',
        github_branch: github?.branch || 'main',
        github_token: '',
        github_auto_deploy_webhook: Boolean(github?.auto_deploy_webhook ?? false),
    });

    const webhookRotateForm = useForm({
        super_admin_password: '',
    });

    const savePolicySettings = (e) => {
        e.preventDefault();
        policyForm.put('/settings', {
            preserveScroll: true,
            onSuccess: () => {
                policyForm.setData((prev) => ({ ...prev, mail_password: '', clear_mail_password: false }));
            },
        });
    };

    const sendTestEmail = (e) => {
        e.preventDefault();
        testMailForm.post('/settings/mail/test', { preserveScroll: true });
    };

    const saveGithub = (e) => {
        e.preventDefault();
        ghForm.put('/settings/github', {
            preserveScroll: true,
            onSuccess: () => ghForm.setData('github_token', ''),
        });
    };

    const handleRotateWebhook = (e) => {
        e.preventDefault();
        webhookRotateForm.post('/settings/github/rotate-webhook', {
            preserveScroll: true,
            onSuccess: () => {
                webhookRotateForm.reset();
                setShowWebhookModal(false);
            },
        });
    };

    const copyWebhookUrl = async () => {
        if (!github?.webhook_url) return;
        try {
            await navigator.clipboard.writeText(github.webhook_url);
            setCopiedWebhook(true);
            setTimeout(() => setCopiedWebhook(false), 1800);
        } catch {
            // Clipboard API restricted outside secure contexts
        }
    };

    const handleServerToggle = (next) => {
        if (next && !policyForm.data.allow_2fa_app && !policyForm.data.allow_2fa_email) {
            policyForm.setData((prev) => ({
                ...prev,
                two_factor_server_enabled: true,
                allow_2fa_app: true,
            }));
            return;
        }
        policyForm.setData('two_factor_server_enabled', next);
    };

    const methodSummary = !policyForm.data.two_factor_server_enabled
        ? 'Disabled Server-Wide'
        : policyForm.data.allow_2fa_app && policyForm.data.allow_2fa_email
          ? 'App (TOTP) + Email OTP'
          : policyForm.data.allow_2fa_app
            ? 'Authenticator App Only'
            : policyForm.data.allow_2fa_email
              ? 'Email OTP Only'
              : 'No Methods Enabled';

    return (
        <AppLayout
            title="System Settings"
            subtitle="Configure server-wide authentication policies, user governance locks, outbound email delivery, and GitHub updates."
            actions={
                <button
                    type="submit"
                    form="system-policy-form"
                    disabled={policyForm.processing}
                    className="inline-flex min-h-[40px] items-center gap-2 rounded-xl bg-zinc-950 px-4 text-sm font-semibold text-white shadow-xs hover:bg-zinc-800 disabled:opacity-60"
                >
                    <Save className="h-4 w-4" aria-hidden="true" />
                    <span>{policyForm.processing ? 'Saving…' : 'Save Settings'}</span>
                </button>
            }
        >
            <Head title="System Settings" />

            <form id="system-policy-form" onSubmit={savePolicySettings} className="space-y-6">
                {/* SECTION 1: TWO-FACTOR AUTHENTICATION & ACCESS GOVERNANCE */}
                <div className="grid gap-6 xl:grid-cols-12">
                    {/* Server Two-Factor Authentication */}
                    <section className="xl:col-span-7 overflow-hidden rounded-2xl border border-zinc-200/80 bg-white">
                        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 px-6 py-4">
                            <div className="flex items-center gap-3">
                                <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-zinc-950 text-white">
                                    <ShieldCheck className="h-4.5 w-4.5" aria-hidden="true" />
                                </span>
                                <div>
                                    <h2 className="text-sm font-semibold text-zinc-950">Two-Factor Authentication</h2>
                                    <p className="text-xs text-zinc-500">Server-wide 2FA availability, methods, and enforcement policy.</p>
                                </div>
                            </div>
                            <span
                                className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold ring-1 ${
                                    policyForm.data.two_factor_server_enabled
                                        ? 'bg-emerald-50 text-emerald-700 ring-emerald-200'
                                        : 'bg-zinc-100 text-zinc-600 ring-zinc-200'
                                }`}
                            >
                                <span
                                    className={`h-1.5 w-1.5 rounded-full ${
                                        policyForm.data.two_factor_server_enabled ? 'bg-emerald-500' : 'bg-zinc-400'
                                    }`}
                                />
                                {methodSummary}
                            </span>
                        </div>

                        <div className="divide-y divide-zinc-100 px-6">
                            <div className="py-4">
                                <ToggleSwitch
                                    id="toggle-2fa-server"
                                    checked={policyForm.data.two_factor_server_enabled}
                                    onChange={handleServerToggle}
                                    label="Server-Wide Two-Factor Authentication"
                                    description="Master switch. Turning this Off suspends 2FA verification challenges and setup requirements across all users."
                                    badge={
                                        <span className="rounded bg-zinc-100 px-1.5 py-0.5 font-mono text-[10px] font-medium text-zinc-700">
                                            Master
                                        </span>
                                    }
                                />
                            </div>

                            <div className="py-4">
                                <ToggleSwitch
                                    id="toggle-2fa-app"
                                    checked={policyForm.data.allow_2fa_app}
                                    disabled={!policyForm.data.two_factor_server_enabled}
                                    onChange={(next) => policyForm.setData('allow_2fa_app', next)}
                                    label="Authenticator App (TOTP)"
                                    description="Allow Google Authenticator, 1Password, or Authy 6-digit rolling codes with single-use backup recovery codes."
                                    badge={
                                        <span className="inline-flex items-center gap-1 rounded bg-sky-50 px-1.5 py-0.5 text-[10px] font-semibold text-sky-700">
                                            <Smartphone className="h-2.5 w-2.5" aria-hidden="true" />
                                            TOTP
                                        </span>
                                    }
                                />
                                {policyForm.errors.allow_2fa_app && (
                                    <p role="alert" className="mt-2 text-xs font-medium text-rose-600">
                                        {policyForm.errors.allow_2fa_app}
                                    </p>
                                )}
                            </div>

                            <div className="py-4">
                                <ToggleSwitch
                                    id="toggle-2fa-email"
                                    checked={policyForm.data.allow_2fa_email}
                                    disabled={!policyForm.data.two_factor_server_enabled}
                                    onChange={(next) => policyForm.setData('allow_2fa_email', next)}
                                    label="Email Verification Code (OTP)"
                                    description="Send single-use 6-digit login verification codes to the employee's registered email address. Users can use Email, App, or both."
                                    badge={
                                        <span className="inline-flex items-center gap-1 rounded bg-violet-50 px-1.5 py-0.5 text-[10px] font-semibold text-violet-700">
                                            <Mail className="h-2.5 w-2.5" aria-hidden="true" />
                                            Email OTP
                                        </span>
                                    }
                                />
                            </div>

                            <div className="py-4">
                                <ToggleSwitch
                                    id="toggle-2fa-admins"
                                    checked={policyForm.data.enforce_2fa_admins}
                                    disabled={!policyForm.data.two_factor_server_enabled}
                                    onChange={(next) => policyForm.setData('enforce_2fa_admins', next)}
                                    label="Require 2FA for Administrators &amp; Super Admins"
                                    description="Administrators must have at least one permitted 2FA method active before signing in or accessing sites."
                                />
                            </div>

                            <div className="py-4">
                                <ToggleSwitch
                                    id="toggle-2fa-all"
                                    checked={policyForm.data.enforce_2fa_all}
                                    disabled={!policyForm.data.two_factor_server_enabled}
                                    onChange={(next) => policyForm.setData('enforce_2fa_all', next)}
                                    label="Require 2FA for All Employees"
                                    description="Mandatory verification policy across all Project Managers, Developers, and Support accounts."
                                />
                            </div>
                        </div>
                    </section>

                    {/* User Creation & Edit Blocking + General Organisation */}
                    <div className="xl:col-span-5 flex flex-col gap-6">
                        <section className="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white">
                            <div className="flex items-center justify-between gap-3 border-b border-zinc-100 px-6 py-4">
                                <div className="flex items-center gap-3">
                                    <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-amber-50 text-amber-700 ring-1 ring-amber-200">
                                        <UserX className="h-4.5 w-4.5" aria-hidden="true" />
                                    </span>
                                    <div>
                                        <h2 className="text-sm font-semibold text-zinc-950">User Creation &amp; Edit Blocking</h2>
                                        <p className="text-xs text-zinc-500">Prevent new user creation or profile edits per admin tier (Default: Blocked).</p>
                                    </div>
                                </div>
                            </div>

                            <div className="divide-y divide-zinc-100 px-6">
                                <div className="py-4">
                                    <ToggleSwitch
                                        id="toggle-block-admin"
                                        checked={policyForm.data.block_user_mgmt_admin}
                                        onChange={(next) => policyForm.setData('block_user_mgmt_admin', next)}
                                        checkedLabel="Blocked"
                                        uncheckedLabel="Allowed"
                                        label="Block Administrator User Create &amp; Edit"
                                        description="When Blocked, users with Administrator role cannot create new employees or edit existing employee profiles."
                                    />
                                </div>

                                <div className="py-4">
                                    <ToggleSwitch
                                        id="toggle-block-super"
                                        checked={policyForm.data.block_user_mgmt_super_admin}
                                        onChange={(next) => policyForm.setData('block_user_mgmt_super_admin', next)}
                                        checkedLabel="Blocked"
                                        uncheckedLabel="Allowed"
                                        label="Block Super Admin User Create &amp; Edit"
                                        description="Safety lock preventing Super Administrators from creating or editing employee accounts until switched to Allowed."
                                    />
                                </div>
                            </div>
                        </section>

                        <section className="rounded-2xl border border-zinc-200/80 bg-white p-6 space-y-4">
                            <div className="border-b border-zinc-100 pb-3">
                                <h2 className="text-sm font-semibold text-zinc-950">Organisation &amp; Retention</h2>
                                <p className="text-xs text-zinc-500">Platform identity, TOTP issuer label, and audit log retention.</p>
                            </div>

                            <div className="grid gap-3.5 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <label htmlFor="s-plat" className="block text-xs font-medium text-zinc-700">Platform Name</label>
                                    <input
                                        id="s-plat"
                                        type="text"
                                        required
                                        value={policyForm.data.platform_name}
                                        onChange={(e) => policyForm.setData('platform_name', e.target.value)}
                                        className="min-h-[38px] w-full rounded-lg border border-zinc-300 px-3 text-sm"
                                    />
                                </div>
                                <div className="space-y-1">
                                    <label htmlFor="s-org" className="block text-xs font-medium text-zinc-700">Organisation Name</label>
                                    <input
                                        id="s-org"
                                        type="text"
                                        required
                                        value={policyForm.data.organisation_name}
                                        onChange={(e) => policyForm.setData('organisation_name', e.target.value)}
                                        className="min-h-[38px] w-full rounded-lg border border-zinc-300 px-3 text-sm"
                                    />
                                </div>
                                <div className="space-y-1">
                                    <label htmlFor="s-email" className="block text-xs font-medium text-zinc-700">Security Support Email</label>
                                    <input
                                        id="s-email"
                                        type="email"
                                        value={policyForm.data.support_email}
                                        onChange={(e) => policyForm.setData('support_email', e.target.value)}
                                        placeholder="security@techvizo.com"
                                        className="min-h-[38px] w-full rounded-lg border border-zinc-300 px-3 text-sm"
                                    />
                                </div>
                                <div className="space-y-1">
                                    <label htmlFor="s-ret" className="block text-xs font-medium text-zinc-700">Log Retention (Days)</label>
                                    <input
                                        id="s-ret"
                                        type="number"
                                        min={30}
                                        max={3650}
                                        required
                                        value={policyForm.data.audit_retention_days}
                                        onChange={(e) => policyForm.setData('audit_retention_days', Number(e.target.value))}
                                        className="min-h-[38px] w-full rounded-lg border border-zinc-300 px-3 text-sm"
                                    />
                                </div>
                            </div>
                        </section>
                    </div>
                </div>

                {/* SECTION 1B: GLOBAL WORDPRESS PASSWORD ROTATION & EPHEMERAL SESSION DESTROYER */}
                <WpSecurityPolicyCard
                    idPrefix="global-wp-sec"
                    title="Global WordPress Password Rotation & Ephemeral Login Sessions"
                    subtitle="Default server-wide security policy for connected WordPress sites. Individual companies can override these rules in Company Settings."
                    data={policyForm.data}
                    setData={policyForm.setData}
                    errors={policyForm.errors}
                    wpRoles={wpRoles}
                />

                {/* SECTION 2: OUTBOUND EMAIL DELIVERY FOR EMAIL OTP */}
                <section className="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 px-6 py-4">
                        <div className="flex items-center gap-3">
                            <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-zinc-100 text-zinc-700">
                                <Mail className="h-4.5 w-4.5" aria-hidden="true" />
                            </span>
                            <div>
                                <h2 className="text-sm font-semibold text-zinc-950">Email Delivery (For Email OTP 2FA)</h2>
                                <p className="text-xs text-zinc-500">Use your server&apos;s `.env` mail configuration or override SMTP directly for cPanel hosting.</p>
                            </div>
                        </div>

                        <span className="rounded-full bg-zinc-100 px-2.5 py-1 text-[11px] font-medium text-zinc-700">
                            Transport: {policyForm.data.mail_mailer === 'env' ? 'Server .env Default' : policyForm.data.mail_mailer.toUpperCase()}
                        </span>
                    </div>

                    <div className="p-6 space-y-5">
                        <div className="grid gap-4 sm:grid-cols-3">
                            <div className="space-y-1">
                                <label htmlFor="m-driver" className="block text-xs font-medium text-zinc-700">Mail Driver</label>
                                <select
                                    id="m-driver"
                                    value={policyForm.data.mail_mailer}
                                    onChange={(e) => policyForm.setData('mail_mailer', e.target.value)}
                                    className="min-h-[40px] w-full rounded-lg border border-zinc-300 bg-white px-3 text-sm"
                                >
                                    <option value="env">Use Server .env Configuration</option>
                                    <option value="smtp">Custom SMTP Server (Recommended for cPanel)</option>
                                    <option value="sendmail">PHP / Server Sendmail</option>
                                    <option value="log">Local Laravel Log (Testing Only)</option>
                                </select>
                            </div>
                            <div className="space-y-1">
                                <label htmlFor="m-from-addr" className="block text-xs font-medium text-zinc-700">From Address</label>
                                <input
                                    id="m-from-addr"
                                    type="email"
                                    value={policyForm.data.mail_from_address}
                                    onChange={(e) => policyForm.setData('mail_from_address', e.target.value)}
                                    placeholder="no-reply@techvizo.com"
                                    className="min-h-[40px] w-full rounded-lg border border-zinc-300 px-3 text-sm"
                                />
                            </div>
                            <div className="space-y-1">
                                <label htmlFor="m-from-name" className="block text-xs font-medium text-zinc-700">From Display Name</label>
                                <input
                                    id="m-from-name"
                                    type="text"
                                    value={policyForm.data.mail_from_name}
                                    onChange={(e) => policyForm.setData('mail_from_name', e.target.value)}
                                    placeholder="Techvizo/RMB OneAccess"
                                    className="min-h-[40px] w-full rounded-lg border border-zinc-300 px-3 text-sm"
                                />
                            </div>
                        </div>

                        {policyForm.data.mail_mailer === 'smtp' && (
                            <div className="grid gap-4 rounded-xl border border-zinc-200/80 bg-zinc-50/70 p-4 sm:grid-cols-2 lg:grid-cols-5">
                                <div className="space-y-1 lg:col-span-2">
                                    <label htmlFor="m-host" className="block text-xs font-medium text-zinc-700">SMTP Host</label>
                                    <input
                                        id="m-host"
                                        type="text"
                                        value={policyForm.data.mail_host}
                                        onChange={(e) => policyForm.setData('mail_host', e.target.value)}
                                        placeholder="mail.yourdomain.com"
                                        className="min-h-[38px] w-full rounded-lg border border-zinc-300 bg-white px-3 text-sm"
                                    />
                                </div>
                                <div className="space-y-1">
                                    <label htmlFor="m-port" className="block text-xs font-medium text-zinc-700">Port</label>
                                    <input
                                        id="m-port"
                                        type="number"
                                        min={1}
                                        max={65535}
                                        value={policyForm.data.mail_port}
                                        onChange={(e) => policyForm.setData('mail_port', Number(e.target.value))}
                                        className="min-h-[38px] w-full rounded-lg border border-zinc-300 bg-white px-3 text-sm"
                                    />
                                </div>
                                <div className="space-y-1">
                                    <label htmlFor="m-enc" className="block text-xs font-medium text-zinc-700">Encryption</label>
                                    <select
                                        id="m-enc"
                                        value={policyForm.data.mail_encryption}
                                        onChange={(e) => policyForm.setData('mail_encryption', e.target.value)}
                                        className="min-h-[38px] w-full rounded-lg border border-zinc-300 bg-white px-3 text-sm"
                                    >
                                        <option value="tls">STARTTLS (587)</option>
                                        <option value="ssl">SSL / TLS (465)</option>
                                        <option value="none">None</option>
                                    </select>
                                </div>
                                <div className="space-y-1">
                                    <label htmlFor="m-user" className="block text-xs font-medium text-zinc-700">SMTP Username</label>
                                    <input
                                        id="m-user"
                                        type="text"
                                        value={policyForm.data.mail_username}
                                        onChange={(e) => policyForm.setData('mail_username', e.target.value)}
                                        placeholder="smtp-user"
                                        className="min-h-[38px] w-full rounded-lg border border-zinc-300 bg-white px-3 text-sm"
                                    />
                                </div>
                                <div className="space-y-1 sm:col-span-2 lg:col-span-5">
                                    <div className="flex items-center justify-between gap-2">
                                        <label htmlFor="m-pass" className="block text-xs font-medium text-zinc-700">
                                            SMTP Password {settings?.mail_password_set && <span className="text-emerald-700 font-semibold">(Encrypted &amp; saved)</span>}
                                        </label>
                                        {settings?.mail_password_set && (
                                            <label className="inline-flex items-center gap-1.5 text-xs text-zinc-500">
                                                <input
                                                    type="checkbox"
                                                    checked={policyForm.data.clear_mail_password}
                                                    onChange={(e) => policyForm.setData('clear_mail_password', e.target.checked)}
                                                />
                                                <span>Clear saved password</span>
                                            </label>
                                        )}
                                    </div>
                                    <input
                                        id="m-pass"
                                        type="password"
                                        autoComplete="new-password"
                                        value={policyForm.data.mail_password}
                                        onChange={(e) => policyForm.setData('mail_password', e.target.value)}
                                        placeholder={settings?.mail_password_set ? 'Leave blank to keep existing encrypted password' : 'Enter SMTP password'}
                                        className="min-h-[38px] w-full rounded-lg border border-zinc-300 bg-white px-3 text-sm"
                                    />
                                </div>
                            </div>
                        )}

                        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-100 pt-4">
                            <p className="text-xs text-zinc-500">
                                Save any SMTP changes above before sending a test verification email.
                            </p>
                            <button
                                type="submit"
                                disabled={policyForm.processing}
                                className="inline-flex min-h-[38px] items-center gap-2 rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800 disabled:opacity-60"
                            >
                                <Save className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>{policyForm.processing ? 'Saving…' : 'Save All Policies & Mail'}</span>
                            </button>
                        </div>
                    </div>
                </section>
            </form>

            {/* Quick Test Email Dispatch */}
            <section className="rounded-2xl border border-zinc-200/80 bg-white px-6 py-4">
                <form onSubmit={sendTestEmail} className="flex flex-wrap items-end gap-3">
                    <div className="min-w-[240px] flex-1 space-y-1">
                        <label htmlFor="test-mail-addr" className="block text-xs font-semibold text-zinc-700">
                            Test 2FA Email Delivery
                        </label>
                        <input
                            id="test-mail-addr"
                            type="email"
                            value={testMailForm.data.test_email}
                            onChange={(e) => testMailForm.setData('test_email', e.target.value)}
                            placeholder="recipient@example.com"
                            className="min-h-[38px] w-full rounded-lg border border-zinc-300 px-3 text-sm"
                        />
                    </div>
                    <button
                        type="submit"
                        disabled={testMailForm.processing}
                        className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl border border-zinc-300 bg-white px-4 text-xs font-semibold text-zinc-800 hover:bg-zinc-50 disabled:opacity-60"
                    >
                        <Send className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>{testMailForm.processing ? 'Sending…' : 'Send Test OTP Email'}</span>
                    </button>
                </form>
            </section>

            {/* SECTION 3: GITHUB SELF-UPDATER & RUNTIME DIAGNOSTICS */}
            <div className="grid gap-6 xl:grid-cols-12">
                <section className="xl:col-span-7 overflow-hidden rounded-2xl border border-zinc-200/80 bg-white">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 px-6 py-4">
                        <div className="flex items-center gap-3">
                            <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-zinc-100 text-zinc-700">
                                <GitBranch className="h-4.5 w-4.5" aria-hidden="true" />
                            </span>
                            <div>
                                <h2 className="text-sm font-semibold text-zinc-950">GitHub Self-Updater</h2>
                                <p className="text-xs text-zinc-500">Pull verified platform releases from GitHub or trigger webhook deploys.</p>
                            </div>
                        </div>

                        {githubStatus?.update_available ? (
                            <span className="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-1 text-[11px] font-semibold text-amber-800 ring-1 ring-amber-200">
                                Update Available {githubStatus?.latest_remote_short_sha ? `(${githubStatus.latest_remote_short_sha})` : ''}
                            </span>
                        ) : (
                            <span className="inline-flex items-center gap-1.5 rounded-full bg-zinc-100 px-2.5 py-1 text-[11px] font-medium text-zinc-600">
                                {githubStatus?.current_short_sha ? `Commit ${githubStatus.current_short_sha}` : 'Up to date'}
                            </span>
                        )}
                    </div>

                    <form onSubmit={saveGithub} className="p-6 space-y-4">
                        {githubStatus?.is_locked && (
                            <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900">
                                <div className="flex items-center gap-2">
                                    <AlertTriangle className="h-4 w-4 shrink-0 text-amber-600" aria-hidden="true" />
                                    <span>An update lock is currently active on this instance.</span>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => router.post('/settings/github/unlock')}
                                    className="inline-flex min-h-[30px] items-center gap-1 rounded-lg bg-amber-700 px-2.5 text-[11px] font-semibold text-white hover:bg-amber-800"
                                >
                                    <Unlock className="h-3 w-3" aria-hidden="true" />
                                    Unlock Updater
                                </button>
                            </div>
                        )}

                        {github?.last_update_status === 'failure' && github?.last_update_output && (
                            <div className="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-800">
                                <strong>Updater error:</strong> {github.last_update_output}
                            </div>
                        )}

                        <div className="border-b border-zinc-100 pb-4">
                            <ToggleSwitch
                                id="gh-auto"
                                checked={ghForm.data.github_auto_deploy_webhook}
                                onChange={(next) => ghForm.setData('github_auto_deploy_webhook', next)}
                                label="Auto-Deploy on Signed GitHub Webhook"
                                description="Automatically pull and build when GitHub delivers a valid HMAC-signed push webhook."
                            />
                        </div>

                        <div className="grid gap-3.5 sm:grid-cols-2">
                            <div className="space-y-1">
                                <label htmlFor="gh-repo" className="block text-xs font-medium text-zinc-700">Repository (`owner/repo`)</label>
                                <input
                                    id="gh-repo"
                                    type="text"
                                    required
                                    value={ghForm.data.github_repo}
                                    onChange={(e) => ghForm.setData('github_repo', e.target.value)}
                                    placeholder="monjuruldev/techvizo-oneaccess-platform"
                                    className="min-h-[38px] w-full rounded-lg border border-zinc-300 px-3 font-mono text-xs"
                                />
                                {ghForm.errors.github_repo && <p role="alert" className="text-xs text-rose-600">{ghForm.errors.github_repo}</p>}
                            </div>
                            <div className="space-y-1">
                                <label htmlFor="gh-branch" className="block text-xs font-medium text-zinc-700">Branch</label>
                                <input
                                    id="gh-branch"
                                    type="text"
                                    required
                                    value={ghForm.data.github_branch}
                                    onChange={(e) => ghForm.setData('github_branch', e.target.value)}
                                    className="min-h-[38px] w-full rounded-lg border border-zinc-300 px-3 font-mono text-xs"
                                />
                            </div>
                            <div className="space-y-1 sm:col-span-2">
                                <label htmlFor="gh-token" className="block text-xs font-medium text-zinc-700">
                                    GitHub Personal Access Token {github?.has_token && <span className="text-emerald-700 font-semibold">(Configured)</span>}
                                </label>
                                <input
                                    id="gh-token"
                                    type="password"
                                    autoComplete="new-password"
                                    value={ghForm.data.github_token}
                                    onChange={(e) => ghForm.setData('github_token', e.target.value)}
                                    placeholder={github?.has_token ? 'Leave blank to keep stored token' : 'Optional for public repos; required for private repos'}
                                    className="min-h-[38px] w-full rounded-lg border border-zinc-300 px-3 text-sm"
                                />
                            </div>
                        </div>

                        {github?.webhook_url && (
                            <div className="rounded-xl border border-zinc-200/80 bg-zinc-50 px-3.5 py-2.5 text-xs">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <span className="font-medium text-zinc-700">
                                        Webhook Endpoint ({github?.webhook_secret ? 'Secret Configured' : 'No Secret'})
                                    </span>
                                    <div className="flex items-center gap-2">
                                        <button
                                            type="button"
                                            onClick={copyWebhookUrl}
                                            className="inline-flex items-center gap-1 rounded-md border border-zinc-300 bg-white px-2 py-1 text-[11px] font-semibold text-zinc-700 hover:bg-zinc-100"
                                        >
                                            <Copy className="h-3 w-3" aria-hidden="true" />
                                            <span>{copiedWebhook ? 'Copied' : 'Copy URL'}</span>
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => setShowWebhookModal(true)}
                                            className="inline-flex items-center gap-1 rounded-md border border-zinc-300 bg-white px-2 py-1 text-[11px] font-semibold text-zinc-700 hover:bg-zinc-100"
                                        >
                                            <RotateCcw className="h-3 w-3" aria-hidden="true" />
                                            <span>Rotate Secret</span>
                                        </button>
                                    </div>
                                </div>
                                <code className="mt-1.5 block truncate font-mono text-[11px] text-zinc-600">{github.webhook_url}</code>
                            </div>
                        )}

                        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-zinc-100 pt-4">
                            <div className="flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    onClick={() => router.post('/settings/github/check')}
                                    className="inline-flex min-h-[36px] items-center gap-1.5 rounded-xl border border-zinc-300 bg-white px-3 text-xs font-semibold text-zinc-800 hover:bg-zinc-50"
                                >
                                    <RefreshCw className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>Check Updates</span>
                                </button>
                                <button
                                    type="button"
                                    disabled={!github?.repo || githubStatus?.is_locked}
                                    onClick={() => router.post('/settings/github/update')}
                                    className="inline-flex min-h-[36px] items-center gap-1.5 rounded-xl border border-sky-200 bg-sky-50 px-3 text-xs font-semibold text-sky-900 hover:bg-sky-100 disabled:opacity-50"
                                >
                                    <span>Deploy Latest Commit</span>
                                </button>
                            </div>
                            <button
                                type="submit"
                                disabled={ghForm.processing}
                                className="inline-flex min-h-[36px] items-center gap-1.5 rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800"
                            >
                                <Save className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Save GitHub Config</span>
                            </button>
                        </div>

                        {(github?.last_check_at || github?.last_update_at) && (
                            <p className="text-[11px] text-zinc-400">
                                Last checked: {formatDateTime(github.last_check_at)} • Last deployed: {formatDateTime(github.last_update_at)}
                            </p>
                        )}
                    </form>
                </section>

                {/* Runtime Diagnostics & Maintenance */}
                <section className="xl:col-span-5 flex flex-col justify-between rounded-2xl border border-zinc-200/80 bg-white p-6 space-y-5">
                    <div className="space-y-4">
                        <div className="flex items-center gap-3 border-b border-zinc-100 pb-3">
                            <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-zinc-100 text-zinc-700">
                                <Server className="h-4.5 w-4.5" aria-hidden="true" />
                            </span>
                            <div>
                                <h2 className="text-sm font-semibold text-zinc-950">Runtime Diagnostics &amp; Maintenance</h2>
                                <p className="text-xs text-zinc-500">Environment versions, transport security, and log cleanup.</p>
                            </div>
                        </div>

                        <dl className="grid gap-3 text-xs sm:grid-cols-2">
                            {Object.entries(diagnostics || {}).map(([key, val]) => (
                                <div key={key} className="rounded-xl border border-zinc-200/70 bg-zinc-50/60 px-3 py-2.5">
                                    <dt className="text-[11px] font-medium capitalize text-zinc-500">
                                        {key.replaceAll('_', ' ')}
                                    </dt>
                                    <dd className="mt-0.5 truncate font-mono text-xs font-semibold text-zinc-900">
                                        {typeof val === 'boolean' ? (val ? 'Yes' : 'No') : String(val ?? '—')}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </div>

                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-100 pt-4">
                        <div>
                            <p className="text-xs font-semibold text-zinc-900">Prune Old Activity Logs</p>
                            <p className="text-[11px] text-zinc-500">Delete logs older than {policyForm.data.audit_retention_days} days.</p>
                        </div>
                        <button
                            type="button"
                            onClick={() => router.post('/settings/prune-logs')}
                            className="inline-flex min-h-[36px] items-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 px-3.5 text-xs font-semibold text-rose-700 hover:bg-rose-100"
                        >
                            <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Prune Logs</span>
                        </button>
                    </div>
                </section>
            </div>

            {/* Rotate Webhook Secret Modal */}
            <ModalDialog
                open={showWebhookModal}
                onClose={() => {
                    setShowWebhookModal(false);
                    webhookRotateForm.reset();
                }}
                title="Rotate GitHub Webhook Secret"
                description="Authorize with your Super Administrator password to generate a new HMAC webhook signing secret."
                maxWidth="max-w-md"
            >
                <form onSubmit={handleRotateWebhook} className="space-y-4">
                    <PasswordInput
                        id="wh-rotate-pass"
                        label="Super Administrator Password"
                        required
                        autoFocus
                        value={webhookRotateForm.data.super_admin_password}
                        onChange={(e) => webhookRotateForm.setData('super_admin_password', e.target.value)}
                        error={webhookRotateForm.errors.super_admin_password}
                    />
                    <div className="flex justify-end gap-2 border-t border-zinc-100 pt-4">
                        <button
                            type="button"
                            onClick={() => setShowWebhookModal(false)}
                            className="min-h-[38px] rounded-xl border border-zinc-300 px-4 text-xs font-semibold text-zinc-700"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={webhookRotateForm.processing}
                            className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800"
                        >
                            <KeyRound className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Rotate Secret</span>
                        </button>
                    </div>
                </form>
            </ModalDialog>
        </AppLayout>
    );
}
