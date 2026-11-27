import { useState } from 'react';
import { Check, Clock, ExternalLink, KeyRound, Lock, RefreshCw, ShieldAlert, ShieldCheck, SlidersHorizontal, UserX } from 'lucide-react';
import ToggleSwitch from '@/Components/ToggleSwitch';

const DURATION_PRESETS = [
    { minutes: 60, label: '1 hr' },
    { minutes: 300, label: '5 hrs' },
    { minutes: 720, label: '12 hr' },
    { minutes: 1440, label: '1 day' },
    { minutes: 10080, label: '7 day' },
    { minutes: 21600, label: '15 day' },
    { minutes: 43200, label: '1 month' },
    { minutes: 129600, label: '3 month' },
    { minutes: 259200, label: '6 month' },
];

const UNIT_MULTIPLIERS = {
    minutes: 1,
    hours: 60,
    days: 1440,
    months: 43200,
};

function decomposeMinutes(totalMinutes) {
    const mins = Math.max(5, Number(totalMinutes) || 60);
    if (mins % 43200 === 0) return { amount: mins / 43200, unit: 'months' };
    if (mins % 1440 === 0) return { amount: mins / 1440, unit: 'days' };
    if (mins % 60 === 0) return { amount: mins / 60, unit: 'hours' };
    return { amount: mins, unit: 'minutes' };
}

export function formatMinutesLabel(minutes) {
    const mins = Number(minutes) || 60;
    if (mins < 60) return `${mins} min`;
    if (mins % 43200 === 0) {
        const months = mins / 43200;
        return months === 1 ? '1 month' : `${months} months`;
    }
    if (mins % 1440 === 0) {
        const days = mins / 1440;
        return days === 1 ? '1 day' : `${days} days`;
    }
    if (mins % 60 === 0) {
        const hrs = mins / 60;
        return hrs === 1 ? '1 hr' : `${hrs} hrs`;
    }
    const hrs = Math.floor(mins / 60);
    const rem = mins % 60;
    return `${hrs}h ${rem}m`;
}

function DurationPillPicker({
    id,
    value,
    minMinutes = 15,
    maxMinutes = 525600,
    tone = 'sky',
    readOnly = false,
    onChange,
}) {
    const numValue = Number(value) || 60;
    const isPreset = DURATION_PRESETS.some((p) => p.minutes === numValue);
    const [customOpen, setCustomOpen] = useState(!isPreset);
    const initialDecomposed = decomposeMinutes(numValue);
    const [customUnit, setCustomUnit] = useState(initialDecomposed.unit);

    const activeToneClass =
        tone === 'rose'
            ? 'border-rose-600 bg-rose-600 text-white'
            : 'border-sky-600 bg-sky-600 text-white';

    const showCustom = customOpen || !isPreset;
    const currentAmount = Math.max(1, Math.round(numValue / (UNIT_MULTIPLIERS[customUnit] || 1)));

    const applyCustom = (nextAmount, nextUnit) => {
        const mult = UNIT_MULTIPLIERS[nextUnit] || 1;
        const rawMins = Math.round((Number(nextAmount) || 1) * mult);
        const clamped = Math.max(minMinutes, Math.min(maxMinutes, rawMins));
        onChange(clamped);
    };

    return (
        <div className="space-y-2.5">
            <div className="flex flex-wrap items-center gap-1.5">
                {DURATION_PRESETS.map((preset) => {
                    const active = !customOpen && numValue === preset.minutes;
                    return (
                        <button
                            key={preset.minutes}
                            type="button"
                            disabled={readOnly}
                            aria-pressed={active}
                            onClick={() => {
                                setCustomOpen(false);
                                onChange(preset.minutes);
                            }}
                            className={`min-h-[30px] rounded-lg border px-2.5 text-[11px] font-semibold transition ${
                                active
                                    ? activeToneClass
                                    : 'border-zinc-200 bg-white text-zinc-600 hover:border-zinc-300 hover:bg-zinc-50'
                            }`}
                        >
                            {preset.label}
                        </button>
                    );
                })}

                <button
                    type="button"
                    disabled={readOnly}
                    aria-pressed={showCustom}
                    onClick={() => {
                        const dec = decomposeMinutes(numValue);
                        setCustomUnit(dec.unit);
                        setCustomOpen(true);
                    }}
                    className={`inline-flex min-h-[30px] items-center gap-1 rounded-lg border px-2.5 text-[11px] font-semibold transition ${
                        showCustom
                            ? activeToneClass
                            : 'border-zinc-200 bg-white text-zinc-600 hover:border-zinc-300 hover:bg-zinc-50'
                    }`}
                >
                    <SlidersHorizontal className="h-3 w-3" aria-hidden="true" />
                    <span>Custom</span>
                </button>
            </div>

            {showCustom && (
                <div className="flex flex-wrap items-center gap-2 rounded-lg border border-zinc-200/80 bg-white p-2.5">
                    <label htmlFor={id} className="text-[11px] font-semibold text-zinc-600">
                        Custom interval:
                    </label>
                    <input
                        id={id}
                        type="number"
                        min={1}
                        max={Math.floor(maxMinutes / (UNIT_MULTIPLIERS[customUnit] || 1))}
                        disabled={readOnly}
                        value={currentAmount}
                        onChange={(e) => applyCustom(e.target.value, customUnit)}
                        className="min-h-[32px] w-24 rounded-lg border border-zinc-200 bg-white px-2.5 text-xs font-medium text-zinc-900 tabular-nums"
                    />
                    <select
                        aria-label="Custom duration unit"
                        disabled={readOnly}
                        value={customUnit}
                        onChange={(e) => {
                            const nextUnit = e.target.value;
                            setCustomUnit(nextUnit);
                            applyCustom(currentAmount, nextUnit);
                        }}
                        className="min-h-[32px] rounded-lg border border-zinc-200 bg-white px-2.5 text-xs font-medium text-zinc-800"
                    >
                        <option value="minutes">Minutes</option>
                        <option value="hours">Hours</option>
                        <option value="days">Days</option>
                        <option value="months">Months (30d)</option>
                    </select>
                    <span className="text-[11px] text-zinc-400 tabular-nums">
                        ({numValue.toLocaleString()} min • max 365 days)
                    </span>
                </div>
            )}
        </div>
    );
}

export default function WpSecurityPolicyCard({
    idPrefix = 'wp-sec',
    title = 'WordPress Security Shield',
    subtitle = 'Control WordPress user locks, scheduled password rotation, ephemeral sessions, and direct wp-login.php protection.',
    data,
    setData,
    errors = {},
    wpRoles = {},
    isCompanyOverride = false,
    globalPolicy = null,
    readOnly = false,
    footer = null,
}) {
    const roleEntries = Object.entries(wpRoles);
    const selectedRoles = Array.isArray(data.wp_password_rotation_roles) ? data.wp_password_rotation_roles : [];
    const overrideEnabled = isCompanyOverride ? Boolean(data.wp_policy_override) : true;
    const rotationEnabled = Boolean(data.wp_password_rotation_enabled);
    const sessionDestroyEnabled = Boolean(data.wp_session_destroy_after_login);
    const blockLoginEnabled = Boolean(data.wp_block_login_page);
    const blockWpUserMgmtEnabled = Boolean(data.wp_block_user_management ?? true);

    const toggleRole = (slug) => {
        if (readOnly) return;
        const exists = selectedRoles.includes(slug);
        const next = exists ? selectedRoles.filter((r) => r !== slug) : [...selectedRoles, slug];
        setData('wp_password_rotation_roles', next);
    };

    const selectAllRoles = () => {
        if (readOnly) return;
        setData('wp_password_rotation_roles', roleEntries.map(([slug]) => slug));
    };

    const selectCoreRoles = () => {
        if (readOnly) return;
        const core = ['administrator', 'editor', 'author', 'contributor'].filter((slug) =>
            roleEntries.some(([k]) => k === slug)
        );
        setData('wp_password_rotation_roles', core);
    };

    const anyActive = rotationEnabled || sessionDestroyEnabled || blockLoginEnabled || blockWpUserMgmtEnabled;

    const activeBadgeLabel = isCompanyOverride && !overrideEnabled
        ? 'Inheriting Global Policy'
        : anyActive
          ? 'Protection Active'
          : 'Disabled';

    const activeBadgeTone = isCompanyOverride && !overrideEnabled
        ? 'bg-sky-50 text-sky-700 ring-sky-200'
        : anyActive
          ? 'bg-emerald-50 text-emerald-700 ring-emerald-200'
          : 'bg-zinc-100 text-zinc-600 ring-zinc-200';

    return (
        <section className="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 px-6 py-4">
                <div className="flex items-center gap-3">
                    <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-zinc-950 text-white">
                        <KeyRound className="h-4.5 w-4.5" aria-hidden="true" />
                    </span>
                    <div>
                        <h2 className="text-sm font-semibold text-zinc-950">{title}</h2>
                        <p className="text-xs text-zinc-500">{subtitle}</p>
                    </div>
                </div>
                <span className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold ring-1 ${activeBadgeTone}`}>
                    <ShieldCheck className="h-3.5 w-3.5" aria-hidden="true" />
                    <span>{activeBadgeLabel}</span>
                </span>
            </div>

            <div className="divide-y divide-zinc-100 px-6">
                {/* Optional Company-Level Override Master Toggle */}
                {isCompanyOverride && (
                    <div className="py-4">
                        <ToggleSwitch
                            id={`${idPrefix}-override`}
                            checked={Boolean(data.wp_policy_override)}
                            disabled={readOnly}
                            onChange={(next) => setData('wp_policy_override', next)}
                            label="Override Global WordPress Security Settings"
                            description="When Off, all websites in this company automatically inherit the server-wide Global Settings. Turn On to define custom password rotation, session duration, wp-login.php shield, and WP user lock rules for this company."
                            badge={
                                <span className="rounded bg-indigo-50 px-1.5 py-0.5 text-[10px] font-semibold text-indigo-700">
                                    Company Override
                                </span>
                            }
                        />

                        {!overrideEnabled && globalPolicy && (
                            <div className="mt-4 rounded-xl border border-sky-200/80 bg-sky-50/50 p-4 text-xs text-sky-950">
                                <p className="font-semibold">Currently Inheriting Server Global Policy:</p>
                                <div className="mt-2 grid gap-2 sm:grid-cols-2">
                                    <div className="rounded-lg border border-sky-200/70 bg-white/80 p-2.5">
                                        <p className="text-[11px] font-semibold text-zinc-600">WP Password Rotation</p>
                                        <p className="mt-0.5 font-semibold text-zinc-950">
                                            {globalPolicy.wp_password_rotation_enabled
                                                ? `ON — Every ${formatMinutesLabel(globalPolicy.wp_password_rotation_interval_minutes)}`
                                                : 'OFF'}
                                        </p>
                                        {globalPolicy.wp_password_rotation_enabled && (
                                            <div className="mt-1.5 flex flex-wrap gap-1">
                                                {(globalPolicy.wp_password_rotation_roles || []).map((slug) => (
                                                    <span
                                                        key={slug}
                                                        className="rounded-full bg-zinc-900 px-2 py-0.5 text-[10px] font-semibold text-white"
                                                    >
                                                        {wpRoles[slug] || slug}
                                                    </span>
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                    <div className="rounded-lg border border-sky-200/70 bg-white/80 p-2.5">
                                        <p className="text-[11px] font-semibold text-zinc-600">Login Session Destroyer</p>
                                        <p className="mt-0.5 font-semibold text-zinc-950">
                                            {globalPolicy.wp_session_destroy_after_login
                                                ? `ON — Auto-destroy after ${formatMinutesLabel(globalPolicy.wp_session_ttl_minutes)} & on logout`
                                                : 'OFF (Standard WP session)'}
                                        </p>
                                    </div>
                                    <div className="rounded-lg border border-sky-200/70 bg-white/80 p-2.5">
                                        <p className="text-[11px] font-semibold text-zinc-600">WP Login Page Block (`wp-login.php`)</p>
                                        <p className="mt-0.5 font-semibold text-zinc-950">
                                            {globalPolicy.wp_block_login_page
                                                ? `ON — "${globalPolicy.wp_block_login_title || 'Direct WordPress Login Disabled'}"`
                                                : 'OFF (Direct wp-login.php allowed)'}
                                        </p>
                                    </div>
                                    <div className="rounded-lg border border-sky-200/70 bg-white/80 p-2.5">
                                        <p className="text-[11px] font-semibold text-zinc-600">WordPress User Creation &amp; Editing</p>
                                        <p className="mt-0.5 font-semibold text-zinc-950">
                                            {globalPolicy.wp_block_user_management !== false
                                                ? 'BLOCKED — WP users cannot be customized locally'
                                                : 'ALLOWED'}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        )}
                    </div>
                )}

                {overrideEnabled && (
                    <>
                        {/* 1. Rotate WP Passwords On/Off + Role Pills + Rotation Duration */}
                        <div className="py-5 space-y-4">
                            <ToggleSwitch
                                id={`${idPrefix}-rotate`}
                                checked={rotationEnabled}
                                disabled={readOnly}
                                onChange={(next) => {
                                    setData((prev) => ({
                                        ...prev,
                                        wp_password_rotation_enabled: next,
                                        wp_password_rotation_roles:
                                            next && (!prev.wp_password_rotation_roles || prev.wp_password_rotation_roles.length === 0)
                                                ? ['administrator', 'editor', 'author', 'contributor'].filter((slug) =>
                                                      roleEntries.some(([k]) => k === slug)
                                                  )
                                                : prev.wp_password_rotation_roles,
                                    }));
                                }}
                                label="Rotate WordPress User Passwords Automatically"
                                description="Automatically scrambles WordPress account passwords for the selected roles at the chosen rotation interval so static or leaked passwords cannot be reused."
                                badge={
                                    <span className="inline-flex items-center gap-1 rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-semibold text-amber-800">
                                        <RefreshCw className="h-2.5 w-2.5" aria-hidden="true" />
                                        Auto-Rotate
                                    </span>
                                }
                            />

                            {rotationEnabled && (
                                <div className="space-y-4 rounded-xl border border-zinc-200/80 bg-zinc-50/70 p-4">
                                    {/* Selectable WordPress Role Pills */}
                                    <div className="space-y-2">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <span className="text-xs font-semibold text-zinc-800">
                                                Select WordPress Roles to Rotate ({selectedRoles.length} selected)
                                            </span>
                                            {!readOnly && (
                                                <div className="flex items-center gap-2 text-[11px]">
                                                    <button
                                                        type="button"
                                                        onClick={selectCoreRoles}
                                                        className="font-semibold text-sky-700 hover:underline"
                                                    >
                                                        Admin, Editor, Author, Contributor
                                                    </button>
                                                    <span className="text-zinc-300">|</span>
                                                    <button
                                                        type="button"
                                                        onClick={selectAllRoles}
                                                        className="font-semibold text-zinc-600 hover:underline"
                                                    >
                                                        Select All
                                                    </button>
                                                </div>
                                            )}
                                        </div>

                                        <div className="flex flex-wrap gap-2" role="group" aria-label="WordPress roles for password rotation">
                                            {roleEntries.map(([slug, label]) => {
                                                const active = selectedRoles.includes(slug);
                                                return (
                                                    <button
                                                        key={slug}
                                                        type="button"
                                                        disabled={readOnly}
                                                        aria-pressed={active}
                                                        onClick={() => toggleRole(slug)}
                                                        className={`inline-flex min-h-[34px] items-center gap-1.5 rounded-full border px-3.5 text-xs font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sky-600 disabled:cursor-not-allowed disabled:opacity-60 ${
                                                            active
                                                                ? 'border-zinc-950 bg-zinc-950 text-white shadow-2xs'
                                                                : 'border-zinc-200 bg-white text-zinc-700 hover:border-zinc-400 hover:bg-zinc-50'
                                                        }`}
                                                    >
                                                        {active && <Check className="h-3.5 w-3.5 shrink-0 text-emerald-400" aria-hidden="true" />}
                                                        <span>{label}</span>
                                                    </button>
                                                );
                                            })}
                                        </div>

                                        {errors.wp_password_rotation_roles && (
                                            <p role="alert" className="text-xs font-medium text-rose-600">
                                                {errors.wp_password_rotation_roles}
                                            </p>
                                        )}
                                    </div>

                                    {/* Password Rotation Duration */}
                                    <div className="space-y-2 border-t border-zinc-200/70 pt-3.5">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <span className="inline-flex items-center gap-1.5 text-xs font-semibold text-zinc-800">
                                                <Clock className="h-3.5 w-3.5 text-zinc-500" aria-hidden="true" />
                                                <span>Password Rotation Interval</span>
                                            </span>
                                            <span className="rounded-md bg-white px-2 py-0.5 font-mono text-[11px] font-semibold text-zinc-700 ring-1 ring-zinc-200">
                                                Every {formatMinutesLabel(data.wp_password_rotation_interval_minutes)}
                                            </span>
                                        </div>

                                        <DurationPillPicker
                                            id={`${idPrefix}-rotate-interval`}
                                            value={data.wp_password_rotation_interval_minutes}
                                            minMinutes={15}
                                            maxMinutes={525600}
                                            tone="sky"
                                            readOnly={readOnly}
                                            onChange={(mins) => setData('wp_password_rotation_interval_minutes', mins)}
                                        />

                                        {errors.wp_password_rotation_interval_minutes && (
                                            <p role="alert" className="text-xs font-medium text-rose-600">
                                                {errors.wp_password_rotation_interval_minutes}
                                            </p>
                                        )}
                                    </div>
                                </div>
                            )}
                        </div>

                        {/* 2. Ephemeral Temporary Session Password + Login Session Destroyer */}
                        <div className="py-5 space-y-4">
                            <ToggleSwitch
                                id={`${idPrefix}-session-destroy`}
                                checked={sessionDestroyEnabled}
                                disabled={readOnly}
                                onChange={(next) => setData('wp_session_destroy_after_login', next)}
                                label="Destroy Temporary Login Password & Enforce Ephemeral WP Session"
                                description="Generates a single-use ephemeral credential for each ShieldPass login, destroys the temporary credential immediately after login, enforces strict WP session expiry, and automatically destroys the WP session & rotates credentials when the session ends or logs out."
                                badge={
                                    <span className="inline-flex items-center gap-1 rounded bg-rose-50 px-1.5 py-0.5 text-[10px] font-semibold text-rose-700">
                                        <ShieldAlert className="h-2.5 w-2.5" aria-hidden="true" />
                                        Session Destroyer
                                    </span>
                                }
                            />

                            {sessionDestroyEnabled && (
                                <div className="space-y-2 rounded-xl border border-zinc-200/80 bg-zinc-50/70 p-4">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <span className="inline-flex items-center gap-1.5 text-xs font-semibold text-zinc-800">
                                            <Clock className="h-3.5 w-3.5 text-zinc-500" aria-hidden="true" />
                                            <span>Auto-Destroy WP Login Session After</span>
                                        </span>
                                        <span className="rounded-md bg-white px-2 py-0.5 font-mono text-[11px] font-semibold text-zinc-700 ring-1 ring-zinc-200">
                                            {formatMinutesLabel(data.wp_session_ttl_minutes)} max
                                        </span>
                                    </div>

                                    <DurationPillPicker
                                        id={`${idPrefix}-session-ttl`}
                                        value={data.wp_session_ttl_minutes}
                                        minMinutes={5}
                                        maxMinutes={525600}
                                        tone="rose"
                                        readOnly={readOnly}
                                        onChange={(mins) => setData('wp_session_ttl_minutes', mins)}
                                    />

                                    {errors.wp_session_ttl_minutes && (
                                        <p role="alert" className="text-xs font-medium text-rose-600">
                                            {errors.wp_session_ttl_minutes}
                                        </p>
                                    )}
                                </div>
                            )}
                        </div>

                        {/* 3. Block Direct WordPress Login Page (wp-login.php) with Custom Title, Message & Platform Link */}
                        <div className="py-5 space-y-4">
                            <ToggleSwitch
                                id={`${idPrefix}-block-login`}
                                checked={blockLoginEnabled}
                                disabled={readOnly}
                                onChange={(next) => setData('wp_block_login_page', next)}
                                label="Block Direct WordPress Login Page (wp-login.php)"
                                description="Blocks direct access to /wp-login.php with a branded security page showing your custom title, message, and a button linking back to the ShieldPass platform. One-click SSO logins from ShieldPass and WordPress logouts continue to work seamlessly (requires ShieldPass Connect v1.2.4+ for custom title)."
                                badge={
                                    <span className="inline-flex items-center gap-1 rounded bg-indigo-50 px-1.5 py-0.5 text-[10px] font-semibold text-indigo-700">
                                        <Lock className="h-2.5 w-2.5" aria-hidden="true" />
                                        Login Shield
                                    </span>
                                }
                            />

                            {blockLoginEnabled && (
                                <div className="space-y-4 rounded-xl border border-zinc-200/80 bg-zinc-50/70 p-4">
                                    <div className="space-y-1.5">
                                        <label
                                            htmlFor={`${idPrefix}-block-title`}
                                            className="block text-xs font-semibold text-zinc-800"
                                        >
                                            Blocked Page Title
                                        </label>
                                        <input
                                            id={`${idPrefix}-block-title`}
                                            type="text"
                                            maxLength={160}
                                            disabled={readOnly}
                                            value={data.wp_block_login_title || ''}
                                            onChange={(e) => setData('wp_block_login_title', e.target.value)}
                                            placeholder="Direct WordPress Login Disabled"
                                            className="min-h-[38px] w-full rounded-xl border border-zinc-200 bg-white px-3 text-xs font-medium text-zinc-900"
                                        />
                                        <p className="text-[11px] text-zinc-500">
                                            Main heading and browser tab title displayed on the blocked /wp-login.php screen.
                                        </p>
                                        {errors.wp_block_login_title && (
                                            <p role="alert" className="text-xs font-medium text-rose-600">
                                                {errors.wp_block_login_title}
                                            </p>
                                        )}
                                    </div>

                                    <div className="space-y-1.5">
                                        <label
                                            htmlFor={`${idPrefix}-block-message`}
                                            className="block text-xs font-semibold text-zinc-800"
                                        >
                                            Custom Blocked Page Message
                                        </label>
                                        <textarea
                                            id={`${idPrefix}-block-message`}
                                            rows={3}
                                            maxLength={500}
                                            disabled={readOnly}
                                            value={data.wp_block_login_message || ''}
                                            onChange={(e) => setData('wp_block_login_message', e.target.value)}
                                            placeholder="Direct WordPress login is disabled by ShieldPass security policy. Please sign in through the ShieldPass platform portal to access this website."
                                            className="w-full rounded-xl border border-zinc-200 bg-white px-3 py-2 text-xs text-zinc-900"
                                        />
                                        {errors.wp_block_login_message && (
                                            <p role="alert" className="text-xs font-medium text-rose-600">
                                                {errors.wp_block_login_message}
                                            </p>
                                        )}
                                    </div>

                                    <div className="space-y-1.5">
                                        <label
                                            htmlFor={`${idPrefix}-block-url`}
                                            className="block text-xs font-semibold text-zinc-800"
                                        >
                                            ShieldPass Platform Link URL
                                        </label>
                                        <input
                                            id={`${idPrefix}-block-url`}
                                            type="url"
                                            disabled={readOnly}
                                            value={data.wp_block_login_platform_url || ''}
                                            onChange={(e) => setData('wp_block_login_platform_url', e.target.value)}
                                            placeholder="https://shieldpass.yourcompany.com"
                                            className="min-h-[38px] w-full rounded-xl border border-zinc-200 bg-white px-3 font-mono text-xs text-zinc-900"
                                        />
                                        <p className="text-[11px] text-zinc-500">
                                            Displayed as the primary &ldquo;Sign in via ShieldPass&rdquo; button on the blocked WordPress login page. Leave blank to automatically use this server&apos;s URL.
                                        </p>
                                        {errors.wp_block_login_platform_url && (
                                            <p role="alert" className="text-xs font-medium text-rose-600">
                                                {errors.wp_block_login_platform_url}
                                            </p>
                                        )}
                                    </div>

                                    {/* Live Blocked Page Preview */}
                                    <div className="rounded-xl border border-zinc-200 bg-white p-4 shadow-2xs">
                                        <p className="mb-2 text-[10px] font-semibold tracking-wider text-zinc-400 uppercase">
                                            Live Preview — What Visitors See on /wp-login.php
                                        </p>
                                        <div className="flex flex-col items-center rounded-xl border border-zinc-100 bg-zinc-50/70 px-5 py-4 text-center">
                                            <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-zinc-950 text-white">
                                                <Lock className="h-4 w-4" aria-hidden="true" />
                                            </span>
                                            <p className="mt-2.5 text-xs font-bold text-zinc-950">
                                                {data.wp_block_login_title || 'Direct WordPress Login Disabled'}
                                            </p>
                                            <p className="mt-1 max-w-md text-[11px] leading-relaxed text-zinc-600">
                                                {data.wp_block_login_message ||
                                                    'Direct WordPress login is disabled by ShieldPass security policy. Please sign in through the ShieldPass platform portal to access this website.'}
                                            </p>
                                            <span className="mt-3 inline-flex items-center gap-1.5 rounded-lg bg-zinc-950 px-3.5 py-1.5 text-[11px] font-semibold text-white">
                                                <span>Open ShieldPass Portal</span>
                                                <ExternalLink className="h-3 w-3" aria-hidden="true" />
                                            </span>
                                            {data.wp_block_login_platform_url && (
                                                <span className="mt-1.5 font-mono text-[10px] text-zinc-400">
                                                    {data.wp_block_login_platform_url}
                                                </span>
                                            )}
                                        </div>
                                    </div>

                                    <p className="text-[11px] text-zinc-500">
                                        Emergency bypass: if needed, site owners with server access can define{' '}
                                        <code className="rounded bg-white px-1 py-0.5 font-mono text-[10px] ring-1 ring-zinc-200">
                                            define(&apos;SHIELDPASS_BYPASS_LOGIN_BLOCK&apos;, true);
                                        </code>{' '}
                                        in <code className="font-mono text-[10px]">wp-config.php</code>.
                                    </p>
                                </div>
                            )}
                        </div>

                        {/* 4. Block WordPress User Creation, Editing & Customization (WP Admin + WP REST API) */}
                        <div className="py-5 space-y-3">
                            <ToggleSwitch
                                id={`${idPrefix}-block-wp-users`}
                                checked={blockWpUserMgmtEnabled}
                                disabled={readOnly}
                                onChange={(next) => setData('wp_block_user_management', next)}
                                checkedLabel="Blocked"
                                uncheckedLabel="Allowed"
                                label="Block WordPress User Creation, Editing & Customization"
                                description="Locks WordPress user management on connected sites so logged-in WP users cannot add new users, edit profiles, change passwords/roles, or delete accounts inside WP Admin (users.php, user-new.php, user-edit.php, profile.php) or /wp/v2/users REST API. Managed centrally by ShieldPass (requires ShieldPass Connect v1.2.5+)."
                                badge={
                                    <span className="inline-flex items-center gap-1 rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-semibold text-amber-800">
                                        <UserX className="h-2.5 w-2.5" aria-hidden="true" />
                                        WP User Lock
                                    </span>
                                }
                            />
                            {blockWpUserMgmtEnabled && (
                                <p className="rounded-xl border border-amber-200/70 bg-amber-50/50 px-3.5 py-2.5 text-[11px] leading-relaxed text-amber-950">
                                    ShieldPass&apos;s own role account provisioning and scheduled password rotation continue to operate securely. Emergency server bypass:{' '}
                                    <code className="rounded bg-white px-1 py-0.5 font-mono text-[10px] ring-1 ring-amber-200">
                                        define(&apos;SHIELDPASS_BYPASS_USER_LOCK&apos;, true);
                                    </code>{' '}
                                    in <code className="font-mono text-[10px]">wp-config.php</code>.
                                </p>
                            )}
                        </div>
                    </>
                )}
            </div>

            {footer && <div className="border-t border-zinc-100 bg-zinc-50/50 px-6 py-3.5">{footer}</div>}
        </section>
    );
}
