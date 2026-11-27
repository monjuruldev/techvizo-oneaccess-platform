import { useState } from 'react';
import { Head, useForm } from '@inertiajs/react';
import { Building2, Globe, Save, ShieldCheck } from 'lucide-react';
import AppLayout from '@/Components/AppLayout';
import SettingsTabsLayout from '@/Components/SettingsTabsLayout';
import StatusBadge from '@/Components/StatusBadge';
import WpSecurityPolicyCard from '@/Components/WpSecurityPolicyCard';

export default function CompanySettingsPage({
    company,
    wpSecurityPolicy,
    globalWpSecurityPolicy,
    effectiveWpSecurityPolicy,
    wpRoles = {},
}) {
    const [activeTab, setActiveTab] = useState('wp_security');

    const form = useForm({
        wp_policy_override: Boolean(wpSecurityPolicy?.wp_policy_override ?? false),
        wp_password_rotation_enabled: Boolean(wpSecurityPolicy?.wp_password_rotation_enabled ?? false),
        wp_password_rotation_roles: wpSecurityPolicy?.wp_password_rotation_roles ?? [],
        wp_password_rotation_interval_minutes: wpSecurityPolicy?.wp_password_rotation_interval_minutes ?? 60,
        wp_session_destroy_after_login: Boolean(wpSecurityPolicy?.wp_session_destroy_after_login ?? false),
        wp_session_ttl_minutes: wpSecurityPolicy?.wp_session_ttl_minutes ?? 60,
        wp_block_login_page: Boolean(wpSecurityPolicy?.wp_block_login_page ?? false),
        wp_block_login_title: wpSecurityPolicy?.wp_block_login_title || '',
        wp_block_login_message: wpSecurityPolicy?.wp_block_login_message || '',
        wp_block_login_platform_url: wpSecurityPolicy?.wp_block_login_platform_url || '',
        wp_block_user_management: Boolean(wpSecurityPolicy?.wp_block_user_management ?? true),
    });

    const handleSubmit = (e) => {
        if (e && typeof e.preventDefault === 'function') {
            e.preventDefault();
        }
        form.put('/company-settings', { preserveScroll: true });
    };

    const effective = effectiveWpSecurityPolicy || globalWpSecurityPolicy || {};

    const tabs = [
        {
            id: 'wp_security',
            label: 'WordPress Security',
            description: 'Rotation, sessions & login block',
            icon: Globe,
            badge: form.data.wp_policy_override ? 'Override' : 'Global',
        },
        {
            id: 'overview',
            label: 'Company Profile',
            description: 'Active tenant & effective policy',
            icon: Building2,
        },
    ];

    return (
        <AppLayout
            title="Company Settings"
            subtitle={`${company.name} (${company.code}) — Manage company-level WordPress password rotation, ephemeral sessions, and wp-login.php shield.`}
            actions={
                activeTab === 'wp_security' ? (
                    <button
                        type="button"
                        onClick={handleSubmit}
                        disabled={form.processing}
                        className="inline-flex min-h-[38px] items-center gap-1.5 whitespace-nowrap rounded-xl bg-zinc-950 px-3.5 text-xs font-semibold text-white shadow-xs transition hover:bg-zinc-800 disabled:opacity-60"
                    >
                        <Save className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>{form.processing ? 'Saving…' : 'Save Company Settings'}</span>
                    </button>
                ) : null
            }
        >
            <Head title="Company Settings" />

            <SettingsTabsLayout tabs={tabs} activeTab={activeTab} onChangeTab={setActiveTab}>
                {activeTab === 'wp_security' && (
                    <form id="company-wp-security-form" onSubmit={handleSubmit} className="space-y-6">
                        <WpSecurityPolicyCard
                            idPrefix="co-own-wp-sec"
                            title={`${company.name} — WordPress Security Shield`}
                            subtitle="Inherit global server rules or enable an override with custom password rotation, session expiry, and wp-login.php blocking for all websites in your company."
                            data={form.data}
                            setData={form.setData}
                            errors={form.errors}
                            wpRoles={wpRoles}
                            isCompanyOverride
                            globalPolicy={globalWpSecurityPolicy}
                        />
                        <div className="flex justify-end">
                            <button
                                type="submit"
                                disabled={form.processing}
                                className="inline-flex min-h-[40px] items-center gap-2 rounded-xl bg-zinc-950 px-5 text-xs font-semibold text-white hover:bg-zinc-800 disabled:opacity-60"
                            >
                                <Save className="h-4 w-4" aria-hidden="true" />
                                <span>{form.processing ? 'Saving…' : 'Save Company Settings'}</span>
                            </button>
                        </div>
                    </form>
                )}

                {activeTab === 'overview' && (
                    <section className="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white">
                        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 px-6 py-4">
                            <div className="flex items-center gap-3">
                                <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-zinc-950 text-white">
                                    <Building2 className="h-4.5 w-4.5" aria-hidden="true" />
                                </span>
                                <div>
                                    <h2 className="text-sm font-semibold text-zinc-950">{company.name}</h2>
                                    <p className="text-xs text-zinc-500">Company code <code className="font-mono font-semibold">{company.code}</code></p>
                                </div>
                            </div>
                            <StatusBadge status={company.status} />
                        </div>

                        <div className="p-6 space-y-5">
                            <div className="flex items-center gap-2 text-xs font-semibold text-zinc-800">
                                <ShieldCheck className="h-4 w-4 text-emerald-600" aria-hidden="true" />
                                <span>Effective Active Policy Applied to Connected WordPress Sites</span>
                            </div>
                            <dl className="grid gap-3 sm:grid-cols-3 text-xs">
                                <div className="rounded-xl border border-zinc-200/80 bg-zinc-50/70 p-4">
                                    <dt className="text-[11px] font-medium text-zinc-500">Policy Source</dt>
                                    <dd className="mt-1 font-semibold text-zinc-950">
                                        {effective.source === 'company' ? 'Company Override' : 'Server Global Policy'}
                                    </dd>
                                </div>
                                <div className="rounded-xl border border-zinc-200/80 bg-zinc-50/70 p-4">
                                    <dt className="text-[11px] font-medium text-zinc-500">Auto Password Rotation</dt>
                                    <dd className="mt-1 font-semibold text-zinc-950">
                                        {effective.wp_password_rotation_enabled
                                            ? `Every ${effective.wp_password_rotation_interval_minutes} min`
                                            : 'Disabled'}
                                    </dd>
                                </div>
                                <div className="rounded-xl border border-zinc-200/80 bg-zinc-50/70 p-4">
                                    <dt className="text-[11px] font-medium text-zinc-500">Direct wp-login.php Block</dt>
                                    <dd className="mt-1 font-semibold text-zinc-950">
                                        {effective.wp_block_login_page ? 'Blocked (ShieldPass SSO Only)' : 'Allowed'}
                                    </dd>
                                </div>
                                <div className="rounded-xl border border-zinc-200/80 bg-zinc-50/70 p-4 sm:col-span-3">
                                    <dt className="text-[11px] font-medium text-zinc-500">WordPress User Creation &amp; Editing</dt>
                                    <dd className="mt-1 font-semibold text-zinc-950">
                                        {effective.wp_block_user_management !== false
                                            ? 'Blocked — WordPress users cannot be created or customized inside WP Admin'
                                            : 'Allowed'}
                                    </dd>
                                </div>
                            </dl>
                        </div>
                    </section>
                )}
            </SettingsTabsLayout>
        </AppLayout>
    );
}
