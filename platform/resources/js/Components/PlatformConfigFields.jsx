import { useId } from 'react';
import { IntegrationDocButton } from '@/Components/IntegrationDocsModal';
import PasswordInput from '@/Components/PasswordInput';
import { PlatformIcon, getPlatformMeta } from '@/Components/PlatformBadge';

const SHOPIFY_MODES = [
    {
        value: 'admin_api',
        title: 'Admin API + Portal',
        desc: 'Live health, plan & theme telemetry via Admin API token + audited Shopify Admin launch.',
    },
    {
        value: 'multipass',
        title: 'Shopify Plus Multipass SSO',
        desc: 'AES-128-CBC + HMAC-SHA256 signed Multipass tokens for Shopify Plus stores.',
    },
    {
        value: 'portal_only',
        title: 'Admin Portal Only',
        desc: 'HTTPS storefront reachability checks + audited Shopify Admin redirect.',
    },
];

const LARAVEL_MODES = [
    {
        value: 'connector',
        title: 'ShieldPass Laravel Connector (1-Click SSO)',
        desc: 'Full HMAC-SHA256 passwordless SSO, Composer package inventory, user sync & instant session revocation.',
    },
    {
        value: 'portal_only',
        title: 'Admin Portal Only',
        desc: 'HTTPS availability monitoring & audited direct admin portal redirect without installing a package.',
    },
];

const MAGENTO_MODES = [
    {
        value: 'connector',
        title: 'ShieldPass_Connect Module (1-Click SSO)',
        desc: 'Full HMAC-SHA256 Admin SSO, edition/module telemetry, admin user sync & instant session/OAuth revocation.',
    },
    {
        value: 'rest_api',
        title: 'Magento 2 REST API Token',
        desc: 'Live Store Views API verification via Integration Bearer Token + audited Magento Admin launch.',
    },
    {
        value: 'portal_only',
        title: 'Admin Portal Only',
        desc: 'HTTPS reachability check + audited Magento Admin URL redirect.',
    },
];

/**
 * Accessible, platform-adaptive integration configuration fields for Shopify, Laravel, and Magento / Adobe Commerce.
 * Uses semantic <fieldset>/<legend>, radio cards for 2-3 exclusive modes, and identifier input hints.
 */
export default function PlatformConfigFields({
    platformType,
    data,
    setData,
    errors = {},
    isEdit = false,
    hasSavedShopifyToken = false,
    hasSavedShopifyMultipass = false,
    hasSavedMagentoToken = false,
}) {
    const uid = useId();

    if (!['shopify', 'laravel', 'magento'].includes(platformType)) {
        return (
            <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-sky-200/80 bg-sky-50/40 px-3.5 py-2.5 text-xs text-sky-950">
                <span>Connect using <strong>ShieldPass Connect</strong> WordPress plugin after saving (or via 1-click API Key).</span>
                <IntegrationDocButton
                    platform="wordpress"
                    variant="link"
                    label="WordPress / WooCommerce Setup Guide"
                />
            </div>
        );
    }

    const meta = getPlatformMeta(platformType);

    if (platformType === 'shopify') {
        const mode = data.shopify_auth_mode || 'admin_api';

        return (
            <fieldset className="space-y-4 rounded-2xl border border-emerald-200/80 bg-emerald-50/40 p-4">
                <legend className="flex items-center gap-2 px-1 text-xs font-bold uppercase tracking-wider text-emerald-900">
                    <PlatformIcon platformType="shopify" className="h-4 w-4 text-emerald-700" />
                    <span>Shopify Store Integration</span>
                </legend>

                <div className="flex flex-wrap items-center justify-between gap-2">
                    <p className="text-xs font-semibold text-zinc-800">Connection Mode</p>
                    <IntegrationDocButton platform="shopify" variant="link" label="Shopify App & Setup Guide" />
                </div>
                <div className="space-y-2">
                    <div className="grid gap-2 sm:grid-cols-3">
                        {SHOPIFY_MODES.map((opt) => {
                            const selected = mode === opt.value;
                            const optId = `${uid}-shopify-mode-${opt.value}`;
                            return (
                                <label
                                    key={opt.value}
                                    htmlFor={optId}
                                    className={`flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition ${
                                        selected
                                            ? 'border-emerald-500 bg-white ring-1 ring-emerald-500/30'
                                            : 'border-zinc-200 bg-white/80 hover:border-zinc-300'
                                    }`}
                                >
                                    <input
                                        id={optId}
                                        type="radio"
                                        name={`shopify_auth_mode_${uid}`}
                                        value={opt.value}
                                        checked={selected}
                                        onChange={() => setData('shopify_auth_mode', opt.value)}
                                        className="mt-0.5 h-4 w-4 accent-emerald-600"
                                    />
                                    <span className="min-w-0">
                                        <span className="block text-xs font-semibold text-zinc-950">{opt.title}</span>
                                        <span className="mt-0.5 block text-[11px] leading-snug text-zinc-500">{opt.desc}</span>
                                    </span>
                                </label>
                            );
                        })}
                    </div>
                </div>

                <div className="grid gap-3.5 sm:grid-cols-2">
                    <div className="space-y-1">
                        <label htmlFor={`${uid}-shop-domain`} className="block text-xs font-semibold text-zinc-800">
                            MyShopify Domain
                        </label>
                        <input
                            id={`${uid}-shop-domain`}
                            name="shopify_shop_domain"
                            type="text"
                            autoCorrect="off"
                            autoCapitalize="none"
                            spellCheck={false}
                            placeholder="your-store.myshopify.com"
                            aria-describedby={`${uid}-shop-domain-help`}
                            value={data.shopify_shop_domain ?? ''}
                            onChange={(e) => setData('shopify_shop_domain', e.target.value)}
                            className="min-h-[42px] w-full rounded-xl border border-zinc-300 bg-white px-3 font-mono text-xs text-zinc-900"
                        />
                        <p id={`${uid}-shop-domain-help`} className="text-[11px] text-zinc-500">
                            Used for Shopify Admin REST API &amp; Admin URL derivation.
                        </p>
                        {errors.shopify_shop_domain && (
                            <p role="alert" className="text-xs text-rose-600">{errors.shopify_shop_domain}</p>
                        )}
                    </div>

                    <div className="space-y-1">
                        <label htmlFor={`${uid}-store-handle`} className="block text-xs font-semibold text-zinc-800">
                            Store Handle (Optional)
                        </label>
                        <input
                            id={`${uid}-store-handle`}
                            name="shopify_store_handle"
                            type="text"
                            autoCorrect="off"
                            autoCapitalize="none"
                            spellCheck={false}
                            placeholder="your-store"
                            aria-describedby={`${uid}-store-handle-help`}
                            value={data.shopify_store_handle ?? ''}
                            onChange={(e) => setData('shopify_store_handle', e.target.value)}
                            className="min-h-[42px] w-full rounded-xl border border-zinc-300 bg-white px-3 font-mono text-xs text-zinc-900"
                        />
                        <p id={`${uid}-store-handle-help`} className="text-[11px] text-zinc-500">
                            Builds <code className="font-mono">admin.shopify.com/store/&lt;handle&gt;</code>. Auto-detected if blank.
                        </p>
                    </div>

                    <div className="space-y-1">
                        <label htmlFor={`${uid}-api-ver`} className="block text-xs font-semibold text-zinc-800">
                            Shopify Admin API Version
                        </label>
                        <input
                            id={`${uid}-api-ver`}
                            name="shopify_api_version"
                            type="text"
                            autoCorrect="off"
                            autoCapitalize="none"
                            spellCheck={false}
                            placeholder="2025-01"
                            value={data.shopify_api_version ?? '2025-01'}
                            onChange={(e) => setData('shopify_api_version', e.target.value)}
                            className="min-h-[42px] w-full rounded-xl border border-zinc-300 bg-white px-3 font-mono text-xs text-zinc-900"
                        />
                    </div>

                    <div className="space-y-1">
                        <label htmlFor={`${uid}-collab-code`} className="block text-xs font-semibold text-zinc-800">
                            Collaborator Request Code (Optional)
                        </label>
                        <input
                            id={`${uid}-collab-code`}
                            name="shopify_collaborator_code"
                            type="text"
                            inputMode="numeric"
                            autoCorrect="off"
                            autoCapitalize="none"
                            spellCheck={false}
                            placeholder="e.g. 4821"
                            value={data.shopify_collaborator_code ?? ''}
                            onChange={(e) => setData('shopify_collaborator_code', e.target.value)}
                            className="min-h-[42px] w-full rounded-xl border border-zinc-300 bg-white px-3 font-mono text-xs text-zinc-900"
                        />
                    </div>
                </div>

                {mode !== 'portal_only' && (
                    <div className="space-y-1.5">
                        <div className="flex items-center justify-between gap-2">
                            <label htmlFor={`${uid}-shopify-token`} className="block text-xs font-semibold text-zinc-800">
                                Shopify Admin API Access Token (Encrypted at Rest)
                            </label>
                            {isEdit && hasSavedShopifyToken && (
                                <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-800">
                                    Token Saved
                                </span>
                            )}
                        </div>
                        <PasswordInput
                            id={`${uid}-shopify-token`}
                            name="shopify_admin_api_token"
                            autoComplete="new-password"
                            placeholder={isEdit && hasSavedShopifyToken ? 'Leave blank to keep saved shpat_... token' : 'shpat_...'}
                            value={data.shopify_admin_api_token ?? ''}
                            onChange={(e) => setData('shopify_admin_api_token', e.target.value)}
                            className="min-h-[42px] w-full rounded-xl border border-zinc-300 bg-white px-3 font-mono text-xs text-zinc-900"
                        />
                        {isEdit && hasSavedShopifyToken && (
                            <label className="mt-1 inline-flex items-center gap-2 text-xs text-zinc-600">
                                <input
                                    type="checkbox"
                                    checked={Boolean(data.clear_shopify_admin_api_token)}
                                    onChange={(e) => setData('clear_shopify_admin_api_token', e.target.checked)}
                                    className="h-3.5 w-3.5 accent-rose-600"
                                />
                                <span>Clear saved Shopify Admin API token</span>
                            </label>
                        )}
                    </div>
                )}

                {mode === 'multipass' && (
                    <div className="space-y-1.5">
                        <div className="flex items-center justify-between gap-2">
                            <label htmlFor={`${uid}-multipass-secret`} className="block text-xs font-semibold text-zinc-800">
                                Shopify Plus Multipass Secret (Encrypted at Rest)
                            </label>
                            {isEdit && hasSavedShopifyMultipass && (
                                <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-800">
                                    Secret Saved
                                </span>
                            )}
                        </div>
                        <PasswordInput
                            id={`${uid}-multipass-secret`}
                            name="shopify_multipass_secret"
                            autoComplete="new-password"
                            placeholder={isEdit && hasSavedShopifyMultipass ? 'Leave blank to keep saved secret' : 'Enter Shopify Plus Multipass secret'}
                            value={data.shopify_multipass_secret ?? ''}
                            onChange={(e) => setData('shopify_multipass_secret', e.target.value)}
                            className="min-h-[42px] w-full rounded-xl border border-zinc-300 bg-white px-3 font-mono text-xs text-zinc-900"
                        />
                        {isEdit && hasSavedShopifyMultipass && (
                            <label className="mt-1 inline-flex items-center gap-2 text-xs text-zinc-600">
                                <input
                                    type="checkbox"
                                    checked={Boolean(data.clear_shopify_multipass_secret)}
                                    onChange={(e) => setData('clear_shopify_multipass_secret', e.target.checked)}
                                    className="h-3.5 w-3.5 accent-rose-600"
                                />
                                <span>Clear saved Multipass secret</span>
                            </label>
                        )}
                    </div>
                )}
            </fieldset>
        );
    }

    if (platformType === 'laravel') {
        const mode = data.connector_mode || 'connector';

        return (
            <fieldset className="space-y-4 rounded-2xl border border-rose-200/80 bg-rose-50/40 p-4">
                <legend className="flex items-center gap-2 px-1 text-xs font-bold uppercase tracking-wider text-rose-900">
                    <PlatformIcon platformType="laravel" className="h-4 w-4 text-rose-600" />
                    <span>Laravel Application Integration</span>
                </legend>

                <div className="flex flex-wrap items-center justify-between gap-2">
                    <p className="text-xs font-semibold text-zinc-800">Connection Mode</p>
                    <IntegrationDocButton platform="laravel" variant="link" label="Laravel Setup Guide" />
                </div>
                <div className="space-y-2">
                    <div className="grid gap-2 sm:grid-cols-2">
                        {LARAVEL_MODES.map((opt) => {
                            const selected = mode === opt.value;
                            const optId = `${uid}-laravel-mode-${opt.value}`;
                            return (
                                <label
                                    key={opt.value}
                                    htmlFor={optId}
                                    className={`flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition ${
                                        selected
                                            ? 'border-rose-500 bg-white ring-1 ring-rose-500/30'
                                            : 'border-zinc-200 bg-white/80 hover:border-zinc-300'
                                    }`}
                                >
                                    <input
                                        id={optId}
                                        type="radio"
                                        name={`laravel_mode_${uid}`}
                                        value={opt.value}
                                        checked={selected}
                                        onChange={() => setData('connector_mode', opt.value)}
                                        className="mt-0.5 h-4 w-4 accent-rose-600"
                                    />
                                    <span className="min-w-0">
                                        <span className="block text-xs font-semibold text-zinc-950">{opt.title}</span>
                                        <span className="mt-0.5 block text-[11px] leading-snug text-zinc-500">{opt.desc}</span>
                                    </span>
                                </label>
                            );
                        })}
                    </div>
                </div>

                {mode === 'connector' && (
                    <div className="grid gap-3.5 sm:grid-cols-2">
                        <div className="space-y-1">
                            <label htmlFor={`${uid}-laravel-guard`} className="block text-xs font-semibold text-zinc-800">
                                Auth Guard
                            </label>
                            <input
                                id={`${uid}-laravel-guard`}
                                name="laravel_auth_guard"
                                type="text"
                                autoCorrect="off"
                                autoCapitalize="none"
                                spellCheck={false}
                                placeholder="web"
                                value={data.laravel_auth_guard ?? 'web'}
                                onChange={(e) => setData('laravel_auth_guard', e.target.value)}
                                className="min-h-[42px] w-full rounded-xl border border-zinc-300 bg-white px-3 font-mono text-xs text-zinc-900"
                            />
                            <p className="text-[11px] text-zinc-500">e.g. <code className="font-mono">web</code>, <code className="font-mono">admin</code>, or Filament guard.</p>
                        </div>

                        <div className="space-y-1">
                            <label htmlFor={`${uid}-laravel-model`} className="block text-xs font-semibold text-zinc-800">
                                User Model Class
                            </label>
                            <input
                                id={`${uid}-laravel-model`}
                                name="laravel_user_model"
                                type="text"
                                autoCorrect="off"
                                autoCapitalize="none"
                                spellCheck={false}
                                placeholder="App\Models\User"
                                value={data.laravel_user_model ?? 'App\\Models\\User'}
                                onChange={(e) => setData('laravel_user_model', e.target.value)}
                                className="min-h-[42px] w-full rounded-xl border border-zinc-300 bg-white px-3 font-mono text-xs text-zinc-900"
                            />
                        </div>
                    </div>
                )}

                <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-rose-200/70 bg-white/80 px-3 py-2 text-[11px] text-zinc-600">
                    <span>
                        Quick connect: install <code className="font-mono text-rose-700">shieldpass/laravel-connect</code> and run{' '}
                        <code className="font-mono text-zinc-900">php artisan shieldpass:connect &quot;sp_api_...&quot;</code>.
                    </span>
                    <IntegrationDocButton platform="laravel" variant="link" label="Laravel Setup Guide" />
                </div>
            </fieldset>
        );
    }

    // Magento / Adobe Commerce
    const mode = data.connector_mode || 'connector';

    return (
        <fieldset className="space-y-4 rounded-2xl border border-orange-200/80 bg-orange-50/40 p-4">
            <legend className="flex items-center gap-2 px-1 text-xs font-bold uppercase tracking-wider text-orange-900">
                <PlatformIcon platformType="magento" className="h-4 w-4 text-orange-600" />
                <span>{meta.label} Integration</span>
            </legend>

            <div className="space-y-2">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <p className="text-xs font-semibold text-zinc-800">Connection Mode</p>
                    <IntegrationDocButton platform="magento" variant="link" label="Magento Setup Guide" />
                </div>
                <div className="grid gap-2 sm:grid-cols-3">
                    {MAGENTO_MODES.map((opt) => {
                        const selected = mode === opt.value;
                        const optId = `${uid}-magento-mode-${opt.value}`;
                        return (
                            <label
                                key={opt.value}
                                htmlFor={optId}
                                className={`flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition ${
                                    selected
                                        ? 'border-orange-500 bg-white ring-1 ring-orange-500/30'
                                        : 'border-zinc-200 bg-white/80 hover:border-zinc-300'
                                }`}
                            >
                                <input
                                    id={optId}
                                    type="radio"
                                    name={`magento_mode_${uid}`}
                                    value={opt.value}
                                    checked={selected}
                                    onChange={() => setData('connector_mode', opt.value)}
                                    className="mt-0.5 h-4 w-4 accent-orange-600"
                                />
                                <span className="min-w-0">
                                    <span className="block text-xs font-semibold text-zinc-950">{opt.title}</span>
                                    <span className="mt-0.5 block text-[11px] leading-snug text-zinc-500">{opt.desc}</span>
                                </span>
                            </label>
                        );
                    })}
                </div>
            </div>

            <div className="grid gap-3.5 sm:grid-cols-2">
                <div className="space-y-1">
                    <label htmlFor={`${uid}-magento-frontname`} className="block text-xs font-semibold text-zinc-800">
                        Admin Frontname (Backend Path)
                    </label>
                    <input
                        id={`${uid}-magento-frontname`}
                        name="magento_admin_frontname"
                        type="text"
                        autoCorrect="off"
                        autoCapitalize="none"
                        spellCheck={false}
                        placeholder="admin"
                        value={data.magento_admin_frontname ?? 'admin'}
                        onChange={(e) => setData('magento_admin_frontname', e.target.value)}
                        className="min-h-[42px] w-full rounded-xl border border-zinc-300 bg-white px-3 font-mono text-xs text-zinc-900"
                    />
                    <p className="text-[11px] text-zinc-500">Custom Magento backend path from <code className="font-mono">app/etc/env.php</code> (without leading slash).</p>
                </div>

                <div className="space-y-1">
                    <label htmlFor={`${uid}-magento-edition`} className="block text-xs font-semibold text-zinc-800">
                        Edition
                    </label>
                    <select
                        id={`${uid}-magento-edition`}
                        name="magento_edition"
                        value={data.magento_edition ?? 'Magento Open Source'}
                        onChange={(e) => setData('magento_edition', e.target.value)}
                        className="min-h-[42px] w-full rounded-xl border border-zinc-300 bg-white px-3 text-xs text-zinc-900"
                    >
                        <option value="Magento Open Source">Magento Open Source</option>
                        <option value="Adobe Commerce">Adobe Commerce (Enterprise)</option>
                        <option value="Adobe Commerce Cloud">Adobe Commerce Cloud</option>
                    </select>
                </div>
            </div>

            {mode === 'rest_api' && (
                <div className="space-y-1.5">
                    <div className="flex items-center justify-between gap-2">
                        <label htmlFor={`${uid}-magento-token`} className="block text-xs font-semibold text-zinc-800">
                            Magento 2 Integration Bearer Token (Encrypted at Rest)
                        </label>
                        {isEdit && hasSavedMagentoToken && (
                            <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-800">
                                Token Saved
                            </span>
                        )}
                    </div>
                    <PasswordInput
                        id={`${uid}-magento-token`}
                        name="magento_rest_api_token"
                        autoComplete="new-password"
                        placeholder={isEdit && hasSavedMagentoToken ? 'Leave blank to keep saved Bearer token' : 'Paste Magento Integration Access Token'}
                        value={data.magento_rest_api_token ?? ''}
                        onChange={(e) => setData('magento_rest_api_token', e.target.value)}
                        className="min-h-[42px] w-full rounded-xl border border-zinc-300 bg-white px-3 font-mono text-xs text-zinc-900"
                    />
                    {isEdit && hasSavedMagentoToken && (
                        <label className="mt-1 inline-flex items-center gap-2 text-xs text-zinc-600">
                            <input
                                type="checkbox"
                                checked={Boolean(data.clear_magento_rest_api_token)}
                                onChange={(e) => setData('clear_magento_rest_api_token', e.target.checked)}
                                className="h-3.5 w-3.5 accent-rose-600"
                            />
                            <span>Clear saved Magento Integration token</span>
                        </label>
                    )}
                </div>
            )}

            <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-orange-200/70 bg-white/80 px-3 py-2 text-[11px] text-zinc-600">
                <span>
                    Quick connect: install <code className="font-mono text-orange-700">ShieldPass_Connect</code> and run{' '}
                    <code className="font-mono text-zinc-900">bin/magento shieldpass:connect &quot;sp_api_...&quot;</code>.
                </span>
                <IntegrationDocButton platform="magento" variant="link" label="Magento Setup Guide" />
            </div>
        </fieldset>
    );
}
