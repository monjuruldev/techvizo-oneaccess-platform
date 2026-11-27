import { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    Check,
    CheckCircle2,
    Copy,
    Download,
    FileText,
    KeyRound,
    Package,
    Plug,
    RefreshCw,
    Rocket,
    Shield,
    Trash2,
    Upload,
    UserX,
} from 'lucide-react';
import ActionIconButton from '@/Components/ActionIconButton';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import { BrandMark } from '@/Components/BrandLogo';
import { IntegrationDocButton } from '@/Components/IntegrationDocsModal';
import ModalDialog from '@/Components/ModalDialog';
import Pagination from '@/Components/Pagination';
import PasswordInput from '@/Components/PasswordInput';
import { PlatformIcon } from '@/Components/PlatformBadge';
import PlatformConnectorsPanel from '@/Components/PlatformConnectorsPanel';
import ResponsiveTable from '@/Components/ResponsiveTable';
import RotateSecretModal from '@/Components/RotateSecretModal';
import SettingsTabsLayout from '@/Components/SettingsTabsLayout';
import StatusBadge from '@/Components/StatusBadge';
import ToggleSwitch from '@/Components/ToggleSwitch';

export default function IntegrationsIndex({
    settings,
    registrationKey,
    plugin,
    releases,
    connectors = {},
    shopifyApp = {},
    outdatedSites = [],
    platformUrl,
    connectedCount,
    totalCount,
}) {
    const releaseRows = releases?.data || [];
    const [activeTab, setActiveTab] = useState('connector');
    const [showPublish, setShowPublish] = useState(false);
    const [showRotateKey, setShowRotateKey] = useState(false);
    const [viewChangelogRelease, setViewChangelogRelease] = useState(null);
    const [copiedField, setCopiedField] = useState(null);

    const copyValue = async (key, value) => {
        if (!value) return;
        try {
            await navigator.clipboard.writeText(value);
            setCopiedField(key);
            setTimeout(() => setCopiedField(null), 1800);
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
        wp_block_user_management: Boolean(settings.wp_block_user_management ?? true),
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

    const shopifyAppForm = useForm({
        shopify_app_client_id: shopifyApp.client_id || '',
        shopify_app_client_secret: '',
        clear_shopify_app_client_secret: false,
        shopify_app_scopes: shopifyApp.scopes || 'read_themes,read_content',
        shopify_app_api_version: shopifyApp.api_version || '2025-01',
    });

    const handleSaveShopifyApp = (e) => {
        e.preventDefault();
        shopifyAppForm.put('/integrations/shopify-app', {
            preserveScroll: true,
            onSuccess: () => {
                shopifyAppForm.setData((prev) => ({
                    ...prev,
                    shopify_app_client_secret: '',
                    clear_shopify_app_client_secret: false,
                }));
            },
        });
    };

    const handleSave = (e) => {
        e.preventDefault();
        form.put('/integrations', { preserveScroll: true });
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

    const tabs = [
        {
            id: 'connector',
            label: 'Platform Connectors',
            description: `WP v${plugin.version} + 3 more`,
            icon: Plug,
            badge: outdatedSites.length > 0 ? `${outdatedSites.length} old` : null,
        },
        {
            id: 'shopify_app',
            label: 'Shopify App (OAuth)',
            description: shopifyApp.configured ? 'OAuth configured' : 'Partners credentials',
            icon: Rocket,
            badge: shopifyApp.configured ? 'Live' : null,
        },
        {
            id: 'api_key',
            label: 'Connection API Key',
            description: 'One-click pairing key',
            icon: KeyRound,
        },
        {
            id: 'releases',
            label: 'Plugin Releases',
            description: 'Self-hosted updates',
            icon: Package,
            badge: releases?.total ?? releaseRows.length,
        },
        {
            id: 'security',
            label: 'Auth & API Security',
            description: 'Token TTL, HTTPS & limits',
            icon: Shield,
        },
        {
            id: 'roadmap',
            label: 'All 4 Integrations & Docs',
            description: 'Guides & packages',
            icon: FileText,
            badge: '4 Active',
        },
    ];

    return (
        <AppLayout
            title="Integration Settings"
            subtitle="Manage ShieldPass Connect WordPress plugin update releases, one-click pairing keys, and signed authentication parameters."
            actions={
                <button
                    type="button"
                    onClick={() => setShowPublish(true)}
                    className="inline-flex min-h-[38px] items-center gap-1.5 whitespace-nowrap rounded-xl bg-zinc-950 px-3.5 text-xs font-semibold text-white shadow-xs transition hover:bg-zinc-800"
                >
                    <Upload className="h-3.5 w-3.5" aria-hidden="true" />
                    <span>Publish Plugin Release</span>
                </button>
            }
        >
            <Head title="Integration Settings" />

            <SettingsTabsLayout tabs={tabs} activeTab={activeTab} onChangeTab={setActiveTab}>
                {/* TAB 1: WORDPRESS CONNECTOR PLUGIN */}
                {activeTab === 'connector' && (
                    <section className="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-2xs">
                        {/* Clean Aligned Header Bar */}
                        <div className="flex flex-col gap-4 border-b border-zinc-100 p-6 sm:flex-row sm:items-start sm:justify-between">
                            <div className="flex min-w-0 flex-1 items-start gap-3.5">
                                <BrandMark className="mt-0.5 h-11 w-11 shrink-0 shadow-xs" />
                                <div className="min-w-0 flex-1 space-y-2">
                                    <div className="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-800 ring-1 ring-emerald-200/80">
                                        <CheckCircle2 className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                        <span>Active Live Release v{plugin.version} • {connectedCount} / {totalCount} sites connected</span>
                                    </div>
                                    <h2 className="text-lg font-bold tracking-tight text-zinc-950">
                                        WordPress Connector Plugin: {plugin.name}
                                    </h2>
                                    <p className="max-w-2xl text-xs leading-relaxed text-zinc-600">
                                        Install this connector on every WordPress or WooCommerce client website. Connected sites automatically check ShieldPass for signed plugin updates and can one-click upgrade directly inside WordPress Admin.
                                    </p>
                                </div>
                            </div>

                            <div className="flex shrink-0 flex-wrap items-center gap-2">
                                <IntegrationDocButton
                                    platform="wordpress"
                                    label="WordPress Docs"
                                    platformUrl={platformUrl}
                                    apiKey={registrationKey}
                                />
                                {plugin.available ? (
                                    <a
                                        href={plugin.download_url}
                                        className="inline-flex min-h-[42px] items-center justify-center gap-2 rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white shadow-xs transition hover:bg-zinc-800 whitespace-nowrap"
                                    >
                                        <Download className="h-4 w-4" aria-hidden="true" />
                                        <span>Download v{plugin.version} ({plugin.size_kb} KB)</span>
                                    </a>
                                ) : (
                                    <span className="inline-block rounded-xl border border-amber-300 bg-amber-50 px-3.5 py-2 text-xs font-semibold text-amber-800">
                                        Package missing — publish a release
                                    </span>
                                )}
                            </div>
                        </div>

                        <div className="space-y-4 p-6">
                            {/* Structured Endpoint & Checksum Metadata Cards */}
                            <div className="grid gap-3 lg:grid-cols-2">
                                <div className="flex items-center justify-between gap-2 rounded-xl border border-zinc-200/80 bg-zinc-50/70 px-3.5 py-2.5 text-xs">
                                    <div className="min-w-0 flex-1">
                                        <p className="text-[10px] font-semibold tracking-wider text-zinc-500 uppercase">Update API Endpoint</p>
                                        <code className="mt-0.5 block truncate font-mono text-[11px] font-medium text-zinc-800" title={plugin.update_endpoint}>
                                            {plugin.update_endpoint}
                                        </code>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => copyValue('update_api', plugin.update_endpoint)}
                                        className="inline-flex shrink-0 items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-zinc-700 hover:bg-zinc-100"
                                    >
                                        {copiedField === 'update_api' ? <Check className="h-3 w-3 text-emerald-600" /> : <Copy className="h-3 w-3" />}
                                        <span>{copiedField === 'update_api' ? 'Copied' : 'Copy'}</span>
                                    </button>
                                </div>

                                {plugin.sha256 && (
                                    <div className="flex items-center justify-between gap-2 rounded-xl border border-zinc-200/80 bg-zinc-50/70 px-3.5 py-2.5 text-xs">
                                        <div className="min-w-0 flex-1">
                                            <p className="text-[10px] font-semibold tracking-wider text-zinc-500 uppercase">Active Release SHA-256</p>
                                            <code className="mt-0.5 block truncate font-mono text-[11px] font-medium text-zinc-800" title={plugin.sha256}>
                                                {plugin.sha256}
                                            </code>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={() => copyValue('sha256', plugin.sha256)}
                                            className="inline-flex shrink-0 items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-zinc-700 hover:bg-zinc-100"
                                        >
                                            {copiedField === 'sha256' ? <Check className="h-3 w-3 text-emerald-600" /> : <Copy className="h-3 w-3" />}
                                            <span>{copiedField === 'sha256' ? 'Copied' : 'Copy'}</span>
                                        </button>
                                    </div>
                                )}
                            </div>

                            {outdatedSites.length > 0 && (
                                <div role="status" className="rounded-xl border border-amber-200 bg-amber-50/90 p-4 text-xs text-amber-950">
                                    <div className="flex items-center gap-2 font-semibold">
                                        <AlertTriangle className="h-4 w-4 shrink-0 text-amber-600" aria-hidden="true" />
                                        <span>{outdatedSites.length} connected website(s) running an older version than v{plugin.version}:</span>
                                    </div>
                                    <ul className="mt-2.5 flex flex-wrap gap-2">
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

                            <ol className="grid gap-3 text-xs text-zinc-700 md:grid-cols-2">
                                {[
                                    ['1. Register or Use API Key', 'Copy the One-Click Connection API Key from the Connection API Key tab, or add a site manually under Client Websites.'],
                                    ['2. Install Plugin', 'In WordPress Admin → Plugins → Add New → Upload Plugin, upload shieldpass-connect.zip and activate.'],
                                    ['3. Pair & Verify', `Open Settings → ShieldPass Connect, enter ${platformUrl} with your credentials or API Key, and click Connect.`],
                                    ['4. Auto-Updates', 'Whenever you publish a new release under Plugin Releases, connected WordPress sites receive native one-click update notices automatically.'],
                                ].map(([title, body]) => (
                                    <li key={title} className="rounded-xl border border-zinc-200/80 bg-zinc-50/50 p-3.5">
                                        <p className="font-bold text-zinc-900">{title}</p>
                                        <p className="mt-1 leading-relaxed text-zinc-600">{body}</p>
                                    </li>
                                ))}
                            </ol>
                        </div>
                    </section>
                )}

                {activeTab === 'connector' && (
                    <div className="mt-5">
                        <PlatformConnectorsPanel
                            connectors={connectors}
                            shopifyApp={shopifyApp}
                            platformUrl={platformUrl}
                            sampleApiKey={registrationKey || 'sp_api_YOUR_KEY_HERE'}
                            onConfigureShopifyApp={() => setActiveTab('shopify_app')}
                        />
                    </div>
                )}

                {/* TAB 1B: INSTALLABLE SHOPIFY PARTNERS APP (OAUTH 2.0) */}
                {activeTab === 'shopify_app' && (
                    <section className="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-2xs">
                        <div className="flex flex-wrap items-start justify-between gap-4 border-b border-zinc-100 p-6">
                            <div className="flex min-w-0 flex-1 items-start gap-3.5">
                                <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-emerald-600 text-white shadow-xs">
                                    <PlatformIcon platformType="shopify" className="h-6 w-6" />
                                </span>
                                <div className="min-w-0 space-y-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h2 className="text-base font-bold text-zinc-950">Installable Shopify App (OAuth 2.0 &amp; Webhooks)</h2>
                                        <StatusBadge
                                            status={shopifyApp.configured ? 'connected' : 'pending'}
                                            label={shopifyApp.configured ? 'Configured & Live' : 'Setup Required'}
                                        />
                                    </div>
                                    <p className="text-xs leading-relaxed text-zinc-600">
                                        Register one Shopify App in <strong>Shopify Partners</strong> (Custom or Public distribution) and save its Client ID &amp; Secret below. Merchants can then install <strong>ShieldPass Connect</strong> on any store with 1 click.
                                    </p>
                                </div>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <IntegrationDocButton
                                    platform="shopify"
                                    label="Shopify App Setup Guide"
                                    platformUrl={platformUrl}
                                    apiKey={registrationKey}
                                />
                                {connectors.shopify?.available && (
                                    <a
                                        href={connectors.shopify.download_url}
                                        className="inline-flex min-h-[36px] items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 text-xs font-semibold text-white hover:bg-emerald-700"
                                    >
                                        <Download className="h-3.5 w-3.5" aria-hidden="true" />
                                        <span>shopify.app.toml ZIP</span>
                                    </a>
                                )}
                            </div>
                        </div>

                        <div className="space-y-6 p-6">
                            <div className="grid gap-2.5 sm:grid-cols-2">
                                {[
                                    ['App URL (Embedded)', shopifyApp.app_url, 'sp-app-url'],
                                    ['Allowed Redirection URL', shopifyApp.callback_url, 'sp-cb-url'],
                                    ['Real-Time Webhooks URI', shopifyApp.webhook_url, 'sp-wh-url'],
                                    ['Mandatory GDPR Webhooks URI', shopifyApp.gdpr_url, 'sp-gdpr-url'],
                                ].map(([label, urlVal, copyKey]) => (
                                    <div key={copyKey} className="rounded-xl border border-zinc-200/80 bg-zinc-50/70 px-3.5 py-2.5 text-xs">
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="font-semibold text-zinc-700">{label}</span>
                                            <button
                                                type="button"
                                                onClick={() => copyValue(copyKey, urlVal)}
                                                className="inline-flex items-center gap-1 text-[11px] font-semibold text-sky-700 hover:text-sky-900"
                                            >
                                                {copiedField === copyKey ? <Check className="h-3 w-3 text-emerald-600" /> : <Copy className="h-3 w-3" />}
                                                <span>{copiedField === copyKey ? 'Copied' : 'Copy'}</span>
                                            </button>
                                        </div>
                                        <code className="mt-1 block break-all font-mono text-[11px] text-zinc-600">{urlVal}</code>
                                    </div>
                                ))}
                            </div>

                            <form onSubmit={handleSaveShopifyApp} method="POST" action="/integrations/shopify-app" className="space-y-4 border-t border-zinc-100 pt-5">
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="space-y-1.5">
                                        <label htmlFor="sp-client-id" className="block text-xs font-semibold text-zinc-800">
                                            Shopify App Client ID
                                        </label>
                                        <input
                                            id="sp-client-id"
                                            name="shopify_app_client_id"
                                            type="text"
                                            autoCorrect="off"
                                            autoCapitalize="none"
                                            spellCheck={false}
                                            placeholder="e.g. 9f2c8b1d4e7a..."
                                            value={shopifyAppForm.data.shopify_app_client_id}
                                            onChange={(e) => shopifyAppForm.setData('shopify_app_client_id', e.target.value)}
                                            className="min-h-[42px] w-full rounded-xl border border-zinc-300 px-3 font-mono text-xs"
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <div className="flex items-center justify-between gap-2">
                                            <label htmlFor="sp-client-secret" className="block text-xs font-semibold text-zinc-800">
                                                Shopify App Client Secret (Encrypted at Rest)
                                            </label>
                                            {shopifyApp.has_client_secret && (
                                                <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-800">
                                                    Secret Saved
                                                </span>
                                            )}
                                        </div>
                                        <PasswordInput
                                            id="sp-client-secret"
                                            name="shopify_app_client_secret"
                                            autoComplete="new-password"
                                            placeholder={shopifyApp.has_client_secret ? 'Leave blank to keep saved secret' : 'shpss_...'}
                                            value={shopifyAppForm.data.shopify_app_client_secret}
                                            onChange={(e) => shopifyAppForm.setData('shopify_app_client_secret', e.target.value)}
                                            className="min-h-[42px] w-full rounded-xl border border-zinc-300 px-3 font-mono text-xs"
                                        />
                                        {shopifyApp.has_client_secret && (
                                            <label className="mt-1 inline-flex items-center gap-2 text-xs text-zinc-600">
                                                <input
                                                    type="checkbox"
                                                    checked={Boolean(shopifyAppForm.data.clear_shopify_app_client_secret)}
                                                    onChange={(e) => shopifyAppForm.setData('clear_shopify_app_client_secret', e.target.checked)}
                                                    className="h-3.5 w-3.5 accent-rose-600"
                                                />
                                                <span>Clear saved Client Secret</span>
                                            </label>
                                        )}
                                    </div>
                                    <div className="space-y-1.5">
                                        <label htmlFor="sp-scopes" className="block text-xs font-semibold text-zinc-800">
                                            OAuth Access Scopes
                                        </label>
                                        <input
                                            id="sp-scopes"
                                            name="shopify_app_scopes"
                                            type="text"
                                            autoCorrect="off"
                                            autoCapitalize="none"
                                            spellCheck={false}
                                            value={shopifyAppForm.data.shopify_app_scopes}
                                            onChange={(e) => shopifyAppForm.setData('shopify_app_scopes', e.target.value)}
                                            className="min-h-[42px] w-full rounded-xl border border-zinc-300 px-3 font-mono text-xs"
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <label htmlFor="sp-api-version" className="block text-xs font-semibold text-zinc-800">
                                            Admin API Version
                                        </label>
                                        <input
                                            id="sp-api-version"
                                            name="shopify_app_api_version"
                                            type="text"
                                            autoCorrect="off"
                                            autoCapitalize="none"
                                            spellCheck={false}
                                            value={shopifyAppForm.data.shopify_app_api_version}
                                            onChange={(e) => shopifyAppForm.setData('shopify_app_api_version', e.target.value)}
                                            className="min-h-[42px] w-full rounded-xl border border-zinc-300 px-3 font-mono text-xs"
                                        />
                                    </div>
                                </div>
                                <div className="flex justify-end border-t border-zinc-100 pt-4">
                                    <button
                                        type="submit"
                                        disabled={shopifyAppForm.processing}
                                        className="min-h-[40px] rounded-xl bg-zinc-950 px-5 text-xs font-semibold text-white hover:bg-zinc-800 disabled:opacity-60"
                                    >
                                        {shopifyAppForm.processing ? 'Saving…' : 'Save Shopify App Settings'}
                                    </button>
                                </div>
                            </form>
                        </div>
                    </section>
                )}

                {/* TAB 2: ONE-CLICK CONNECTION API KEY */}
                {activeTab === 'api_key' && (
                    <section className="rounded-2xl border border-sky-200 bg-sky-50/60 p-6 shadow-2xs">
                        <div className="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <div className="flex items-center gap-2">
                                    <KeyRound className="h-5 w-5 text-sky-700" aria-hidden="true" />
                                    <h2 className="text-base font-bold text-zinc-950">ShieldPass Connection API Key (One-Click WP Connect)</h2>
                                </div>
                                <p className="mt-1.5 max-w-2xl text-xs leading-relaxed text-zinc-600">
                                    Install <strong>ShieldPass Connect</strong> on any WordPress site, paste this single API Key, and click <strong>Connect Website</strong>. No other fields required — the website registers itself, syncs plugins &amp; themes, and locks removal. Rotating this API Key only issues a new key for future connections and <strong>keeps all currently connected sites online</strong>.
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
                        <div className="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-sky-200 bg-white px-4 py-3.5">
                            <code className="break-all font-mono text-xs font-bold text-zinc-900">{registrationKey}</code>
                            <button
                                type="button"
                                onClick={() => copyValue('reg_key', registrationKey)}
                                className="inline-flex min-h-[34px] items-center gap-1.5 rounded-lg bg-zinc-950 px-3 text-xs font-semibold text-white hover:bg-zinc-800"
                            >
                                {copiedField === 'reg_key' ? <Check className="h-3.5 w-3.5" /> : <Copy className="h-3.5 w-3.5" />}
                                <span>{copiedField === 'reg_key' ? 'Copied' : 'Copy API Key'}</span>
                            </button>
                        </div>
                    </section>
                )}

                {/* TAB 3: PLUGIN UPDATE RELEASES */}
                {activeTab === 'releases' && (
                    <section className="space-y-4">
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-zinc-200/80 bg-white px-5 py-4">
                            <div>
                                <h2 className="text-sm font-semibold text-zinc-950">Plugin Update Releases ({releases?.total ?? releaseRows.length})</h2>
                                <p className="text-xs text-zinc-500">
                                    Upload new versions of <code>shieldpass-connect.zip</code> to roll out updates across all connected WordPress sites, or roll back by activating a previous release.
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setShowPublish(true)}
                                className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800"
                            >
                                <Rocket className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Upload New Release</span>
                            </button>
                        </div>

                        <ResponsiveTable
                            caption="Published WordPress connector plugin releases"
                            headers={['Version', 'Status', 'Compatibility', 'Size / Checksum', 'Downloads', 'Published', 'Changelog', 'Actions']}
                            isEmpty={releaseRows.length === 0}
                            emptyText="No plugin releases published yet. Click 'Upload New Release' to publish your first ZIP release."
                        >
                            {releaseRows.map((rel) => (
                                <tr key={rel.id} className="hover:bg-zinc-50/80">
                                    <th scope="row" className="px-4 py-3.5 text-left font-mono text-sm font-bold text-zinc-900 whitespace-nowrap">
                                        v{rel.version}
                                    </th>
                                    <td data-label="Status" className="px-4 py-3.5">
                                        <StatusBadge status={rel.is_active ? 'active' : 'archived'} label={rel.is_active ? 'Active Live' : 'Archived'} />
                                    </td>
                                    <td data-label="Compatibility" className="px-4 py-3.5 text-xs text-zinc-600 whitespace-nowrap">
                                        WP {rel.requires_wp}–{rel.tested_up_to}<br />
                                        PHP {rel.requires_php}+
                                    </td>
                                    <td data-label="Checksum" className="px-4 py-3.5 text-xs text-zinc-600">
                                        <div>{rel.size_kb} KB</div>
                                        <code className="font-mono text-[11px] text-zinc-400" title={rel.sha256}>
                                            {rel.sha256.slice(0, 14)}…
                                        </code>
                                    </td>
                                    <td data-label="Downloads" className="px-4 py-3.5 text-xs font-semibold text-zinc-800">
                                        {rel.download_count}
                                    </td>
                                    <td data-label="Published" className="px-4 py-3.5 text-xs text-zinc-500 whitespace-nowrap">
                                        <div>{formatDateTime(rel.published_at)}</div>
                                        <div className="text-[11px]">by {rel.uploaded_by}</div>
                                    </td>
                                    <td data-label="Changelog" className="px-4 py-3.5 whitespace-nowrap">
                                        {rel.changelog ? (
                                            <button
                                                type="button"
                                                onClick={() => setViewChangelogRelease(rel)}
                                                className="inline-flex min-h-[30px] items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-2.5 text-xs font-semibold text-zinc-700 hover:border-zinc-300 hover:bg-zinc-50 hover:text-zinc-950"
                                            >
                                                <FileText className="h-3.5 w-3.5 text-zinc-500" aria-hidden="true" />
                                                <span>View Notes</span>
                                            </button>
                                        ) : (
                                            <span className="text-xs text-zinc-400">—</span>
                                        )}
                                    </td>
                                    <td data-label="Actions" className="px-4 py-3.5 text-right whitespace-nowrap">
                                        <div className="inline-flex items-center justify-end gap-1.5">
                                            {!rel.is_active && (
                                                <ActionIconButton
                                                    icon={CheckCircle2}
                                                    label={`Set v${rel.version} as Active Release`}
                                                    onClick={() => router.post(`/integrations/releases/${rel.id}/activate`)}
                                                    variant="successSolid"
                                                />
                                            )}
                                            <ActionIconButton
                                                icon={Download}
                                                label={`Download v${rel.version} ZIP`}
                                                href={rel.download_url}
                                                external
                                                variant="neutral"
                                            />
                                            {!rel.is_active && (
                                                <ActionIconButton
                                                    icon={Trash2}
                                                    label={`Delete Release v${rel.version}`}
                                                    onClick={() => router.delete(`/integrations/releases/${rel.id}`)}
                                                    variant="danger"
                                                />
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </ResponsiveTable>
                        <Pagination paginator={releases} />
                    </section>
                )}

                {/* TAB 4: SIGNED AUTHENTICATION & API SECURITY */}
                {activeTab === 'security' && (
                    <section className="rounded-2xl border border-zinc-200/80 bg-white p-6 shadow-2xs">
                        <div className="flex items-center gap-2.5 border-b border-zinc-100 pb-4">
                            <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-zinc-950 text-white">
                                <Shield className="h-4.5 w-4.5" aria-hidden="true" />
                            </span>
                            <div>
                                <h2 className="text-sm font-semibold text-zinc-950">Signed Authentication &amp; API Security</h2>
                                <p className="text-xs text-zinc-500">
                                    Controls short-lived token expiration, replay protection windows, rate limits, and transport security.
                                </p>
                            </div>
                        </div>

                        <form onSubmit={handleSave} className="mt-5 space-y-5">
                            <div className="flex items-start gap-3 rounded-xl border border-zinc-200 bg-zinc-50 p-4">
                                <input
                                    id="int-https"
                                    type="checkbox"
                                    checked={form.data.require_https}
                                    onChange={(e) => form.setData('require_https', e.target.checked)}
                                    className="mt-1 h-4 w-4 accent-zinc-950"
                                />
                                <label htmlFor="int-https" className="text-sm text-zinc-800">
                                    <span className="font-semibold">Enforce HTTPS-Only Communication</span>
                                    <span className="mt-0.5 block text-xs text-zinc-500">
                                        Rejects website registration, health checks, and one-click token issuance for any non-HTTPS URL. Disable only for local staging tests.
                                    </span>
                                </label>
                            </div>

                            <div className="rounded-xl border border-amber-200/80 bg-amber-50/40 p-4">
                                <ToggleSwitch
                                    id="int-wp-user-lock"
                                    checked={Boolean(form.data.wp_block_user_management)}
                                    onChange={(next) => form.setData('wp_block_user_management', next)}
                                    checkedLabel="Blocked"
                                    uncheckedLabel="Allowed"
                                    label="Global WordPress User Creation &amp; Edit Lock"
                                    description="Blocks creating, editing, promoting, deleting, or customizing WordPress users inside connected WP Admin panels and WP REST API. Managed globally by Server Super Admin &amp; Server Admin (can be overridden per company in Company Settings)."
                                    badge={
                                        <span className="inline-flex items-center gap-1 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold text-amber-900">
                                            <UserX className="h-2.5 w-2.5" aria-hidden="true" />
                                            WP User Lock
                                        </span>
                                    }
                                />
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                <div className="space-y-1.5">
                                    <label htmlFor="int-ttl" className="block text-xs font-semibold text-zinc-700">SSO Token Lifetime (seconds)</label>
                                    <input
                                        id="int-ttl"
                                        type="number"
                                        min={15}
                                        max={300}
                                        value={form.data.token_ttl_seconds}
                                        onChange={(e) => form.setData('token_ttl_seconds', Number(e.target.value))}
                                        className="min-h-[40px] w-full rounded-xl border border-zinc-300 px-3 text-sm"
                                    />
                                    <p className="text-[11px] text-zinc-500">Recommended: 60 seconds (single-use).</p>
                                </div>

                                <div className="space-y-1.5">
                                    <label htmlFor="int-skew" className="block text-xs font-semibold text-zinc-700">Allowed Clock Skew (seconds)</label>
                                    <input
                                        id="int-skew"
                                        type="number"
                                        min={10}
                                        max={120}
                                        value={form.data.clock_skew_seconds}
                                        onChange={(e) => form.setData('clock_skew_seconds', Number(e.target.value))}
                                        className="min-h-[40px] w-full rounded-xl border border-zinc-300 px-3 text-sm"
                                    />
                                </div>

                                <div className="space-y-1.5">
                                    <label htmlFor="int-timeout" className="block text-xs font-semibold text-zinc-700">Plugin API Timeout (seconds)</label>
                                    <input
                                        id="int-timeout"
                                        type="number"
                                        min={5}
                                        max={60}
                                        value={form.data.http_timeout_seconds}
                                        onChange={(e) => form.setData('http_timeout_seconds', Number(e.target.value))}
                                        className="min-h-[40px] w-full rounded-xl border border-zinc-300 px-3 text-sm"
                                    />
                                </div>

                                <div className="space-y-1.5">
                                    <label htmlFor="int-rate" className="block text-xs font-semibold text-zinc-700">Central Login Rate Limit (/min)</label>
                                    <input
                                        id="int-rate"
                                        type="number"
                                        min={3}
                                        max={60}
                                        value={form.data.rate_limit_login_per_min}
                                        onChange={(e) => form.setData('rate_limit_login_per_min', Number(e.target.value))}
                                        className="min-h-[40px] w-full rounded-xl border border-zinc-300 px-3 text-sm"
                                    />
                                </div>

                                <div className="space-y-1.5">
                                    <label htmlFor="int-health" className="block text-xs font-semibold text-zinc-700">Health Check Interval (mins)</label>
                                    <input
                                        id="int-health"
                                        type="number"
                                        min={5}
                                        max={1440}
                                        value={form.data.health_check_interval_mins}
                                        onChange={(e) => form.setData('health_check_interval_mins', Number(e.target.value))}
                                        className="min-h-[40px] w-full rounded-xl border border-zinc-300 px-3 text-sm"
                                    />
                                </div>
                            </div>

                            <div className="flex justify-end border-t border-zinc-100 pt-4">
                                <button
                                    type="submit"
                                    disabled={form.processing}
                                    className="min-h-[40px] rounded-xl bg-zinc-950 px-5 text-xs font-semibold text-white hover:bg-zinc-800 disabled:opacity-60"
                                >
                                    {form.processing ? 'Saving…' : 'Save Integration Settings'}
                                </button>
                            </div>
                        </form>
                    </section>
                )}

                {/* TAB 5: ALL 4 ACTIVE PLATFORM INTEGRATIONS & DOCUMENTATION POPUPS */}
                {activeTab === 'roadmap' && (
                    <section className="rounded-2xl border border-zinc-200/80 bg-white p-6 shadow-2xs">
                        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-100 pb-4">
                            <div className="flex items-center gap-2.5">
                                <Plug className="h-5 w-5 text-emerald-600" aria-hidden="true" />
                                <div>
                                    <h2 className="text-sm font-semibold text-zinc-950">All 4 Platform Integrations &amp; Documentation</h2>
                                    <p className="text-xs text-zinc-500">All connectors are production-ready. Download packages or open any platform&apos;s interactive setup guide popup.</p>
                                </div>
                            </div>
                            <span className="rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-800 ring-1 ring-emerald-200">
                                4 / 4 Active
                            </span>
                        </div>
                        <div className="mt-5 grid gap-4 sm:grid-cols-2">
                            {[
                                {
                                    id: 'wordpress',
                                    name: 'WordPress & WooCommerce',
                                    version: `v${plugin.version}`,
                                    desc: 'Passwordless HMAC-SHA256 SSO, Direct wp-login.php Shield, WP User Lock, Password Vault, live inventory & auto-updates.',
                                    downloadUrl: plugin.download_url,
                                    downloadLabel: 'Download WP Plugin',
                                },
                                {
                                    id: 'shopify',
                                    name: 'Shopify & Shopify Plus',
                                    version: `OAuth App • API ${shopifyApp.api_version || '2025-01'}`,
                                    desc: 'Installable Shopify App (1-click OAuth 2.0 + embedded Admin UI + real-time HMAC webhooks), Admin API telemetry & Plus Multipass SSO.',
                                    downloadUrl: connectors.shopify?.download_url || '/connectors/shopify/download',
                                    downloadLabel: 'Download App Manifest',
                                },
                                {
                                    id: 'laravel',
                                    name: 'Laravel Applications',
                                    version: `v${connectors.laravel?.version || '1.0.0'}`,
                                    desc: 'Composer package (shieldpass/laravel-connect) for Laravel 10–13, Filament, Nova & Breeze with HMAC SSO and instant Sanctum/session kill.',
                                    downloadUrl: connectors.laravel?.download_url || '/connectors/laravel/download',
                                    downloadLabel: 'Download Laravel ZIP',
                                },
                                {
                                    id: 'magento',
                                    name: 'Magento / Adobe Commerce',
                                    version: `v${connectors.magento?.version || '1.0.0'}`,
                                    desc: 'Official ShieldPass_Connect 2.4.x module with Admin SSO, encrypted core_config_data secrets, OAuth/session kill & REST API fallback.',
                                    downloadUrl: connectors.magento?.download_url || '/connectors/magento/download',
                                    downloadLabel: 'Download Magento ZIP',
                                },
                            ].map((item) => (
                                <div key={item.id} className="flex flex-col justify-between rounded-2xl border border-zinc-200/80 bg-zinc-50/40 p-4.5">
                                    <div className="space-y-2">
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="flex items-center gap-2.5">
                                                <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-white text-zinc-900 ring-1 ring-zinc-200">
                                                    <PlatformIcon platformType={item.id} className="h-5 w-5" />
                                                </span>
                                                <div>
                                                    <p className="text-sm font-bold text-zinc-950">{item.name}</p>
                                                    <p className="font-mono text-[11px] text-zinc-500">{item.version}</p>
                                                </div>
                                            </div>
                                            <span className="inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-800">
                                                <CheckCircle2 className="h-3 w-3" aria-hidden="true" />
                                                <span>Active</span>
                                            </span>
                                        </div>
                                        <p className="text-xs leading-relaxed text-zinc-600">{item.desc}</p>
                                    </div>
                                    <div className="mt-4 flex flex-wrap items-center gap-2 border-t border-zinc-200/70 pt-3">
                                        <IntegrationDocButton
                                            platform={item.id}
                                            label="View Documentation"
                                            platformUrl={platformUrl}
                                            apiKey={registrationKey}
                                        />
                                        <a
                                            href={item.downloadUrl}
                                            className="inline-flex min-h-[36px] items-center gap-1.5 rounded-xl bg-zinc-950 px-3 text-xs font-semibold text-white hover:bg-zinc-800"
                                        >
                                            <Download className="h-3.5 w-3.5" aria-hidden="true" />
                                            <span>{item.downloadLabel}</span>
                                        </a>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </section>
                )}
            </SettingsTabsLayout>

            {/* Publish New Plugin Update Release Modal */}
            <ModalDialog
                open={showPublish}
                onClose={() => setShowPublish(false)}
                title="Publish WordPress Plugin Update Release"
                description="Upload a validated shieldpass-connect.zip release. WordPress client sites will receive signed update notifications automatically."
            >
                <form onSubmit={handlePublishRelease} method="POST" action="/integrations/releases" encType="multipart/form-data" className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <label htmlFor="rel-ver" className="block text-sm font-semibold text-zinc-800">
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
                                placeholder="e.g. 1.2.4"
                                value={releaseForm.data.version}
                                onChange={(e) => releaseForm.setData('version', e.target.value)}
                                className="min-h-[42px] w-full rounded-lg border border-zinc-300 px-3.5 font-mono"
                            />
                            {releaseForm.errors.version && <p role="alert" className="text-xs text-rose-600">{releaseForm.errors.version}</p>}
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="rel-zip" className="block text-sm font-semibold text-zinc-800">
                                Plugin ZIP Archive <span className="text-rose-600">*</span>
                            </label>
                            <input
                                id="rel-zip"
                                name="plugin_zip"
                                type="file"
                                accept=".zip,application/zip"
                                required
                                onChange={(e) => releaseForm.setData('plugin_zip', e.target.files?.[0] || null)}
                                className="min-h-[42px] w-full rounded-lg border border-zinc-300 bg-zinc-50 px-3 py-2 text-xs"
                            />
                            {releaseForm.errors.plugin_zip && <p role="alert" className="text-xs text-rose-600">{releaseForm.errors.plugin_zip}</p>}
                        </div>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="space-y-1.5">
                            <label htmlFor="rel-req-wp" className="block text-xs font-semibold text-zinc-700">Min WordPress</label>
                            <input id="rel-req-wp" type="text" required value={releaseForm.data.requires_wp} onChange={(e) => releaseForm.setData('requires_wp', e.target.value)} className="min-h-[40px] w-full rounded-lg border border-zinc-300 px-3 text-sm" />
                        </div>
                        <div className="space-y-1.5">
                            <label htmlFor="rel-test-wp" className="block text-xs font-semibold text-zinc-700">Tested Up To WP</label>
                            <input id="rel-test-wp" type="text" required value={releaseForm.data.tested_up_to} onChange={(e) => releaseForm.setData('tested_up_to', e.target.value)} className="min-h-[40px] w-full rounded-lg border border-zinc-300 px-3 text-sm" />
                        </div>
                        <div className="space-y-1.5">
                            <label htmlFor="rel-req-php" className="block text-xs font-semibold text-zinc-700">Min PHP</label>
                            <input id="rel-req-php" type="text" required value={releaseForm.data.requires_php} onChange={(e) => releaseForm.setData('requires_php', e.target.value)} className="min-h-[40px] w-full rounded-lg border border-zinc-300 px-3 text-sm" />
                        </div>
                    </div>

                    <div className="space-y-1.5">
                        <label htmlFor="rel-notes" className="block text-sm font-semibold text-zinc-800">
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
                            className="w-full rounded-lg border border-zinc-300 p-3 text-sm"
                        />
                        {releaseForm.errors.changelog && <p role="alert" className="text-xs text-rose-600">{releaseForm.errors.changelog}</p>}
                    </div>

                    <div className="flex items-center gap-2.5">
                        <input
                            id="rel-active"
                            type="checkbox"
                            checked={releaseForm.data.activate_now}
                            onChange={(e) => releaseForm.setData('activate_now', e.target.checked)}
                            className="h-4 w-4 accent-zinc-950"
                        />
                        <label htmlFor="rel-active" className="text-sm font-medium text-zinc-700">
                            Set as active live update release immediately for all connected WordPress websites
                        </label>
                    </div>

                    <div className="flex justify-end gap-3 border-t border-zinc-200 pt-4">
                        <button type="button" onClick={() => setShowPublish(false)} className="min-h-[40px] rounded-xl border border-zinc-300 px-4 text-sm font-semibold text-zinc-700">
                            Cancel
                        </button>
                        <button type="submit" disabled={releaseForm.processing} className="inline-flex min-h-[40px] items-center gap-2 rounded-xl bg-zinc-950 px-5 text-sm font-semibold text-white hover:bg-zinc-800">
                            <Rocket className="h-4 w-4" aria-hidden="true" />
                            <span>{releaseForm.processing ? 'Publishing…' : 'Publish Release'}</span>
                        </button>
                    </div>
                </form>
            </ModalDialog>

            {/* Release Changelog Details Popup */}
            <ModalDialog
                open={Boolean(viewChangelogRelease)}
                onClose={() => setViewChangelogRelease(null)}
                title={viewChangelogRelease ? `Release Notes — v${viewChangelogRelease.version}` : 'Release Notes'}
                description={
                    viewChangelogRelease
                        ? `WP ${viewChangelogRelease.requires_wp}–${viewChangelogRelease.tested_up_to} • PHP ${viewChangelogRelease.requires_php}+ • ${viewChangelogRelease.size_kb} KB`
                        : ''
                }
                maxWidth="max-w-xl"
            >
                {viewChangelogRelease && (
                    <div className="space-y-4 text-xs">
                        <div className="flex flex-wrap items-center gap-2">
                            <StatusBadge
                                status={viewChangelogRelease.is_active ? 'active' : 'archived'}
                                label={viewChangelogRelease.is_active ? 'Active Live' : 'Archived'}
                            />
                            <span className="text-zinc-500">
                                Published {formatDateTime(viewChangelogRelease.published_at)} by {viewChangelogRelease.uploaded_by}
                            </span>
                            <span className="text-zinc-500">• {viewChangelogRelease.download_count} download(s)</span>
                        </div>

                        <div className="max-h-[45vh] overflow-y-auto whitespace-pre-line rounded-xl border border-zinc-200 bg-zinc-50 p-4 leading-relaxed text-zinc-800">
                            {viewChangelogRelease.changelog}
                        </div>

                        {viewChangelogRelease.sha256 && (
                            <div className="rounded-lg border border-zinc-200/80 bg-white px-3 py-2 text-[11px] text-zinc-500">
                                <span className="font-semibold text-zinc-700">SHA-256: </span>
                                <code className="break-all font-mono">{viewChangelogRelease.sha256}</code>
                            </div>
                        )}

                        <div className="flex items-center justify-end gap-2 border-t border-zinc-100 pt-3">
                            <a
                                href={viewChangelogRelease.download_url}
                                className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl border border-zinc-200 bg-white px-3.5 text-xs font-semibold text-zinc-800 hover:bg-zinc-50"
                            >
                                <Download className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Download v{viewChangelogRelease.version}</span>
                            </a>
                            <button
                                type="button"
                                autoFocus
                                onClick={() => setViewChangelogRelease(null)}
                                className="min-h-[38px] rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800"
                            >
                                Close
                            </button>
                        </div>
                    </div>
                )}
            </ModalDialog>

            {/* Rotate Agency API Key Modal */}
            <RotateSecretModal
                open={showRotateKey}
                onClose={() => setShowRotateKey(false)}
                postUrl="/integrations/registration-key/rotate"
                title="Rotate Agency Connection API Key?"
                description="Generates a new sp_reg_ registration API Key for connecting new WordPress sites."
                safeNote="Your already-connected WordPress websites will stay connected cleanly—only new site installations will need the new API Key."
                submitLabel="Rotate API Key"
            />
        </AppLayout>
    );
}
