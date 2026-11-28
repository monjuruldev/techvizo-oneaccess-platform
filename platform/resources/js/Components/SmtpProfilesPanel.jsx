import { useMemo, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowRight,
    CheckCircle2,
    Info,
    Pencil,
    Plus,
    Save,
    Send,
    Server,
    ShieldAlert,
    ShieldCheck,
    Star,
    Trash2,
    XCircle,
} from 'lucide-react';
import { formatDateTime } from '@/Components/AppLayout';
import ModalDialog from '@/Components/ModalDialog';
import PasswordInput from '@/Components/PasswordInput';
import ToggleSwitch from '@/Components/ToggleSwitch';

const BADGE_TONES = {
    red: 'bg-rose-50 text-rose-700 ring-rose-200',
    amber: 'bg-amber-50 text-amber-800 ring-amber-200',
    emerald: 'bg-emerald-50 text-emerald-800 ring-emerald-200',
    rose: 'bg-pink-50 text-pink-800 ring-pink-200',
    sky: 'bg-sky-50 text-sky-800 ring-sky-200',
    yellow: 'bg-yellow-50 text-yellow-800 ring-yellow-200',
    blue: 'bg-blue-50 text-blue-800 ring-blue-200',
    indigo: 'bg-indigo-50 text-indigo-800 ring-indigo-200',
    orange: 'bg-orange-50 text-orange-800 ring-orange-200',
    zinc: 'bg-zinc-100 text-zinc-700 ring-zinc-200',
};

const QUICK_PROVIDER_ORDER = [
    'google',
    'aws_ses',
    'brevo',
    'mailgun',
    'sendgrid',
    'postmark',
    'resend',
    'microsoft365',
    'zoho',
    'cpanel',
    'custom',
];

function isLoopbackHost(host) {
    const clean = String(host || '').trim().toLowerCase().replace(/^\[|\]$/g, '');
    return ['127.0.0.1', 'localhost', '::1', '0.0.0.0'].includes(clean) || clean.endsWith('.localhost');
}

export default function SmtpProfilesPanel({
    profiles = [],
    providers = {},
    failoverEnabled = true,
    onToggleFailover,
    defaultTestEmail = '',
}) {
    const [showModal, setShowModal] = useState(false);
    const [editingProfile, setEditingProfile] = useState(null);
    const [testingId, setTestingId] = useState(null);
    const [deletingProfile, setDeletingProfile] = useState(null);

    const providerList = useMemo(() => {
        return QUICK_PROVIDER_ORDER.map((id) => providers[id]).filter(Boolean);
    }, [providers]);

    const activeChain = useMemo(() => profiles.filter((p) => p.is_active), [profiles]);

    const form = useForm({
        name: '',
        provider: 'google',
        region: '',
        host: 'smtp.gmail.com',
        port: 587,
        encryption: 'tls',
        username: '',
        password: '',
        clear_password: false,
        from_address: '',
        from_name: '',
        timeout: 15,
        verify_peer: true,
        priority: 1,
        is_active: true,
        is_default: true,
    });

    const selectedProvider = providers[form.data.provider] || providers.custom || {};

    const openCreateForProvider = (providerId = 'google') => {
        const meta = providers[providerId] || providers.custom || {};
        const firstRegion = Array.isArray(meta.regions) && meta.regions.length > 0 ? meta.regions[0] : null;
        setEditingProfile(null);
        form.clearErrors();
        form.setData({
            name: profiles.length === 0 ? `${meta.short_name || 'SMTP'} Primary` : `${meta.short_name || 'SMTP'} Backup`,
            provider: meta.id || 'custom',
            region: firstRegion ? firstRegion.value : '',
            host: firstRegion ? firstRegion.host : (meta.host || ''),
            port: meta.port ?? 587,
            encryption: meta.encryption || 'tls',
            username: meta.default_username || '',
            password: '',
            clear_password: false,
            from_address: '',
            from_name: '',
            timeout: 15,
            verify_peer: meta.verify_peer !== undefined ? Boolean(meta.verify_peer) : true,
            priority: profiles.length + 1,
            is_active: true,
            is_default: profiles.length === 0,
        });
        setShowModal(true);
    };

    const openEdit = (profile) => {
        setEditingProfile(profile);
        form.clearErrors();
        form.setData({
            name: profile.name || '',
            provider: profile.provider || 'custom',
            region: profile.region || '',
            host: profile.host || '',
            port: profile.port ?? 587,
            encryption: profile.encryption || 'tls',
            username: profile.username || '',
            password: '',
            clear_password: false,
            from_address: profile.from_address || '',
            from_name: profile.from_name || '',
            timeout: profile.timeout ?? 15,
            verify_peer: Boolean(profile.verify_peer ?? true),
            priority: profile.priority ?? 1,
            is_active: Boolean(profile.is_active ?? true),
            is_default: Boolean(profile.is_default ?? false),
        });
        setShowModal(true);
    };

    const handleProviderChange = (nextProviderId) => {
        const meta = providers[nextProviderId] || providers.custom || {};
        const firstRegion = Array.isArray(meta.regions) && meta.regions.length > 0 ? meta.regions[0] : null;
        form.setData((prev) => ({
            ...prev,
            provider: nextProviderId,
            region: firstRegion ? firstRegion.value : '',
            host: firstRegion ? firstRegion.host : (meta.host || ''),
            port: meta.port ?? 587,
            encryption: meta.encryption || 'tls',
            username: meta.default_username !== undefined && meta.default_username !== '' ? meta.default_username : prev.username,
            verify_peer: meta.verify_peer !== undefined ? Boolean(meta.verify_peer) : true,
            name: editingProfile ? prev.name : `${meta.short_name || 'SMTP'} ${profiles.length === 0 ? 'Primary' : 'Backup'}`,
        }));
    };

    const handleRegionChange = (nextRegion) => {
        const regions = Array.isArray(selectedProvider.regions) ? selectedProvider.regions : [];
        const match = regions.find((r) => r.value === nextRegion);
        form.setData((prev) => ({
            ...prev,
            region: nextRegion,
            host: match ? match.host : prev.host,
        }));
    };

    const handleEncryptionChange = (nextEnc) => {
        form.setData((prev) => {
            let nextPort = prev.port;
            if ([25, 465, 587, 2525].includes(Number(prev.port))) {
                nextPort = nextEnc === 'ssl' ? 465 : nextEnc === 'none' ? 25 : 587;
            }
            return { ...prev, encryption: nextEnc, port: nextPort };
        });
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        if (editingProfile) {
            form.put(`/email-settings/smtp-profiles/${editingProfile.id}`, {
                preserveScroll: true,
                onSuccess: () => {
                    setShowModal(false);
                    setEditingProfile(null);
                },
            });
        } else {
            form.post('/email-settings/smtp-profiles', {
                preserveScroll: true,
                onSuccess: () => {
                    setShowModal(false);
                },
            });
        }
    };

    const handleTestProfile = (profile) => {
        setTestingId(profile.id);
        router.post(
            `/email-settings/smtp-profiles/${profile.id}/test`,
            { test_email: defaultTestEmail || '' },
            {
                preserveScroll: true,
                onFinish: () => setTestingId(null),
            }
        );
    };

    const handleSetDefault = (profile) => {
        router.post(`/email-settings/smtp-profiles/${profile.id}/default`, {}, { preserveScroll: true });
    };

    const confirmDelete = () => {
        if (!deletingProfile) return;
        router.delete(`/email-settings/smtp-profiles/${deletingProfile.id}`, {
            preserveScroll: true,
            onFinish: () => setDeletingProfile(null),
        });
    };

    return (
        <>
            <section className="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white">
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 px-6 py-4">
                    <div className="flex items-center gap-3">
                        <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-zinc-950 text-white">
                            <Server className="h-4.5 w-4.5" aria-hidden="true" />
                        </span>
                        <div>
                            <h2 className="text-sm font-semibold text-zinc-950">
                                Multi-SMTP Connections &amp; Provider Presets
                            </h2>
                            <p className="text-xs text-zinc-500">
                                Connect multiple SMTP providers (Google, AWS SES, Brevo, Mailgun, SendGrid, Postmark, Resend, Microsoft 365, Zoho, cPanel) with automatic failover.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={() => openCreateForProvider('google')}
                        className="inline-flex min-h-[36px] items-center gap-1.5 rounded-xl bg-zinc-950 px-3.5 text-xs font-semibold text-white shadow-xs transition hover:bg-zinc-800"
                    >
                        <Plus className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Add SMTP Connection</span>
                    </button>
                </div>

                <div className="space-y-5 p-6">
                    {/* Quick-Add Provider Preset Chips */}
                    <div className="space-y-2">
                        <p className="text-[11px] font-semibold uppercase tracking-wider text-zinc-500">
                            Quick-Add Provider Preset
                        </p>
                        <div className="flex flex-wrap gap-2">
                            {providerList.map((prov) => (
                                <button
                                    key={prov.id}
                                    type="button"
                                    onClick={() => openCreateForProvider(prov.id)}
                                    className="inline-flex min-h-[32px] items-center gap-1.5 rounded-lg border border-zinc-200 bg-zinc-50/80 px-2.5 text-xs font-semibold text-zinc-800 transition hover:border-zinc-400 hover:bg-white"
                                >
                                    <Plus className="h-3 w-3 text-zinc-500" aria-hidden="true" />
                                    <span>{prov.short_name}</span>
                                </button>
                            ))}
                        </div>
                    </div>

                    {/* Automatic Failover Toggle + Active Chain Preview */}
                    {profiles.length > 0 && (
                        <div className="space-y-3 rounded-xl border border-zinc-200/80 bg-zinc-50/70 p-4">
                            <ToggleSwitch
                                id="mail-failover-enabled"
                                checked={Boolean(failoverEnabled)}
                                onChange={(next) => onToggleFailover && onToggleFailover(next)}
                                label="Automatic Multi-SMTP Failover"
                                description="When enabled, if the Primary SMTP server fails (timeout, quota limit, or TLS error), ShieldPass automatically retries through your next active backup SMTP server in priority order."
                            />
                            {activeChain.length > 1 && failoverEnabled && (
                                <div className="flex flex-wrap items-center gap-1.5 border-t border-zinc-200/70 pt-2.5 text-[11px]">
                                    <span className="font-semibold text-zinc-600">Delivery Order:</span>
                                    {activeChain.map((p, idx) => (
                                        <span key={p.id} className="inline-flex items-center gap-1.5">
                                            <span className="rounded-md bg-white px-2 py-0.5 font-semibold text-zinc-800 ring-1 ring-zinc-200">
                                                {idx + 1}. {p.name}
                                            </span>
                                            {idx < activeChain.length - 1 && (
                                                <ArrowRight className="h-3 w-3 text-zinc-400" aria-hidden="true" />
                                            )}
                                        </span>
                                    ))}
                                </div>
                            )}
                        </div>
                    )}

                    {/* Saved SMTP Profiles List */}
                    {profiles.length === 0 ? (
                        <div className="rounded-xl border border-dashed border-zinc-300 bg-zinc-50/60 p-6 text-center">
                            <p className="text-xs font-semibold text-zinc-800">
                                No saved multi-SMTP connections yet
                            </p>
                            <p className="mt-1 text-xs text-zinc-500">
                                Click any provider above (Google / Gmail, AWS SES, Brevo, Mailgun, SendGrid, Postmark, etc.) to add your primary and backup SMTP servers with encrypted credentials.
                            </p>
                        </div>
                    ) : (
                        <div className="grid gap-3.5 md:grid-cols-2">
                            {profiles.map((profile, idx) => {
                                const tone = BADGE_TONES[profile.badge_color] || BADGE_TONES.zinc;
                                return (
                                    <article
                                        key={profile.id}
                                        className={`flex flex-col justify-between gap-3 rounded-xl border p-4 transition ${
                                            profile.is_default
                                                ? 'border-zinc-900 bg-white ring-1 ring-zinc-900/10'
                                                : profile.is_active
                                                  ? 'border-zinc-200 bg-white hover:border-zinc-300'
                                                  : 'border-zinc-200/70 bg-zinc-50/70 opacity-75'
                                        }`}
                                    >
                                        <div className="space-y-2.5">
                                            <div className="flex flex-wrap items-start justify-between gap-2">
                                                <div className="min-w-0 space-y-1">
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        <h3 className="truncate text-sm font-bold text-zinc-950">
                                                            {profile.name}
                                                        </h3>
                                                        <span className={`rounded-full px-2 py-0.5 text-[10px] font-semibold ring-1 ${tone}`}>
                                                            {profile.provider_label}
                                                        </span>
                                                    </div>
                                                    <p className="truncate font-mono text-[11px] text-zinc-600">
                                                        {profile.host}:{profile.port} • {String(profile.encryption || 'tls').toUpperCase()}
                                                        {profile.region ? ` • ${profile.region}` : ''}
                                                    </p>
                                                </div>

                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    {profile.is_default ? (
                                                        <span className="inline-flex items-center gap-1 rounded-full bg-zinc-950 px-2.5 py-0.5 text-[10px] font-semibold text-white">
                                                            <Star className="h-2.5 w-2.5 fill-current" aria-hidden="true" />
                                                            <span>Primary</span>
                                                        </span>
                                                    ) : profile.is_active ? (
                                                        <span className="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700 ring-1 ring-emerald-200">
                                                            Failover #{idx + 1}
                                                        </span>
                                                    ) : (
                                                        <span className="rounded-full bg-zinc-200 px-2 py-0.5 text-[10px] font-semibold text-zinc-600">
                                                            Paused
                                                        </span>
                                                    )}
                                                </div>
                                            </div>

                                            <div className="flex flex-wrap items-center gap-2 text-[11px] text-zinc-600">
                                                {profile.username && (
                                                    <span className="truncate rounded bg-zinc-100 px-2 py-0.5 font-mono text-[10.5px]">
                                                        User: {profile.username}
                                                    </span>
                                                )}
                                                {profile.password_set && (
                                                    <span className="rounded bg-emerald-50 px-2 py-0.5 font-semibold text-emerald-700">
                                                        Password Encrypted
                                                    </span>
                                                )}
                                                {profile.verify_peer && !profile.is_loopback ? (
                                                    <span className="inline-flex items-center gap-1 rounded bg-sky-50 px-2 py-0.5 font-semibold text-sky-800">
                                                        <ShieldCheck className="h-3 w-3" aria-hidden="true" />
                                                        <span>TLS Verified</span>
                                                    </span>
                                                ) : (
                                                    <span className="inline-flex items-center gap-1 rounded bg-amber-50 px-2 py-0.5 font-semibold text-amber-800">
                                                        <ShieldAlert className="h-3 w-3" aria-hidden="true" />
                                                        <span>{profile.is_loopback ? 'Loopback TLS Relaxed' : 'Cert Check Relaxed'}</span>
                                                    </span>
                                                )}
                                            </div>

                                            {profile.from_address && (
                                                <p className="text-[11px] text-zinc-500">
                                                    From override: <code className="font-mono text-zinc-700">{profile.from_address}</code>
                                                </p>
                                            )}

                                            {profile.last_test_status === 'ok' && (
                                                <div className="flex items-center gap-1.5 rounded-lg bg-emerald-50/80 px-2.5 py-1.5 text-[11px] text-emerald-800">
                                                    <CheckCircle2 className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                                    <span>Last test succeeded {profile.last_tested_at ? `(${formatDateTime(profile.last_tested_at)})` : ''}</span>
                                                </div>
                                            )}

                                            {profile.last_test_status === 'failed' && (
                                                <div className="flex items-start gap-1.5 rounded-lg bg-rose-50 px-2.5 py-1.5 text-[11px] text-rose-800">
                                                    <XCircle className="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                                    <span className="break-words">
                                                        Failed {profile.last_tested_at ? `(${formatDateTime(profile.last_tested_at)})` : ''}: {profile.last_test_error}
                                                    </span>
                                                </div>
                                            )}
                                        </div>

                                        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-zinc-100 pt-2.5">
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                <button
                                                    type="button"
                                                    disabled={testingId === profile.id}
                                                    onClick={() => handleTestProfile(profile)}
                                                    className="inline-flex min-h-[30px] items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2.5 text-[11px] font-semibold text-zinc-800 hover:bg-zinc-50 disabled:opacity-50"
                                                >
                                                    <Send className="h-3 w-3" aria-hidden="true" />
                                                    <span>{testingId === profile.id ? 'Testing…' : 'Test'}</span>
                                                </button>
                                                {!profile.is_default && (
                                                    <button
                                                        type="button"
                                                        onClick={() => handleSetDefault(profile)}
                                                        className="inline-flex min-h-[30px] items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2.5 text-[11px] font-semibold text-zinc-700 hover:bg-zinc-50"
                                                    >
                                                        <Star className="h-3 w-3" aria-hidden="true" />
                                                        <span>Set Primary</span>
                                                    </button>
                                                )}
                                            </div>

                                            <div className="flex items-center gap-1.5">
                                                <button
                                                    type="button"
                                                    onClick={() => openEdit(profile)}
                                                    className="inline-flex min-h-[30px] items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2.5 text-[11px] font-semibold text-zinc-700 hover:bg-zinc-50"
                                                >
                                                    <Pencil className="h-3 w-3" aria-hidden="true" />
                                                    <span>Edit</span>
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => setDeletingProfile(profile)}
                                                    className="inline-flex min-h-[30px] items-center gap-1 rounded-lg border border-rose-200 bg-rose-50 px-2.5 text-[11px] font-semibold text-rose-700 hover:bg-rose-100"
                                                    aria-label={`Delete ${profile.name}`}
                                                >
                                                    <Trash2 className="h-3 w-3" aria-hidden="true" />
                                                </button>
                                            </div>
                                        </div>
                                    </article>
                                );
                            })}
                        </div>
                    )}
                </div>
            </section>

            {/* Add / Edit SMTP Connection Modal */}
            <ModalDialog
                open={showModal}
                onClose={() => {
                    setShowModal(false);
                    setEditingProfile(null);
                }}
                title={editingProfile ? `Edit SMTP — ${editingProfile.name}` : 'Add SMTP Connection'}
                description="Choose a cloud SMTP preset (Google, AWS SES, Brevo, Mailgun, SendGrid, Postmark, Resend, Microsoft 365, Zoho) or configure cPanel / Custom SMTP."
                maxWidth="max-w-2xl"
            >
                <form onSubmit={handleSubmit} className="space-y-4">
                    <fieldset className="space-y-3.5">
                        <legend className="text-xs font-bold uppercase tracking-wider text-zinc-500">
                            Provider &amp; Server
                        </legend>

                        <div className="grid gap-3.5 sm:grid-cols-2">
                            <div className="space-y-1">
                                <label htmlFor="smtp-provider" className="block text-xs font-semibold text-zinc-700">
                                    SMTP Provider *
                                </label>
                                <select
                                    id="smtp-provider"
                                    name="provider"
                                    value={form.data.provider}
                                    onChange={(e) => handleProviderChange(e.target.value)}
                                    className="min-h-[40px] w-full rounded-xl border border-zinc-300 bg-white px-3 text-sm"
                                >
                                    {providerList.map((prov) => (
                                        <option key={prov.id} value={prov.id}>
                                            {prov.name}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div className="space-y-1">
                                <label htmlFor="smtp-name" className="block text-xs font-semibold text-zinc-700">
                                    Connection Label *
                                </label>
                                <input
                                    id="smtp-name"
                                    name="name"
                                    type="text"
                                    required
                                    value={form.data.name}
                                    onChange={(e) => form.setData('name', e.target.value)}
                                    placeholder="e.g. AWS SES Production or Brevo Backup"
                                    className="min-h-[40px] w-full rounded-xl border border-zinc-300 px-3 text-sm"
                                />
                                {form.errors.name && <p role="alert" className="text-xs text-rose-600">{form.errors.name}</p>}
                            </div>
                        </div>

                        {selectedProvider.help && (
                            <div className="flex items-start gap-2 rounded-xl border border-sky-200/80 bg-sky-50/60 px-3.5 py-2.5 text-xs text-sky-950">
                                <Info className="mt-0.5 h-4 w-4 shrink-0 text-sky-600" aria-hidden="true" />
                                <p className="leading-relaxed">{selectedProvider.help}</p>
                            </div>
                        )}

                        {Array.isArray(selectedProvider.regions) && selectedProvider.regions.length > 0 && (
                            <div className="space-y-1">
                                <label htmlFor="smtp-region" className="block text-xs font-semibold text-zinc-700">
                                    Endpoint Region
                                </label>
                                <select
                                    id="smtp-region"
                                    name="region"
                                    value={form.data.region}
                                    onChange={(e) => handleRegionChange(e.target.value)}
                                    className="min-h-[40px] w-full rounded-xl border border-zinc-300 bg-white px-3 text-sm"
                                >
                                    <option value="">Custom Endpoint Host</option>
                                    {selectedProvider.regions.map((r) => (
                                        <option key={r.value} value={r.value}>
                                            {r.label}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        )}

                        <div className="grid gap-3.5 sm:grid-cols-4">
                            <div className="space-y-1 sm:col-span-2">
                                <label htmlFor="smtp-host" className="block text-xs font-semibold text-zinc-700">
                                    SMTP Host *
                                </label>
                                <input
                                    id="smtp-host"
                                    name="host"
                                    type="text"
                                    required
                                    autoCorrect="off"
                                    autoCapitalize="none"
                                    spellCheck={false}
                                    value={form.data.host}
                                    onChange={(e) => form.setData('host', e.target.value)}
                                    placeholder="smtp.gmail.com"
                                    className="min-h-[40px] w-full rounded-xl border border-zinc-300 px-3 font-mono text-xs"
                                />
                                {form.errors.host && <p role="alert" className="text-xs text-rose-600">{form.errors.host}</p>}
                            </div>

                            <div className="space-y-1">
                                <label htmlFor="smtp-port" className="block text-xs font-semibold text-zinc-700">
                                    Port *
                                </label>
                                <input
                                    id="smtp-port"
                                    name="port"
                                    type="number"
                                    min={1}
                                    max={65535}
                                    required
                                    value={form.data.port}
                                    onChange={(e) => form.setData('port', Number(e.target.value) || 587)}
                                    className="min-h-[40px] w-full rounded-xl border border-zinc-300 px-3 text-sm tabular-nums"
                                />
                            </div>

                            <div className="space-y-1">
                                <label htmlFor="smtp-enc" className="block text-xs font-semibold text-zinc-700">
                                    Encryption *
                                </label>
                                <select
                                    id="smtp-enc"
                                    name="encryption"
                                    value={form.data.encryption}
                                    onChange={(e) => handleEncryptionChange(e.target.value)}
                                    className="min-h-[40px] w-full rounded-xl border border-zinc-300 bg-white px-3 text-sm"
                                >
                                    <option value="tls">STARTTLS (587)</option>
                                    <option value="ssl">SSL / TLS (465)</option>
                                    <option value="none">None (Plain)</option>
                                </select>
                            </div>
                        </div>
                    </fieldset>

                    <fieldset className="space-y-3.5 border-t border-zinc-100 pt-4">
                        <legend className="text-xs font-bold uppercase tracking-wider text-zinc-500">
                            Authentication &amp; Sender Override
                        </legend>

                        <div className="grid gap-3.5 sm:grid-cols-2">
                            <div className="space-y-1">
                                <label htmlFor="smtp-user" className="block text-xs font-semibold text-zinc-700">
                                    {selectedProvider.username_label || 'SMTP Username'}
                                </label>
                                <input
                                    id="smtp-user"
                                    name="username"
                                    type="text"
                                    autoCorrect="off"
                                    autoCapitalize="none"
                                    spellCheck={false}
                                    value={form.data.username}
                                    onChange={(e) => form.setData('username', e.target.value)}
                                    placeholder={selectedProvider.username_placeholder || 'smtp-user'}
                                    className="min-h-[40px] w-full rounded-xl border border-zinc-300 px-3 font-mono text-xs"
                                />
                            </div>

                            <div className="space-y-1">
                                <div className="flex items-center justify-between gap-2">
                                    <label htmlFor="smtp-pass" className="block text-xs font-semibold text-zinc-700">
                                        {selectedProvider.password_label || 'SMTP Password / Key'}
                                    </label>
                                    {editingProfile?.password_set && (
                                        <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-800">
                                            Saved
                                        </span>
                                    )}
                                </div>
                                <PasswordInput
                                    id="smtp-pass"
                                    name="password"
                                    autoComplete="new-password"
                                    value={form.data.password}
                                    onChange={(e) => form.setData('password', e.target.value)}
                                    placeholder={
                                        editingProfile?.password_set
                                            ? 'Leave blank to keep saved password'
                                            : (selectedProvider.password_placeholder || 'Enter SMTP password')
                                    }
                                    className="min-h-[40px] w-full rounded-xl border border-zinc-300 bg-white px-3 font-mono text-xs"
                                />
                                {editingProfile?.password_set && (
                                    <label className="mt-1 inline-flex items-center gap-1.5 text-[11px] text-zinc-500">
                                        <input
                                            type="checkbox"
                                            checked={form.data.clear_password}
                                            onChange={(e) => form.setData('clear_password', e.target.checked)}
                                            className="accent-rose-600"
                                        />
                                        <span>Clear saved password</span>
                                    </label>
                                )}
                            </div>
                        </div>

                        <div className="grid gap-3.5 sm:grid-cols-2">
                            <div className="space-y-1">
                                <label htmlFor="smtp-from-addr" className="block text-xs font-semibold text-zinc-700">
                                    From Email Override (Optional)
                                </label>
                                <input
                                    id="smtp-from-addr"
                                    name="from_address"
                                    type="email"
                                    autoCorrect="off"
                                    autoCapitalize="none"
                                    spellCheck={false}
                                    value={form.data.from_address}
                                    onChange={(e) => form.setData('from_address', e.target.value)}
                                    placeholder="Leave blank to use global From address"
                                    className="min-h-[40px] w-full rounded-xl border border-zinc-300 px-3 text-sm"
                                />
                            </div>
                            <div className="space-y-1">
                                <label htmlFor="smtp-from-name" className="block text-xs font-semibold text-zinc-700">
                                    From Name Override (Optional)
                                </label>
                                <input
                                    id="smtp-from-name"
                                    name="from_name"
                                    type="text"
                                    value={form.data.from_name}
                                    onChange={(e) => form.setData('from_name', e.target.value)}
                                    placeholder="Leave blank to use global From name"
                                    className="min-h-[40px] w-full rounded-xl border border-zinc-300 px-3 text-sm"
                                />
                            </div>
                        </div>
                    </fieldset>

                    <fieldset className="space-y-3 border-t border-zinc-100 pt-4">
                        <legend className="text-xs font-bold uppercase tracking-wider text-zinc-500">
                            TLS Security &amp; Failover Priority
                        </legend>

                        <div className="grid gap-3.5 sm:grid-cols-2">
                            <div className="space-y-1">
                                <label htmlFor="smtp-priority" className="block text-xs font-semibold text-zinc-700">
                                    Failover Priority (1 = highest)
                                </label>
                                <input
                                    id="smtp-priority"
                                    name="priority"
                                    type="number"
                                    min={1}
                                    max={999}
                                    value={form.data.priority}
                                    onChange={(e) => form.setData('priority', Number(e.target.value) || 1)}
                                    className="min-h-[40px] w-full rounded-xl border border-zinc-300 px-3 text-sm tabular-nums"
                                />
                            </div>
                            <div className="space-y-1">
                                <label htmlFor="smtp-timeout" className="block text-xs font-semibold text-zinc-700">
                                    Timeout (Seconds)
                                </label>
                                <input
                                    id="smtp-timeout"
                                    name="timeout"
                                    type="number"
                                    min={5}
                                    max={120}
                                    value={form.data.timeout}
                                    onChange={(e) => form.setData('timeout', Number(e.target.value) || 15)}
                                    className="min-h-[40px] w-full rounded-xl border border-zinc-300 px-3 text-sm tabular-nums"
                                />
                            </div>
                        </div>

                        {isLoopbackHost(form.data.host) && (
                            <div className="flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-950">
                                <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-amber-600" aria-hidden="true" />
                                <p>
                                    Loopback host (<code className="font-mono">{form.data.host}</code>) detected. ShieldPass automatically relaxes TLS hostname matching so local cPanel/Exim STARTTLS never fails with <code className="font-mono">subjectAltName</code> errors.
                                </p>
                            </div>
                        )}

                        <div className="space-y-2.5 rounded-xl border border-zinc-200/80 bg-zinc-50/70 p-3.5">
                            <ToggleSwitch
                                id="smtp-verify-peer"
                                checked={Boolean(form.data.verify_peer)}
                                onChange={(next) => form.setData('verify_peer', next)}
                                label="Verify TLS Server Certificate (Recommended for Cloud SMTP)"
                                description="Keep ON for Google, AWS SES, Brevo, Mailgun, SendGrid, Postmark, and Zoho. Turn OFF only for cPanel / shared-host SMTP servers whose SSL cert hostname differs from your mail domain."
                            />
                            <div className="grid gap-2.5 border-t border-zinc-200/70 pt-2.5 sm:grid-cols-2">
                                <ToggleSwitch
                                    id="smtp-is-active"
                                    checked={Boolean(form.data.is_active)}
                                    onChange={(next) => form.setData('is_active', next)}
                                    label="Active"
                                    description="Include in delivery / failover pool."
                                />
                                <ToggleSwitch
                                    id="smtp-is-default"
                                    checked={Boolean(form.data.is_default)}
                                    onChange={(next) => form.setData('is_default', next)}
                                    label="Primary SMTP"
                                    description="Use first for all outbound emails."
                                />
                            </div>
                        </div>
                    </fieldset>

                    <div className="flex justify-end gap-2 border-t border-zinc-100 pt-4">
                        <button
                            type="button"
                            onClick={() => {
                                setShowModal(false);
                                setEditingProfile(null);
                            }}
                            className="min-h-[38px] rounded-xl border border-zinc-200 px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800 disabled:opacity-60"
                        >
                            <Save className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>{form.processing ? 'Saving…' : editingProfile ? 'Update SMTP' : 'Save SMTP Connection'}</span>
                        </button>
                    </div>
                </form>
            </ModalDialog>

            {/* Delete Confirmation Modal */}
            <ModalDialog
                open={Boolean(deletingProfile)}
                onClose={() => setDeletingProfile(null)}
                title="Delete SMTP Connection"
                description={deletingProfile ? `Remove '${deletingProfile.name}' (${deletingProfile.host}) from ShieldPass?` : ''}
                maxWidth="max-w-md"
            >
                <div className="space-y-4">
                    <p className="text-xs leading-relaxed text-zinc-600">
                        If this is your Primary SMTP connection, ShieldPass will automatically promote the next active backup SMTP connection (if any).
                    </p>
                    <div className="flex justify-end gap-2 border-t border-zinc-100 pt-3">
                        <button
                            type="button"
                            onClick={() => setDeletingProfile(null)}
                            className="min-h-[36px] rounded-xl border border-zinc-200 px-3.5 text-xs font-semibold text-zinc-700"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            onClick={confirmDelete}
                            className="min-h-[36px] rounded-xl bg-rose-600 px-3.5 text-xs font-semibold text-white hover:bg-rose-700"
                        >
                            Delete Connection
                        </button>
                    </div>
                </div>
            </ModalDialog>
        </>
    );
}
