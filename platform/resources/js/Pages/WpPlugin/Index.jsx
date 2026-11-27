import { useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    Check,
    CheckCircle2,
    Copy,
    Download,
    FileText,
    KeyRound,
    Package,
    Plug,
    ShieldCheck,
    Sparkles,
} from 'lucide-react';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import StatusBadge from '@/Components/StatusBadge';

export default function WpPluginIndex({ plugin, releases = [], platformUrl, canManageIntegrations = false }) {
    const { auth } = usePage().props;
    const user = auth?.user;
    const [copiedSha, setCopiedSha] = useState(false);
    const [copiedKey, setCopiedKey] = useState(false);

    const scopedApiKey = user?.branch?.api_key || user?.company?.api_key || null;
    const scopedApiKeyLabel = user?.branch?.api_key
        ? `${user.branch.name} (${user.branch.code}) Branch API Key`
        : user?.company?.api_key
          ? `${user.company.name} (${user.company.code}) Company API Key`
          : null;

    const copyToClipboard = async (value, setFlag) => {
        if (!value) return;
        try {
            await navigator.clipboard.writeText(value);
            setFlag(true);
            setTimeout(() => setFlag(false), 1800);
        } catch {
            // Clipboard restricted
        }
    };

    return (
        <AppLayout
            title="WordPress Connector Plugin"
            subtitle="Download the latest Techvizo/RMB Connect WordPress plugin and inspect complete release notes."
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    {canManageIntegrations && (
                        <Link
                            href="/integrations"
                            className="inline-flex min-h-[40px] items-center gap-2 rounded-xl border border-zinc-200 bg-white px-3.5 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            <Plug className="h-4 w-4" aria-hidden="true" />
                            <span>Manage Releases</span>
                        </Link>
                    )}
                    {plugin.available && (
                        <a
                            href={plugin.download_url}
                            className="inline-flex min-h-[40px] items-center gap-2 rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white shadow-xs hover:bg-zinc-800"
                        >
                            <Download className="h-4 w-4" aria-hidden="true" />
                            <span>Download Latest v{plugin.version}</span>
                        </a>
                    )}
                </div>
            }
        >
            <Head title="WordPress Connector Plugin" />

            {/* Hero Download Card */}
            <section className="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-2xs">
                <div className="flex flex-wrap items-start justify-between gap-6 border-b border-zinc-100 p-6">
                    <div className="max-w-2xl space-y-3">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-800 ring-1 ring-emerald-200">
                                <CheckCircle2 className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Latest Active Release • v{plugin.version}</span>
                            </span>
                            <span className="rounded-full bg-zinc-100 px-2.5 py-1 text-[11px] font-medium text-zinc-600">
                                WordPress {plugin.requires_wp} – {plugin.tested_up_to}
                            </span>
                            <span className="rounded-full bg-zinc-100 px-2.5 py-1 text-[11px] font-medium text-zinc-600">
                                PHP {plugin.requires_php}+
                            </span>
                        </div>

                        <div>
                            <h2 className="text-xl font-bold tracking-tight text-zinc-950">{plugin.name}</h2>
                            <p className="mt-1 text-sm leading-relaxed text-zinc-600">
                                Official WordPress &amp; WooCommerce connector plugin bundled directly with this OneAccess server. Install on client websites for single-use HMAC one-click login, direct <code className="rounded bg-zinc-100 px-1 py-0.5 font-mono text-xs">wp-login.php</code> shield, automatic role provisioning, and instant session revocation.
                            </p>
                        </div>
                    </div>

                    <div className="flex flex-col items-stretch gap-2 sm:items-end">
                        {plugin.available ? (
                            <a
                                href={plugin.download_url}
                                className="inline-flex min-h-[46px] items-center justify-center gap-2 rounded-xl bg-zinc-950 px-5 text-sm font-semibold text-white shadow-xs transition hover:bg-zinc-800"
                            >
                                <Download className="h-4.5 w-4.5" aria-hidden="true" />
                                <span>Download v{plugin.version} ZIP ({plugin.size_kb} KB)</span>
                            </a>
                        ) : (
                            <span className="rounded-xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-xs font-semibold text-amber-900">
                                Plugin archive is being prepared by your administrator.
                            </span>
                        )}
                        <p className="text-[11px] text-zinc-500">
                            {plugin.published_at ? `Published ${formatDateTime(plugin.published_at)}` : 'Bundled with platform'}
                            {plugin.download_count > 0 ? ` • ${plugin.download_count} download(s)` : ''}
                        </p>
                    </div>
                </div>

                {/* SHA-256 + Quick Setup Steps */}
                <div className="space-y-5 p-6">
                    {plugin.sha256 && (
                        <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-zinc-200/80 bg-zinc-50/70 px-4 py-2.5 text-xs">
                            <div className="min-w-0 flex-1">
                                <span className="font-semibold text-zinc-700">SHA-256 Checksum: </span>
                                <code className="break-all font-mono text-[11px] text-zinc-600">{plugin.sha256}</code>
                            </div>
                            <button
                                type="button"
                                onClick={() => copyToClipboard(plugin.sha256, setCopiedSha)}
                                className="inline-flex shrink-0 items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-zinc-700 hover:bg-zinc-100"
                            >
                                {copiedSha ? <Check className="h-3 w-3 text-emerald-600" /> : <Copy className="h-3 w-3" />}
                                <span>{copiedSha ? 'Copied' : 'Copy'}</span>
                            </button>
                        </div>
                    )}

                    {scopedApiKey && (
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-sky-200 bg-sky-50/60 px-4 py-3 text-xs">
                            <div className="flex min-w-0 items-center gap-2.5">
                                <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-sky-600 text-white">
                                    <KeyRound className="h-4 w-4" aria-hidden="true" />
                                </span>
                                <div className="min-w-0">
                                    <p className="font-semibold text-sky-950">{scopedApiKeyLabel}</p>
                                    <p className="truncate font-mono text-[11px] text-sky-800">{scopedApiKey}</p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => copyToClipboard(scopedApiKey, setCopiedKey)}
                                className="inline-flex min-h-[34px] shrink-0 items-center gap-1.5 rounded-lg bg-zinc-950 px-3 text-xs font-semibold text-white hover:bg-zinc-800"
                            >
                                {copiedKey ? <Check className="h-3.5 w-3.5 text-emerald-400" /> : <Copy className="h-3.5 w-3.5" />}
                                <span>{copiedKey ? 'Copied Key' : 'Copy One-Click Key'}</span>
                            </button>
                        </div>
                    )}

                    <div className="grid gap-3 md:grid-cols-4">
                        {[
                            ['1. Download Plugin', `Click Download v${plugin.version} above to save techvizo-rmb-connect.zip.`],
                            ['2. Upload to WordPress', 'Open WP Admin → Plugins → Add New → Upload Plugin, select the ZIP, and activate.'],
                            ['3. Connect Site', `Open Settings → OneAccess Connect, paste your One-Click API Key or pair with ${platformUrl}.`],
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

            {/* Complete Release History & Notes */}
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
                        <p>No archived releases yet. Use the download button above for the bundled latest version.</p>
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
        </AppLayout>
    );
}
