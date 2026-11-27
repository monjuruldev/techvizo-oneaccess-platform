import { useState } from 'react';
import { Check, CheckCircle2, Copy, Download, ShieldCheck, Terminal } from 'lucide-react';
import { PlatformIcon } from '@/Components/PlatformBadge';

const CONNECTOR_TABS = [
    { id: 'laravel', label: 'Laravel', badge: 'Composer' },
    { id: 'magento', label: 'Magento / Adobe Commerce', badge: 'Module' },
    { id: 'shopify', label: 'Shopify', badge: 'Cloud API' },
];

/**
 * Multi-platform connector downloads & CLI setup hub for Laravel, Magento / Adobe Commerce, and Shopify.
 * Uses a single-row horizontally scrollable tablist with aria-selected + border underline indicator.
 */
export default function PlatformConnectorsPanel({ connectors = {}, sampleApiKey = 'sp_api_YOUR_KEY_HERE' }) {
    const [activePlatform, setActivePlatform] = useState('laravel');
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

    return (
        <section className="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-2xs">
            <div className="border-b border-zinc-100 px-6 pt-5">
                <div className="flex flex-wrap items-center justify-between gap-2 pb-4">
                    <div>
                        <h2 className="text-base font-bold tracking-tight text-zinc-950">
                            Laravel, Magento &amp; Shopify Connectors
                        </h2>
                        <p className="mt-0.5 text-xs text-zinc-500">
                            Production packages and cloud integration specs using the same zero-trust ShieldPass security model.
                        </p>
                    </div>
                    <span className="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-800 ring-1 ring-emerald-200/80">
                        <ShieldCheck className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>SHA-256 Verified</span>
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

            {/* LARAVEL PANEL */}
            <div
                role="tabpanel"
                aria-labelledby="connector-tab-laravel"
                hidden={activePlatform !== 'laravel'}
            >
                <div className="space-y-4 p-6">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div className="space-y-1.5">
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

                        {laravel.available && (
                            <a
                                href={laravel.download_url}
                                className="inline-flex min-h-[40px] shrink-0 items-center gap-1.5 rounded-xl bg-rose-600 px-4 text-xs font-semibold text-white shadow-xs transition hover:bg-rose-700"
                            >
                                <Download className="h-4 w-4" aria-hidden="true" />
                                <span>Download Laravel ZIP ({laravel.size_kb} KB)</span>
                            </a>
                        )}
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
                        <div className="space-y-1.5">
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
                                {magento.supports || 'Magento Open Source & Adobe Commerce 2.4.x'}. Provides passwordless Admin SSO (<code className="font-mono">/shieldpass/sso/callback</code>), encrypted <code className="font-mono">core_config_data</code> secret storage, edition/module/admin-user sync via <code className="font-mono">/rest/V1/shieldpass/*</code>, and instant <code className="font-mono">admin_user_session</code> &amp; OAuth revocation. Also supports REST Integration Bearer Token mode without installing the module.
                            </p>
                        </div>

                        {magento.available && (
                            <a
                                href={magento.download_url}
                                className="inline-flex min-h-[40px] shrink-0 items-center gap-1.5 rounded-xl bg-orange-600 px-4 text-xs font-semibold text-white shadow-xs transition hover:bg-orange-700"
                            >
                                <Download className="h-4 w-4" aria-hidden="true" />
                                <span>Download Magento ZIP ({magento.size_kb} KB)</span>
                            </a>
                        )}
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

            {/* SHOPIFY PANEL */}
            <div
                role="tabpanel"
                aria-labelledby="connector-tab-shopify"
                hidden={activePlatform !== 'shopify'}
            >
                <div className="space-y-4 p-6">
                    <div className="space-y-1.5">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-800 ring-1 ring-emerald-200">
                                <CheckCircle2 className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Cloud-Native • {shopify.version || 'API 2025-01'}</span>
                            </span>
                            <span className="text-xs text-zinc-500">Zero plugin upload required</span>
                        </div>
                        <h3 className="text-sm font-bold text-zinc-950">{shopify.name || 'Shopify Cloud Integration'}</h3>
                        <p className="text-xs leading-relaxed text-zinc-600">
                            {shopify.supports || 'Shopify Basic, Shopify, Advanced, and Shopify Plus (Multipass SSO)'}. Add your Shopify store directly in <strong>Client Websites → Add Website → Platform: Shopify</strong>.
                        </p>
                    </div>

                    <div className="grid gap-3 md:grid-cols-3">
                        {[
                            [
                                '1. Admin API Telemetry',
                                'Create a Shopify Custom App (read_themes, read_content) and paste the shpat_... Admin API Access Token. ShieldPass encrypts it at rest and syncs live store plan, currency, domain, themes, and latency.',
                            ],
                            [
                                '2. Shopify Plus Multipass SSO',
                                'On Shopify Plus stores, enable Multipass and enter your encrypted Multipass Secret to issue real AES-128-CBC + HMAC-SHA256 single-use SSO links.',
                            ],
                            [
                                '3. Audited Admin & Collaborator Access',
                                'Store your 4-digit Collaborator Request Code and launch directly to admin.shopify.com/store/<handle> with complete ShieldPass RBAC and audit trails.',
                            ],
                        ].map(([title, body]) => (
                            <div key={title} className="rounded-xl border border-emerald-200/70 bg-emerald-50/40 p-3.5 text-xs">
                                <p className="font-semibold text-zinc-950">{title}</p>
                                <p className="mt-1 leading-relaxed text-zinc-600">{body}</p>
                            </div>
                        ))}
                    </div>
                </div>
            </div>
        </section>
    );
}
