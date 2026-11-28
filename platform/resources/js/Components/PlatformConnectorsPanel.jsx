import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Check, CheckCircle2, Copy, Download, ExternalLink, ShieldCheck, Terminal } from 'lucide-react';
import { IntegrationDocButton } from '@/Components/IntegrationDocsModal';
import { PlatformIcon } from '@/Components/PlatformBadge';

const CONNECTOR_TABS = [
    { id: 'shopify', label: 'Shopify App', badge: 'OAuth 2.0' },
    { id: 'laravel', label: 'Laravel', badge: 'Composer' },
    { id: 'magento', label: 'Magento / Adobe Commerce', badge: 'Module' },
];

/**
 * Multi-platform connector downloads, 1-click Shopify App installer & CLI setup hub.
 * Uses a single-row horizontally scrollable tablist with aria-selected + border underline indicator.
 */
export default function PlatformConnectorsPanel({
    connectors = {},
    shopifyApp = {},
    platformUrl = '',
    sampleApiKey = 'sp_api_YOUR_KEY_HERE',
    onConfigureShopifyApp = null,
}) {
    const { appName } = usePage().props;
    const brandName = appName || 'ShieldPass';
    const [activePlatform, setActivePlatform] = useState('shopify');
    const [shopifyStoreInput, setShopifyStoreInput] = useState('');
    const [copiedId, setCopiedId] = useState(null);

    const copyText = async (id, value) => {
        if (!value) return;
        try {
            await navigator.clipboard.writeText(value);
            setCopiedId(id);
            setTimeout(() => setCopiedId(null), 1800);
        } catch {
            // Clipboard unavailable
        }
    };

    const laravel = connectors.laravel || {};
    const magento = connectors.magento || {};
    const shopify = connectors.shopify || {};

    const laravelCmd = `php artisan shieldpass:connect "${sampleApiKey}" --admin-path=/admin`;
    const magentoCmd = `bin/magento shieldpass:connect "${sampleApiKey}"`;

    const normalizedShop = (() => {
        const raw = shopifyStoreInput.trim().toLowerCase().replace(/^https?:\/\//, '').split('/')[0];
        if (!raw) return '';
        return raw.includes('.') ? raw : `${raw}.myshopify.com`;
    })();

    const installBase = shopifyApp.install_url || `${platformUrl.replace(/\/+$/, '')}/shopify/install`;
    const merchantInstallLink = `${installBase}?shop=${encodeURIComponent(normalizedShop || 'client-store.myshopify.com')}&key=${encodeURIComponent(sampleApiKey)}`;

    return (
        <section className="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-2xs">
            <div className="border-b border-zinc-100 px-6 pt-5">
                <div className="flex flex-wrap items-center justify-between gap-2 pb-4">
                    <div>
                        <h2 className="text-base font-bold tracking-tight text-zinc-950">
                            Shopify App, Laravel &amp; Magento Connectors
                        </h2>
                        <p className="mt-0.5 text-xs text-zinc-500">
                            Installable packages, OAuth 2.0 Shopify App, and step-by-step setup documentation.
                        </p>
                    </div>
                    <span className="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-800 ring-1 ring-emerald-200/80">
                        <ShieldCheck className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Production Ready</span>
                    </span>
                </div>

                {/* Single-row scrollable tablist with border-bottom selection indicator (never color-only) */}
                <div
                    role="tablist"
                    aria-label="Platform Connectors"
                    className="flex gap-1 overflow-x-auto pb-px"
                >
                    {CONNECTOR_TABS.map((tab) => {
                        const selected = activePlatform === tab.id;
                        return (
                            <button
                                key={tab.id}
                                id={`connector-tab-${tab.id}`}
                                type="button"
                                role="tab"
                                aria-selected={selected}
                                onClick={() => setActivePlatform(tab.id)}
                                className={`relative flex flex-none items-center gap-2 whitespace-nowrap px-4 py-2.5 text-xs font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-zinc-900 ${
                                    selected
                                        ? 'text-zinc-950 after:absolute after:inset-x-0 after:bottom-0 after:border-b-[3px] after:border-zinc-950'
                                        : 'text-zinc-500 hover:text-zinc-800'
                                }`}
                            >
                                <PlatformIcon platformType={tab.id} className="h-4 w-4 shrink-0" />
                                <span>{tab.label}</span>
                                <span className="rounded-full bg-zinc-100 px-2 py-0.5 text-[10px] font-medium text-zinc-600">
                                    {tab.badge}
                                </span>
                            </button>
                        );
                    })}
                </div>
            </div>

            {/* SHOPIFY INSTALLABLE APP PANEL */}
            <div
                role="tabpanel"
                aria-labelledby="connector-tab-shopify"
                hidden={activePlatform !== 'shopify'}
            >
                <div className="space-y-4 p-6">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div className="min-w-0 flex-1 space-y-1.5">
                            <div className="flex flex-wrap items-center gap-2">
                                <span
                                    className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ${
                                        shopifyApp.configured
                                            ? 'bg-emerald-50 text-emerald-800 ring-emerald-200'
                                            : 'bg-amber-50 text-amber-900 ring-amber-200'
                                    }`}
                                >
                                    <CheckCircle2 className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>
                                        {shopifyApp.configured
                                            ? `OAuth App Ready • API ${shopifyApp.api_version || '2025-01'}`
                                            : 'OAuth App Ready to Configure'}
                                    </span>
                                </span>
                                <span className="text-xs text-zinc-500">1-Click OAuth • Webhooks • Embedded Admin • Plus Multipass</span>
                            </div>
                            <h3 className="text-sm font-bold text-zinc-950">{brandName} Installable Shopify App</h3>
                            <p className="text-xs leading-relaxed text-zinc-600">
                                Install directly onto any Shopify or Shopify Plus store with 1-click OAuth 2.0 (auto-provisions encrypted <code className="font-mono">shpat_...</code> Admin API token, syncs store plan &amp; themes, embeds status inside <strong>Shopify Admin → Apps</strong>, and streams real-time webhooks).
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <IntegrationDocButton
                                platform="shopify"
                                label="Shopify Setup Docs"
                                platformUrl={platformUrl}
                                apiKey={sampleApiKey}
                            />
                            {shopify.available && (
                                <a
                                    href={shopify.download_url}
                                    className="inline-flex min-h-[36px] items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 text-xs font-semibold text-white shadow-xs transition hover:bg-emerald-700"
                                >
                                    <Download className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>Download App Manifest ({shopify.size_kb} KB)</span>
                                </a>
                            )}
                        </div>
                    </div>

                    {/* 1-Click Shopify Store Installer Bar */}
                    <div className="rounded-xl border border-emerald-200/80 bg-emerald-50/40 p-4 space-y-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <p className="text-xs font-bold text-emerald-950">1-Click Install on a Shopify Store</p>
                            {!shopifyApp.configured && onConfigureShopifyApp && (
                                <button
                                    type="button"
                                    onClick={onConfigureShopifyApp}
                                    className="text-xs font-semibold text-emerald-800 underline underline-offset-2 hover:text-emerald-950"
                                >
                                    Configure Shopify Partners Client ID &amp; Secret →
                                </button>
                            )}
                        </div>
                        <div className="flex flex-col gap-2 sm:flex-row">
                            <label htmlFor="sp-shopify-install-domain" className="sr-only">
                                Shopify Store Domain
                            </label>
                            <input
                                id="sp-shopify-install-domain"
                                type="text"
                                autoCorrect="off"
                                autoCapitalize="none"
                                spellCheck={false}
                                placeholder="client-store.myshopify.com"
                                value={shopifyStoreInput}
                                onChange={(e) => setShopifyStoreInput(e.target.value)}
                                className="min-h-[40px] flex-1 rounded-xl border border-emerald-300 bg-white px-3 font-mono text-xs text-zinc-900"
                            />
                            <a
                                href={normalizedShop ? merchantInstallLink : '#'}
                                onClick={(e) => {
                                    if (!normalizedShop) e.preventDefault();
                                }}
                                aria-disabled={!normalizedShop}
                                className={`inline-flex min-h-[40px] items-center justify-center gap-1.5 rounded-xl px-4 text-xs font-semibold transition ${
                                    normalizedShop
                                        ? 'bg-emerald-700 text-white hover:bg-emerald-800'
                                        : 'cursor-not-allowed bg-zinc-200 text-zinc-500'
                                }`}
                            >
                                <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Launch 1-Click Install</span>
                            </a>
                            <button
                                type="button"
                                onClick={() => copyText('shopify-install-url', merchantInstallLink)}
                                className="inline-flex min-h-[40px] items-center justify-center gap-1.5 rounded-xl border border-emerald-300 bg-white px-3.5 text-xs font-semibold text-emerald-900 hover:bg-emerald-50"
                            >
                                {copiedId === 'shopify-install-url' ? <Check className="h-3.5 w-3.5 text-emerald-600" /> : <Copy className="h-3.5 w-3.5" />}
                                <span>{copiedId === 'shopify-install-url' ? 'Copied Link' : 'Copy Merchant Link'}</span>
                            </button>
                        </div>
                        <p className="text-[11px] text-emerald-900/80">
                            Send the copied link to any store owner so they can authorize ShieldPass Connect directly into this workspace without sharing passwords or copying API tokens.
                        </p>
                    </div>
                </div>
            </div>

            {/* LARAVEL PANEL */}
            <div
                role="tabpanel"
                aria-labelledby="connector-tab-laravel"
                hidden={activePlatform !== 'laravel'}
            >
                <div className="space-y-4 p-6">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div className="min-w-0 flex-1 space-y-1.5">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="inline-flex items-center gap-1.5 rounded-full bg-rose-50 px-2.5 py-0.5 text-xs font-semibold text-rose-800 ring-1 ring-rose-200">
                                    <CheckCircle2 className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>v{laravel.version || '1.0.0'}</span>
                                </span>
                                <code className="rounded bg-zinc-100 px-2 py-0.5 font-mono text-[11px] text-zinc-700">
                                    {laravel.package || 'shieldpass/laravel-connect'}
                                </code>
                                <span className="text-xs text-zinc-500">PHP {laravel.requires_php || '8.2'}+ • {laravel.size_kb || 0} KB</span>
                            </div>
                            <h3 className="text-sm font-bold text-zinc-950">{laravel.name || 'ShieldPass Laravel Connect'}</h3>
                            <p className="text-xs leading-relaxed text-zinc-600">
                                {laravel.supports || 'Laravel 10, 11, 12, 13 (Filament, Nova, Jetstream, Breeze)'}. Delivers passwordless HMAC-SHA256 one-click SSO (<code className="font-mono">/shieldpass/sso/callback</code>), live DB/Cache health checks, Composer package telemetry, user syncing, and instant session &amp; Sanctum token revocation.
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <IntegrationDocButton
                                platform="laravel"
                                label="Laravel Setup Docs"
                                platformUrl={platformUrl}
                                apiKey={sampleApiKey}
                            />
                            {laravel.available && (
                                <a
                                    href={laravel.download_url}
                                    className="inline-flex min-h-[36px] shrink-0 items-center gap-1.5 rounded-xl bg-rose-600 px-3.5 text-xs font-semibold text-white shadow-xs transition hover:bg-rose-700"
                                >
                                    <Download className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>Download Laravel ZIP ({laravel.size_kb} KB)</span>
                                </a>
                            )}
                        </div>
                    </div>

                    <div className="rounded-xl border border-zinc-200/80 bg-zinc-950 p-4 text-xs text-zinc-100">
                        <div className="mb-2 flex items-center justify-between gap-2">
                            <span className="inline-flex items-center gap-1.5 font-semibold text-zinc-300">
                                <Terminal className="h-3.5 w-3.5 text-rose-400" aria-hidden="true" />
                                <span>1-Command Auto-Connect CLI</span>
                            </span>
                            <button
                                type="button"
                                onClick={() => copyText('laravel-cmd', laravelCmd)}
                                className="inline-flex items-center gap-1 rounded-lg border border-zinc-700 bg-zinc-900 px-2.5 py-1 text-[11px] font-semibold text-zinc-200 hover:bg-zinc-800"
                            >
                                {copiedId === 'laravel-cmd' ? <Check className="h-3 w-3 text-emerald-400" /> : <Copy className="h-3 w-3" />}
                                <span>{copiedId === 'laravel-cmd' ? 'Copied' : 'Copy Command'}</span>
                            </button>
                        </div>
                        <pre className="overflow-x-auto font-mono text-[11.5px] leading-relaxed text-emerald-300">
{`# 1. Unzip into packages/shieldpass-laravel & add path repo in composer.json
composer require shieldpass/laravel-connect:@dev
php artisan migrate
${laravelCmd}`}
                        </pre>
                    </div>

                    {laravel.sha256 && (
                        <p className="truncate font-mono text-[11px] text-zinc-400" title={laravel.sha256}>
                            SHA-256: {laravel.sha256}
                        </p>
                    )}
                </div>
            </div>

            {/* MAGENTO / ADOBE COMMERCE PANEL */}
            <div
                role="tabpanel"
                aria-labelledby="connector-tab-magento"
                hidden={activePlatform !== 'magento'}
            >
                <div className="space-y-4 p-6">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div className="min-w-0 flex-1 space-y-1.5">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="inline-flex items-center gap-1.5 rounded-full bg-orange-50 px-2.5 py-0.5 text-xs font-semibold text-orange-900 ring-1 ring-orange-200">
                                    <CheckCircle2 className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>v{magento.version || '1.0.0'}</span>
                                </span>
                                <code className="rounded bg-zinc-100 px-2 py-0.5 font-mono text-[11px] text-zinc-700">
                                    {magento.module || 'ShieldPass_Connect'}
                                </code>
                                <span className="text-xs text-zinc-500">PHP {magento.requires_php || '8.1'}+ • {magento.size_kb || 0} KB</span>
                            </div>
                            <h3 className="text-sm font-bold text-zinc-950">{magento.name || 'ShieldPass Magento 2 / Adobe Commerce Connect'}</h3>
                            <p className="text-xs leading-relaxed text-zinc-600">
                                {magento.supports || 'Magento Open Source & Adobe Commerce 2.4.x'}. Provides passwordless Admin SSO (<code className="font-mono">/shieldpass/sso/callback</code>), encrypted <code className="font-mono">core_config_data</code> secret storage, edition/module/admin-user sync via <code className="font-mono">/rest/V1/shieldpass/*</code>, and instant <code className="font-mono">admin_user_session</code> &amp; OAuth revocation.
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <IntegrationDocButton
                                platform="magento"
                                label="Magento Setup Docs"
                                platformUrl={platformUrl}
                                apiKey={sampleApiKey}
                            />
                            {magento.available && (
                                <a
                                    href={magento.download_url}
                                    className="inline-flex min-h-[36px] shrink-0 items-center gap-1.5 rounded-xl bg-orange-600 px-3.5 text-xs font-semibold text-white shadow-xs transition hover:bg-orange-700"
                                >
                                    <Download className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>Download Magento ZIP ({magento.size_kb} KB)</span>
                                </a>
                            )}
                        </div>
                    </div>

                    <div className="rounded-xl border border-zinc-200/80 bg-zinc-950 p-4 text-xs text-zinc-100">
                        <div className="mb-2 flex items-center justify-between gap-2">
                            <span className="inline-flex items-center gap-1.5 font-semibold text-zinc-300">
                                <Terminal className="h-3.5 w-3.5 text-orange-400" aria-hidden="true" />
                                <span>Magento 2 / Adobe Commerce Setup CLI</span>
                            </span>
                            <button
                                type="button"
                                onClick={() => copyText('magento-cmd', magentoCmd)}
                                className="inline-flex items-center gap-1 rounded-lg border border-zinc-700 bg-zinc-900 px-2.5 py-1 text-[11px] font-semibold text-zinc-200 hover:bg-zinc-800"
                            >
                                {copiedId === 'magento-cmd' ? <Check className="h-3 w-3 text-emerald-400" /> : <Copy className="h-3 w-3" />}
                                <span>{copiedId === 'magento-cmd' ? 'Copied' : 'Copy Command'}</span>
                            </button>
                        </div>
                        <pre className="overflow-x-auto font-mono text-[11.5px] leading-relaxed text-amber-300">
{`# 1. Extract into app/code/ShieldPass/Connect/
bin/magento module:enable ShieldPass_Connect
bin/magento setup:upgrade && bin/magento setup:di:compile && bin/magento cache:flush
${magentoCmd}`}
                        </pre>
                    </div>

                    {magento.sha256 && (
                        <p className="truncate font-mono text-[11px] text-zinc-400" title={magento.sha256}>
                            SHA-256: {magento.sha256}
                        </p>
                    )}
                </div>
            </div>
        </section>
    );
}
