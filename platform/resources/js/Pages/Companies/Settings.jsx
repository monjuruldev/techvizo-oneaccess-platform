import { Head, useForm } from '@inertiajs/react';
import { Save } from 'lucide-react';
import AppLayout from '@/Components/AppLayout';
import WpSecurityPolicyCard from '@/Components/WpSecurityPolicyCard';

export default function CompanySettingsPage({
    company,
    wpSecurityPolicy,
    globalWpSecurityPolicy,
    wpRoles = {},
}) {
    const form = useForm({
        wp_policy_override: Boolean(wpSecurityPolicy?.wp_policy_override ?? false),
        wp_password_rotation_enabled: Boolean(wpSecurityPolicy?.wp_password_rotation_enabled ?? false),
        wp_password_rotation_roles: wpSecurityPolicy?.wp_password_rotation_roles ?? [],
        wp_password_rotation_interval_minutes: wpSecurityPolicy?.wp_password_rotation_interval_minutes ?? 60,
        wp_session_destroy_after_login: Boolean(wpSecurityPolicy?.wp_session_destroy_after_login ?? false),
        wp_session_ttl_minutes: wpSecurityPolicy?.wp_session_ttl_minutes ?? 60,
    });

    const handleSubmit = (e) => {
        e.preventDefault();
        form.put('/company-settings', { preserveScroll: true });
    };

    return (
        <AppLayout
            title="Company Settings"
            subtitle={`${company.name} (${company.code}) — Manage company-level WordPress password rotation and ephemeral login session policies.`}
            actions={
                <button
                    type="submit"
                    form="company-wp-security-form"
                    disabled={form.processing}
                    className="inline-flex min-h-[40px] items-center gap-2 rounded-xl bg-zinc-950 px-4 text-sm font-semibold text-white shadow-xs hover:bg-zinc-800 disabled:opacity-60"
                >
                    <Save className="h-4 w-4" aria-hidden="true" />
                    <span>{form.processing ? 'Saving…' : 'Save Company Settings'}</span>
                </button>
            }
        >
            <Head title="Company Settings" />

            <form id="company-wp-security-form" onSubmit={handleSubmit} className="space-y-6">
                <WpSecurityPolicyCard
                    idPrefix="co-own-wp-sec"
                    title={`${company.name} — WordPress Password Rotation & Session Policy`}
                    subtitle="Inherit global server rules or enable an override with custom roles, rotation interval, and post-login session destruction for all websites in your company."
                    data={form.data}
                    setData={form.setData}
                    errors={form.errors}
                    wpRoles={wpRoles}
                    isCompanyOverride
                    globalPolicy={globalWpSecurityPolicy}
                />
            </form>
        </AppLayout>
    );
}
