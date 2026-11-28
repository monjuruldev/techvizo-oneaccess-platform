import { useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import {
    Building2,
    Check,
    CheckCircle2,
    Copy,
    Download,
    FileText,
    KeyRound,
    Package,
    ShieldCheck,
    Sparkles,
} from 'lucide-react';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import { BrandMark } from '@/Components/BrandLogo';
import { IntegrationDocButton } from '@/Components/IntegrationDocsModal';
import PlatformConnectorsPanel from '@/Components/PlatformConnectorsPanel';
import SettingsTabsLayout from '@/Components/SettingsTabsLayout';
import StatusBadge from '@/Components/StatusBadge';

export default function WpPluginIndex({ plugin, releases = [], connectors = {}, shopifyApp = {}, connectionKeys = [], platformUrl }) {
    const { appName } = usePage().props;
    const brandName = appName || 'ShieldPass';
    const [activeTab, setActiveTab] = useState('plugin');
    const [copiedId, setCopiedId] = useState(null);

    const copyToClipboard = async (id, value) => {
        if (!value) return;
        try {
            await navigator.clipboard.writeText(value);
            setCopiedId(id);
            setTimeout(() => setCopiedId(null), 1800);
        } catch {
            // Clipboard restricted
        }
    };

    const tabs = [
        {
            id: 'plugin',
            label: 'Plugin & Release Notes',
            description: `Active v${plugin.version} & history`,
            icon: Package,
            badge: releases.length > 0 ? releases.length : null,
        },
        {
            id: 'keys',
            label: 'Connection Keys',
            description: 'One-click WP API keys',
            icon: KeyRound,
            badge: connectionKeys.length > 0 ? connectionKeys.length : null,
        },
    ];

    return (
        <AppLayout
            title="Platform Connectors & Plugins"
            subtitle={`Download ${brandName} connectors for WordPress, WooCommerce, Laravel, and Magento / Adobe Commerce, or configure Shopify.`}
            actions={
                plugin.available ? (
                    <a
                        href={plugin.download_url}
                        className="inline-flex min-h-[38px] items-center gap-1.5 whitespace-nowrap rounded-xl bg-zinc-950 px-3.5 text-xs font-semibold text-white shadow-xs transition hover:bg-zinc-800"
                    >
                        <Download className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Download Latest v{plugin.version} ({plugin.size_kb} KB)</span>
                    </a>
                ) : null
            }
        >
            <Head title="WordPress Connector Plugin" />

            <SettingsTabsLayout tabs={tabs} activeTab={activeTab} onChangeTab={setActiveTab}>
                {/* TAB 1: PLUGIN OVERVIEW & ALL RELEASE NOTES */}
                {activeTab === 'plugin' && (
                    <div className="space-y-5">
                        {/* Clean Plugin Overview Card (Single top download button only; no duplicate download CTA here) */}
                        <section className="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-2xs">
                            <div className="border-b border-zinc-100 p-6 space-y-3">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-800 ring-1 ring-emerald-200">
                                            <CheckCircle2 className="h-3.5 w-3.5" aria-hidden="true" />
                                            <span>Active Release • v{plugin.version}</span>
                                        </span>
                                        <span className="rounded-full bg-zinc-100 px-2.5 py-1 text-[11px] font-medium text-zinc-600">
                                            WordPress {plugin.requires_wp}–{plugin.tested_up_to}
                                        </span>
                                        <span className="rounded-full bg-zinc-100 px-2.5 py-1 text-[11px] font-medium text-zinc-600">
                                            PHP {plugin.requires_php}+
                                        </span>
                                        <span className="rounded-full bg-zinc-100 px-2.5 py-1 text-[11px] font-medium text-zinc-600">
                                            {plugin.size_kb} KB
                                        </span>
                                    </div>
                                    <span className="text-[11px] text-zinc-500">
                                        {plugin.published_at ? `Published ${formatDateTime(plugin.published_at)}` : 'Bundled with platform'}
                                        {plugin.download_count > 0 ? ` • ${plugin.download_count} download(s)` : ''}
                                    </span>
                                </div>

                                <div className="flex flex-wrap items-start justify-between gap-3.5">
                                    <div className="flex min-w-0 flex-1 items-start gap-3.5">
                                        <BrandMark className="h-11 w-11 shrink-0 shadow-xs" />
                                        <div className="min-w-0">
                                            <h2 className="text-lg font-bold tracking-tight text-zinc-950">{plugin.name}</h2>
                                            <p className="mt-1 text-xs leading-relaxed text-zinc-600">
                                                Official WordPress &amp; WooCommerce connector plugin bundled directly with this ShieldPass server. Install on client websites for single-use HMAC one-click login, direct <code className="rounded bg-zinc-100 px-1 py-0.5 font-mono text-[11px]">wp-login.php</code> shield, WP user lock, automatic role provisioning, and instant session revocation.
                                            </p>
                                        </div>
                                    </div>
                                    <IntegrationDocButton
                                        platform="wordpress"
                                        label="WordPress Setup Docs"
                                        platformUrl={platformUrl}
                                        apiKey={connectionKeys[0]?.api_key || 'sp_api_YOUR_KEY_HERE'}
                                    />
                                </div>
                            </div>

                            <div className="space-y-4 p-6">
                                {plugin.sha256 && (
                                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-zinc-200/80 bg-zinc-50/70 px-4 py-2.5 text-xs">
                                        <div className="min-w-0 flex-1">
                                            <span className="font-semibold text-zinc-700">SHA-256 Checksum: </span>
                                            <code className="break-all font-mono text-[11px] text-zinc-600">{plugin.sha256}</code>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={() => copyToClipboard('sha', plugin.sha256)}
                                            className="inline-flex shrink-0 items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-zinc-700 hover:bg-zinc-100"
                                        >
                                            {copiedId === 'sha' ? <Check className="h-3 w-3 text-emerald-600" /> : <Copy className="h-3 w-3" />}
                                            <span>{copiedId === 'sha' ? 'Copied' : 'Copy'}</span>
                                        </button>
                                    </div>
                                )}

                                <div className="grid gap-3 md:grid-cols-4">
                                    {[
                                        ['1. Download Plugin', `Use the Download Latest v${plugin.version} button in the top header.`],
                                        ['2. Upload to WordPress', 'Open WP Admin → Plugins → Add New → Upload Plugin, select the ZIP, and activate.'],
                                        ['3. Paste Connection Key', `Switch to the Connection Keys tab, copy your key, and paste it in Settings → ShieldPass Connect (${platformUrl}).`],
                                        ['4. Automatic Updates', 'Once connected, future plugin releases appear natively inside WordPress Plugins for 1-click upgrade.'],
                                    ].map(([stepTitle, stepBody]) => (
                                        <div key={stepTitle} className="rounded-xl border border-zinc-200/80 bg-zinc-50/50 p-3.5 text-xs">
                                            <p className="font-semibold text-zinc-950">{stepTitle}</p>
                                            <p className="mt-1 leading-relaxed text-zinc-600">{stepBody}</p>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        </section>

                        {/* Multi-Platform Connectors: Shopify (Installable App), Laravel, Magento / Adobe Commerce */}
                        <PlatformConnectorsPanel
                            connectors={connectors}
                            shopifyApp={shopifyApp}
                            platformUrl={platformUrl}
                            sampleApiKey={connectionKeys[0]?.api_key || 'sp_api_YOUR_KEY_HERE'}
                        />

                        {/* Latest Release Highlights */}
                        {plugin.changelog && (
                            <section className="rounded-2xl border border-zinc-200/80 bg-white p-6 shadow-2xs">
                                <div className="flex items-center gap-2.5 border-b border-zinc-100 pb-3.5">
                                    <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-zinc-950 text-white">
                                        <Sparkles className="h-4 w-4" aria-hidden="true" />
                                    </span>
                                    <div>
                                        <h2 className="text-sm font-semibold text-zinc-950">What&apos;s New in v{plugin.version}</h2>
                                        <p className="text-xs text-zinc-500">Highlights included in the current live connector release.</p>
                                    </div>
                                </div>
                                <div className="mt-4 whitespace-pre-line rounded-xl border border-zinc-100 bg-zinc-50/70 p-4 text-xs leading-relaxed text-zinc-700">
                                    {plugin.changelog}
                                </div>
                            </section>
                        )}

                        {/* Complete Release History with Individual Download Buttons */}
                        <section className="space-y-3">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div className="flex items-center gap-2">
                                    <FileText className="h-4.5 w-4.5 text-zinc-500" aria-hidden="true" />
                                    <h2 className="text-base font-semibold text-zinc-950">
                                        All Release Notes &amp; Downloads ({releases.length})
                                    </h2>
                                </div>
                                <span className="inline-flex items-center gap-1.5 text-xs text-zinc-500">
                                    <ShieldCheck className="h-3.5 w-3.5 text-emerald-600" aria-hidden="true" />
                                    SHA-256 verified archives
                                </span>
                            </div>

                            {releases.length === 0 ? (
                                <div className="rounded-2xl border border-zinc-200/80 bg-white p-8 text-center text-sm text-zinc-500">
                                    <Package className="mx-auto mb-2 h-8 w-8 text-zinc-300" aria-hidden="true" />
                                    <p>No archived releases yet. Use the download button in the top header for the latest version.</p>
                                </div>
                            ) : (
                                <div className="space-y-3">
                                    {releases.map((rel) => (
                                        <article
                                            key={rel.id}
                                            className={`rounded-2xl border bg-white p-5 shadow-2xs ${
                                                rel.is_active ? 'border-zinc-900/20 ring-1 ring-zinc-900/5' : 'border-zinc-200/80'
                                            }`}
                                        >
                                            <div className="flex flex-wrap items-start justify-between gap-3 border-b border-zinc-100 pb-3.5">
                                                <div className="space-y-1">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <h3 className="font-mono text-base font-bold text-zinc-950">v{rel.version}</h3>
                                                        <StatusBadge
                                                            status={rel.is_active ? 'active' : 'archived'}
                                                            label={rel.is_active ? 'Active Live' : 'Previous Release'}
                                                        />
                                                        <span className="rounded-md bg-zinc-100 px-2 py-0.5 text-[11px] font-medium text-zinc-600">
                                                            WP {rel.requires_wp}–{rel.tested_up_to} • PHP {rel.requires_php}+
                                                        </span>
                                                        <span className="text-xs text-zinc-500">{rel.size_kb} KB</span>
                                                    </div>
                                                    <p className="text-xs text-zinc-500">
                                                        Released {formatDateTime(rel.published_at)} • by {rel.uploaded_by} • {rel.download_count} download(s)
                                                    </p>
                                                </div>

                                                {rel.file_exists ? (
                                                    <a
                                                        href={rel.download_url}
                                                        className={`inline-flex min-h-[36px] items-center gap-1.5 rounded-xl px-3.5 text-xs font-semibold transition ${
                                                            rel.is_active
                                                                ? 'bg-zinc-950 text-white hover:bg-zinc-800'
                                                                : 'border border-zinc-200 bg-white text-zinc-800 hover:bg-zinc-50'
                                                        }`}
                                                    >
                                                        <Download className="h-3.5 w-3.5" aria-hidden="true" />
                                                        <span>Download v{rel.version}</span>
                                                    </a>
                                                ) : (
                                                    <span className="rounded-lg bg-zinc-100 px-3 py-1.5 text-xs text-zinc-400">
                                                        Archive unavailable
                                                    </span>
                                                )}
                                            </div>

                                            <div className="mt-3 whitespace-pre-line text-xs leading-relaxed text-zinc-700">
                                                {rel.changelog || 'No release notes recorded.'}
                                            </div>

                                            {rel.sha256 && (
                                                <p className="mt-3 truncate font-mono text-[11px] text-zinc-400" title={rel.sha256}>
                                                    SHA-256: {rel.sha256}
                                                </p>
                                            )}
                                        </article>
                                    ))}
                                </div>
                            )}
                        </section>
                    </div>
                )}

                {/* TAB 2: WORKSPACE CONNECTION KEYS */}
                {activeTab === 'keys' && (
                    <section className="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-2xs">
                        <div className="flex items-center gap-3 border-b border-zinc-100 px-6 py-4">
                            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-zinc-950 text-white">
                                <KeyRound className="h-4.5 w-4.5" aria-hidden="true" />
                            </span>
                            <div>
                                <h2 className="text-sm font-semibold text-zinc-950">One-Click WordPress Connection Keys</h2>
                                <p className="text-xs text-zinc-500">
                                    Paste a key into <strong>WP Admin &rarr; Settings &rarr; ShieldPass Connect</strong> to pair a WordPress site directly into your company or branch.
                                </p>
                            </div>
                        </div>

                        <div className="p-6 space-y-4">
                            {connectionKeys.length === 0 ? (
                                <div className="rounded-xl border border-zinc-200/80 bg-zinc-50/70 p-6 text-center space-y-2">
                                    <KeyRound className="mx-auto h-7 w-7 text-zinc-400" aria-hidden="true" />
                                    <p className="text-sm font-semibold text-zinc-800">Connection Keys Are Restricted to Administrators</p>
                                    <p className="mx-auto max-w-md text-xs leading-relaxed text-zinc-500">
                                        You can download the WordPress plugin ZIP from the top button and install it on client websites. Ask your Company Master Admin or Branch Admin to share your workspace Connection Key to complete pairing.
                                    </p>
                                </div>
                            ) : (
                                <div className="space-y-3">
                                    {connectionKeys.map((item) => (
                                        <div
                                            key={item.id}
                                            className="rounded-xl border border-sky-200/80 bg-sky-50/40 p-4 space-y-3"
                                        >
                                            <div className="flex flex-wrap items-start justify-between gap-2">
                                                <div className="flex items-center gap-2.5">
                                                    <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-sky-600 text-white">
                                                        {item.type === 'company' ? (
                                                            <Building2 className="h-4 w-4" aria-hidden="true" />
                                                        ) : (
                                                            <KeyRound className="h-4 w-4" aria-hidden="true" />
                                                        )}
                                                    </span>
                                                    <div>
                                                        <div className="flex flex-wrap items-center gap-2">
                                                            <h3 className="text-xs font-bold text-zinc-950">{item.name}</h3>
                                                            <span className="rounded-full bg-sky-100 px-2 py-0.5 text-[10px] font-semibold text-sky-900">
                                                                {item.scope_label}
                                                            </span>
                                                            {item.code && (
                                                                <code className="rounded bg-white px-1.5 py-0.5 font-mono text-[10px] font-semibold text-zinc-700 ring-1 ring-zinc-200">
                                                                    {item.code}
                                                                </code>
                                                            )}
                                                        </div>
                                                        <p className="mt-0.5 text-[11px] text-zinc-600">{item.description}</p>
                                                    </div>
                                                </div>

                                                <button
                                                    type="button"
                                                    onClick={() => copyToClipboard(item.id, item.api_key)}
                                                    className="inline-flex min-h-[34px] shrink-0 items-center gap-1.5 rounded-lg bg-zinc-950 px-3 text-xs font-semibold text-white hover:bg-zinc-800"
                                                >
                                                    {copiedId === item.id ? (
                                                        <Check className="h-3.5 w-3.5 text-emerald-400" aria-hidden="true" />
                                                    ) : (
                                                        <Copy className="h-3.5 w-3.5" aria-hidden="true" />
                                                    )}
                                                    <span>{copiedId === item.id ? 'Copied Key' : 'Copy Key'}</span>
                                                </button>
                                            </div>

                                            <div className="rounded-lg border border-sky-200/70 bg-white px-3.5 py-2.5">
                                                <code className="block break-all font-mono text-[11px] font-semibold text-zinc-800">
                                                    {item.api_key}
                                                </code>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    </section>
                )}
            </SettingsTabsLayout>
        </AppLayout>
    );
}
