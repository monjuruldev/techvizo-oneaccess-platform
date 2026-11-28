import { useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowUpRight,
    Building2,
    Calendar,
    Check,
    Clock,
    Copy,
    Eye,
    GitBranch,
    Globe,
    Image as ImageIcon,
    KeyRound,
    Mail,
    RefreshCw,
    RotateCcw,
    Save,
    Server,
    ShieldCheck,
    SlidersHorizontal,
    Smartphone,
    Trash2,
    Upload,
    Wrench,
} from 'lucide-react';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import BrandLogo from '@/Components/BrandLogo';
import ModalDialog from '@/Components/ModalDialog';
import PasswordInput from '@/Components/PasswordInput';
import SettingsTabsLayout from '@/Components/SettingsTabsLayout';
import ToggleSwitch from '@/Components/ToggleSwitch';
import WpSecurityPolicyCard from '@/Components/WpSecurityPolicyCard';

const LOG_CLEAR_PRESETS = [
    { days: 15, label: '15 days' },
    { days: 30, label: '30 days' },
    { days: 90, label: '3 months' },
    { days: 180, label: '6 months' },
];

function formatDaysLabel(days) {
    const d = Number(days) || 90;
    if (d === 90) return '3 months (90 days)';
    if (d === 180) return '6 months (180 days)';
    if (d === 365) return '1 year (365 days)';
    return d === 1 ? '1 day' : `${d} days`;
}

export default function SystemSettingsIndex({ settings, wpRoles = {}, github, githubStatus, diagnostics, maintenance = {}, timezones = [] }) {
    const { branding = {}, errors: pageErrors = {} } = usePage().props;
    const [activeTab, setActiveTab] = useState('general');
    const [showWebhookModal, setShowWebhookModal] = useState(false);
    const [copiedWebhook, setCopiedWebhook] = useState(false);
    const [copiedBypass, setCopiedBypass] = useState(false);
    const [uploadingSlot, setUploadingSlot] = useState(null);

    const initialRetentionDays = Number(settings?.audit_retention_days ?? 90);
    const [customLogRetention, setCustomLogRetention] = useState(
        !LOG_CLEAR_PRESETS.some((p) => p.days === initialRetentionDays)
    );

    const policyForm = useForm({
        platform_name: settings?.platform_name || 'ShieldPass',
        organisation_name: settings?.organisation_name || 'ShieldPass',
        brand_tagline: settings?.brand_tagline || 'Zero-Password SSO Control Plane',
        use_text_logo: Boolean(settings?.use_text_logo ?? false),
        audit_retention_days: initialRetentionDays,
        audit_auto_clear_enabled: Boolean(settings?.audit_auto_clear_enabled ?? false),
        two_factor_server_enabled: Boolean(settings?.two_factor_server_enabled ?? true),
        allow_2fa_app: Boolean(settings?.allow_2fa_app ?? true),
        allow_2fa_email: Boolean(settings?.allow_2fa_email ?? true),
        enforce_2fa_admins: Boolean(settings?.enforce_2fa_admins ?? true),
        enforce_2fa_all: Boolean(settings?.enforce_2fa_all ?? false),
        wp_password_rotation_enabled: Boolean(settings?.wp_password_rotation_enabled ?? false),
        wp_password_rotation_roles: Array.isArray(settings?.wp_password_rotation_roles)
            ? settings.wp_password_rotation_roles
            : ['administrator', 'editor', 'author', 'contributor'],
        wp_password_rotation_interval_minutes: settings?.wp_password_rotation_interval_minutes ?? 60,
        wp_session_destroy_after_login: Boolean(settings?.wp_session_destroy_after_login ?? false),
        wp_session_ttl_minutes: settings?.wp_session_ttl_minutes ?? 60,
        wp_block_login_page: Boolean(settings?.wp_block_login_page ?? false),
        wp_block_login_title: settings?.wp_block_login_title || '',
        wp_block_login_message: settings?.wp_block_login_message || '',
        wp_block_login_platform_url: settings?.wp_block_login_platform_url || '',
        wp_block_user_management: Boolean(settings?.wp_block_user_management ?? true),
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

    const maintForm = useForm({
        maintenance_mode: maintenance?.mode || 'off',
        maintenance_timezone: maintenance?.timezone || 'UTC',
        maintenance_specific_date: maintenance?.specific_date || '',
        maintenance_specific_start_time: maintenance?.specific_start_time || '00:00',
        maintenance_specific_end_time: maintenance?.specific_end_time || '23:59',
        maintenance_range_start: maintenance?.range_start || '',
        maintenance_range_end: maintenance?.range_end || '',
        maintenance_manual_until: maintenance?.manual_until || '',
        maintenance_title: maintenance?.title || 'Scheduled Platform Maintenance',
        maintenance_message: maintenance?.message || '',
        maintenance_allow_super_admin: Boolean(maintenance?.allow_super_admin ?? true),
        maintenance_show_countdown: Boolean(maintenance?.show_countdown ?? true),
    });

    const saveMaintenance = (e) => {
        if (e && typeof e.preventDefault === 'function') {
            e.preventDefault();
        }
        maintForm.put('/settings/maintenance', { preserveScroll: true });
    };

    const copyBypassUrl = async () => {
        if (!maintenance?.bypass_url) return;
        try {
            await navigator.clipboard.writeText(maintenance.bypass_url);
            setCopiedBypass(true);
            setTimeout(() => setCopiedBypass(false), 1800);
        } catch {
            // Clipboard API restricted outside secure contexts
        }
    };

    const applyBrowserTimezone = () => {
        try {
            const tz = Intl.DateTimeFormat().resolvedOptions().timeZone;
            if (tz && (timezones.length === 0 || timezones.includes(tz))) {
                maintForm.setData('maintenance_timezone', tz);
            }
        } catch {
            // Ignore when browser timezone unavailable
        }
    };

    const savePolicySettings = (e) => {
        if (e && typeof e.preventDefault === 'function') {
            e.preventDefault();
        }
        policyForm.put('/settings', { preserveScroll: true });
    };

    const handleBrandAssetUpload = (slot, file) => {
        if (!file) return;
        setUploadingSlot(slot);
        router.post(
            '/settings/brand-asset',
            { slot, file },
            {
                forceFormData: true,
                preserveScroll: true,
                onFinish: () => setUploadingSlot(null),
            }
        );
    };

    const handleResetBrandAsset = (slot) => {
        setUploadingSlot(slot);
        router.delete(`/settings/brand-asset/${slot}`, {
            preserveScroll: true,
            onFinish: () => setUploadingSlot(null),
        });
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

    const showPolicySaveAction = activeTab === 'general' || activeTab === 'security' || activeTab === 'wordpress';

    const tabs = [
        {
            id: 'general',
            label: 'General & Retention',
            description: 'Platform branding & logs',
            icon: Building2,
        },
        {
            id: 'security',
            label: 'Two-Factor Auth (2FA)',
            description: 'Server 2FA methods & rules',
            icon: ShieldCheck,
        },
        {
            id: 'wordpress',
            label: 'WordPress Shield',
            description: 'WP user lock, rotation & login block',
            icon: Globe,
            badge: policyForm.data.wp_block_login_page || policyForm.data.wp_block_user_management ? 'Shield On' : null,
        },
        {
            id: 'github',
            label: 'GitHub Updater',
            description: 'Repo & webhook deploys',
            icon: GitBranch,
            badge: githubStatus?.update_available ? 'Update' : null,
        },
        {
            id: 'diagnostics',
            label: 'Runtime & Maintenance',
            description: 'Maintenance window, status & pruning',
            icon: Server,
            badge: maintenance?.is_active ? 'Maint. On' : maintenance?.is_scheduled ? 'Scheduled' : null,
        },
    ];

    return (
        <AppLayout
            title="System Settings"
            subtitle="Configure server-wide policies, two-factor authentication, WordPress security shield, and GitHub updates."
            actions={
                showPolicySaveAction ? (
                    <button
                        type="button"
                        onClick={savePolicySettings}
                        disabled={policyForm.processing}
                        className="inline-flex min-h-[38px] items-center gap-1.5 whitespace-nowrap rounded-xl bg-zinc-950 px-3.5 text-xs font-semibold text-white shadow-xs transition hover:bg-zinc-800 disabled:opacity-60"
                    >
                        <Save className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>{policyForm.processing ? 'Saving…' : 'Save Settings'}</span>
                    </button>
                ) : null
            }
        >
            <Head title="System Settings" />

            <SettingsTabsLayout
                tabs={tabs}
                activeTab={activeTab}
                onChangeTab={setActiveTab}
                sidebarFooter={
                    <Link
                        href="/email-settings"
                        className="flex items-center justify-between gap-2 rounded-xl bg-zinc-50 px-3 py-2.5 text-xs font-semibold text-zinc-700 transition hover:bg-zinc-100 hover:text-zinc-950"
                    >
                        <span className="flex items-center gap-2">
                            <Mail className="h-4 w-4 text-zinc-500" aria-hidden="true" />
                            <span>Email &amp; Templates</span>
                        </span>
                        <ArrowUpRight className="h-3.5 w-3.5 text-zinc-400" aria-hidden="true" />
                    </Link>
                }
            >
                {/* TAB 1: GENERAL & AUDIT RETENTION */}
                {activeTab === 'general' && (
                    <div className="space-y-6">
                    <form onSubmit={savePolicySettings} className="space-y-6">
                        <section className="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white">
                            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 px-6 py-4">
                                <div className="flex items-center gap-3">
                                    <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-zinc-950 text-white">
                                        <Building2 className="h-4.5 w-4.5" aria-hidden="true" />
                                    </span>
                                    <div>
                                        <h2 className="text-sm font-semibold text-zinc-950">Organisation &amp; Retention</h2>
                                        <p className="text-xs text-zinc-500">
                                            Platform identity, authenticator TOTP issuer label, and audit log retention window. Changes apply globally across all pages, emails, and SSO screens.
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div className="p-6 space-y-5">
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="space-y-1.5">
                                        <label htmlFor="s-plat" className="block text-xs font-semibold text-zinc-700">
                                            Platform Name
                                        </label>
                                        <input
                                            id="s-plat"
                                            type="text"
                                            required
                                            value={policyForm.data.platform_name}
                                            onChange={(e) => policyForm.setData('platform_name', e.target.value)}
                                            className="min-h-[40px] w-full rounded-xl border border-zinc-300 px-3 text-sm focus:border-zinc-900 focus:outline-none"
                                        />
                                        {policyForm.errors.platform_name && (
                                            <p role="alert" className="text-xs text-rose-600">{policyForm.errors.platform_name}</p>
                                        )}
                                    </div>

                                    <div className="space-y-1.5">
                                        <label htmlFor="s-org" className="block text-xs font-semibold text-zinc-700">
                                            Organisation Name
                                        </label>
                                        <input
                                            id="s-org"
                                            type="text"
                                            required
                                            value={policyForm.data.organisation_name}
                                            onChange={(e) => policyForm.setData('organisation_name', e.target.value)}
                                            className="min-h-[40px] w-full rounded-xl border border-zinc-300 px-3 text-sm focus:border-zinc-900 focus:outline-none"
                                        />
                                        {policyForm.errors.organisation_name && (
                                            <p role="alert" className="text-xs text-rose-600">{policyForm.errors.organisation_name}</p>
                                        )}
                                    </div>

                                    <div className="space-y-1.5 sm:col-span-2">
                                        <label htmlFor="s-tagline" className="block text-xs font-semibold text-zinc-700">
                                            Brand Tagline / Subtitle <span className="font-normal text-zinc-400">(shown on Sign In, Registration &amp; Sidebar)</span>
                                        </label>
                                        <input
                                            id="s-tagline"
                                            type="text"
                                            maxLength={140}
                                            value={policyForm.data.brand_tagline}
                                            onChange={(e) => policyForm.setData('brand_tagline', e.target.value)}
                                            placeholder="Zero-Password SSO Control Plane"
                                            className="min-h-[40px] w-full rounded-xl border border-zinc-300 px-3 text-sm focus:border-zinc-900 focus:outline-none"
                                        />
                                        {policyForm.errors.brand_tagline && (
                                            <p role="alert" className="text-xs text-rose-600">{policyForm.errors.brand_tagline}</p>
                                        )}
                                    </div>

                                    <div className="space-y-3 rounded-xl border border-zinc-200/80 bg-zinc-50/70 p-4 sm:col-span-2">
                                        <ToggleSwitch
                                            id="toggle-auto-clear-logs"
                                            checked={Boolean(policyForm.data.audit_auto_clear_enabled)}
                                            onChange={(next) => policyForm.setData('audit_auto_clear_enabled', next)}
                                            label="Auto-Clear Old Activity Logs"
                                            description="Automatically delete activity log entries older than the selected interval via scheduled maintenance."
                                            badge={
                                                <span className="rounded bg-zinc-900 px-1.5 py-0.5 text-[10px] font-semibold text-white">
                                                    {policyForm.data.audit_auto_clear_enabled
                                                        ? `Active • ${formatDaysLabel(policyForm.data.audit_retention_days)}`
                                                        : 'Manual Only'}
                                                </span>
                                            }
                                        />

                                        <div className="space-y-2 border-t border-zinc-200/70 pt-3">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <span className="text-xs font-semibold text-zinc-800">
                                                    Clear Logs Older Than
                                                </span>
                                                <span className="rounded-md bg-white px-2 py-0.5 font-mono text-[11px] font-semibold text-zinc-700 ring-1 ring-zinc-200">
                                                    {formatDaysLabel(policyForm.data.audit_retention_days)}
                                                </span>
                                            </div>

                                            <div className="flex flex-wrap items-center gap-1.5">
                                                {LOG_CLEAR_PRESETS.map((preset) => {
                                                    const active =
                                                        !customLogRetention &&
                                                        Number(policyForm.data.audit_retention_days) === preset.days;
                                                    return (
                                                        <button
                                                            key={preset.days}
                                                            type="button"
                                                            aria-pressed={active}
                                                            onClick={() => {
                                                                setCustomLogRetention(false);
                                                                policyForm.setData('audit_retention_days', preset.days);
                                                            }}
                                                            className={`min-h-[32px] rounded-lg border px-3 text-xs font-semibold transition ${
                                                                active
                                                                    ? 'border-zinc-950 bg-zinc-950 text-white'
                                                                    : 'border-zinc-200 bg-white text-zinc-700 hover:border-zinc-300 hover:bg-zinc-50'
                                                            }`}
                                                        >
                                                            {preset.label}
                                                        </button>
                                                    );
                                                })}
                                                <button
                                                    type="button"
                                                    aria-pressed={customLogRetention}
                                                    onClick={() => setCustomLogRetention(true)}
                                                    className={`inline-flex min-h-[32px] items-center gap-1 rounded-lg border px-3 text-xs font-semibold transition ${
                                                        customLogRetention
                                                            ? 'border-zinc-950 bg-zinc-950 text-white'
                                                            : 'border-zinc-200 bg-white text-zinc-700 hover:border-zinc-300 hover:bg-zinc-50'
                                                    }`}
                                                >
                                                    <SlidersHorizontal className="h-3 w-3" aria-hidden="true" />
                                                    <span>Custom</span>
                                                </button>
                                            </div>

                                            {customLogRetention && (
                                                <div className="flex flex-wrap items-center gap-2 rounded-lg border border-zinc-200 bg-white p-2.5">
                                                    <label htmlFor="s-ret" className="text-xs font-semibold text-zinc-700">
                                                        Custom age:
                                                    </label>
                                                    <input
                                                        id="s-ret"
                                                        type="number"
                                                        min={1}
                                                        max={3650}
                                                        required
                                                        value={policyForm.data.audit_retention_days}
                                                        onChange={(e) =>
                                                            policyForm.setData('audit_retention_days', Math.max(1, Number(e.target.value) || 1))
                                                        }
                                                        className="min-h-[34px] w-28 rounded-lg border border-zinc-300 px-2.5 text-xs font-medium tabular-nums focus:border-zinc-900 focus:outline-none"
                                                    />
                                                    <span className="text-xs text-zinc-500">days (1 – 3650)</span>
                                                </div>
                                            )}

                                            {policyForm.errors.audit_retention_days && (
                                                <p role="alert" className="text-xs text-rose-600">
                                                    {policyForm.errors.audit_retention_days}
                                                </p>
                                            )}

                                            <div className="flex flex-wrap items-center justify-between gap-2 pt-1 text-[11px] text-zinc-500">
                                                <span>
                                                    {settings?.audit_last_auto_cleared_at
                                                        ? `Last cleared: ${formatDateTime(settings.audit_last_auto_cleared_at)}`
                                                        : 'No log cleanup has run yet.'}
                                                </span>
                                                <button
                                                    type="button"
                                                    onClick={() => router.post('/settings/prune-logs')}
                                                    className="inline-flex items-center gap-1 rounded-lg border border-rose-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-rose-700 hover:bg-rose-50"
                                                >
                                                    <Trash2 className="h-3 w-3" aria-hidden="true" />
                                                    <span>Clear Expired Logs Now</span>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-zinc-200/80 bg-zinc-50/70 px-4 py-3 text-xs text-zinc-600">
                                    <div className="flex items-center gap-2.5">
                                        <Mail className="h-4 w-4 shrink-0 text-zinc-500" aria-hidden="true" />
                                        <span>
                                            Outbound SMTP transport, Reply-To, Security Support Email, and all notification templates are managed in{' '}
                                            <strong className="text-zinc-900">Email &amp; Templates</strong>.
                                        </span>
                                    </div>
                                    <Link
                                        href="/email-settings"
                                        className="inline-flex items-center gap-1 rounded-lg border border-zinc-300 bg-white px-3 py-1.5 text-xs font-semibold text-zinc-800 hover:bg-zinc-100"
                                    >
                                        <span>Open Email Settings</span>
                                        <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
                                    </Link>
                                </div>

                                <div className="flex justify-end border-t border-zinc-100 pt-4">
                                    <button
                                        type="submit"
                                        disabled={policyForm.processing}
                                        className="inline-flex min-h-[38px] items-center gap-2 rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800 disabled:opacity-60"
                                    >
                                        <Save className="h-3.5 w-3.5" aria-hidden="true" />
                                        <span>{policyForm.processing ? 'Saving…' : 'Save General Settings'}</span>
                                    </button>
                                </div>
                            </div>
                        </section>
                    </form>

                    {/* White-Label Logo & Icon Uploader (cPanel-safe storage, updates everywhere globally) */}
                    <section className="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white">
                        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 px-6 py-4">
                            <div className="flex items-center gap-3">
                                <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-zinc-950 text-white">
                                    <ImageIcon className="h-4.5 w-4.5" aria-hidden="true" />
                                </span>
                                <div>
                                    <h2 className="text-sm font-semibold text-zinc-950">Platform &amp; Organisation Logos &amp; Icon</h2>
                                    <p className="text-xs text-zinc-500">
                                        Upload custom PNG, SVG, JPG, WebP, or ICO files (max 2 MB). Replaces default logos globally across Navigation, Sign In, Registration, Emails, SSO pages, and Browser Favicon.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div className="p-6 space-y-5">
                            <div className="rounded-xl border border-zinc-200/90 bg-zinc-50/70 p-4 space-y-3.5">
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <div>
                                        <p className="text-xs font-bold text-zinc-950">Use Styled Text Logo (Icon + Brand Name + Tagline)</p>
                                        <p className="mt-0.5 text-[11px] text-zinc-500">
                                            When turned ON, full graphic logos are switched to your Square Icon alongside styled two-tone Platform Name &amp; Tagline text globally. Turn OFF to show full logos.
                                        </p>
                                    </div>
                                    <ToggleSwitch
                                        id="s-use-text-logo"
                                        label="Use Styled Text Logo"
                                        checked={Boolean(policyForm.data.use_text_logo)}
                                        onChange={(next) => {
                                            policyForm.setData('use_text_logo', next);
                                            router.put(
                                                '/settings',
                                                {
                                                    ...policyForm.data,
                                                    use_text_logo: next,
                                                },
                                                { preserveScroll: true }
                                            );
                                        }}
                                    />
                                </div>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <div className="flex items-center justify-between gap-3 rounded-xl border border-zinc-200 bg-white px-4 py-3">
                                        <BrandLogo
                                            name={policyForm.data.platform_name}
                                            subtitle={policyForm.data.brand_tagline}
                                            size="md"
                                            forceTextLogo={Boolean(policyForm.data.use_text_logo)}
                                        />
                                        <span className="shrink-0 rounded-full bg-zinc-100 px-2 py-0.5 text-[10px] font-semibold text-zinc-500">
                                            Light Preview
                                        </span>
                                    </div>
                                    <div className="flex items-center justify-between gap-3 rounded-xl border border-zinc-800 bg-zinc-950 px-4 py-3">
                                        <BrandLogo
                                            name={policyForm.data.platform_name}
                                            subtitle={policyForm.data.brand_tagline}
                                            size="md"
                                            dark
                                            forceTextLogo={Boolean(policyForm.data.use_text_logo)}
                                        />
                                        <span className="shrink-0 rounded-full bg-zinc-800 px-2 py-0.5 text-[10px] font-semibold text-zinc-300">
                                            Dark Preview
                                        </span>
                                    </div>
                                </div>
                            </div>

                            {pageErrors?.file && (
                                <div role="alert" className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-xs font-medium text-rose-800">
                                    {pageErrors.file}
                                </div>
                            )}

                            <div className="grid gap-4 md:grid-cols-3">
                                {[
                                    {
                                        slot: 'logo_light',
                                        title: 'Logo (Light Backgrounds)',
                                        desc: 'Used in sidebar header, Sign In, Register, Landing navbar, and light emails.',
                                        previewUrl: branding?.logo_light_url || '/brand/shieldpass-logo-light.svg',
                                        hasCustom: Boolean(branding?.has_custom_logo_light),
                                        darkBg: false,
                                        accept: '.png,.jpg,.jpeg,.webp,.svg',
                                    },
                                    {
                                        slot: 'logo_dark',
                                        title: 'Logo (Dark Backgrounds)',
                                        desc: 'Used in dark auth panels, footer, SSO handoff cards, and dark email headers.',
                                        previewUrl: branding?.raw_logo_dark_url || '/brand/shieldpass-logo-dark.svg',
                                        hasCustom: Boolean(branding?.has_custom_logo_dark),
                                        darkBg: true,
                                        accept: '.png,.jpg,.jpeg,.webp,.svg',
                                    },
                                    {
                                        slot: 'icon',
                                        title: 'Square Icon & Favicon',
                                        desc: 'Used in collapsed sidebar, compact badges, browser tab favicon, and Apple touch icon.',
                                        previewUrl: branding?.icon_url || '/brand/shieldpass-icon.svg',
                                        hasCustom: Boolean(branding?.has_custom_icon),
                                        darkBg: false,
                                        isIcon: true,
                                        accept: '.png,.jpg,.jpeg,.webp,.svg,.ico',
                                    },
                                ].map((item) => (
                                    <div
                                        key={item.slot}
                                        className="flex flex-col justify-between gap-3 rounded-xl border border-zinc-200/90 bg-zinc-50/50 p-4"
                                    >
                                        <div className="space-y-2.5">
                                            <div className="flex items-center justify-between gap-2">
                                                <h3 className="text-xs font-bold text-zinc-950">{item.title}</h3>
                                                <span
                                                    className={`rounded-full px-2 py-0.5 text-[10px] font-semibold ${
                                                        item.hasCustom
                                                            ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200'
                                                            : 'bg-zinc-200/70 text-zinc-600'
                                                    }`}
                                                >
                                                    {item.hasCustom ? 'Custom' : 'Default'}
                                                </span>
                                            </div>

                                            <div
                                                className={`flex h-20 items-center justify-center rounded-xl border p-3 ${
                                                    item.darkBg
                                                        ? 'border-zinc-800 bg-zinc-950'
                                                        : 'border-zinc-200 bg-white'
                                                }`}
                                            >
                                                <img
                                                    src={item.previewUrl}
                                                    alt={item.title}
                                                    className={item.isIcon ? 'h-11 w-11 rounded-xl object-contain' : 'max-h-11 w-auto max-w-full object-contain'}
                                                />
                                            </div>

                                            <p className="text-[11px] leading-relaxed text-zinc-500">{item.desc}</p>
                                        </div>

                                        <div className="flex flex-wrap items-center gap-2 pt-1">
                                            <label className="inline-flex min-h-[32px] flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-zinc-950 px-3 text-[11px] font-semibold text-white transition hover:bg-zinc-800">
                                                <Upload className="h-3 w-3" aria-hidden="true" />
                                                <span>{uploadingSlot === item.slot ? 'Uploading…' : item.hasCustom ? 'Replace' : 'Upload'}</span>
                                                <input
                                                    type="file"
                                                    accept={item.accept}
                                                    disabled={uploadingSlot !== null}
                                                    className="sr-only"
                                                    onChange={(e) => {
                                                        const f = e.target.files?.[0];
                                                        if (f) handleBrandAssetUpload(item.slot, f);
                                                        e.target.value = '';
                                                    }}
                                                />
                                            </label>

                                            {item.hasCustom && (
                                                <button
                                                    type="button"
                                                    disabled={uploadingSlot !== null}
                                                    onClick={() => handleResetBrandAsset(item.slot)}
                                                    className="inline-flex min-h-[32px] items-center gap-1 rounded-lg border border-zinc-300 bg-white px-2.5 text-[11px] font-semibold text-zinc-700 hover:bg-zinc-100 disabled:opacity-50"
                                                >
                                                    <RotateCcw className="h-3 w-3" aria-hidden="true" />
                                                    <span>Reset</span>
                                                </button>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </section>
                    </div>
                )}

                {/* TAB 2: TWO-FACTOR AUTHENTICATION & USER GOVERNANCE */}
                {activeTab === 'security' && (
                    <form onSubmit={savePolicySettings} className="space-y-6">
                        <section className="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white">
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

                                <div className="py-4 space-y-3">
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
                                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-violet-100 bg-violet-50/50 px-3.5 py-2.5 text-xs text-violet-900">
                                        <span>Configure SMTP transport and edit the OTP email template in Email &amp; Templates.</span>
                                        <Link
                                            href="/email-settings"
                                            className="inline-flex items-center gap-1 font-semibold text-violet-800 hover:underline"
                                        >
                                            <span>Email &amp; Templates</span>
                                            <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
                                        </Link>
                                    </div>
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

                            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-100 bg-zinc-50/50 px-6 py-3.5">
                                <button
                                    type="button"
                                    onClick={() => setActiveTab('wordpress')}
                                    className="inline-flex items-center gap-1.5 text-xs font-semibold text-sky-700 hover:underline"
                                >
                                    <Globe className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>Manage WordPress User Lock &amp; Shield Policy &rarr;</span>
                                </button>
                                <button
                                    type="submit"
                                    disabled={policyForm.processing}
                                    className="inline-flex min-h-[38px] items-center gap-2 rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800 disabled:opacity-60"
                                >
                                    <Save className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>{policyForm.processing ? 'Saving…' : 'Save 2FA Policies'}</span>
                                </button>
                            </div>
                        </section>
                    </form>
                )}

                {/* TAB 3: GLOBAL WORDPRESS SECURITY SHIELD */}
                {activeTab === 'wordpress' && (
                    <form onSubmit={savePolicySettings} className="space-y-6">
                        <WpSecurityPolicyCard
                            idPrefix="global-wp-sec"
                            title="Global WordPress Security Shield (Passwords, Sessions &amp; wp-login.php Block)"
                            subtitle="Default server-wide security policy for connected WordPress sites. Individual companies can override these rules in Company Settings."
                            data={policyForm.data}
                            setData={policyForm.setData}
                            errors={policyForm.errors}
                            wpRoles={wpRoles}
                        />
                        <div className="flex justify-end">
                            <button
                                type="submit"
                                disabled={policyForm.processing}
                                className="inline-flex min-h-[40px] items-center gap-2 rounded-xl bg-zinc-950 px-5 text-xs font-semibold text-white hover:bg-zinc-800 disabled:opacity-60"
                            >
                                <Save className="h-4 w-4" aria-hidden="true" />
                                <span>{policyForm.processing ? 'Saving…' : 'Save WordPress Security Policy'}</span>
                            </button>
                        </div>
                    </form>
                )}

                {/* TAB 4: GITHUB SELF-UPDATER */}
                {activeTab === 'github' && (
                    <section className="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white">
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
                                        <span>A platform update is running.</span>
                                    </div>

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
                                        placeholder="owner/shieldpass-platform"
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
                )}

                {/* TAB 5: RUNTIME DIAGNOSTICS & MAINTENANCE */}
                {activeTab === 'diagnostics' && (
                    <div className="space-y-6">
                        {/* Maintenance Mode Scheduler & Countdown Control */}
                        <section className="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white">
                            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 px-6 py-4">
                                <div className="flex items-center gap-3">
                                    <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-amber-500 text-white">
                                        <Wrench className="h-4.5 w-4.5" aria-hidden="true" />
                                    </span>
                                    <div>
                                        <div className="flex items-center gap-2">
                                            <h2 className="text-sm font-semibold text-zinc-950">Maintenance Mode &amp; Scheduled Window</h2>
                                            <span
                                                className={`rounded-full px-2 py-0.5 text-[10px] font-bold uppercase ${
                                                    maintenance?.is_active
                                                        ? 'bg-amber-100 text-amber-900 ring-1 ring-amber-300'
                                                        : maintenance?.is_scheduled
                                                          ? 'bg-sky-100 text-sky-900 ring-1 ring-sky-300'
                                                          : 'bg-zinc-100 text-zinc-600'
                                                }`}
                                            >
                                                {maintenance?.is_active
                                                    ? 'Active Now'
                                                    : maintenance?.is_scheduled
                                                      ? 'Scheduled'
                                                      : 'Off'}
                                            </span>
                                        </div>
                                        <p className="text-xs text-zinc-500">
                                            Schedule maintenance for a specific date or a date-time range with an automatic HTTP 503 page and live countdown timer.
                                        </p>
                                    </div>
                                </div>
                                <a
                                    href="/settings/maintenance/preview"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="inline-flex min-h-[34px] items-center gap-1.5 rounded-xl border border-zinc-300 bg-white px-3 text-xs font-semibold text-zinc-800 hover:bg-zinc-50"
                                >
                                    <Eye className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>Preview Page</span>
                                </a>
                            </div>

                            <form onSubmit={saveMaintenance} className="space-y-5 p-6">
                                {/* Mode Selector */}
                                <div className="space-y-2">
                                    <span className="block text-xs font-semibold text-zinc-800">Schedule Mode</span>
                                    <div className="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-4">
                                        {[
                                            { id: 'off', label: 'Off', desc: 'Portal running normally' },
                                            { id: 'always', label: 'Immediate / Manual', desc: 'Active right now until disabled' },
                                            { id: 'specific_date', label: 'Specific Date', desc: 'Single calendar day + time window' },
                                            { id: 'date_range', label: 'Date Range', desc: 'Start date-time through end date-time' },
                                        ].map((opt) => {
                                            const selected = maintForm.data.maintenance_mode === opt.id;
                                            return (
                                                <button
                                                    key={opt.id}
                                                    type="button"
                                                    onClick={() => maintForm.setData('maintenance_mode', opt.id)}
                                                    className={`rounded-xl border p-3 text-left transition ${
                                                        selected
                                                            ? 'border-zinc-950 bg-zinc-950 text-white shadow-xs'
                                                            : 'border-zinc-200 bg-zinc-50/50 text-zinc-800 hover:border-zinc-300 hover:bg-white'
                                                    }`}
                                                >
                                                    <p className="text-xs font-bold">{opt.label}</p>
                                                    <p className={`mt-0.5 text-[11px] ${selected ? 'text-zinc-300' : 'text-zinc-500'}`}>
                                                        {opt.desc}
                                                    </p>
                                                </button>
                                            );
                                        })}
                                    </div>
                                    {maintForm.errors.maintenance_mode && (
                                        <p className="text-xs text-rose-600">{maintForm.errors.maintenance_mode}</p>
                                    )}
                                </div>

                                {/* Schedule Inputs per Selected Mode */}
                                {maintForm.data.maintenance_mode === 'specific_date' && (
                                    <div className="space-y-3 rounded-xl border border-sky-200/80 bg-sky-50/50 p-4">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <p className="flex items-center gap-1.5 text-xs font-semibold text-sky-950">
                                                <Calendar className="h-3.5 w-3.5 text-sky-600" aria-hidden="true" />
                                                <span>Specific Date Maintenance Window</span>
                                            </p>
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    maintForm.setData((prev) => ({
                                                        ...prev,
                                                        maintenance_specific_start_time: '00:00',
                                                        maintenance_specific_end_time: '23:59',
                                                    }));
                                                }}
                                                className="rounded-lg border border-sky-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-sky-800 hover:bg-sky-100"
                                            >
                                                Set Full Day (00:00 – 23:59)
                                            </button>
                                        </div>
                                        <div className="grid gap-3.5 sm:grid-cols-3">
                                            <div className="space-y-1">
                                                <label htmlFor="maint-spec-date" className="block text-xs font-semibold text-zinc-800">
                                                    Maintenance Date *
                                                </label>
                                                <input
                                                    id="maint-spec-date"
                                                    type="date"
                                                    required
                                                    value={maintForm.data.maintenance_specific_date}
                                                    onChange={(e) => maintForm.setData('maintenance_specific_date', e.target.value)}
                                                    className="min-h-[38px] w-full rounded-xl border border-zinc-200 bg-white px-3 text-sm"
                                                />
                                                {maintForm.errors.maintenance_specific_date && (
                                                    <p className="text-xs text-rose-600">{maintForm.errors.maintenance_specific_date}</p>
                                                )}
                                            </div>
                                            <div className="space-y-1">
                                                <label htmlFor="maint-spec-start" className="block text-xs font-semibold text-zinc-800">
                                                    Start Time
                                                </label>
                                                <input
                                                    id="maint-spec-start"
                                                    type="time"
                                                    value={maintForm.data.maintenance_specific_start_time}
                                                    onChange={(e) => maintForm.setData('maintenance_specific_start_time', e.target.value)}
                                                    className="min-h-[38px] w-full rounded-xl border border-zinc-200 bg-white px-3 text-sm"
                                                />
                                            </div>
                                            <div className="space-y-1">
                                                <label htmlFor="maint-spec-end" className="block text-xs font-semibold text-zinc-800">
                                                    End Time (Countdown Target)
                                                </label>
                                                <input
                                                    id="maint-spec-end"
                                                    type="time"
                                                    value={maintForm.data.maintenance_specific_end_time}
                                                    onChange={(e) => maintForm.setData('maintenance_specific_end_time', e.target.value)}
                                                    className="min-h-[38px] w-full rounded-xl border border-zinc-200 bg-white px-3 text-sm"
                                                />
                                                {maintForm.errors.maintenance_specific_end_time && (
                                                    <p className="text-xs text-rose-600">{maintForm.errors.maintenance_specific_end_time}</p>
                                                )}
                                            </div>
                                        </div>
                                    </div>
                                )}

                                {maintForm.data.maintenance_mode === 'date_range' && (
                                    <div className="space-y-3 rounded-xl border border-sky-200/80 bg-sky-50/50 p-4">
                                        <p className="flex items-center gap-1.5 text-xs font-semibold text-sky-950">
                                            <Calendar className="h-3.5 w-3.5 text-sky-600" aria-hidden="true" />
                                            <span>Date Range Window</span>
                                        </p>
                                        <div className="grid gap-3.5 sm:grid-cols-2">
                                            <div className="space-y-1">
                                                <label htmlFor="maint-range-start" className="block text-xs font-semibold text-zinc-800">
                                                    Start Date &amp; Time *
                                                </label>
                                                <input
                                                    id="maint-range-start"
                                                    type="datetime-local"
                                                    required
                                                    value={maintForm.data.maintenance_range_start}
                                                    onChange={(e) => maintForm.setData('maintenance_range_start', e.target.value)}
                                                    className="min-h-[38px] w-full rounded-xl border border-zinc-200 bg-white px-3 text-sm"
                                                />
                                                {maintForm.errors.maintenance_range_start && (
                                                    <p className="text-xs text-rose-600">{maintForm.errors.maintenance_range_start}</p>
                                                )}
                                            </div>
                                            <div className="space-y-1">
                                                <label htmlFor="maint-range-end" className="block text-xs font-semibold text-zinc-800">
                                                    End Date &amp; Time (Countdown Target) *
                                                </label>
                                                <input
                                                    id="maint-range-end"
                                                    type="datetime-local"
                                                    required
                                                    value={maintForm.data.maintenance_range_end}
                                                    onChange={(e) => maintForm.setData('maintenance_range_end', e.target.value)}
                                                    className="min-h-[38px] w-full rounded-xl border border-zinc-200 bg-white px-3 text-sm"
                                                />
                                                {maintForm.errors.maintenance_range_end && (
                                                    <p className="text-xs text-rose-600">{maintForm.errors.maintenance_range_end}</p>
                                                )}
                                            </div>
                                        </div>
                                    </div>
                                )}

                                {maintForm.data.maintenance_mode === 'always' && (
                                    <div className="space-y-2.5 rounded-xl border border-amber-200/80 bg-amber-50/50 p-4">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <label htmlFor="maint-manual-until" className="flex items-center gap-1.5 text-xs font-semibold text-amber-950">
                                                <Clock className="h-3.5 w-3.5 text-amber-600" aria-hidden="true" />
                                                <span>Countdown ETA (Expected Resume Date &amp; Time)</span>
                                            </label>
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                {[
                                                    { label: '+30 min', mins: 30 },
                                                    { label: '+1 hour', mins: 60 },
                                                    { label: '+2 hours', mins: 120 },
                                                    { label: '+4 hours', mins: 240 },
                                                ].map((preset) => (
                                                    <button
                                                        key={preset.mins}
                                                        type="button"
                                                        onClick={() => {
                                                            try {
                                                                const tz = maintForm.data.maintenance_timezone || 'UTC';
                                                                const target = new Date(Date.now() + preset.mins * 60000);
                                                                const parts = new Intl.DateTimeFormat('sv-SE', {
                                                                    timeZone: tz,
                                                                    year: 'numeric',
                                                                    month: '2-digit',
                                                                    day: '2-digit',
                                                                    hour: '2-digit',
                                                                    minute: '2-digit',
                                                                    hour12: false,
                                                                }).format(target).replace(' ', 'T').slice(0, 16);
                                                                maintForm.setData('maintenance_manual_until', parts);
                                                            } catch {
                                                                // Fallback to local formatting
                                                            }
                                                        }}
                                                        className="rounded-lg border border-amber-300 bg-white px-2 py-1 text-[11px] font-semibold text-amber-900 hover:bg-amber-100"
                                                    >
                                                        {preset.label}
                                                    </button>
                                                ))}
                                            </div>
                                        </div>
                                        <input
                                            id="maint-manual-until"
                                            type="datetime-local"
                                            value={maintForm.data.maintenance_manual_until}
                                            onChange={(e) => maintForm.setData('maintenance_manual_until', e.target.value)}
                                            className="min-h-[38px] w-full max-w-sm rounded-xl border border-zinc-200 bg-white px-3 text-sm"
                                        />
                                        <p className="text-[11px] text-amber-900/80">
                                            Pick an ETA (or click a quick preset above) to show a live countdown clock on the maintenance page. Leave blank for an open-ended maintenance window.
                                        </p>
                                        {maintForm.errors.maintenance_manual_until && (
                                            <p className="text-xs text-rose-600">{maintForm.errors.maintenance_manual_until}</p>
                                        )}
                                    </div>
                                )}

                                {/* Timezone + Headline + Custom Message */}
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="space-y-1">
                                        <div className="flex items-center justify-between gap-2">
                                            <label htmlFor="maint-tz" className="block text-xs font-semibold text-zinc-800">
                                                Schedule Timezone (IANA)
                                            </label>
                                            <button
                                                type="button"
                                                onClick={applyBrowserTimezone}
                                                className="text-[11px] font-semibold text-sky-700 hover:underline"
                                            >
                                                Use My Browser TZ
                                            </button>
                                        </div>
                                        <select
                                            id="maint-tz"
                                            value={maintForm.data.maintenance_timezone}
                                            onChange={(e) => maintForm.setData('maintenance_timezone', e.target.value)}
                                            className="min-h-[38px] w-full rounded-xl border border-zinc-200 bg-white px-3 text-sm"
                                        >
                                            {(timezones.length > 0 ? timezones : ['UTC']).map((tz) => (
                                                <option key={tz} value={tz}>{tz}</option>
                                            ))}
                                        </select>
                                    </div>
                                    <div className="space-y-1">
                                        <label htmlFor="maint-title" className="block text-xs font-semibold text-zinc-800">
                                            Maintenance Page Headline
                                        </label>
                                        <input
                                            id="maint-title"
                                            type="text"
                                            maxLength={120}
                                            value={maintForm.data.maintenance_title}
                                            onChange={(e) => maintForm.setData('maintenance_title', e.target.value)}
                                            className="min-h-[38px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                                        />
                                    </div>
                                </div>

                                <div className="space-y-1">
                                    <label htmlFor="maint-msg" className="block text-xs font-semibold text-zinc-800">
                                        Visitor Status Message
                                    </label>
                                    <textarea
                                        id="maint-msg"
                                        rows={2}
                                        maxLength={1000}
                                        value={maintForm.data.maintenance_message}
                                        onChange={(e) => maintForm.setData('maintenance_message', e.target.value)}
                                        className="w-full rounded-xl border border-zinc-200 px-3 py-2 text-sm"
                                    />
                                </div>

                                <div className="grid gap-3 rounded-xl border border-zinc-200/80 bg-zinc-50/50 p-4 sm:grid-cols-2">
                                    <ToggleSwitch
                                        id="maint-show-countdown"
                                        checked={Boolean(maintForm.data.maintenance_show_countdown)}
                                        onChange={(next) => maintForm.setData('maintenance_show_countdown', next)}
                                        label="Show Live Countdown Timer"
                                        description="Displays live Days, Hours, Minutes, and Seconds until completion."
                                    />
                                    <ToggleSwitch
                                        id="maint-allow-superadmin"
                                        checked={Boolean(maintForm.data.maintenance_allow_super_admin)}
                                        onChange={(next) => maintForm.setData('maintenance_allow_super_admin', next)}
                                        label="Allow Super Admin Access"
                                        description="Signed-in Super Administrators bypass the 503 maintenance screen."
                                    />
                                </div>

                                {/* Emergency Bypass Link */}
                                {maintenance?.bypass_url && (
                                    <div className="rounded-xl border border-zinc-200/80 bg-zinc-50 p-3.5">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <span className="text-xs font-semibold text-zinc-800">
                                                Emergency Admin Bypass URL (save before enabling Maintenance)
                                            </span>
                                            <div className="flex items-center gap-1.5">
                                                <button
                                                    type="button"
                                                    onClick={copyBypassUrl}
                                                    className="inline-flex items-center gap-1 rounded-md border border-zinc-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-zinc-700 hover:bg-zinc-100"
                                                >
                                                    {copiedBypass ? <Check className="h-3 w-3 text-emerald-600" /> : <Copy className="h-3 w-3" />}
                                                    <span>{copiedBypass ? 'Copied' : 'Copy Link'}</span>
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => router.post('/settings/maintenance/rotate-bypass', {}, { preserveScroll: true })}
                                                    className="inline-flex items-center gap-1 rounded-md border border-zinc-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-zinc-700 hover:bg-zinc-100"
                                                >
                                                    <RotateCcw className="h-3 w-3" aria-hidden="true" />
                                                    <span>Rotate Link</span>
                                                </button>
                                            </div>
                                        </div>
                                        <code className="mt-1.5 block truncate font-mono text-[11px] text-zinc-600">
                                            {maintenance.bypass_url}
                                        </code>
                                    </div>
                                )}

                                <div className="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-100 pt-4">
                                    {maintenance?.starts_at_formatted || maintenance?.ends_at_formatted ? (
                                        <p className="text-xs text-zinc-500">
                                            Saved window: <strong>{maintenance.starts_at_formatted || 'Now'}</strong> &rarr;{' '}
                                            <strong>{maintenance.ends_at_formatted || 'Manual restore'}</strong> ({maintenance.timezone})
                                        </p>
                                    ) : (
                                        <span />
                                    )}
                                    <button
                                        type="submit"
                                        disabled={maintForm.processing}
                                        className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800 disabled:opacity-60"
                                    >
                                        <Save className="h-3.5 w-3.5" aria-hidden="true" />
                                        <span>{maintForm.processing ? 'Saving…' : 'Save Maintenance Schedule'}</span>
                                    </button>
                                </div>
                            </form>
                        </section>

                        <section className="rounded-2xl border border-zinc-200/80 bg-white p-6 space-y-5">
                            <div className="flex items-center gap-3 border-b border-zinc-100 pb-3">
                                <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-zinc-100 text-zinc-700">
                                    <Server className="h-4.5 w-4.5" aria-hidden="true" />
                                </span>
                                <div>
                                    <h2 className="text-sm font-semibold text-zinc-950">Runtime Diagnostics &amp; Log Pruning</h2>
                                    <p className="text-xs text-zinc-500">Environment versions, transport security, and audit log cleanup.</p>
                                </div>
                            </div>

                            <dl className="grid gap-3 text-xs sm:grid-cols-2 lg:grid-cols-3">
                                {Object.entries(diagnostics || {}).map(([key, val]) => (
                                    <div key={key} className="rounded-xl border border-zinc-200/70 bg-zinc-50/60 px-3.5 py-3">
                                        <dt className="text-[11px] font-medium capitalize text-zinc-500">
                                            {key.replaceAll('_', ' ')}
                                        </dt>
                                        <dd className="mt-0.5 truncate font-mono text-xs font-semibold text-zinc-900">
                                            {typeof val === 'boolean' ? (val ? 'Yes' : 'No') : String(val ?? '—')}
                                        </dd>
                                    </div>
                                ))}
                            </dl>

                            <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-rose-200/80 bg-rose-50/40 px-4 py-3.5">
                                <div>
                                    <p className="text-xs font-semibold text-zinc-900">
                                        Activity Log Retention ({policyForm.data.audit_auto_clear_enabled ? 'Auto-Clear Enabled' : 'Manual Only'})
                                    </p>
                                    <p className="text-[11px] text-zinc-600">
                                        Delete audit log rows older than {formatDaysLabel(policyForm.data.audit_retention_days)}.
                                        {settings?.audit_last_auto_cleared_at ? ` Last cleared: ${formatDateTime(settings.audit_last_auto_cleared_at)}.` : ''}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => router.post('/settings/prune-logs')}
                                    className="inline-flex min-h-[36px] items-center gap-1.5 rounded-xl border border-rose-200 bg-rose-600 px-3.5 text-xs font-semibold text-white hover:bg-rose-700"
                                >
                                    <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>Prune Logs Now</span>
                                </button>
                            </div>
                        </section>
                    </div>
                )}
            </SettingsTabsLayout>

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
