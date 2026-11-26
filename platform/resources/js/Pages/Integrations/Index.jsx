import { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, Check, CheckCircle2, Copy, Download, KeyRound, Plug, RefreshCw, Rocket, Shield, Trash2, Upload } from 'lucide-react';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import ModalDialog from '@/Components/ModalDialog';
import Pagination from '@/Components/Pagination';
import ResponsiveTable from '@/Components/ResponsiveTable';
import RotateSecretModal from '@/Components/RotateSecretModal';
import StatusBadge from '@/Components/StatusBadge';

export default function IntegrationsIndex({ settings, registrationKey, plugin, releases, outdatedSites = [], platformUrl, connectedCount, totalCount }) {
    const releaseRows = releases?.data || [];
    const [showPublish, setShowPublish] = useState(false);
    const [showRotateKey, setShowRotateKey] = useState(false);
    const [copiedRegKey, setCopiedRegKey] = useState(false);

    const copyRegKey = async () => {
        try {
            await navigator.clipboard.writeText(registrationKey);
            setCopiedRegKey(true);
            setTimeout(() => setCopiedRegKey(false), 2000);
        } catch {
            // Manual copy fallback
        }
    };

    const form = useForm({
        require_https: settings.require_https,
        token_ttl_seconds: settings.token_ttl_seconds,
        clock_skew_seconds: settings.clock_skew_seconds,
        http_timeout_seconds: settings.http_timeout_seconds,
        rate_limit_login_per_min: settings.rate_limit_login_per_min,
        health_check_interval_mins: settings.health_check_interval_mins,
    });

    const releaseForm = useForm({
        version: '',
        plugin_zip: null,
        requires_wp: '6.0',
        tested_up_to: '6.7',
        requires_php: '7.4',
        changelog: '',
        activate_now: true,
    });

    const handleSave = (e) => {
        e.preventDefault();
        form.put('/integrations');
    };

    const handlePublishRelease = (e) => {
        e.preventDefault();
        releaseForm.post('/integrations/releases', {
            forceFormData: true,
            onSuccess: () => {
                releaseForm.reset();
                setShowPublish(false);
            },
        });
    };

    return (
        <AppLayout
            title="Integration Settings"
            subtitle="Manage Techvizo/RMB Connect WordPress plugin update releases and signed authentication security parameters."
            actions={
                <button
                    type="button"
                    onClick={() => setShowPublish(true)}
                    className="inline-flex min-h-[42px] items-center gap-2 rounded-xl bg-slate-900 px-4 text-sm font-semibold text-white hover:bg-sky-600"
                >
                    <Upload className="h-4 w-4" aria-hidden="true" />
                    <span>Publish Plugin Update Release</span>
                </button>
            }
        >
            <Head title="Integration Settings" />

            {/* WordPress Connector Download & Live Release Card */}
            <section className="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="max-w-2xl">
                        <div className="inline-flex items-center gap-2 rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-800">
                            <CheckCircle2 className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Active Live Release v{plugin.version} • {connectedCount} / {totalCount} sites connected</span>
                        </div>
                        <h2 className="mt-3 text-xl font-bold text-slate-900">WordPress Connector Plugin: {plugin.name}</h2>
                        <p className="mt-1 text-sm text-slate-600">
                            Install this connector on every WordPress or WooCommerce client website. Connected sites automatically check OneAccess for signed plugin updates and can one-click upgrade directly inside WordPress Admin.
                        </p>
                    </div>

                    <div className="flex flex-col items-end gap-2">
                        {plugin.available ? (
                            <a
                                href={plugin.download_url}
                                className="inline-flex min-h-[46px] items-center gap-2 rounded-xl bg-sky-600 px-5 text-sm font-semibold text-white shadow-xs hover:bg-sky-700"
                            >
                                <Download className="h-4 w-4" aria-hidden="true" />
                                <span>Download v{plugin.version} ({plugin.size_kb} KB)</span>
                            </a>
                        ) : (
                            <span className="rounded-xl border border-amber-300 bg-amber-50 px-4 py-2 text-xs font-semibold text-amber-800">
                                Package missing — publish a release or run scripts/build-wp-plugin.sh
                            </span>
                        )}
                        <span className="text-xs text-slate-500">Update API: <code className="font-mono">{plugin.update_endpoint}</code></span>
                    </div>
                </div>

                {plugin.sha256 && (
                    <div className="mt-4 rounded-xl bg-slate-50 px-4 py-2.5 text-xs text-slate-600">
                        <strong className="text-slate-800">Active Release SHA-256:</strong>{' '}
                        <code className="font-mono break-all">{plugin.sha256}</code>
                    </div>
                )}

                {outdatedSites.length > 0 && (
                    <div role="status" className="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900">
                        <div className="flex items-center gap-2 font-bold">
                            <AlertTriangle className="h-4 w-4 text-amber-600" aria-hidden="true" />
                            <span>{outdatedSites.length} connected website(s) are running an older version than v{plugin.version}:</span>
                        </div>
                        <ul className="mt-2 flex flex-wrap gap-2">
                            {outdatedSites.map((s) => (
                                <li key={s.id}>
                                    <Link
                                        href={`/websites/${s.id}`}
                                        className="inline-flex items-center gap-1.5 rounded-lg border border-amber-300 bg-white px-2.5 py-1 font-semibold text-amber-950 hover:bg-amber-100"
                                    >
                                        <span>{s.name}</span>
                                        <span className="font-mono text-[11px] text-amber-700">v{s.plugin_version}</span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}

                <ol className="mt-5 grid gap-3 text-xs text-slate-700 md:grid-cols-4">
                    {[
                        ['1. Register Website', 'Go to Client Websites → Add Client Website and copy the Site Key + Pairing Token.'],
                        ['2. Install Plugin', 'In WordPress Admin → Plugins → Add New → Upload Plugin, upload techvizo-rmb-connect.zip and activate.'],
                        ['3. Pair & Verify', `Open Settings → OneAccess Connect, enter ${platformUrl} with your credentials, and click Pair & Connect.`],
                        ['4. Auto-Updates', 'Whenever you publish a new release below, connected WordPress sites receive native one-click update notices automatically.'],
                    ].map(([title, body]) => (
                        <li key={title} className="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
                            <p className="font-bold text-slate-900">{title}</p>
                            <p className="mt-1 leading-relaxed text-slate-600">{body}</p>
                        </li>
                    ))}
                </ol>
            </section>

            {/* OneAccess Connection API Key Card */}
            <section className="rounded-2xl border border-sky-200 bg-sky-50/70 p-5 shadow-xs">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <div className="flex items-center gap-2">
                            <KeyRound className="h-5 w-5 text-sky-700" aria-hidden="true" />
                            <h2 className="text-base font-bold text-slate-900">OneAccess Connection API Key (One-Click WP Connect)</h2>
                        </div>
                        <p className="mt-1 text-xs text-slate-600">
                            Install <strong>Techvizo/RMB Connect</strong> on any WordPress site, paste this single API Key, and click <strong>Connect Website</strong>. No other fields required—the website registers itself, syncs plugins &amp; themes, and locks removal. Rotating this API Key only issues a new key for future connections and <strong>keeps all currently connected sites online</strong>.
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={() => setShowRotateKey(true)}
                        className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl border border-amber-300 bg-white px-3.5 text-xs font-semibold text-amber-900 hover:bg-amber-50"
                    >
                        <RefreshCw className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Rotate API Key</span>
                    </button>
                </div>
                <div className="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-sky-200 bg-white px-4 py-3">
                    <code className="break-all font-mono text-xs font-bold text-slate-900">{registrationKey}</code>
                    <button
                        type="button"
                        onClick={copyRegKey}
                        className="inline-flex min-h-[34px] items-center gap-1.5 rounded-lg bg-slate-900 px-3 text-xs font-semibold text-white hover:bg-sky-600"
                    >
                        {copiedRegKey ? <Check className="h-3.5 w-3.5" /> : <Copy className="h-3.5 w-3.5" />}
                        <span>{copiedRegKey ? 'Copied' : 'Copy API Key'}</span>
                    </button>
                </div>
            </section>

            {/* Plugin Update Release Management Table */}
            <section className="space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 className="text-lg font-bold text-slate-900">Plugin Update Releases ({releases?.total ?? releaseRows.length})</h2>
                        <p className="text-xs text-slate-500">
                            Upload new versions of <code>techvizo-rmb-connect.zip</code> to roll out updates across all connected WordPress sites, or roll back by activating a previous release.
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={() => setShowPublish(true)}
                        className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-sky-600 px-4 text-xs font-semibold text-white hover:bg-sky-700"
                    >
                        <Rocket className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Upload New Release</span>
                    </button>
                </div>

                <ResponsiveTable
                    caption="Published WordPress connector plugin releases"
                    headers={['Version', 'Status', 'Compatibility', 'Size / Checksum', 'Downloads', 'Published', 'Changelog', 'Actions']}
                    isEmpty={releaseRows.length === 0}
                    emptyText="No plugin releases published yet. Click 'Publish Plugin Update Release' to upload your first ZIP release."
                >
                    {releaseRows.map((rel) => (
                        <tr key={rel.id} className="hover:bg-slate-50/80">
                            <th scope="row" className="px-4 py-3.5 text-left font-mono text-sm font-bold text-slate-900 whitespace-nowrap">
                                v{rel.version}
                            </th>
                            <td data-label="Status" className="px-4 py-3.5">
                                <StatusBadge status={rel.is_active ? 'active' : 'archived'} label={rel.is_active ? 'Active Live' : 'Archived'} />
                            </td>
                            <td data-label="Compatibility" className="px-4 py-3.5 text-xs text-slate-600 whitespace-nowrap">
                                WP {rel.requires_wp}–{rel.tested_up_to}<br />
                                PHP {rel.requires_php}+
                            </td>
                            <td data-label="Checksum" className="px-4 py-3.5 text-xs text-slate-600">
                                <div>{rel.size_kb} KB</div>
                                <code className="font-mono text-[11px] text-slate-400" title={rel.sha256}>
                                    {rel.sha256.slice(0, 14)}…
                                </code>
                            </td>
                            <td data-label="Downloads" className="px-4 py-3.5 text-xs font-semibold text-slate-800">
                                {rel.download_count}
                            </td>
                            <td data-label="Published" className="px-4 py-3.5 text-xs text-slate-500 whitespace-nowrap">
                                <div>{formatDateTime(rel.published_at)}</div>
                                <div className="text-[11px]">by {rel.uploaded_by}</div>
                            </td>
                            <td data-label="Changelog" className="px-4 py-3.5 max-w-xs text-xs whitespace-pre-line text-slate-600">
                                {rel.changelog || '—'}
                            </td>
                            <td data-label="Actions" className="px-4 py-3.5 whitespace-nowrap">
                                <div className="flex flex-wrap items-center justify-end gap-1.5">
                                    {!rel.is_active && (
                                        <button
                                            type="button"
                                            onClick={() => router.post(`/integrations/releases/${rel.id}/activate`)}
                                            className="inline-flex min-h-[32px] items-center rounded-lg bg-emerald-600 px-2.5 text-xs font-semibold text-white hover:bg-emerald-700"
                                        >
                                            Set Active
                                        </button>
                                    )}
                                    <a
                                        href={rel.download_url}
                                        className="inline-flex min-h-[32px] items-center gap-1 rounded-lg border border-slate-300 bg-white px-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                                    >
                                        <Download className="h-3.5 w-3.5" aria-hidden="true" />
                                        <span>ZIP</span>
                                    </a>
                                    {!rel.is_active && (
                                        <button
                                            type="button"
                                            onClick={() => router.delete(`/integrations/releases/${rel.id}`)}
                                            aria-label={`Delete release v${rel.version}`}
                                            className="inline-flex min-h-[32px] items-center rounded-lg border border-rose-300 bg-rose-50 px-2 text-xs font-semibold text-rose-700 hover:bg-rose-100"
                                        >
                                            <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                                        </button>
                                    )}
                                </div>
                            </td>
                        </tr>
                    ))}
                </ResponsiveTable>
                <Pagination paginator={releases} />
            </section>

            {/* Security & Protocol Parameters */}
            <section className="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs">
                <div className="flex items-center gap-2.5">
                    <Shield className="h-5 w-5 text-sky-600" aria-hidden="true" />
                    <h2 className="text-lg font-bold text-slate-900">Signed Authentication &amp; API Security</h2>
                </div>
                <p className="mt-1 text-sm text-slate-500">
                    Controls short-lived token expiration, replay protection windows, rate limits, and transport security.
                </p>

                <form onSubmit={handleSave} className="mt-5 space-y-5">
                    <div className="flex items-start gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4">
                        <input
                            id="int-https"
                            type="checkbox"
                            checked={form.data.require_https}
                            onChange={(e) => form.setData('require_https', e.target.checked)}
                            className="mt-1 h-4 w-4 accent-sky-600"
                        />
                        <label htmlFor="int-https" className="text-sm text-slate-800">
                            <span className="font-semibold">Enforce HTTPS-Only Communication</span>
                            <span className="mt-0.5 block text-xs text-slate-500">
                                Rejects website registration, health checks, and one-click token issuance for any non-HTTPS URL. Disable only for local staging tests.
                            </span>
                        </label>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <div className="space-y-1.5">
                            <label htmlFor="int-ttl" className="block text-sm font-semibold text-slate-800">SSO Token Lifetime (seconds)</label>
                            <input
                                id="int-ttl"
                                type="number"
                                min={15}
                                max={300}
                                value={form.data.token_ttl_seconds}
                                onChange={(e) => form.setData('token_ttl_seconds', Number(e.target.value))}
                                className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5"
                            />
                            <p className="text-xs text-slate-500">Recommended: 60 seconds (single-use).</p>
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="int-skew" className="block text-sm font-semibold text-slate-800">Allowed Clock Skew (seconds)</label>
                            <input
                                id="int-skew"
                                type="number"
                                min={10}
                                max={120}
                                value={form.data.clock_skew_seconds}
                                onChange={(e) => form.setData('clock_skew_seconds', Number(e.target.value))}
                                className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5"
                            />
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="int-timeout" className="block text-sm font-semibold text-slate-800">Plugin API Timeout (seconds)</label>
                            <input
                                id="int-timeout"
                                type="number"
                                min={5}
                                max={60}
                                value={form.data.http_timeout_seconds}
                                onChange={(e) => form.setData('http_timeout_seconds', Number(e.target.value))}
                                className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5"
                            />
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="int-rate" className="block text-sm font-semibold text-slate-800">Central Login Rate Limit (/min)</label>
                            <input
                                id="int-rate"
                                type="number"
                                min={3}
                                max={60}
                                value={form.data.rate_limit_login_per_min}
                                onChange={(e) => form.setData('rate_limit_login_per_min', Number(e.target.value))}
                                className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5"
                            />
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="int-health" className="block text-sm font-semibold text-slate-800">Health Check Interval (mins)</label>
                            <input
                                id="int-health"
                                type="number"
                                min={5}
                                max={1440}
                                value={form.data.health_check_interval_mins}
                                onChange={(e) => form.setData('health_check_interval_mins', Number(e.target.value))}
                                className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5"
                            />
                        </div>
                    </div>

                    <div className="flex justify-end">
                        <button type="submit" disabled={form.processing} className="min-h-[44px] rounded-xl bg-slate-900 px-5 text-sm font-semibold text-white hover:bg-sky-600">
                            {form.processing ? 'Saving…' : 'Save Integration Settings'}
                        </button>
                    </div>
                </form>
            </section>

            {/* Extensible Architecture — Future CMS Connectors */}
            <section className="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs">
                <div className="flex items-center gap-2">
                    <Plug className="h-5 w-5 text-slate-500" aria-hidden="true" />
                    <h2 className="text-base font-bold text-slate-900">CMS Platform Connectors Roadmap</h2>
                </div>
                <div className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {[
                        ['WordPress & WooCommerce', 'Active (Phase 1)', 'bg-emerald-50 text-emerald-800 border-emerald-200'],
                        ['Shopify Admin', 'Planned (Phase 2)', 'bg-slate-100 text-slate-600 border-slate-200'],
                        ['Laravel Applications', 'Planned (Phase 2)', 'bg-slate-100 text-slate-600 border-slate-200'],
                        ['Magento / Adobe Commerce', 'Planned (Phase 2)', 'bg-slate-100 text-slate-600 border-slate-200'],
                    ].map(([name, badge, cls]) => (
                        <div key={name} className="rounded-xl border border-slate-200 p-4">
                            <p className="text-sm font-bold text-slate-900">{name}</p>
                            <span className={`mt-2 inline-block rounded-full border px-2.5 py-0.5 text-xs font-semibold ${cls}`}>
                                {badge}
                            </span>
                        </div>
                    ))}
                </div>
            </section>

            {/* Publish New Plugin Update Release Modal */}
            <ModalDialog
                open={showPublish}
                onClose={() => setShowPublish(false)}
                title="Publish WordPress Plugin Update Release"
                description="Upload a validated techvizo-rmb-connect.zip release. WordPress client sites will receive signed update notifications automatically."
            >
                <form onSubmit={handlePublishRelease} method="POST" action="/integrations/releases" encType="multipart/form-data" className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <label htmlFor="rel-ver" className="block text-sm font-semibold text-slate-800">
                                Release Version (SemVer) <span className="text-rose-600">*</span>
                            </label>
                            <input
                                id="rel-ver"
                                name="version"
                                type="text"
                                required
                                autoFocus
                                autoCorrect="off"
                                autoCapitalize="none"
                                spellCheck={false}
                                placeholder="e.g. 1.1.0"
                                value={releaseForm.data.version}
                                onChange={(e) => releaseForm.setData('version', e.target.value)}
                                className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5 font-mono"
                            />
                            {releaseForm.errors.version && <p role="alert" className="text-xs text-rose-600">{releaseForm.errors.version}</p>}
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="rel-zip" className="block text-sm font-semibold text-slate-800">
                                Plugin ZIP Archive <span className="text-rose-600">*</span>
                            </label>
                            <input
                                id="rel-zip"
                                name="plugin_zip"
                                type="file"
                                accept=".zip,application/zip"
                                required
                                onChange={(e) => releaseForm.setData('plugin_zip', e.target.files?.[0] || null)}
                                className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-slate-50 px-3 py-2 text-xs"
                            />
                            {releaseForm.errors.plugin_zip && <p role="alert" className="text-xs text-rose-600">{releaseForm.errors.plugin_zip}</p>}
                        </div>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="space-y-1.5">
                            <label htmlFor="rel-req-wp" className="block text-xs font-semibold text-slate-700">Min WordPress</label>
                            <input id="rel-req-wp" type="text" required value={releaseForm.data.requires_wp} onChange={(e) => releaseForm.setData('requires_wp', e.target.value)} className="min-h-[42px] w-full rounded-lg border border-slate-300 px-3 text-sm" />
                        </div>
                        <div className="space-y-1.5">
                            <label htmlFor="rel-test-wp" className="block text-xs font-semibold text-slate-700">Tested Up To WP</label>
                            <input id="rel-test-wp" type="text" required value={releaseForm.data.tested_up_to} onChange={(e) => releaseForm.setData('tested_up_to', e.target.value)} className="min-h-[42px] w-full rounded-lg border border-slate-300 px-3 text-sm" />
                        </div>
                        <div className="space-y-1.5">
                            <label htmlFor="rel-req-php" className="block text-xs font-semibold text-slate-700">Min PHP</label>
                            <input id="rel-req-php" type="text" required value={releaseForm.data.requires_php} onChange={(e) => releaseForm.setData('requires_php', e.target.value)} className="min-h-[42px] w-full rounded-lg border border-slate-300 px-3 text-sm" />
                        </div>
                    </div>

                    <div className="space-y-1.5">
                        <label htmlFor="rel-notes" className="block text-sm font-semibold text-slate-800">
                            Changelog / Release Notes <span className="text-rose-600">*</span>
                        </label>
                        <textarea
                            id="rel-notes"
                            name="changelog"
                            rows={4}
                            required
                            placeholder="- Added self-hosted update support&#10;- Improved session revocation logging"
                            value={releaseForm.data.changelog}
                            onChange={(e) => releaseForm.setData('changelog', e.target.value)}
                            className="w-full rounded-lg border border-slate-300 p-3 text-sm"
                        />
                        {releaseForm.errors.changelog && <p role="alert" className="text-xs text-rose-600">{releaseForm.errors.changelog}</p>}
                    </div>

                    <div className="flex items-center gap-2.5">
                        <input
                            id="rel-active"
                            type="checkbox"
                            checked={releaseForm.data.activate_now}
                            onChange={(e) => releaseForm.setData('activate_now', e.target.checked)}
                            className="h-4 w-4 accent-sky-600"
                        />
                        <label htmlFor="rel-active" className="text-sm font-medium text-slate-700">
                            Set as active live update release immediately for all connected WordPress websites
                        </label>
                    </div>

                    <div className="flex justify-end gap-3 border-t border-slate-200 pt-4">
                        <button type="button" onClick={() => setShowPublish(false)} className="min-h-[42px] rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700">
                            Cancel
                        </button>
                        <button type="submit" disabled={releaseForm.processing} className="inline-flex min-h-[42px] items-center gap-2 rounded-xl bg-sky-600 px-5 text-sm font-semibold text-white hover:bg-sky-700">
                            <Rocket className="h-4 w-4" aria-hidden="true" />
                            <span>{releaseForm.processing ? 'Publishing…' : 'Publish Release'}</span>
                        </button>
                    </div>
                </form>
            </ModalDialog>
            {/* Rotate Agency API Key Modal */}
            <RotateSecretModal
                open={showRotateKey}
                onClose={() => setShowRotateKey(false)}
                postUrl="/integrations/registration-key/rotate"
                title="Rotate Agency Connection API Key?"
                description="Generates a new oa_reg_ registration API Key for connecting new WordPress sites."
                safeNote="Your already-connected WordPress websites will stay connected cleanly—only new site installations will need the new API Key."
                submitLabel="Rotate API Key"
            />
        </AppLayout>
    );
}
