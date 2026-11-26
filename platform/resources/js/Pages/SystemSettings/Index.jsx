import { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { AlertTriangle, Check, Copy, Database, DownloadCloud, GitBranch, RefreshCw, Server, Shield, Trash2, Unlock } from 'lucide-react';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import ModalDialog from '@/Components/ModalDialog';
import RotateSecretModal from '@/Components/RotateSecretModal';
import StatusBadge from '@/Components/StatusBadge';

export default function SystemSettingsIndex({ settings, github, githubStatus, diagnostics }) {
    const [showConfirmUpdate, setShowConfirmUpdate] = useState(false);
    const [showRotateWebhook, setShowRotateWebhook] = useState(false);
    const [copiedField, setCopiedField] = useState(null);

    const form = useForm({
        platform_name: settings.platform_name,
        organisation_name: settings.organisation_name,
        enforce_2fa_all: settings.enforce_2fa_all,
        enforce_2fa_admins: settings.enforce_2fa_admins,
        audit_retention_days: settings.audit_retention_days,
        support_email: settings.support_email || '',
    });

    const ghForm = useForm({
        github_repo: github.repo || '',
        github_branch: github.branch || 'main',
        github_token: '',
        github_auto_deploy_webhook: Boolean(github.auto_deploy_webhook),
    });

    const copyText = async (key, text) => {
        try {
            await navigator.clipboard.writeText(text);
            setCopiedField(key);
            setTimeout(() => setCopiedField(null), 2000);
        } catch {
            // Manual copy fallback
        }
    };

    return (
        <AppLayout
            title="System Settings"
            subtitle="Super Administrator platform configuration, live server updates via private GitHub, 2FA policy, and diagnostics."
        >
            <Head title="System Settings" />

            {/* Live Server Update via Private GitHub */}
            <section className="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <div className="flex items-center gap-2.5">
                            <GitBranch className="h-5 w-5 text-sky-600" aria-hidden="true" />
                            <h2 className="text-lg font-bold text-slate-900">Platform Updates via GitHub (Private Repository)</h2>
                        </div>
                        <p className="mt-1 text-sm text-slate-500">
                            Pull the latest code directly from your private GitHub repository onto your live server, run database migrations, clear caches, and repackage the WordPress plugin automatically.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {githubStatus.is_locked && (
                            <button
                                type="button"
                                onClick={() => router.post('/settings/github/unlock')}
                                className="inline-flex min-h-[40px] items-center gap-1.5 rounded-xl border border-amber-300 bg-amber-50 px-3.5 text-sm font-semibold text-amber-900 hover:bg-amber-100"
                            >
                                <Unlock className="h-4 w-4" aria-hidden="true" />
                                <span>Reset Lock</span>
                            </button>
                        )}
                        <button
                            type="button"
                            onClick={() => router.post('/settings/github/check')}
                            className="inline-flex min-h-[40px] items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-800 hover:bg-slate-100"
                        >
                            <RefreshCw className="h-4 w-4" aria-hidden="true" />
                            <span>Check for Updates</span>
                        </button>
                        <button
                            type="button"
                            onClick={() => setShowConfirmUpdate(true)}
                            className="inline-flex min-h-[40px] items-center gap-1.5 rounded-xl bg-sky-600 px-4 text-sm font-semibold text-white hover:bg-sky-700"
                        >
                            <DownloadCloud className="h-4 w-4" aria-hidden="true" />
                            <span>Update Live Server Now</span>
                        </button>
                    </div>
                </div>

                {(githubStatus.is_locked || github.last_update_status === 'failure') && (
                    <div
                        role="alert"
                        className={`mt-4 flex flex-wrap items-start justify-between gap-3 rounded-xl border px-4 py-3 text-xs ${
                            github.last_update_status === 'failure'
                                ? 'border-rose-200 bg-rose-50 text-rose-900'
                                : 'border-amber-200 bg-amber-50 text-amber-900'
                        }`}
                    >
                        <div className="flex items-start gap-2.5">
                            <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                            <div className="space-y-1">
                                <p className="font-semibold">
                                    {githubStatus.is_locked
                                        ? 'Platform update lock is currently held (or left over from an interrupted request).'
                                        : 'The previous live server update failed.'}
                                </p>
                                {github.last_update_output && (
                                    <p className="font-mono text-[11px] opacity-90">
                                        {String(github.last_update_output).split('\n').slice(-2).join(' ')}
                                    </p>
                                )}
                            </div>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                onClick={() => router.post('/settings/github/unlock')}
                                className="inline-flex min-h-[34px] items-center gap-1.5 rounded-lg border border-current/25 bg-white px-3 text-xs font-semibold hover:bg-slate-50"
                            >
                                <Unlock className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Clear Stuck Lock</span>
                            </button>
                        </div>
                    </div>
                )}

                {/* Current vs Latest Commit Status Strip */}
                <div className="mt-5 grid gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 text-xs sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <span className="font-semibold text-slate-500 uppercase">Installed Version</span>
                        <div className="mt-1 font-mono text-sm font-bold text-slate-900">
                            {githubStatus.current_short_sha || 'Initial Build'}
                            {githubStatus.current_branch && (
                                <span className="ml-1.5 font-sans text-xs font-medium text-slate-500">({githubStatus.current_branch})</span>
                            )}
                        </div>
                        <div className="mt-0.5 text-[11px] text-slate-500">
                            Update engine: <strong className="uppercase">{githubStatus.mode}</strong>
                        </div>
                    </div>

                    <div>
                        <span className="font-semibold text-slate-500 uppercase">Latest on GitHub</span>
                        <div className="mt-1 flex items-center gap-2">
                            <span className="font-mono text-sm font-bold text-slate-900">
                                {githubStatus.latest_remote_short_sha || 'Not checked'}
                            </span>
                            {githubStatus.latest_remote_short_sha && (
                                <StatusBadge
                                    status={githubStatus.update_available ? 'warning' : 'active'}
                                    label={githubStatus.update_available ? 'Update Available' : 'Up to date'}
                                />
                            )}
                        </div>
                        {github.latest_remote_message && (
                            <div className="mt-0.5 truncate text-[11px] text-slate-600" title={github.latest_remote_message}>
                                {github.latest_remote_message}
                            </div>
                        )}
                    </div>

                    <div>
                        <span className="font-semibold text-slate-500 uppercase">Last Checked</span>
                        <div className="mt-1 text-slate-800">{formatDateTime(github.last_check_at)}</div>
                    </div>

                    <div>
                        <span className="font-semibold text-slate-500 uppercase">Last Server Update</span>
                        <div className="mt-1 flex items-center gap-2">
                            <span className="text-slate-800">{formatDateTime(github.last_update_at)}</span>
                            {github.last_update_status && <StatusBadge status={github.last_update_status} />}
                        </div>
                    </div>
                </div>

                {/* GitHub Repository & Webhook Config Form */}
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        ghForm.put('/settings/github', { onSuccess: () => ghForm.reset('github_token') });
                    }}
                    className="mt-5 grid gap-5 lg:grid-cols-2"
                >
                    <div className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <label htmlFor="gh-repo" className="block text-sm font-semibold text-slate-800">
                                    GitHub Repository (owner/repo) *
                                </label>
                                <input
                                    id="gh-repo"
                                    type="text"
                                    required
                                    autoCorrect="off"
                                    autoCapitalize="none"
                                    spellCheck={false}
                                    placeholder="monjuruldev/techvizo-oneaccess-platform"
                                    value={ghForm.data.github_repo}
                                    onChange={(e) => ghForm.setData('github_repo', e.target.value)}
                                    className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5 font-mono text-sm"
                                />
                                {ghForm.errors.github_repo && <p role="alert" className="text-xs text-rose-600">{ghForm.errors.github_repo}</p>}
                            </div>

                            <div className="space-y-1.5">
                                <label htmlFor="gh-branch" className="block text-sm font-semibold text-slate-800">
                                    Deploy Branch *
                                </label>
                                <input
                                    id="gh-branch"
                                    type="text"
                                    required
                                    autoCorrect="off"
                                    autoCapitalize="none"
                                    spellCheck={false}
                                    value={ghForm.data.github_branch}
                                    onChange={(e) => ghForm.setData('github_branch', e.target.value)}
                                    className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5 font-mono text-sm"
                                />
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="gh-token" className="block text-sm font-semibold text-slate-800">
                                GitHub Personal Access Token (PAT) for Private Repo
                            </label>
                            <input
                                id="gh-token"
                                type="password"
                                autoComplete="new-password"
                                placeholder={github.has_token ? 'Encrypted token saved (leave blank to keep)' : 'github_pat_... (Contents: Read-only scope)'}
                                value={ghForm.data.github_token}
                                onChange={(e) => ghForm.setData('github_token', e.target.value)}
                                className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5 font-mono text-sm"
                            />
                            <p className="text-xs text-slate-500">
                                Encrypted at rest in MySQL using your Laravel <code>APP_KEY</code>. Required for pulling private GitHub repositories.
                            </p>
                        </div>

                        <label className="flex items-start gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3.5 text-sm text-slate-800">
                            <input
                                type="checkbox"
                                checked={ghForm.data.github_auto_deploy_webhook}
                                onChange={(e) => ghForm.setData('github_auto_deploy_webhook', e.target.checked)}
                                className="mt-1 h-4 w-4 accent-sky-600"
                            />
                            <span>
                                <strong className="block">Enable Automatic Updates via GitHub Push Webhook</strong>
                                <span className="text-xs text-slate-500">
                                    Automatically triggers a live server update whenever you push to the configured branch on GitHub.
                                </span>
                            </span>
                        </label>

                        <button type="submit" disabled={ghForm.processing} className="min-h-[42px] rounded-xl bg-slate-900 px-5 text-sm font-semibold text-white hover:bg-sky-600">
                            {ghForm.processing ? 'Saving…' : 'Save GitHub Update Settings'}
                        </button>
                    </div>

                    {/* GitHub Webhook Details & Last Log */}
                    <div className="space-y-4">
                        <div className="rounded-xl border border-slate-200 bg-slate-50 p-4 text-xs space-y-3">
                            <div className="flex items-center justify-between">
                                <span className="font-bold text-slate-800">GitHub Webhook Setup (Optional Auto-Deploy)</span>
                                <button
                                    type="button"
                                    onClick={() => setShowRotateWebhook(true)}
                                    className="font-semibold text-sky-700 hover:underline"
                                >
                                    Rotate Secret
                                </button>
                            </div>

                            <div>
                                <span className="block font-semibold text-slate-500">Payload URL (Content-Type: application/json)</span>
                                <div className="mt-1 flex items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2">
                                    <code className="break-all font-mono text-slate-900">{github.webhook_url}</code>
                                    <button type="button" onClick={() => copyText('wh_url', github.webhook_url)} className="shrink-0 text-sky-700">
                                        {copiedField === 'wh_url' ? <Check className="h-4 w-4" /> : <Copy className="h-4 w-4" />}
                                    </button>
                                </div>
                            </div>

                            <div>
                                <span className="block font-semibold text-slate-500">Webhook Secret</span>
                                <div className="mt-1 flex items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2">
                                    <code className="break-all font-mono text-slate-900">{github.webhook_secret}</code>
                                    <button type="button" onClick={() => copyText('wh_sec', github.webhook_secret)} className="shrink-0 text-sky-700">
                                        {copiedField === 'wh_sec' ? <Check className="h-4 w-4" /> : <Copy className="h-4 w-4" />}
                                    </button>
                                </div>
                            </div>
                        </div>

                        {github.last_update_output && (
                            <div className="rounded-xl bg-slate-900 p-3.5 text-[11px] text-slate-200">
                                <p className="mb-1.5 font-semibold text-sky-400">Last Update Output:</p>
                                <pre className="max-h-36 overflow-auto whitespace-pre-wrap font-mono">{github.last_update_output}</pre>
                            </div>
                        )}
                    </div>
                </form>
            </section>

            <div className="grid gap-6 lg:grid-cols-3">
                {/* Organisation & Security Configuration Form */}
                <section className="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs lg:col-span-2">
                    <div className="flex items-center gap-2">
                        <Shield className="h-5 w-5 text-sky-600" aria-hidden="true" />
                        <h2 className="text-lg font-bold text-slate-900">Organisation &amp; Security Policy</h2>
                    </div>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.put('/settings');
                        }}
                        className="mt-5 space-y-5"
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <label htmlFor="sys-pname" className="block text-sm font-semibold text-slate-800">Platform Name *</label>
                                <input id="sys-pname" type="text" required value={form.data.platform_name} onChange={(e) => form.setData('platform_name', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5" />
                            </div>
                            <div className="space-y-1.5">
                                <label htmlFor="sys-org" className="block text-sm font-semibold text-slate-800">Organisation Name *</label>
                                <input id="sys-org" type="text" required value={form.data.organisation_name} onChange={(e) => form.setData('organisation_name', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5" />
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <label htmlFor="sys-email" className="block text-sm font-semibold text-slate-800">Internal Support Email</label>
                                <input id="sys-email" type="email" value={form.data.support_email} onChange={(e) => form.setData('support_email', e.target.value)} className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5" />
                            </div>
                            <div className="space-y-1.5">
                                <label htmlFor="sys-ret" className="block text-sm font-semibold text-slate-800">Audit Log Retention (days)</label>
                                <input id="sys-ret" type="number" min={30} max={3650} value={form.data.audit_retention_days} onChange={(e) => form.setData('audit_retention_days', Number(e.target.value))} className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5" />
                            </div>
                        </div>

                        <fieldset className="space-y-3 rounded-xl border border-slate-200 bg-slate-50 p-4">
                            <legend className="px-1 text-xs font-semibold text-slate-600 uppercase">Two-Factor Enforcement</legend>
                            <label className="flex items-start gap-3 text-sm text-slate-800">
                                <input
                                    type="checkbox"
                                    checked={form.data.enforce_2fa_admins}
                                    onChange={(e) => form.setData('enforce_2fa_admins', e.target.checked)}
                                    className="mt-1 h-4 w-4 accent-sky-600"
                                />
                                <span>
                                    <strong className="block">Require 2FA for Super Administrators &amp; Administrators</strong>
                                    <span className="text-xs text-slate-500">Admins without 2FA will be directed to enroll on My Profile before accessing dashboards.</span>
                                </span>
                            </label>
                            <label className="flex items-start gap-3 text-sm text-slate-800">
                                <input
                                    type="checkbox"
                                    checked={form.data.enforce_2fa_all}
                                    onChange={(e) => form.setData('enforce_2fa_all', e.target.checked)}
                                    className="mt-1 h-4 w-4 accent-sky-600"
                                />
                                <span>
                                    <strong className="block">Require 2FA for All Employees</strong>
                                    <span className="text-xs text-slate-500">Enforces TOTP 2FA across every role including Project Managers and Developers.</span>
                                </span>
                            </label>
                        </fieldset>

                        <div className="flex justify-end">
                            <button type="submit" disabled={form.processing} className="min-h-[44px] rounded-xl bg-slate-900 px-5 text-sm font-semibold text-white hover:bg-sky-600">
                                {form.processing ? 'Saving…' : 'Save System Settings'}
                            </button>
                        </div>
                    </form>
                </section>

                {/* Infrastructure & cPanel Cron Diagnostics */}
                <section className="space-y-4">
                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <div className="flex items-center gap-2">
                            <Server className="h-5 w-5 text-sky-600" aria-hidden="true" />
                            <h2 className="text-base font-bold text-slate-900">Runtime Diagnostics</h2>
                        </div>

                        <dl className="mt-4 space-y-2.5 text-xs">
                            <div className="flex justify-between">
                                <dt className="text-slate-500">PHP / Laravel</dt>
                                <dd className="font-mono font-semibold text-slate-900">{diagnostics.php_version} / {diagnostics.laravel_version}</dd>
                            </div>
                            <div className="flex justify-between">
                                <dt className="text-slate-500">Environment</dt>
                                <dd className="font-mono font-semibold uppercase text-slate-900">{diagnostics.app_env}</dd>
                            </div>
                            <div className="flex justify-between">
                                <dt className="text-slate-500">Database / Session</dt>
                                <dd className="font-mono font-semibold text-slate-900">{diagnostics.db_driver} / {diagnostics.session_driver}</dd>
                            </div>
                            <div className="flex justify-between">
                                <dt className="text-slate-500">Session Timeout</dt>
                                <dd className="font-semibold text-slate-900">{diagnostics.session_lifetime_mins} mins</dd>
                            </div>
                            <div className="flex items-center justify-between">
                                <dt className="text-slate-500">Web Installer Lock</dt>
                                <dd><StatusBadge status={diagnostics.installed_locked ? 'active' : 'warning'} label={diagnostics.installed_locked ? 'Locked' : 'Unlocked'} /></dd>
                            </div>
                            <div className="flex justify-between">
                                <dt className="text-slate-500">Cron Heartbeat</dt>
                                <dd className="text-slate-700">{diagnostics.last_cron_heartbeat ? formatDateTime(diagnostics.last_cron_heartbeat) : 'Not detected yet'}</dd>
                            </div>
                        </dl>

                        <div className="mt-4 rounded-xl bg-slate-900 p-3 text-[11px] text-slate-200">
                            <p className="font-semibold text-sky-400">Required cPanel Cron Command (every minute):</p>
                            <code className="mt-1 block break-all font-mono">
                                * * * * * cd /path/to/oneaccess/platform &amp;&amp; php artisan schedule:run &gt;&gt; /dev/null 2&gt;&amp;1
                            </code>
                        </div>
                    </div>

                    <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                        <div className="flex items-center gap-2">
                            <Database className="h-5 w-5 text-slate-600" aria-hidden="true" />
                            <h2 className="text-base font-bold text-slate-900">Audit Storage Maintenance</h2>
                        </div>
                        <p className="mt-2 text-xs text-slate-600">
                            Total audit rows stored: <strong>{diagnostics.total_audit_rows}</strong>. Retention policy: <strong>{settings.audit_retention_days} days</strong>.
                        </p>
                        <button
                            type="button"
                            onClick={() => router.post('/settings/prune-logs')}
                            className="mt-3 inline-flex min-h-[38px] w-full items-center justify-center gap-2 rounded-xl border border-slate-300 bg-slate-50 px-3 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                        >
                            <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Prune Expired Audit Logs</span>
                        </button>
                    </div>
                </section>
            </div>

            <ModalDialog
                open={showConfirmUpdate}
                onClose={() => setShowConfirmUpdate(false)}
                title="Update Live Server From GitHub?"
                description={`This will pull the latest code from ${github.repo || 'your configured GitHub repository'} (${github.branch}), run database migrations, clear caches, and repackage the WordPress plugin archive while preserving your .env and storage data.`}
                maxWidth="max-w-lg"
            >
                <div className="flex justify-end gap-3 pt-2">
                    <button
                        type="button"
                        autoFocus
                        onClick={() => setShowConfirmUpdate(false)}
                        className="min-h-[42px] rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        onClick={() => {
                            setShowConfirmUpdate(false);
                            router.post('/settings/github/update', { force_unlock: true });
                        }}
                        className="min-h-[42px] rounded-xl bg-sky-600 px-4 text-sm font-semibold text-white hover:bg-sky-700"
                    >
                        Run Platform Update Now
                    </button>
                </div>
            </ModalDialog>
            <RotateSecretModal
                open={showRotateWebhook}
                onClose={() => setShowRotateWebhook(false)}
                postUrl="/settings/github/rotate-webhook"
                title="Rotate GitHub Webhook Secret?"
                description="Generates a new HMAC webhook secret for GitHub push auto-deployments. Update the secret inside your GitHub repository webhook settings afterwards."
                safeNote="Connected WordPress websites will remain connected without interruption."
                submitLabel="Rotate Webhook Secret"
            />
        </AppLayout>
    );
}
