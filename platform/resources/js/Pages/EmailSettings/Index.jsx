import { useMemo, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    Check,
    Code2,
    Copy,
    Eye,
    FileText,
    Mail,
    Palette,
    Pencil,
    Plus,
    RotateCcw,
    Save,
    Search,
    Send,
    Server,
    Sliders,
    Sparkles,
    Trash2,
} from 'lucide-react';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import BrandLogo from '@/Components/BrandLogo';
import ModalDialog from '@/Components/ModalDialog';
import PasswordInput from '@/Components/PasswordInput';
import SettingsTabsLayout from '@/Components/SettingsTabsLayout';
import SmtpProfilesPanel from '@/Components/SmtpProfilesPanel';
import ToggleSwitch from '@/Components/ToggleSwitch';

function substituteSample(text, vars = [], platformName = 'ShieldPax') {
    let out = String(text || '');
    const map = { platform_name: platformName };
    (vars || []).forEach((v) => {
        if (v?.key) {
            map[v.key] = v.sample || `[${v.label || v.key}]`;
        }
    });
    Object.entries(map).forEach(([k, val]) => {
        out = out.replaceAll(`{{${k}}}`, String(val));
    });
    return out;
}

export default function EmailSettingsIndex({
    mailSettings = {},
    smtpProfiles = [],
    smtpProviders = {},
    templates = [],
    categories = {},
    initialTab = 'settings',
}) {
    const { auth, appName, branding } = usePage().props;
    const [activeSection, setActiveSection] = useState(initialTab === 'templates' ? 'templates' : 'delivery');
    const [categoryFilter, setCategoryFilter] = useState('all');
    const [templateSearch, setTemplateSearch] = useState('');

    // Template Editor Modal (with field tabs per template)
    const [editingTemplate, setEditingTemplate] = useState(null);
    const [editorFieldTab, setEditorFieldTab] = useState('content');
    const [copiedVar, setCopiedVar] = useState('');

    // Create Custom Template Modal
    const [showCreateTemplate, setShowCreateTemplate] = useState(false);
    const [createFieldTab, setCreateFieldTab] = useState('content');

    const settingsForm = useForm({
        mail_mailer: mailSettings.mail_mailer || 'env',
        mail_provider: mailSettings.mail_provider || 'custom',
        mail_host: mailSettings.mail_host || '',
        mail_port: mailSettings.mail_port ?? 587,
        mail_encryption: mailSettings.mail_encryption || 'tls',
        mail_username: mailSettings.mail_username || '',
        mail_password: '',
        clear_mail_password: false,
        mail_timeout: mailSettings.mail_timeout ?? 15,
        mail_verify_peer: Boolean(mailSettings.mail_verify_peer ?? true),
        mail_failover_enabled: Boolean(mailSettings.mail_failover_enabled ?? true),
        mail_from_address: mailSettings.mail_from_address || '',
        mail_from_name: mailSettings.mail_from_name || '',
        mail_reply_to_address: mailSettings.mail_reply_to_address || '',
        mail_reply_to_name: mailSettings.mail_reply_to_name || '',
        support_email: mailSettings.support_email || '',
        mail_brand_color: mailSettings.mail_brand_color || '#09090b',
        mail_header_logo_text: mailSettings.mail_header_logo_text || appName || 'ShieldPax',
        mail_footer_text: mailSettings.mail_footer_text || '',
        mail_enable_notifications: Boolean(mailSettings.mail_enable_notifications ?? true),
    });

    const testForm = useForm({
        test_email: auth?.user?.email || '',
        smtp_profile_id: '',
    });

    const applyLegacyPreset = (providerId) => {
        const meta = smtpProviders[providerId] || smtpProviders.custom;
        if (!meta) return;
        settingsForm.setData((prev) => ({
            ...prev,
            mail_provider: providerId,
            mail_host: meta.host || prev.mail_host,
            mail_port: meta.port ?? 587,
            mail_encryption: meta.encryption || 'tls',
            mail_username: meta.default_username || prev.mail_username,
            mail_verify_peer: meta.verify_peer !== undefined ? Boolean(meta.verify_peer) : true,
        }));
    };

    const tplTestForm = useForm({
        test_email: auth?.user?.email || '',
    });

    const editForm = useForm({
        name: '',
        category: 'custom',
        description: '',
        subject: '',
        heading: '',
        body: '',
        cta_label: '',
        cta_url: '',
        footer_note: '',
        is_active: true,
        available_variables: [],
    });

    const createForm = useForm({
        name: '',
        slug: '',
        category: 'custom',
        description: '',
        subject: '',
        heading: '',
        body: "Hello {{user_name}},\n\nWrite your custom email message here.\n\nRegards,\n{{platform_name}}",
        cta_label: 'Open ShieldPax Portal',
        cta_url: '{{action_url}}',
        footer_note: 'Sent from {{platform_name}}.',
        is_active: true,
        available_variables: [
            { key: 'user_name', label: 'Recipient Name', sample: 'Alex Rivera' },
            { key: 'platform_name', label: 'Platform Name', sample: appName || 'ShieldPax' },
            { key: 'action_url', label: 'Portal Link URL', sample: 'https://shieldpass.example.com' },
        ],
    });

    const [newVarKey, setNewVarKey] = useState('');
    const [newVarLabel, setNewVarLabel] = useState('');
    const [newVarSample, setNewVarSample] = useState('');

    const openEditTemplate = (tpl) => {
        setEditingTemplate(tpl);
        setEditorFieldTab('content');
        editForm.setData({
            name: tpl.name || '',
            category: tpl.category || 'custom',
            description: tpl.description || '',
            subject: tpl.subject || '',
            heading: tpl.heading || '',
            body: tpl.body || '',
            cta_label: tpl.cta_label || '',
            cta_url: tpl.cta_url || '',
            footer_note: tpl.footer_note || '',
            is_active: Boolean(tpl.is_active),
            available_variables: Array.isArray(tpl.available_variables) ? tpl.available_variables : [],
        });
        editForm.clearErrors();
    };

    const handleSaveSettings = (e) => {
        e.preventDefault();
        settingsForm.put('/email-settings', {
            preserveScroll: true,
            onSuccess: () => {
                settingsForm.setData((prev) => ({ ...prev, mail_password: '', clear_mail_password: false }));
            },
        });
    };

    const handleSendGlobalTest = (e) => {
        e.preventDefault();
        testForm.post('/email-settings/test', { preserveScroll: true });
    };

    const handleUpdateTemplate = (e) => {
        e.preventDefault();
        if (!editingTemplate) return;
        editForm.put(`/email-settings/templates/${editingTemplate.id}`, {
            preserveScroll: true,
            onSuccess: () => setEditingTemplate(null),
        });
    };

    const handleCreateTemplate = (e) => {
        e.preventDefault();
        createForm.post('/email-settings/templates', {
            preserveScroll: true,
            onSuccess: () => {
                createForm.reset();
                setShowCreateTemplate(false);
            },
        });
    };

    const copyPlaceholder = async (key) => {
        const token = `{{${key}}}`;
        try {
            await navigator.clipboard.writeText(token);
            setCopiedVar(key);
            setTimeout(() => setCopiedVar(''), 1500);
        } catch {
            // Clipboard unavailable
        }
    };

    const insertVarIntoBody = (formRef, key) => {
        formRef.setData('body', `${formRef.data.body || ''}{{${key}}}`);
    };

    const addCustomVariable = (formRef) => {
        const cleanKey = newVarKey.trim().toLowerCase().replace(/[^a-z0-9_]+/g, '_').replace(/^_|_$/g, '');
        if (!cleanKey || !newVarLabel.trim()) return;
        const current = Array.isArray(formRef.data.available_variables) ? formRef.data.available_variables : [];
        if (current.some((v) => v.key === cleanKey)) return;
        formRef.setData('available_variables', [
            ...current,
            { key: cleanKey, label: newVarLabel.trim(), sample: newVarSample.trim() || newVarLabel.trim() },
        ]);
        setNewVarKey('');
        setNewVarLabel('');
        setNewVarSample('');
    };

    const filteredTemplates = useMemo(() => {
        const q = templateSearch.trim().toLowerCase();
        return templates.filter((t) => {
            if (categoryFilter !== 'all' && t.category !== categoryFilter) return false;
            if (
                q &&
                !String(t.name || '').toLowerCase().includes(q) &&
                !String(t.slug || '').toLowerCase().includes(q) &&
                !String(t.subject || '').toLowerCase().includes(q)
            ) {
                return false;
            }
            return true;
        });
    }, [templates, categoryFilter, templateSearch]);

    const leftTabs = [
        {
            id: 'delivery',
            label: 'SMTP & Delivery',
            description: 'Mail driver, host, credentials',
            icon: Server,
        },
        {
            id: 'sender',
            label: 'Sender & Branding',
            description: 'From, Reply-To, colors, footer',
            icon: Palette,
        },
        {
            id: 'templates',
            label: 'Email Templates',
            description: 'Cards, variables & custom',
            icon: FileText,
            badge: templates.length,
        },
    ];

    const isSettingsTab = activeSection === 'delivery' || activeSection === 'sender';

    const renderTemplateFieldTabs = (formRef, activeFieldTab, setFieldTab, isSystemTemplate = false, allowDelete = false, tplObj = null) => {
        const vars = Array.isArray(formRef.data.available_variables) ? formRef.data.available_variables : [];
        const fieldTabs = [
            { id: 'content', label: 'Subject & Body', icon: FileText },
            { id: 'button', label: 'Button & Footer', icon: Sliders },
            { id: 'variables', label: `Available Fields (${vars.length})`, icon: Code2 },
            { id: 'preview', label: 'Live Preview', icon: Eye },
        ];

        return (
            <div className="space-y-4">
                <div className="flex flex-wrap gap-1.5 border-b border-zinc-200 pb-2.5" role="tablist">
                    {fieldTabs.map((ft) => {
                        const Icon = ft.icon;
                        const active = activeFieldTab === ft.id;
                        return (
                            <button
                                key={ft.id}
                                type="button"
                                role="tab"
                                aria-selected={active}
                                onClick={() => setFieldTab(ft.id)}
                                className={`inline-flex min-h-[34px] items-center gap-1.5 rounded-lg px-3 text-xs font-semibold transition ${
                                    active
                                        ? 'bg-zinc-950 text-white'
                                        : 'bg-zinc-100 text-zinc-600 hover:bg-zinc-200/70 hover:text-zinc-900'
                                }`}
                            >
                                <Icon className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>{ft.label}</span>
                            </button>
                        );
                    })}
                </div>

                {activeFieldTab === 'content' && (
                    <div className="space-y-3.5">
                        <div className="grid gap-3.5 sm:grid-cols-2">
                            <div className="space-y-1">
                                <label className="block text-xs font-semibold text-zinc-700">Template Name *</label>
                                <input
                                    type="text"
                                    required
                                    value={formRef.data.name}
                                    onChange={(e) => formRef.setData('name', e.target.value)}
                                    className="min-h-[38px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                                />
                                {formRef.errors.name && <p className="text-xs text-rose-600">{formRef.errors.name}</p>}
                            </div>
                            {!tplObj ? (
                                <div className="space-y-1">
                                    <label className="block text-xs font-semibold text-zinc-700">Template Slug (optional)</label>
                                    <input
                                        type="text"
                                        value={formRef.data.slug}
                                        onChange={(e) => formRef.setData('slug', e.target.value)}
                                        placeholder="auto_generated_from_name"
                                        className="min-h-[38px] w-full rounded-xl border border-zinc-200 px-3 font-mono text-xs"
                                    />
                                    {formRef.errors.slug && <p className="text-xs text-rose-600">{formRef.errors.slug}</p>}
                                </div>
                            ) : (
                                <div className="space-y-1">
                                    <label className="block text-xs font-semibold text-zinc-700">Category</label>
                                    <select
                                        disabled={isSystemTemplate}
                                        value={formRef.data.category}
                                        onChange={(e) => formRef.setData('category', e.target.value)}
                                        className="min-h-[38px] w-full rounded-xl border border-zinc-200 bg-white px-3 text-sm disabled:bg-zinc-50"
                                    >
                                        {Object.entries(categories).map(([slug, label]) => (
                                            <option key={slug} value={slug}>{label}</option>
                                        ))}
                                    </select>
                                </div>
                            )}
                        </div>

                        {!tplObj && (
                            <div className="grid gap-3.5 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <label className="block text-xs font-semibold text-zinc-700">Category *</label>
                                    <select
                                        value={formRef.data.category}
                                        onChange={(e) => formRef.setData('category', e.target.value)}
                                        className="min-h-[38px] w-full rounded-xl border border-zinc-200 bg-white px-3 text-sm"
                                    >
                                        {Object.entries(categories).map(([slug, label]) => (
                                            <option key={slug} value={slug}>{label}</option>
                                        ))}
                                    </select>
                                </div>
                                <div className="space-y-1">
                                    <label className="block text-xs font-semibold text-zinc-700">Description</label>
                                    <input
                                        type="text"
                                        value={formRef.data.description}
                                        onChange={(e) => formRef.setData('description', e.target.value)}
                                        placeholder="Short explanation of when this email is sent"
                                        className="min-h-[38px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                                    />
                                </div>
                            </div>
                        )}

                        {tplObj && (
                            <div className="space-y-1">
                                <label className="block text-xs font-semibold text-zinc-700">Description</label>
                                <input
                                    type="text"
                                    value={formRef.data.description}
                                    onChange={(e) => formRef.setData('description', e.target.value)}
                                    className="min-h-[38px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                                />
                            </div>
                        )}

                        <div className="space-y-1">
                            <label className="block text-xs font-semibold text-zinc-700">Email Subject *</label>
                            <input
                                type="text"
                                required
                                value={formRef.data.subject}
                                onChange={(e) => formRef.setData('subject', e.target.value)}
                                placeholder="e.g. Welcome to {{platform_name}}"
                                className="min-h-[38px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                            />
                            {formRef.errors.subject && <p className="text-xs text-rose-600">{formRef.errors.subject}</p>}
                        </div>

                        <div className="space-y-1">
                            <label className="block text-xs font-semibold text-zinc-700">Email Heading</label>
                            <input
                                type="text"
                                value={formRef.data.heading}
                                onChange={(e) => formRef.setData('heading', e.target.value)}
                                placeholder="Displayed as the prominent headline inside the email card"
                                className="min-h-[38px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                            />
                        </div>

                        <div className="space-y-1.5">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <label className="block text-xs font-semibold text-zinc-700">Email Body *</label>
                                <span className="text-[11px] text-zinc-400">Click any field chip below to append into body</span>
                            </div>
                            <textarea
                                rows={6}
                                required
                                value={formRef.data.body}
                                onChange={(e) => formRef.setData('body', e.target.value)}
                                className="w-full rounded-xl border border-zinc-200 px-3 py-2 font-mono text-xs leading-relaxed"
                            />
                            {formRef.errors.body && <p className="text-xs text-rose-600">{formRef.errors.body}</p>}
                            {vars.length > 0 && (
                                <div className="flex flex-wrap gap-1.5 pt-1">
                                    {vars.map((v) => (
                                        <button
                                            key={v.key}
                                            type="button"
                                            onClick={() => insertVarIntoBody(formRef, v.key)}
                                            className="rounded-md border border-sky-200 bg-sky-50 px-2 py-0.5 font-mono text-[11px] font-semibold text-sky-800 hover:bg-sky-100"
                                            title={`Insert {{${v.key}}} (${v.label})`}
                                        >
                                            +{`{{${v.key}}}`}
                                        </button>
                                    ))}
                                </div>
                            )}
                        </div>

                        {(!tplObj || tplObj.slug !== 'two_factor_otp') && (
                            <div className="rounded-xl border border-zinc-200/80 bg-zinc-50/70 px-3.5 py-2.5">
                                <ToggleSwitch
                                    id={`tpl-active-${tplObj?.id || 'new'}`}
                                    checked={Boolean(formRef.data.is_active)}
                                    onChange={(next) => formRef.setData('is_active', next)}
                                    label="Template Enabled"
                                    description="When turned Off, emails using this template are skipped cleanly."
                                />
                            </div>
                        )}
                    </div>
                )}

                {activeFieldTab === 'button' && (
                    <div className="space-y-4">
                        <div className="grid gap-3.5 sm:grid-cols-2">
                            <div className="space-y-1">
                                <label className="block text-xs font-semibold text-zinc-700">Primary CTA Button Label</label>
                                <input
                                    type="text"
                                    value={formRef.data.cta_label}
                                    onChange={(e) => formRef.setData('cta_label', e.target.value)}
                                    placeholder="e.g. Open ShieldPax Portal (leave empty to hide button)"
                                    className="min-h-[38px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                                />
                            </div>
                            <div className="space-y-1">
                                <label className="block text-xs font-semibold text-zinc-700">CTA Button URL / Placeholder</label>
                                <input
                                    type="text"
                                    value={formRef.data.cta_url}
                                    onChange={(e) => formRef.setData('cta_url', e.target.value)}
                                    placeholder="{{action_url}} or https://..."
                                    className="min-h-[38px] w-full rounded-xl border border-zinc-200 px-3 font-mono text-xs"
                                />
                            </div>
                        </div>

                        <div className="space-y-1">
                            <label className="block text-xs font-semibold text-zinc-700">Template Footer Note</label>
                            <textarea
                                rows={3}
                                value={formRef.data.footer_note}
                                onChange={(e) => formRef.setData('footer_note', e.target.value)}
                                placeholder="Shown below the divider inside the email body (supports {{variables}})."
                                className="w-full rounded-xl border border-zinc-200 px-3 py-2 text-sm"
                            />
                        </div>
                    </div>
                )}

                {activeFieldTab === 'variables' && (
                    <div className="space-y-3">
                        <p className="text-xs text-zinc-500">
                            Every placeholder variable available for this template. Click Copy to paste into Subject, Heading, Body, CTA URL, or Footer Note.
                        </p>
                        <div className="divide-y divide-zinc-100 rounded-xl border border-zinc-200">
                            {vars.map((v, idx) => (
                                <div key={`${v.key}-${idx}`} className="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 text-xs">
                                    <div className="min-w-0">
                                        <code className="rounded bg-zinc-100 px-1.5 py-0.5 font-mono font-semibold text-zinc-900">
                                            {`{{${v.key}}}`}
                                        </code>
                                        <span className="ml-2 font-medium text-zinc-700">{v.label}</span>
                                        {v.sample && (
                                            <span className="ml-2 text-[11px] text-zinc-400">e.g. {v.sample}</span>
                                        )}
                                    </div>
                                    <div className="flex items-center gap-1.5">
                                        <button
                                            type="button"
                                            onClick={() => copyPlaceholder(v.key)}
                                            className="inline-flex items-center gap-1 rounded-md border border-zinc-200 bg-white px-2 py-1 text-[11px] font-semibold text-zinc-700 hover:bg-zinc-50"
                                        >
                                            {copiedVar === v.key ? <Check className="h-3 w-3 text-emerald-600" /> : <Copy className="h-3 w-3" />}
                                            <span>{copiedVar === v.key ? 'Copied' : 'Copy'}</span>
                                        </button>
                                        {!isSystemTemplate && (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    formRef.setData(
                                                        'available_variables',
                                                        vars.filter((_, i) => i !== idx)
                                                    )
                                                }
                                                className="inline-flex items-center rounded-md border border-rose-200 bg-white px-2 py-1 text-[11px] font-semibold text-rose-700 hover:bg-rose-50"
                                            >
                                                <Trash2 className="h-3 w-3" aria-hidden="true" />
                                            </button>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>

                        {!isSystemTemplate && (
                            <div className="rounded-xl border border-zinc-200/80 bg-zinc-50/70 p-3 space-y-2">
                                <p className="text-[11px] font-semibold text-zinc-700">Add Custom Variable Field</p>
                                <div className="grid gap-2 sm:grid-cols-3">
                                    <input
                                        type="text"
                                        value={newVarKey}
                                        onChange={(e) => setNewVarKey(e.target.value)}
                                        placeholder="field_key"
                                        className="min-h-[34px] rounded-lg border border-zinc-200 bg-white px-2.5 font-mono text-xs"
                                    />
                                    <input
                                        type="text"
                                        value={newVarLabel}
                                        onChange={(e) => setNewVarLabel(e.target.value)}
                                        placeholder="Field Label"
                                        className="min-h-[34px] rounded-lg border border-zinc-200 bg-white px-2.5 text-xs"
                                    />
                                    <div className="flex gap-1.5">
                                        <input
                                            type="text"
                                            value={newVarSample}
                                            onChange={(e) => setNewVarSample(e.target.value)}
                                            placeholder="Sample value"
                                            className="min-h-[34px] min-w-0 flex-1 rounded-lg border border-zinc-200 bg-white px-2.5 text-xs"
                                        />
                                        <button
                                            type="button"
                                            onClick={() => addCustomVariable(formRef)}
                                            className="rounded-lg bg-zinc-900 px-3 text-xs font-semibold text-white hover:bg-zinc-800"
                                        >
                                            Add
                                        </button>
                                    </div>
                                </div>
                            </div>
                        )}
                    </div>
                )}

                {activeFieldTab === 'preview' && (
                    <div className="space-y-3">
                        <div className="rounded-xl border border-zinc-200 bg-zinc-50 p-4">
                            <p className="mb-2 text-[11px] text-zinc-500">
                                <strong>Subject:</strong>{' '}
                                <span className="text-zinc-900">
                                    {substituteSample(formRef.data.subject, vars, settingsForm.data.mail_header_logo_text || appName)}
                                </span>
                            </p>
                            <div className="overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-xs">
                                <div
                                    className="flex items-center px-5 py-3.5 text-sm font-bold text-white"
                                    style={{ backgroundColor: settingsForm.data.mail_brand_color || '#09090b' }}
                                >
                                    <BrandLogo
                                        size="sm"
                                        dark
                                        name={settingsForm.data.mail_header_logo_text || appName}
                                    />
                                </div>
                                <div className="space-y-3 p-5 text-xs text-zinc-700">
                                    {formRef.data.heading && (
                                        <h4 className="text-base font-bold text-zinc-950">
                                            {substituteSample(formRef.data.heading, vars, settingsForm.data.mail_header_logo_text || appName)}
                                        </h4>
                                    )}
                                    <p className="whitespace-pre-line leading-relaxed">
                                        {substituteSample(formRef.data.body, vars, settingsForm.data.mail_header_logo_text || appName)}
                                    </p>
                                    {formRef.data.cta_label && formRef.data.cta_url && (
                                        <div className="pt-2">
                                            <span
                                                className="inline-block rounded-lg px-4 py-2 text-xs font-semibold text-white"
                                                style={{ backgroundColor: settingsForm.data.mail_brand_color || '#09090b' }}
                                            >
                                                {substituteSample(formRef.data.cta_label, vars, settingsForm.data.mail_header_logo_text || appName)}
                                            </span>
                                        </div>
                                    )}
                                    {formRef.data.footer_note && (
                                        <p className="border-t border-zinc-100 pt-3 text-[11px] text-zinc-500">
                                            {substituteSample(formRef.data.footer_note, vars, settingsForm.data.mail_header_logo_text || appName)}
                                        </p>
                                    )}
                                </div>
                                {settingsForm.data.mail_footer_text && (
                                    <div className="border-t border-zinc-100 bg-zinc-50 px-5 py-2.5 text-[10px] text-zinc-400">
                                        {settingsForm.data.mail_footer_text}
                                    </div>
                                )}
                            </div>
                        </div>

                        {tplObj && (
                            <div className="flex flex-wrap items-center gap-2 rounded-xl border border-zinc-200 bg-white p-3">
                                <input
                                    type="email"
                                    value={tplTestForm.data.test_email}
                                    onChange={(e) => tplTestForm.setData('test_email', e.target.value)}
                                    placeholder="test@example.com"
                                    className="min-h-[36px] min-w-[200px] flex-1 rounded-lg border border-zinc-200 px-3 text-xs"
                                />
                                <button
                                    type="button"
                                    disabled={tplTestForm.processing}
                                    onClick={() =>
                                        tplTestForm.post(`/email-settings/templates/${tplObj.id}/test`, { preserveScroll: true })
                                    }
                                    className="inline-flex min-h-[36px] items-center gap-1.5 rounded-lg border border-zinc-300 bg-white px-3 text-xs font-semibold text-zinc-800 hover:bg-zinc-50"
                                >
                                    <Send className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>Send Sample Email</span>
                                </button>
                            </div>
                        )}
                    </div>
                )}

                {allowDelete && tplObj && !tplObj.is_system && (
                    <div className="flex justify-start pt-1">
                        <button
                            type="button"
                            onClick={() => {
                                router.delete(`/email-settings/templates/${tplObj.id}`, {
                                    preserveScroll: true,
                                    onSuccess: () => setEditingTemplate(null),
                                });
                            }}
                            className="inline-flex items-center gap-1 text-xs font-semibold text-rose-600 hover:text-rose-700"
                        >
                            <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Delete Custom Template</span>
                        </button>
                    </div>
                )}
            </div>
        );
    };

    return (
        <AppLayout
            title="Email & Templates"
            subtitle="Centralized SMTP delivery, sender identity, global branding, and card-based customizable email templates."
            actions={
                isSettingsTab ? (
                    <button
                        type="submit"
                        form="email-settings-form"
                        disabled={settingsForm.processing}
                        className="inline-flex min-h-[38px] items-center gap-1.5 whitespace-nowrap rounded-xl bg-zinc-950 px-3.5 text-xs font-semibold text-white shadow-xs transition hover:bg-zinc-800 disabled:opacity-60"
                    >
                        <Save className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>{settingsForm.processing ? 'Saving…' : 'Save Email Settings'}</span>
                    </button>
                ) : (
                    <button
                        type="button"
                        onClick={() => {
                            setCreateFieldTab('content');
                            setShowCreateTemplate(true);
                        }}
                        className="inline-flex min-h-[38px] items-center gap-1.5 whitespace-nowrap rounded-xl bg-zinc-950 px-3.5 text-xs font-semibold text-white shadow-xs transition hover:bg-zinc-800"
                    >
                        <Plus className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Add Custom Template</span>
                    </button>
                )
            }
        >
            <Head title="Email & Templates" />

            <SettingsTabsLayout
                tabs={leftTabs}
                activeTab={activeSection}
                onChangeTab={setActiveSection}
                sidebarFooter={
                    <div className="px-2.5 py-1.5 text-[11px] text-zinc-500">
                        <p className="font-semibold text-zinc-700">Active Transport</p>
                        <p className="mt-0.5 truncate font-mono text-[11px] uppercase text-zinc-600">
                            {settingsForm.data.mail_mailer === 'smtp' && smtpProfiles.length > 0
                                ? (smtpProfiles.find((p) => p.is_default && p.is_active)?.name || smtpProfiles[0].name)
                                : settingsForm.data.mail_mailer === 'env'
                                  ? 'Server .env Default'
                                  : settingsForm.data.mail_mailer}
                        </p>
                        {settingsForm.data.mail_mailer === 'smtp' && smtpProfiles.filter((p) => p.is_active).length > 1 && (
                            <p className="mt-0.5 text-[10.5px] font-medium text-emerald-700">
                                {smtpProfiles.filter((p) => p.is_active).length} active SMTP servers
                                {settingsForm.data.mail_failover_enabled ? ' (failover on)' : ''}
                            </p>
                        )}
                    </div>
                }
            >
                {/* SETTINGS PANES (Left Categories: SMTP & Delivery | Sender & Branding) */}
                {isSettingsTab && (
                    <div className="space-y-6">
                    <form id="email-settings-form" onSubmit={handleSaveSettings} className="space-y-6">
                        {activeSection === 'delivery' && (
                            <>
                                <section className="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white">
                                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 px-6 py-4">
                                        <div className="flex items-center gap-3">
                                            <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-zinc-950 text-white">
                                                <Server className="h-4.5 w-4.5" aria-hidden="true" />
                                            </span>
                                            <div>
                                                <h2 className="text-sm font-semibold text-zinc-950">Outbound Mail &amp; SMTP Transport</h2>
                                                <p className="text-xs text-zinc-500">
                                                    Configure SMTP credentials for cPanel, SendGrid, Postmark, SES, or fall back to server `.env`.
                                                </p>
                                            </div>
                                        </div>
                                        <span className="rounded-full bg-zinc-100 px-2.5 py-1 text-[11px] font-semibold text-zinc-700 uppercase">
                                            {settingsForm.data.mail_mailer}
                                        </span>
                                    </div>

                                    <div className="space-y-5 p-6">
                                        {!settingsForm.data.mail_enable_notifications && (
                                            <div role="alert" className="flex items-start gap-2.5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-900">
                                                <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-rose-600" aria-hidden="true" />
                                                <div>
                                                    <p className="font-semibold">Outbound Registration &amp; User Welcome Emails Are Paused</p>
                                                    <p className="mt-0.5 text-rose-800">
                                                        &ldquo;Enable Platform Email Notifications&rdquo; is currently OFF. Turn it ON and save so Company Registration and Add User welcome emails deliver to users.
                                                    </p>
                                                </div>
                                            </div>
                                        )}

                                        {(settingsForm.data.mail_mailer === 'log' || (settingsForm.data.mail_mailer === 'env' && mailSettings?.env_mail_mailer === 'log')) && (
                                            <div role="alert" className="flex items-start gap-2.5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-950">
                                                <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-amber-600" aria-hidden="true" />
                                                <div>
                                                    <p className="font-semibold">Mail Driver Is Set to LOG (Test-Only Mode)</p>
                                                    <p className="mt-0.5 text-amber-900">
                                                        Emails are written to <code className="font-mono">storage/logs/laravel.log</code> instead of real inboxes. Switch Mail Driver to <strong>Custom SMTP Server</strong> and configure an SMTP provider below.
                                                    </p>
                                                </div>
                                            </div>
                                        )}

                                        {mailSettings?.from_address_is_placeholder && !settingsForm.data.mail_from_address && (
                                            <div role="alert" className="flex items-start gap-2.5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-950">
                                                <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-amber-600" aria-hidden="true" />
                                                <div>
                                                    <p className="font-semibold">
                                                        From Email Address Is Still Placeholder (<code className="font-mono">{mailSettings.effective_from_address || 'no-reply@example.com'}</code>)
                                                    </p>
                                                    <p className="mt-0.5 text-amber-900">
                                                        Shared-host cPanel Exim and cloud SMTP relays reject unverified <code className="font-mono">@example.com</code> senders. Open <strong>Sender &amp; Branding</strong> and enter a verified domain From Email Address.
                                                    </p>
                                                </div>
                                            </div>
                                        )}

                                        <div className="rounded-xl border border-zinc-200/80 bg-zinc-50/70 px-4 py-3">
                                            <ToggleSwitch
                                                id="mail-enable-notifs"
                                                checked={settingsForm.data.mail_enable_notifications}
                                                onChange={(next) => settingsForm.setData('mail_enable_notifications', next)}
                                                label="Enable Platform Email Notifications"
                                                description="Master toggle for workspace invitations, access requests, welcome emails, and alerts (2FA OTP codes always deliver when Email 2FA is active)."
                                            />
                                        </div>

                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <div className="space-y-1">
                                                <label htmlFor="em-driver" className="block text-xs font-semibold text-zinc-700">
                                                    Mail Driver
                                                </label>
                                                <select
                                                    id="em-driver"
                                                    value={settingsForm.data.mail_mailer}
                                                    onChange={(e) => settingsForm.setData('mail_mailer', e.target.value)}
                                                    className="min-h-[40px] w-full rounded-xl border border-zinc-200 bg-white px-3 text-sm"
                                                >
                                                    <option value="env">Use Server .env Configuration</option>
                                                    <option value="smtp">Custom SMTP Server (Recommended)</option>
                                                    <option value="sendmail">PHP / Server Sendmail</option>
                                                    <option value="log">Laravel Log (Testing Only)</option>
                                                </select>
                                            </div>
                                            <div className="space-y-1">
                                                <label htmlFor="em-timeout" className="block text-xs font-semibold text-zinc-700">
                                                    SMTP Connection Timeout (Seconds)
                                                </label>
                                                <input
                                                    id="em-timeout"
                                                    type="number"
                                                    min={5}
                                                    max={120}
                                                    value={settingsForm.data.mail_timeout}
                                                    onChange={(e) => settingsForm.setData('mail_timeout', Number(e.target.value) || 15)}
                                                    className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm tabular-nums"
                                                />
                                            </div>
                                        </div>

                                        {settingsForm.data.mail_mailer === 'env' && mailSettings?.env_is_loopback && (
                                            <div className="flex items-start gap-2.5 rounded-xl border border-amber-200 bg-amber-50/80 px-4 py-3 text-xs text-amber-950">
                                                <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-amber-600" aria-hidden="true" />
                                                <div className="space-y-1">
                                                    <p className="font-semibold">
                                                        Server <code className="font-mono">.env</code> points to local SMTP (<code className="font-mono">{mailSettings.env_mail_host}:{mailSettings.env_mail_port}</code>)
                                                    </p>
                                                    <p className="leading-relaxed text-amber-900">
                                                        ShieldPax automatically relaxes loopback TLS certificate verification to prevent cPanel <code className="font-mono">STARTTLS subjectAltName</code> errors. For reliable inbox delivery, add a dedicated SMTP provider below (Google / Gmail, AWS SES, Brevo, Mailgun, SendGrid, Postmark, or Zoho).
                                                    </p>
                                                </div>
                                            </div>
                                        )}

                                        {settingsForm.data.mail_mailer === 'smtp' && smtpProfiles.length === 0 && (
                                            <div className="space-y-4 rounded-xl border border-zinc-200/80 bg-zinc-50/70 p-4">
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <p className="text-xs font-semibold text-zinc-800">
                                                        Quick Single-SMTP Configuration
                                                    </p>
                                                    <div className="flex items-center gap-2">
                                                        <label htmlFor="em-preset" className="text-[11px] font-medium text-zinc-500">
                                                            Fill Preset:
                                                        </label>
                                                        <select
                                                            id="em-preset"
                                                            value={settingsForm.data.mail_provider}
                                                            onChange={(e) => applyLegacyPreset(e.target.value)}
                                                            className="min-h-[32px] rounded-lg border border-zinc-200 bg-white px-2.5 text-xs font-medium text-zinc-800"
                                                        >
                                                            {Object.values(smtpProviders).map((prov) => (
                                                                <option key={prov.id} value={prov.id}>{prov.name}</option>
                                                            ))}
                                                        </select>
                                                    </div>
                                                </div>

                                                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                                                    <div className="space-y-1 lg:col-span-2">
                                                        <label htmlFor="em-host" className="block text-xs font-semibold text-zinc-700">SMTP Host</label>
                                                        <input
                                                            id="em-host"
                                                            type="text"
                                                            autoCorrect="off"
                                                            autoCapitalize="none"
                                                            spellCheck={false}
                                                            value={settingsForm.data.mail_host}
                                                            onChange={(e) => settingsForm.setData('mail_host', e.target.value)}
                                                            placeholder="smtp.gmail.com / email-smtp.us-east-1.amazonaws.com"
                                                            className="min-h-[38px] w-full rounded-lg border border-zinc-200 bg-white px-3 font-mono text-xs"
                                                        />
                                                    </div>
                                                    <div className="space-y-1">
                                                        <label htmlFor="em-port" className="block text-xs font-semibold text-zinc-700">Port</label>
                                                        <input
                                                            id="em-port"
                                                            type="number"
                                                            min={1}
                                                            max={65535}
                                                            value={settingsForm.data.mail_port}
                                                            onChange={(e) => settingsForm.setData('mail_port', Number(e.target.value) || 587)}
                                                            className="min-h-[38px] w-full rounded-lg border border-zinc-200 bg-white px-3 text-sm tabular-nums"
                                                        />
                                                    </div>
                                                    <div className="space-y-1">
                                                        <label htmlFor="em-enc" className="block text-xs font-semibold text-zinc-700">Encryption</label>
                                                        <select
                                                            id="em-enc"
                                                            value={settingsForm.data.mail_encryption}
                                                            onChange={(e) => settingsForm.setData('mail_encryption', e.target.value)}
                                                            className="min-h-[38px] w-full rounded-lg border border-zinc-200 bg-white px-3 text-sm"
                                                        >
                                                            <option value="tls">STARTTLS (587)</option>
                                                            <option value="ssl">SSL / TLS (465)</option>
                                                            <option value="none">None (Plain)</option>
                                                        </select>
                                                    </div>
                                                    <div className="space-y-1">
                                                        <label htmlFor="em-user" className="block text-xs font-semibold text-zinc-700">SMTP Username</label>
                                                        <input
                                                            id="em-user"
                                                            type="text"
                                                            autoCorrect="off"
                                                            autoCapitalize="none"
                                                            spellCheck={false}
                                                            value={settingsForm.data.mail_username}
                                                            onChange={(e) => settingsForm.setData('mail_username', e.target.value)}
                                                            placeholder="smtp-user"
                                                            className="min-h-[38px] w-full rounded-lg border border-zinc-200 bg-white px-3 font-mono text-xs"
                                                        />
                                                    </div>
                                                    <div className="space-y-1 sm:col-span-2 lg:col-span-5">
                                                        <div className="flex items-center justify-between gap-2">
                                                            <label htmlFor="em-pass" className="block text-xs font-semibold text-zinc-700">
                                                                SMTP Password / App Key{' '}
                                                                {mailSettings?.mail_password_set && (
                                                                    <span className="font-semibold text-emerald-700">(Encrypted &amp; saved)</span>
                                                                )}
                                                            </label>
                                                            {mailSettings?.mail_password_set && (
                                                                <label className="inline-flex items-center gap-1.5 text-xs text-zinc-500">
                                                                    <input
                                                                        type="checkbox"
                                                                        checked={settingsForm.data.clear_mail_password}
                                                                        onChange={(e) => settingsForm.setData('clear_mail_password', e.target.checked)}
                                                                    />
                                                                    <span>Clear saved password</span>
                                                                </label>
                                                            )}
                                                        </div>
                                                        <PasswordInput
                                                            id="em-pass"
                                                            autoComplete="new-password"
                                                            value={settingsForm.data.mail_password}
                                                            onChange={(e) => settingsForm.setData('mail_password', e.target.value)}
                                                            placeholder={
                                                                mailSettings?.mail_password_set
                                                                    ? 'Leave blank to keep encrypted password'
                                                                    : 'Enter SMTP password or provider API key'
                                                            }
                                                            className="min-h-[38px] w-full rounded-lg border border-zinc-200 bg-white px-3 font-mono text-xs"
                                                        />
                                                    </div>
                                                </div>

                                                <div className="border-t border-zinc-200/70 pt-3">
                                                    <ToggleSwitch
                                                        id="em-verify-peer"
                                                        checked={Boolean(settingsForm.data.mail_verify_peer)}
                                                        onChange={(next) => settingsForm.setData('mail_verify_peer', next)}
                                                        label="Verify TLS Server Certificate"
                                                        description="Keep enabled for Google, AWS SES, Brevo, SendGrid, and Postmark. Disable for cPanel shared-host SMTP certs or localhost/127.0.0.1 relays."
                                                    />
                                                </div>
                                            </div>
                                        )}
                                    </div>
                                </section>
                            </>
                        )}

                        {activeSection === 'sender' && (
                            <section className="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white">
                                <div className="flex items-center gap-3 border-b border-zinc-100 px-6 py-4">
                                    <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-zinc-950 text-white">
                                        <Palette className="h-4.5 w-4.5" aria-hidden="true" />
                                    </span>
                                    <div>
                                        <h2 className="text-sm font-semibold text-zinc-950">Sender Identity, Reply-To &amp; Email Branding</h2>
                                        <p className="text-xs text-zinc-500">
                                            Applied globally across all system and custom email templates.
                                        </p>
                                    </div>
                                </div>

                                <div className="space-y-5 p-6">
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="space-y-1">
                                            <label htmlFor="em-from-addr" className="block text-xs font-semibold text-zinc-700">From Email Address</label>
                                            <input
                                                id="em-from-addr"
                                                type="email"
                                                value={settingsForm.data.mail_from_address}
                                                onChange={(e) => settingsForm.setData('mail_from_address', e.target.value)}
                                                placeholder="no-reply@shieldpass.app"
                                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                                            />
                                        </div>
                                        <div className="space-y-1">
                                            <label htmlFor="em-from-name" className="block text-xs font-semibold text-zinc-700">From Display Name</label>
                                            <input
                                                id="em-from-name"
                                                type="text"
                                                value={settingsForm.data.mail_from_name}
                                                onChange={(e) => settingsForm.setData('mail_from_name', e.target.value)}
                                                placeholder={appName || 'ShieldPax'}
                                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                                            />
                                        </div>
                                        <div className="space-y-1">
                                            <label htmlFor="em-reply-addr" className="block text-xs font-semibold text-zinc-700">Reply-To Address</label>
                                            <input
                                                id="em-reply-addr"
                                                type="email"
                                                value={settingsForm.data.mail_reply_to_address}
                                                onChange={(e) => settingsForm.setData('mail_reply_to_address', e.target.value)}
                                                placeholder="support@shieldpass.app"
                                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                                            />
                                        </div>
                                        <div className="space-y-1">
                                            <label htmlFor="em-reply-name" className="block text-xs font-semibold text-zinc-700">Reply-To Name</label>
                                            <input
                                                id="em-reply-name"
                                                type="text"
                                                value={settingsForm.data.mail_reply_to_name}
                                                onChange={(e) => settingsForm.setData('mail_reply_to_name', e.target.value)}
                                                placeholder={`${appName || 'ShieldPax'} Support Desk`}
                                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                                            />
                                        </div>
                                        <div className="space-y-1">
                                            <label htmlFor="em-support" className="block text-xs font-semibold text-zinc-700">Security Support Email (`{`{{support_email}}`}`)</label>
                                            <input
                                                id="em-support"
                                                type="email"
                                                value={settingsForm.data.support_email}
                                                onChange={(e) => settingsForm.setData('support_email', e.target.value)}
                                                placeholder="security@shieldpass.app"
                                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                                            />
                                        </div>
                                        <div className="space-y-1">
                                            <label htmlFor="em-header-txt" className="block text-xs font-semibold text-zinc-700">Email Header Brand Text</label>
                                            <input
                                                id="em-header-txt"
                                                type="text"
                                                value={settingsForm.data.mail_header_logo_text}
                                                onChange={(e) => settingsForm.setData('mail_header_logo_text', e.target.value)}
                                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                                            />
                                        </div>
                                    </div>

                                    <div className="grid gap-4 border-t border-zinc-100 pt-4 sm:grid-cols-3">
                                        <div className="space-y-1">
                                            <label htmlFor="em-color" className="block text-xs font-semibold text-zinc-700">Header &amp; Button Brand Color</label>
                                            <div className="flex items-center gap-2">
                                                <input
                                                    type="color"
                                                    value={settingsForm.data.mail_brand_color || '#09090b'}
                                                    onChange={(e) => settingsForm.setData('mail_brand_color', e.target.value)}
                                                    className="h-10 w-12 cursor-pointer rounded-lg border border-zinc-200 bg-white p-1"
                                                />
                                                <input
                                                    id="em-color"
                                                    type="text"
                                                    value={settingsForm.data.mail_brand_color}
                                                    onChange={(e) => settingsForm.setData('mail_brand_color', e.target.value)}
                                                    className="min-h-[40px] flex-1 rounded-xl border border-zinc-200 px-3 font-mono text-xs"
                                                />
                                            </div>
                                        </div>
                                        <div className="space-y-1 sm:col-span-2">
                                            <label htmlFor="em-footer" className="block text-xs font-semibold text-zinc-700">Global Email Footer Disclaimer</label>
                                            <input
                                                id="em-footer"
                                                type="text"
                                                value={settingsForm.data.mail_footer_text}
                                                onChange={(e) => settingsForm.setData('mail_footer_text', e.target.value)}
                                                placeholder={`Sent securely by ${appName || 'ShieldPax'}.`}
                                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                                            />
                                        </div>
                                    </div>
                                </div>
                            </section>
                        )}
                    </form>

                    {activeSection === 'delivery' && (
                        <>
                            {/* Multi-SMTP Connections Manager (outside main form to avoid nested <form> modals) */}
                            <SmtpProfilesPanel
                                profiles={smtpProfiles}
                                providers={smtpProviders}
                                failoverEnabled={settingsForm.data.mail_failover_enabled}
                                onToggleFailover={(next) => settingsForm.setData('mail_failover_enabled', next)}
                                defaultTestEmail={testForm.data.test_email}
                            />

                            {/* Quick Test Email Dispatch */}
                            <section className="rounded-2xl border border-zinc-200/80 bg-white p-6">
                                <h3 className="text-sm font-semibold text-zinc-950">Verify Outbound Email Delivery</h3>
                                <p className="mt-0.5 text-xs text-zinc-500">
                                    Save any transport changes above, then dispatch a test email using the active transport (with failover) or a specific SMTP server.
                                </p>
                                <div className="mt-4 flex flex-wrap items-end gap-3">
                                    <div className="min-w-[220px] flex-1 space-y-1">
                                        <label htmlFor="em-test-addr" className="block text-xs font-semibold text-zinc-700">
                                            Test Recipient Email
                                        </label>
                                        <input
                                            id="em-test-addr"
                                            type="email"
                                            autoCorrect="off"
                                            autoCapitalize="none"
                                            spellCheck={false}
                                            value={testForm.data.test_email}
                                            onChange={(e) => testForm.setData('test_email', e.target.value)}
                                            placeholder="admin@yourdomain.com"
                                            className="min-h-[38px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                                        />
                                    </div>
                                    {smtpProfiles.length > 0 && (
                                        <div className="min-w-[200px] space-y-1">
                                            <label htmlFor="em-test-profile" className="block text-xs font-semibold text-zinc-700">
                                                SMTP Server to Test
                                            </label>
                                            <select
                                                id="em-test-profile"
                                                value={testForm.data.smtp_profile_id}
                                                onChange={(e) => testForm.setData('smtp_profile_id', e.target.value)}
                                                className="min-h-[38px] w-full rounded-xl border border-zinc-200 bg-white px-3 text-xs font-medium text-zinc-800"
                                            >
                                                <option value="">Active Primary (with Failover)</option>
                                                {smtpProfiles.map((p) => (
                                                    <option key={p.id} value={p.id}>
                                                        {p.name} ({p.provider_label})
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                    )}
                                    <button
                                        type="button"
                                        disabled={testForm.processing}
                                        onClick={handleSendGlobalTest}
                                        className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl border border-zinc-300 bg-white px-4 text-xs font-semibold text-zinc-800 hover:bg-zinc-50 disabled:opacity-60"
                                    >
                                        <Send className="h-3.5 w-3.5" aria-hidden="true" />
                                        <span>{testForm.processing ? 'Sending…' : 'Send Test Email'}</span>
                                    </button>
                                </div>
                            </section>
                        </>
                    )}
                    </div>
                )}

                {/* TEMPLATES CARD GRID PANE */}
                {activeSection === 'templates' && (
                    <div className="space-y-4">
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-zinc-200/80 bg-white p-4">
                            <div className="relative min-w-[200px] flex-1">
                                <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                                <input
                                    type="search"
                                    value={templateSearch}
                                    onChange={(e) => setTemplateSearch(e.target.value)}
                                    placeholder="Search templates by name, slug, or subject…"
                                    className="min-h-[38px] w-full rounded-xl border border-zinc-200 pr-3 pl-9 text-xs"
                                />
                            </div>
                            <div className="flex flex-wrap gap-1.5">
                                <button
                                    type="button"
                                    onClick={() => setCategoryFilter('all')}
                                    className={`rounded-full px-3 py-1 text-[11px] font-semibold transition ${
                                        categoryFilter === 'all'
                                            ? 'bg-zinc-950 text-white'
                                            : 'border border-zinc-200 bg-white text-zinc-600 hover:bg-zinc-50'
                                    }`}
                                >
                                    All ({templates.length})
                                </button>
                                {Object.entries(categories).map(([slug, label]) => (
                                    <button
                                        key={slug}
                                        type="button"
                                        onClick={() => setCategoryFilter(slug)}
                                        className={`rounded-full px-3 py-1 text-[11px] font-semibold transition ${
                                            categoryFilter === slug
                                                ? 'bg-zinc-950 text-white'
                                                : 'border border-zinc-200 bg-white text-zinc-600 hover:bg-zinc-50'
                                        }`}
                                    >
                                        {label}
                                    </button>
                                ))}
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            {filteredTemplates.map((tpl) => (
                                <article
                                    key={tpl.id}
                                    className="flex flex-col justify-between rounded-2xl border border-zinc-200/80 bg-white p-5 shadow-2xs transition hover:border-zinc-300 hover:shadow-sm"
                                >
                                    <div className="space-y-3">
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="flex items-center gap-2.5 min-w-0">
                                                <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-zinc-100 text-zinc-700">
                                                    <Mail className="h-4.5 w-4.5" aria-hidden="true" />
                                                </span>
                                                <div className="min-w-0">
                                                    <h3 className="truncate text-sm font-semibold text-zinc-950">{tpl.name}</h3>
                                                    <div className="mt-0.5 flex flex-wrap items-center gap-1.5">
                                                        <code className="rounded bg-zinc-100 px-1.5 py-0.5 font-mono text-[10px] text-zinc-600">
                                                            {tpl.slug}
                                                        </code>
                                                        <span className="rounded-full bg-sky-50 px-2 py-0.5 text-[10px] font-semibold text-sky-800">
                                                            {categories[tpl.category] || tpl.category}
                                                        </span>
                                                        {!tpl.is_system && (
                                                            <span className="inline-flex items-center gap-0.5 rounded-full bg-indigo-50 px-2 py-0.5 text-[10px] font-semibold text-indigo-700">
                                                                <Sparkles className="h-2.5 w-2.5" aria-hidden="true" />
                                                                Custom
                                                            </span>
                                                        )}
                                                    </div>
                                                </div>
                                            </div>
                                            <span
                                                className={`shrink-0 rounded-full px-2 py-0.5 text-[10px] font-semibold ${
                                                    tpl.is_active
                                                        ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200'
                                                        : 'bg-zinc-100 text-zinc-500 ring-1 ring-zinc-200'
                                                }`}
                                            >
                                                {tpl.is_active ? 'Active' : 'Disabled'}
                                            </span>
                                        </div>

                                        {tpl.description && (
                                            <p className="text-xs leading-relaxed text-zinc-500">{tpl.description}</p>
                                        )}

                                        <div className="rounded-xl border border-zinc-100 bg-zinc-50/70 px-3 py-2 text-[11px]">
                                            <span className="font-semibold text-zinc-500">Subject: </span>
                                            <span className="font-medium text-zinc-800">{tpl.subject}</span>
                                        </div>

                                        {tpl.available_variables?.length > 0 && (
                                            <div className="flex flex-wrap gap-1">
                                                {tpl.available_variables.slice(0, 5).map((v) => (
                                                    <span
                                                        key={v.key}
                                                        className="rounded border border-zinc-200 bg-white px-1.5 py-0.5 font-mono text-[10px] text-zinc-600"
                                                    >
                                                        {`{{${v.key}}}`}
                                                    </span>
                                                ))}
                                                {tpl.available_variables.length > 5 && (
                                                    <span className="rounded bg-zinc-100 px-1.5 py-0.5 text-[10px] font-semibold text-zinc-500">
                                                        +{tpl.available_variables.length - 5} fields
                                                    </span>
                                                )}
                                            </div>
                                        )}
                                    </div>

                                    <div className="mt-4 flex items-center justify-between gap-2 border-t border-zinc-100 pt-3">
                                        <span className="text-[11px] text-zinc-400">
                                            {tpl.updated_at ? `Updated ${formatDateTime(tpl.updated_at)}` : 'System default'}
                                        </span>
                                        <div className="flex items-center gap-1.5">
                                            {tpl.is_system && (
                                                <button
                                                    type="button"
                                                    onClick={() => router.post(`/email-settings/templates/${tpl.id}/reset`, {}, { preserveScroll: true })}
                                                    title="Reset to default"
                                                    className="inline-flex h-8 items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2.5 text-[11px] font-semibold text-zinc-600 hover:bg-zinc-50"
                                                >
                                                    <RotateCcw className="h-3 w-3" aria-hidden="true" />
                                                    <span>Reset</span>
                                                </button>
                                            )}
                                            <button
                                                type="button"
                                                onClick={() => openEditTemplate(tpl)}
                                                className="inline-flex h-8 items-center gap-1 rounded-lg bg-zinc-950 px-3 text-[11px] font-semibold text-white hover:bg-zinc-800"
                                            >
                                                <Pencil className="h-3 w-3" aria-hidden="true" />
                                                <span>Edit Template</span>
                                            </button>
                                        </div>
                                    </div>
                                </article>
                            ))}
                        </div>
                    </div>
                )}
            </SettingsTabsLayout>

            {/* Edit Template Modal (Per-Template Field Tabs) */}
            <ModalDialog
                open={Boolean(editingTemplate)}
                onClose={() => setEditingTemplate(null)}
                title={`Edit Template — ${editingTemplate?.name || ''}`}
                description={`Slug: ${editingTemplate?.slug || ''} • Customize subject, body, button, footer, and inspect all available variables.`}
                maxWidth="max-w-3xl"
            >
                <form onSubmit={handleUpdateTemplate} className="space-y-4">
                    {renderTemplateFieldTabs(
                        editForm,
                        editorFieldTab,
                        setEditorFieldTab,
                        Boolean(editingTemplate?.is_system),
                        true,
                        editingTemplate
                    )}

                    <div className="flex justify-end gap-2 border-t border-zinc-100 pt-4">
                        <button
                            type="button"
                            onClick={() => setEditingTemplate(null)}
                            className="min-h-[38px] rounded-xl border border-zinc-200 px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={editForm.processing}
                            className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800 disabled:opacity-60"
                        >
                            <Save className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>{editForm.processing ? 'Saving…' : 'Save Template'}</span>
                        </button>
                    </div>
                </form>
            </ModalDialog>

            {/* Create Custom Email Template Modal */}
            <ModalDialog
                open={showCreateTemplate}
                onClose={() => setShowCreateTemplate(false)}
                title="Add Custom Email Template"
                description="Create a reusable branded email template with custom placeholder fields and live preview."
                maxWidth="max-w-3xl"
            >
                <form onSubmit={handleCreateTemplate} className="space-y-4">
                    {renderTemplateFieldTabs(createForm, createFieldTab, setCreateFieldTab, false, false, null)}

                    <div className="flex justify-end gap-2 border-t border-zinc-100 pt-4">
                        <button
                            type="button"
                            onClick={() => setShowCreateTemplate(false)}
                            className="min-h-[38px] rounded-xl border border-zinc-200 px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={createForm.processing}
                            className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800 disabled:opacity-60"
                        >
                            <Plus className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>{createForm.processing ? 'Creating…' : 'Create Template'}</span>
                        </button>
                    </div>
                </form>
            </ModalDialog>
        </AppLayout>
    );
}
