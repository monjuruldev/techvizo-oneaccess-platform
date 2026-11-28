import { useEffect, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
import {
    BookOpen,
    Check,
    CheckCircle2,
    Copy,
    Download,
    ShieldCheck,
    Terminal,
    Wrench,
} from 'lucide-react';
import ModalDialog from '@/Components/ModalDialog';
import { PlatformIcon } from '@/Components/PlatformBadge';

const DOC_TABS = [
    { id: 'wordpress', label: 'WordPress & WooCommerce', badge: 'Plugin ZIP' },
    { id: 'shopify', label: 'Shopify', badge: 'Installable App' },
    { id: 'laravel', label: 'Laravel', badge: 'Composer' },
    { id: 'magento', label: 'Magento / Adobe Commerce', badge: 'Module' },
];

export function normalizeDocPlatform(platform) {
    if (!platform || platform === 'woocommerce') return 'wordpress';
    if (['wordpress', 'shopify', 'laravel', 'magento'].includes(platform)) return platform;
    return 'wordpress';
}

function CopyableCodeBlock({ id, title, code, copiedId, onCopy }) {
    return (
        <div className="overflow-hidden rounded-xl border border-zinc-200/80 bg-zinc-950 text-zinc-100">
            <div className="flex items-center justify-between gap-2 border-b border-zinc-800 px-3.5 py-2 text-[11px]">
                <span className="inline-flex items-center gap-1.5 font-semibold text-zinc-300">
                    <Terminal className="h-3.5 w-3.5 text-sky-400" aria-hidden="true" />
                    <span>{title}</span>
                </span>
                <button
                    type="button"
                    onClick={() => onCopy(id, code)}
                    className="inline-flex items-center gap-1 rounded-lg border border-zinc-700 bg-zinc-900 px-2.5 py-1 text-[11px] font-semibold text-zinc-200 hover:bg-zinc-800"
                >
                    {copiedId === id ? <Check className="h-3 w-3 text-emerald-400" /> : <Copy className="h-3 w-3" />}
                    <span>{copiedId === id ? 'Copied' : 'Copy'}</span>
                </button>
            </div>
            <pre className="overflow-x-auto p-3.5 font-mono text-[11.5px] leading-relaxed text-emerald-300">{code}</pre>
        </div>
    );
}

/**
 * Full interactive Integration Documentation Modal covering all 4 supported ecosystems:
 * WordPress & WooCommerce, Shopify (Installable OAuth App + Token + Multipass), Laravel, and Magento / Adobe Commerce.
 */
export default function IntegrationDocsModal({
    open,
    onClose,
    initialPlatform = 'wordpress',
    platformUrl = '',
    apiKey = 'sp_api_YOUR_WORKSPACE_KEY',
}) {
    const { appName } = usePage().props;
    const brandName = appName || 'ShieldPass';
    const [activeTab, setActiveTab] = useState(normalizeDocPlatform(initialPlatform));
    const [copiedId, setCopiedId] = useState(null);
    const tabRefs = useRef([]);

    const selectTab = (tabId, idx) => {
        setActiveTab(tabId);
        tabRefs.current[idx]?.scrollIntoView({ block: 'nearest', inline: 'nearest', container: 'nearest' });
    };

    const handleTabKeyDown = (e, idx) => {
        let nextIdx = null;
        if (e.key === 'ArrowRight') nextIdx = (idx + 1) % DOC_TABS.length;
        else if (e.key === 'ArrowLeft') nextIdx = (idx - 1 + DOC_TABS.length) % DOC_TABS.length;
        else if (e.key === 'Home') nextIdx = 0;
        else if (e.key === 'End') nextIdx = DOC_TABS.length - 1;
        if (nextIdx === null) return;
        e.preventDefault();
        selectTab(DOC_TABS[nextIdx].id, nextIdx);
        tabRefs.current[nextIdx]?.focus();
    };

    useEffect(() => {
        if (open) {
            setActiveTab(normalizeDocPlatform(initialPlatform));
        }
    }, [open, initialPlatform]);

    const resolvedOrigin =
        (platformUrl || (typeof window !== 'undefined' ? window.location.origin : 'https://your-shieldpass-domain.com')).replace(/\/+$/, '');
    const keySnippet = apiKey || 'sp_api_YOUR_WORKSPACE_KEY';

    const copyText = async (id, text) => {
        try {
            await navigator.clipboard.writeText(text);
            setCopiedId(id);
            setTimeout(() => setCopiedId(null), 1800);
        } catch {
            // Clipboard unavailable
        }
    };

    const guides = {
        wordpress: {
            title: 'WordPress & WooCommerce Integration',
            summary: 'Passwordless HMAC-SHA256 1-click SSO, Direct wp-login.php Shield, WP User Management Lock, encrypted password vault rotation, live inventory & instant session kill.',
            requirements: 'WordPress 6.0+ • PHP 7.4+ (8.1+ recommended) • HTTPS',
            downloadUrl: '/connectors/wordpress/download',
            downloadLabel: 'Download shieldpass-connect.zip',
            steps: [
                ['1. Download Plugin Archive', 'Download shieldpass-connect.zip using the button above (or from WP Plugin / Integration Settings).'],
                ['2. Upload & Activate in WordPress', 'Open WP Admin → Plugins → Add New → Upload Plugin, select shieldpass-connect.zip, install, and activate.'],
                ['3. Connect with 1-Click API Key', 'Copy your Server, Company, or Branch sp_api_... key from ShieldPass, paste it in Settings → ShieldPass Connect, and click Connect Website.'],
                ['4. Automatic Sync & Native Updates', 'ShieldPass auto-registers the site, syncs plugins/themes/users, locks unauthorized disconnection, and delivers future updates directly inside WP Plugins.'],
            ],
            codeBlocks: [
                {
                    id: 'wp-bypass',
                    title: 'Emergency Local Recovery Bypass (wp-config.php — remove after recovery)',
                    code: `define('SHIELDPASS_BYPASS_LOGIN_BLOCK', true);\ndefine('SHIELDPASS_BYPASS_USER_LOCK', true);`,
                },
            ],
            endpoints: [
                ['SSO Callback', 'POST /?shieldpass_sso=callback'],
                ['Signed REST API', 'POST /wp-json/shieldpass/v1/{verify,health,revoke,restore,provision-user,rotate-secret}'],
                ['WAF Fallbacks', '/?rest_route=/shieldpass/v1/... • /?shieldpass_api=... • /wp-admin/admin-ajax.php'],
                ['HMAC Headers', 'X-ShieldPass-Site-Key, X-ShieldPass-Timestamp, X-ShieldPass-Nonce, X-ShieldPass-Signature'],
            ],
            tips: [
                'Behind Cloudflare or strict WAFs, ShieldPass automatically retries query-string and admin-ajax fallbacks if /wp-json/ is blocked.',
                'Only a ShieldPass Admin can disconnect a locked WordPress site; offboarding an employee destroys WP_Session_Tokens immediately.',
            ],
        },
        shopify: {
            title: 'Shopify & Shopify Plus Integration (Installable App)',
            summary: 'Installable Shopify App with 1-click OAuth 2.0, embedded Shopify Admin page, real-time HMAC-verified Webhooks, encrypted Admin API telemetry, and Shopify Plus Multipass SSO.',
            requirements: 'Shopify Basic, Shopify, Advanced, or Shopify Plus • Shopify Partners Account (Custom or Public Distribution)',
            downloadUrl: '/connectors/shopify/download',
            downloadLabel: 'Download shopify.app.toml Package',
            steps: [
                ['1. Create App in Shopify Partners', 'Sign in to partners.shopify.com → Apps → Create app manually named "ShieldPass Connect" (choose Custom Distribution for private client installs — no App Store review needed).'],
                ['2. Configure App & Callback URLs', `Set App URL to ${resolvedOrigin}/shopify/app, Allowed Redirection URL to ${resolvedOrigin}/shopify/callback, and GDPR Compliance Webhook to ${resolvedOrigin}/api/v1/shopify/gdpr.`],
                ['3. Save Client ID & Secret in ShieldPass', 'Open ShieldPass → Integration Settings → Shopify App, paste your Client ID and Client Secret (stored AES-256 encrypted), and save.'],
                ['4. 1-Click Install on Any Client Store', 'Enter the client store domain (*.myshopify.com) in ShieldPass or send your scoped 1-click install URL. When the merchant clicks Install, ShieldPass exchanges the permanent encrypted token, syncs plan/themes, and subscribes real-time webhooks automatically.'],
            ],
            codeBlocks: [
                {
                    id: 'shopify-urls',
                    title: 'Shopify Partners App URLs & 1-Click Client Install Link',
                    code: `App URL:              ${resolvedOrigin}/shopify/app\nAllowed Redirect URL: ${resolvedOrigin}/shopify/callback\nWebhooks URI:         ${resolvedOrigin}/api/v1/shopify/webhooks\nGDPR Compliance URI:  ${resolvedOrigin}/api/v1/shopify/gdpr\n\n# 1-Click Install URL (scoped to your workspace key):\n${resolvedOrigin}/shopify/install?shop=client-store.myshopify.com&key=${keySnippet}`,
                },
                {
                    id: 'shopify-cli',
                    title: 'Optional: Deploy Manifest with Shopify CLI',
                    code: `# Unzip shieldpass-shopify-app.zip, update client_id & domain in shopify.app.toml\nshopify app deploy`,
                },
            ],
            endpoints: [
                ['OAuth Install Start', `GET ${resolvedOrigin}/shopify/install?shop={store}.myshopify.com`],
                ['OAuth Callback (HMAC-SHA256)', `GET ${resolvedOrigin}/shopify/callback`],
                ['Embedded Admin View', `GET ${resolvedOrigin}/shopify/app`],
                ['Real-Time Webhooks', `POST ${resolvedOrigin}/api/v1/shopify/webhooks (app/uninstalled, shop/update, themes/publish)`],
                ['GDPR Compliance Hooks', `POST ${resolvedOrigin}/api/v1/shopify/gdpr (customers/data_request, customers/redact, shop/redact)`],
            ],
            tips: [
                'Prefer per-store manual setup? Create a Shopify Custom App inside the store, copy its shpat_... Admin API token, and paste it under Client Websites → Add Website → Shopify.',
                'On Shopify Plus stores, switch Connection Mode to Shopify Plus Multipass SSO and enter your Multipass secret to generate AES-128-CBC + HMAC-SHA256 single-use SSO links.',
            ],
        },
        laravel: {
            title: 'Laravel Application Integration (v10–v13)',
            summary: 'Native Composer package (shieldpass/laravel-connect) delivering passwordless HMAC-SHA256 SSO, Filament/Nova/Breeze guard support, live DB/Cache/Composer telemetry, and instant session + Sanctum token revocation.',
            requirements: 'PHP 8.2+ • Laravel 10, 11, 12, or 13 • HTTPS',
            downloadUrl: '/connectors/laravel/download',
            downloadLabel: 'Download shieldpass-laravel-connect.zip',
            steps: [
                ['1. Download & Extract Package', 'Download shieldpass-laravel-connect.zip and extract it into packages/shieldpass-laravel/ inside your client Laravel project.'],
                ['2. Register Path Repository & Install', 'Add the local path repository in composer.json and run composer require shieldpass/laravel-connect:@dev.'],
                ['3. Migrate & Auto-Connect via Artisan', 'Run php artisan migrate (creates shieldpass_used_tokens) and php artisan shieldpass:connect with your sp_api_... key.'],
                ['4. Customize Guard or User Model (Optional)', 'Run php artisan vendor:publish --tag=shieldpass-config to target Filament, Nova, or custom admin guards.'],
            ],
            codeBlocks: [
                {
                    id: 'laravel-composer',
                    title: 'composer.json Path Repository',
                    code: `"repositories": [\n  { "type": "path", "url": "packages/shieldpass-laravel" }\n]`,
                },
                {
                    id: 'laravel-cli',
                    title: 'Install, Migrate & 1-Command Auto-Connect',
                    code: `composer require shieldpass/laravel-connect:@dev\nphp artisan migrate\nphp artisan shieldpass:connect "${keySnippet}" --admin-path=/admin`,
                },
            ],
            endpoints: [
                ['SSO Callback', 'POST /shieldpass/sso/callback (CSRF-exempt, HMAC-SHA256 + atomic JTI)'],
                ['Signed Management API', 'POST /shieldpass/v1/{verify,health,revoke,restore,provision-user,rotate-secret,disconnect}'],
                ['Remote Revocation', 'Deletes DB sessions, revokes Sanctum personal_access_tokens, rotates remember_token'],
                ['Environment Vars', 'SHIELDPASS_PLATFORM_URL, SHIELDPASS_SITE_KEY, SHIELDPASS_SITE_SECRET, SHIELDPASS_AUTH_GUARD'],
            ],
            tips: [
                'Ensure .env is writable during php artisan shieldpass:connect or copy the printed SHIELDPASS_* lines into your deployment secrets.',
                'If you do not want to install a package on a legacy Laravel app, choose Admin Portal Only mode in ShieldPass for HTTPS health checks and audited redirects.',
            ],
        },
        magento: {
            title: 'Magento 2 & Adobe Commerce Integration',
            summary: 'Official ShieldPass_Connect module for Magento Open Source 2.4.x & Adobe Commerce with passwordless Admin SSO, encrypted core_config_data secrets, edition/module/admin telemetry, and instant session + OAuth revocation.',
            requirements: 'Magento 2.4.x / Adobe Commerce • PHP 8.1+ • HTTPS',
            downloadUrl: '/connectors/magento/download',
            downloadLabel: 'Download shieldpass-magento-connect.zip',
            steps: [
                ['1. Download & Extract Module', 'Download shieldpass-magento-connect.zip and extract its contents into app/code/ShieldPass/Connect/.'],
                ['2. Enable Module & Compile', 'Run bin/magento module:enable ShieldPass_Connect, setup:upgrade, setup:di:compile, and cache:flush.'],
                ['3. Pair via Magento CLI', 'Run bin/magento shieldpass:connect with your ShieldPass sp_api_... key. Secrets are encrypted automatically via EncryptorInterface.'],
                ['4. Optional: REST API Token Mode', 'Without installing the module, create a Magento Integration Access Token (Stores → Settings read) and enter it under Configure Magento → Magento 2 REST API Token.'],
            ],
            codeBlocks: [
                {
                    id: 'magento-cli',
                    title: 'Install, Compile & 1-Command Auto-Connect',
                    code: `bin/magento module:enable ShieldPass_Connect\nbin/magento setup:upgrade\nbin/magento setup:di:compile\nbin/magento cache:flush\nbin/magento shieldpass:connect "${keySnippet}"`,
                },
            ],
            endpoints: [
                ['Admin SSO Callback', 'POST /shieldpass/sso/callback (initializes Magento\\Backend\\Model\\Auth\\Session)'],
                ['Signed WebAPI Routes', 'POST /rest/V1/shieldpass/{verify,health,revoke,restore,provision-user,rotate-secret,disconnect}'],
                ['REST Fallback Probe', 'GET /rest/V1/store/storeViews (Authorization: Bearer <token>)'],
                ['Remote Revocation', 'Deletes admin_user_session & oauth_token records and sets is_active = 0'],
            ],
            tips: [
                'Set your custom Admin Frontname (from app/etc/env.php) under Configure Magento so direct admin launches route to the exact backend URL.',
                'Admin settings can also be reviewed in Magento Admin → Stores → Configuration → ShieldPass → ShieldPass Connect.',
            ],
        },
    };

    const current = guides[activeTab] || guides.wordpress;

    return (
        <ModalDialog
            open={open}
            onClose={onClose}
            title={`${brandName} Integration Documentation`}
            description="Step-by-step setup guides, copyable CLI commands, security endpoints, and downloadable packages."
            maxWidth="max-w-3xl"
        >
            <div className="space-y-5">
                {/* Single-row horizontally scrollable tablist with structural border underline */}
                <div
                    role="tablist"
                    aria-label="Integration Guides"
                    className="-mx-1 flex gap-1 overflow-x-auto border-b border-zinc-200 px-1 pb-px"
                >
                    {DOC_TABS.map((tab, idx) => {
                        const selected = activeTab === tab.id;
                        return (
                            <button
                                key={tab.id}
                                ref={(el) => {
                                    tabRefs.current[idx] = el;
                                }}
                                id={`doc-tab-${tab.id}`}
                                type="button"
                                role="tab"
                                aria-selected={selected}
                                tabIndex={selected ? 0 : -1}
                                onClick={() => selectTab(tab.id, idx)}
                                onKeyDown={(e) => handleTabKeyDown(e, idx)}
                                className={`relative flex flex-none items-center gap-1.5 whitespace-nowrap px-3.5 py-2.5 text-xs font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-zinc-900 ${
                                    selected
                                        ? 'text-zinc-950 after:absolute after:inset-x-0 after:bottom-0 after:border-b-[3px] after:border-zinc-950'
                                        : 'text-zinc-500 hover:text-zinc-800'
                                }`}
                            >
                                <PlatformIcon platformType={tab.id} className="h-3.5 w-3.5 shrink-0" />
                                <span>{tab.label}</span>
                            </button>
                        );
                    })}
                </div>

                {/* Active Platform Documentation Panel */}
                <div
                    id={`doc-panel-${activeTab}`}
                    role="tabpanel"
                    aria-labelledby={`doc-tab-${activeTab}`}
                    tabIndex={0}
                    className="space-y-5"
                >
                    {/* Header Banner */}
                    <div className="flex flex-wrap items-start justify-between gap-3 rounded-2xl border border-zinc-200/80 bg-zinc-50/70 p-4">
                        <div className="min-w-0 flex-1 space-y-1">
                            <div className="flex items-center gap-2">
                                <PlatformIcon platformType={activeTab} className="h-5 w-5 shrink-0 text-zinc-900" />
                                <h3 className="text-sm font-bold text-zinc-950">{current.title}</h3>
                            </div>
                            <p className="text-xs leading-relaxed text-zinc-600">{current.summary}</p>
                            <p className="pt-0.5 text-[11px] font-medium text-zinc-500">
                                <strong>Requirements:</strong> {current.requirements}
                            </p>
                        </div>
                        <a
                            href={current.downloadUrl}
                            className="inline-flex min-h-[38px] shrink-0 items-center gap-1.5 rounded-xl bg-zinc-950 px-3.5 text-xs font-semibold text-white shadow-xs transition hover:bg-zinc-800"
                        >
                            <Download className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>{current.downloadLabel}</span>
                        </a>
                    </div>

                    {/* Numbered Steps */}
                    <div className="space-y-2">
                        <h4 className="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-zinc-500">
                            <CheckCircle2 className="h-3.5 w-3.5 text-emerald-600" aria-hidden="true" />
                            <span>Step-by-Step Setup</span>
                        </h4>
                        <ol className="grid gap-2.5 sm:grid-cols-2">
                            {current.steps.map(([stepTitle, stepBody]) => (
                                <li key={stepTitle} className="rounded-xl border border-zinc-200/80 bg-white p-3.5 text-xs">
                                    <p className="font-semibold text-zinc-950">{stepTitle}</p>
                                    <p className="mt-1 leading-relaxed text-zinc-600 break-words">{stepBody}</p>
                                </li>
                            ))}
                        </ol>
                    </div>

                    {/* Copyable Commands / URLs */}
                    {current.codeBlocks.length > 0 && (
                        <div className="space-y-3">
                            {current.codeBlocks.map((block) => (
                                <CopyableCodeBlock
                                    key={block.id}
                                    id={block.id}
                                    title={block.title}
                                    code={block.code}
                                    copiedId={copiedId}
                                    onCopy={copyText}
                                />
                            ))}
                        </div>
                    )}

                    {/* Security Endpoints Table */}
                    <div className="space-y-2">
                        <h4 className="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-zinc-500">
                            <ShieldCheck className="h-3.5 w-3.5 text-sky-600" aria-hidden="true" />
                            <span>Security Protocol &amp; Endpoints</span>
                        </h4>
                        <div className="overflow-hidden rounded-xl border border-zinc-200/80">
                            <dl className="divide-y divide-zinc-100 text-xs">
                                {current.endpoints.map(([label, val]) => (
                                    <div key={label} className="grid gap-1 bg-white px-3.5 py-2.5 sm:grid-cols-3 sm:gap-3">
                                        <dt className="font-semibold text-zinc-700">{label}</dt>
                                        <dd className="break-all font-mono text-[11px] text-zinc-600 sm:col-span-2">{val}</dd>
                                    </div>
                                ))}
                            </dl>
                        </div>
                    </div>

                    {/* Troubleshooting & Best Practices */}
                    <div className="rounded-xl border border-amber-200/70 bg-amber-50/50 p-3.5">
                        <h4 className="flex items-center gap-1.5 text-xs font-bold text-amber-950">
                            <Wrench className="h-3.5 w-3.5 text-amber-700" aria-hidden="true" />
                            <span>Production Notes &amp; Troubleshooting</span>
                        </h4>
                        <ul className="mt-2 list-disc space-y-1 pl-4 text-xs leading-relaxed text-amber-950/90">
                            {current.tips.map((tip) => (
                                <li key={tip}>{tip}</li>
                            ))}
                        </ul>
                    </div>
                </div>
            </div>
        </ModalDialog>
    );
}

/**
 * Drop-in button/link that opens the IntegrationDocsModal directly on a specific platform.
 */
export function IntegrationDocButton({
    platform = 'wordpress',
    label = null,
    platformUrl = '',
    apiKey = '',
    variant = 'button',
    className = '',
}) {
    const [open, setOpen] = useState(false);
    const normalized = normalizeDocPlatform(platform);
    const defaultLabels = {
        wordpress: 'WordPress Setup Guide',
        shopify: 'Shopify App Guide',
        laravel: 'Laravel Setup Guide',
        magento: 'Magento Setup Guide',
    };
    const text = label || defaultLabels[normalized] || 'Integration Guide';

    return (
        <>
            <button
                type="button"
                onClick={() => setOpen(true)}
                className={
                    variant === 'link'
                        ? `inline-flex items-center gap-1.5 text-xs font-semibold text-sky-700 underline decoration-sky-300 underline-offset-2 transition hover:text-sky-900 ${className}`
                        : `inline-flex min-h-[36px] items-center gap-1.5 rounded-xl border border-zinc-200 bg-white px-3 text-xs font-semibold text-zinc-800 shadow-2xs transition hover:border-zinc-300 hover:bg-zinc-50 ${className}`
                }
            >
                <BookOpen className="h-3.5 w-3.5 shrink-0 text-sky-600" aria-hidden="true" />
                <span>{text}</span>
            </button>

            {open && (
                <IntegrationDocsModal
                    open={open}
                    onClose={() => setOpen(false)}
                    initialPlatform={normalized}
                    platformUrl={platformUrl}
                    apiKey={apiKey}
                />
            )}
        </>
    );
}
