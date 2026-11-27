import { useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    Activity,
    ArrowUpRight,
    Briefcase,
    Building2,
    Check,
    CheckCircle2,
    Clock,
    Copy,
    Eye,
    Globe,
    Inbox,
    KeyRound,
    Loader2,
    Plus,
    Search,
    Server,
    ShieldAlert,
    Users,
} from 'lucide-react';
import ActionIconButton from '@/Components/ActionIconButton';
import ActivityLogModal from '@/Components/ActivityLogModal';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import BranchBadge, { buildBranchFilterOptions } from '@/Components/BranchBadge';
import CompanyBadge, { buildCompanyFilterOptions } from '@/Components/CompanyBadge';
import FilterDrawer, { FilterToggleButton } from '@/Components/FilterDrawer';
import OneClickLoginButton from '@/Components/OneClickLoginButton';
import Pagination from '@/Components/Pagination';
import ResponsiveTable from '@/Components/ResponsiveTable';
import SearchableSelect from '@/Components/SearchableSelect';
import StatusBadge from '@/Components/StatusBadge';
import TierBadge from '@/Components/TierBadge';
import useLiveFilter from '@/hooks/useLiveFilter';

export default function DashboardIndex({ stats, websites, recentActivities, companies = [], branches = [], filters = {}, projectTiers = {} }) {
    const { auth } = usePage().props;
    const user = auth?.user;
    const [selectedLog, setSelectedLog] = useState(null);
    const [copiedBranchKey, setCopiedBranchKey] = useState(false);
    const [copiedCompanyKey, setCopiedCompanyKey] = useState(false);
    const [showFilters, setShowFilters] = useState(false);

    const { values: f, isFiltering, updateInstant, updateDebounced, reset, dispatch } = useLiveFilter('/dashboard', {
        search: filters.search || '',
        platform: filters.platform || '',
        status: filters.status || '',
        tier_priority: filters.tier_priority || '',
        company_id: filters.company_id || '',
        branch_id: filters.branch_id || '',
    });

    const activeFilterCount = [
        f.company_id,
        f.branch_id,
        f.platform,
        f.status,
        f.tier_priority,
    ].filter(Boolean).length;

    const copyBranchKey = async () => {
        if (!user?.branch?.api_key) return;
        try {
            await navigator.clipboard.writeText(user.branch.api_key);
            setCopiedBranchKey(true);
            setTimeout(() => setCopiedBranchKey(false), 2000);
        } catch {
            // Clipboard unavailable
        }
    };

    const copyCompanyKey = async () => {
        if (!user?.company?.api_key) return;
        try {
            await navigator.clipboard.writeText(user.company.api_key);
            setCopiedCompanyKey(true);
            setTimeout(() => setCopiedCompanyKey(false), 2000);
        } catch {
            // Clipboard unavailable
        }
    };

    const websiteRows = websites?.data || [];
    const activityRows = recentActivities?.data || [];

    const kpiCards = [
        {
            label: user?.can_manage_websites ? 'Client Websites' : 'Assigned Websites',
            value: stats.total_websites,
            meta: `${stats.connected_websites} connected • ${stats.inactive_websites} pending`,
            icon: Globe,
            accent: 'text-zinc-900 bg-zinc-100',
        },
        {
            label: 'Ready for SSO',
            value: stats.connected_websites,
            meta:
                stats.total_websites > 0
                    ? `${Math.round((stats.connected_websites / stats.total_websites) * 100)}% online & healthy`
                    : 'No connected sites yet',
            icon: CheckCircle2,
            accent: 'text-emerald-700 bg-emerald-50',
        },
        ...(user?.can_manage_employees
            ? [
                  {
                      label: 'Active Team',
                      value: `${stats.active_employees}/${stats.total_employees}`,
                      meta: `${stats.total_projects} active project(s)`,
                      icon: Users,
                      accent: 'text-sky-700 bg-sky-50',
                  },
              ]
            : [
                  {
                      label: 'Assigned Projects',
                      value: stats.total_projects,
                      meta: 'Active workspaces',
                      icon: KeyRound,
                      accent: 'text-sky-700 bg-sky-50',
                  },
              ]),
        {
            label: 'Logins (24h)',
            value: stats.logins_24h,
            meta: user?.can_manage_security
                ? `${stats.security_events_24h} alert(s) • ${stats.pending_revocations} revocation(s)`
                : 'Your recent WP sessions',
            icon: stats.security_events_24h > 0 ? ShieldAlert : Activity,
            accent: stats.security_events_24h > 0 ? 'text-amber-700 bg-amber-50' : 'text-zinc-700 bg-zinc-100',
        },
    ];

    return (
        <AppLayout
            title="Dashboard"
            subtitle={`Signed in as ${user?.name} • One-click WordPress & WooCommerce gateway`}
            actions={
                user?.can_manage_websites ? (
                    <Link
                        href="/websites"
                        className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-zinc-950 px-3.5 text-xs font-semibold text-white transition hover:bg-zinc-800"
                    >
                        <Plus className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Manage Websites</span>
                    </Link>
                ) : (
                    <Link
                        href="/access-requests"
                        className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-zinc-950 px-3.5 text-xs font-semibold text-white transition hover:bg-zinc-800"
                    >
                        <Inbox className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Request Website Access</span>
                    </Link>
                )
            }
        >
            <Head title="Dashboard" />

            {/* Company WP Auto-Connect Key Strip for Company Master Admins */}
            {user?.company?.api_key && !user?.branch?.api_key && (
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-sky-200/80 bg-sky-50/60 px-5 py-3.5 text-sm">
                    <div className="flex items-center gap-2.5">
                        <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-sky-600 text-white">
                            <Briefcase className="h-4 w-4" aria-hidden="true" />
                        </span>
                        <div>
                            <p className="text-xs font-semibold text-sky-950">
                                {user.company.name} ({user.company.code}) — Company WordPress Auto-Connect API Key
                            </p>
                            <p className="text-[11px] text-sky-800/80">
                                Paste this key into ShieldPass Connect on any WordPress site to register it directly under your company.
                            </p>
                        </div>
                    </div>
                    <div className="flex items-center gap-2">
                        <code className="max-w-[180px] truncate rounded-lg border border-sky-200 bg-white px-2.5 py-1 font-mono text-xs text-zinc-800">
                            {user.company.api_key}
                        </code>
                        <button
                            type="button"
                            onClick={copyCompanyKey}
                            className="inline-flex min-h-[34px] items-center gap-1.5 rounded-xl bg-zinc-950 px-3 text-xs font-semibold text-white transition hover:bg-zinc-800"
                        >
                            {copiedCompanyKey ? <Check className="h-3.5 w-3.5 text-emerald-400" /> : <Copy className="h-3.5 w-3.5" />}
                            <span>{copiedCompanyKey ? 'Copied' : 'Copy Key'}</span>
                        </button>
                    </div>
                </div>
            )}

            {/* Branch WP Auto-Connect Key Strip for Branch Website Managers */}
            {user?.branch?.api_key && (
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-indigo-200/80 bg-indigo-50/60 px-5 py-3.5 text-sm">
                    <div className="flex items-center gap-2.5">
                        <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-indigo-600 text-white">
                            <Building2 className="h-4 w-4" aria-hidden="true" />
                        </span>
                        <div>
                            <p className="text-xs font-semibold text-indigo-950">
                                {user.branch.name} ({user.branch.code}) — WordPress Auto-Connect API Key
                            </p>
                            <p className="text-[11px] text-indigo-800/80">
                                Paste this key into ShieldPass Connect on any WordPress site to bind it directly to your branch.
                            </p>
                        </div>
                    </div>
                    <div className="flex items-center gap-2">
                        <code className="max-w-[180px] truncate rounded-lg border border-indigo-200 bg-white px-2.5 py-1 font-mono text-xs text-zinc-800">
                            {user.branch.api_key}
                        </code>
                        <button
                            type="button"
                            onClick={copyBranchKey}
                            className="inline-flex min-h-[34px] items-center gap-1.5 rounded-xl bg-zinc-950 px-3 text-xs font-semibold text-white transition hover:bg-zinc-800"
                        >
                            {copiedBranchKey ? <Check className="h-3.5 w-3.5 text-emerald-400" /> : <Copy className="h-3.5 w-3.5" />}
                            <span>{copiedBranchKey ? 'Copied' : 'Copy Key'}</span>
                        </button>
                    </div>
                </div>
            )}

            {/* Pending Access Requests Strip for Admins / Project Managers */}
            {stats.pending_access_requests > 0 && (
                <div
                    role="status"
                    className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-200/80 bg-amber-50/70 px-5 py-3.5 text-sm text-amber-950"
                >
                    <div className="flex items-center gap-2.5">
                        <Clock className="h-4.5 w-4.5 shrink-0 text-amber-600" aria-hidden="true" />
                        <span>
                            <strong>{stats.pending_access_requests} employee access request(s)</strong> waiting for approval.
                        </span>
                    </div>
                    <Link
                        href="/access-requests"
                        className="inline-flex min-h-[34px] items-center gap-1 rounded-xl bg-amber-600 px-3.5 text-xs font-semibold text-white hover:bg-amber-700"
                    >
                        <span>Review Queue</span>
                        <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
                    </Link>
                </div>
            )}

            {/* Minimalist KPI Metric Strip */}
            <section aria-label="Platform overview metrics" className="grid gap-3.5 sm:grid-cols-2 xl:grid-cols-4">
                {kpiCards.map((card) => {
                    const Icon = card.icon;
                    return (
                        <div
                            key={card.label}
                            className="rounded-2xl border border-zinc-200/80 bg-white p-5 transition hover:border-zinc-300/80"
                        >
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-medium text-zinc-500">{card.label}</span>
                                <span className={`flex h-8 w-8 items-center justify-center rounded-lg ${card.accent}`}>
                                    <Icon className="h-4 w-4" aria-hidden="true" />
                                </span>
                            </div>
                            <p className="mt-3 text-2xl font-semibold tracking-tight text-zinc-950 tabular-nums">
                                {card.value}
                            </p>
                            <p className="mt-1 text-xs text-zinc-400">{card.meta}</p>
                        </div>
                    );
                })}
            </section>

            {/* Primary Launchpad: Authorised Client Websites (with Live AJAX Filter & Pagination) */}
            <section aria-label="Authorised client websites" className="space-y-2">
                <div className="rounded-2xl border border-zinc-200/80 bg-white">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 px-5 py-4">
                        <div>
                            <h2 className="text-sm font-semibold text-zinc-950">Authorised Websites</h2>
                            <p className="text-xs text-zinc-500">
                                Launch one-click single-use WordPress admin sessions with your assigned role.
                            </p>
                        </div>

                        <div className="flex items-center gap-3">
                            {!user?.can_manage_websites && (
                                <Link
                                    href="/access-requests"
                                    className="inline-flex items-center gap-1 text-xs font-semibold text-zinc-700 hover:text-zinc-950"
                                >
                                    <span>Need another site? Request access</span>
                                    <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
                                </Link>
                            )}
                            <Link
                                href="/websites"
                                className="inline-flex items-center gap-1 text-xs font-semibold text-sky-700 hover:text-sky-800"
                            >
                                <span>All websites</span>
                                <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
                            </Link>
                        </div>
                    </div>

                    {/* Compact Search Bar + Right-Slide Filter Toggle */}
                    <search className="border-b border-zinc-100 bg-zinc-50/50 px-5 py-3">
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                dispatch(f);
                            }}
                            method="GET"
                            action="/dashboard"
                            className="flex flex-wrap items-center gap-2.5"
                        >
                            <div className="relative min-w-[210px] flex-1">
                                {isFiltering ? (
                                    <Loader2 className="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 animate-spin text-sky-600" aria-hidden="true" />
                                ) : (
                                    <Search className="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                                )}
                                <input
                                    id="dash-search"
                                    name="search"
                                    type="search"
                                    spellCheck={false}
                                    value={f.search}
                                    onChange={(e) => updateDebounced({ search: e.target.value })}
                                    aria-label="Search websites"
                                    placeholder="Live search website, domain, or project…"
                                    className="min-h-[38px] w-full rounded-xl border border-zinc-200 bg-white pr-3 pl-8.5 text-xs text-zinc-900 placeholder:text-zinc-400 focus:border-zinc-900 focus:outline-none"
                                />
                            </div>

                            <FilterToggleButton
                                activeCount={activeFilterCount}
                                onClick={() => setShowFilters(true)}
                                isFiltering={isFiltering}
                                className="!min-h-[38px]"
                            />

                            {(f.search || activeFilterCount > 0) && (
                                <button
                                    type="button"
                                    onClick={() => reset({ search: '', platform: '', status: '', tier_priority: '', company_id: '', branch_id: '' })}
                                    className="min-h-[38px] rounded-xl border border-zinc-200 bg-white px-3 text-xs font-medium text-zinc-600 hover:bg-zinc-50"
                                >
                                    Reset
                                </button>
                            )}
                        </form>
                    </search>

                    <FilterDrawer
                        open={showFilters}
                        onClose={() => setShowFilters(false)}
                        title="Filter Dashboard Websites"
                        activeCount={activeFilterCount}
                        isFiltering={isFiltering}
                        onReset={() => reset({ search: f.search, platform: '', status: '', tier_priority: '', company_id: '', branch_id: '' })}
                    >
                        {user?.has_global_company_scope && (
                            <div className="space-y-1.5">
                                <label htmlFor="dash-company" className="block text-xs font-semibold text-zinc-700">Company</label>
                                <SearchableSelect
                                    id="dash-company"
                                    name="company_id"
                                    ariaLabel="Filter by company"
                                    value={f.company_id}
                                    onChange={(val) => updateInstant({ company_id: val, branch_id: '' })}
                                    options={buildCompanyFilterOptions(companies)}
                                    searchPlaceholder="Search company…"
                                />
                            </div>
                        )}

                        {user?.has_global_branch_scope && (
                            <div className="space-y-1.5">
                                <label htmlFor="dash-branch" className="block text-xs font-semibold text-zinc-700">Branch</label>
                                <SearchableSelect
                                    id="dash-branch"
                                    name="branch_id"
                                    ariaLabel="Filter by branch"
                                    value={f.branch_id}
                                    onChange={(val) => updateInstant({ branch_id: val })}
                                    options={buildBranchFilterOptions(branches)}
                                    searchPlaceholder="Search branch…"
                                />
                            </div>
                        )}

                        <div className="space-y-1.5">
                            <label htmlFor="dash-platform" className="block text-xs font-semibold text-zinc-700">Platform</label>
                            <SearchableSelect
                                id="dash-platform"
                                name="platform"
                                ariaLabel="Filter by platform"
                                value={f.platform}
                                onChange={(val) => updateInstant({ platform: val })}
                                options={[
                                    { value: '', label: 'All Platforms' },
                                    { value: 'wordpress', label: 'WordPress' },
                                    { value: 'woocommerce', label: 'WooCommerce' },
                                    { value: 'shopify', label: 'Shopify' },
                                    { value: 'laravel', label: 'Laravel' },
                                    { value: 'magento', label: 'Magento / Adobe Commerce' },
                                ]}
                                searchPlaceholder="Search platform…"
                            />
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="dash-status" className="block text-xs font-semibold text-zinc-700">Connection Status</label>
                            <SearchableSelect
                                id="dash-status"
                                name="status"
                                ariaLabel="Filter by connection status"
                                value={f.status}
                                onChange={(val) => updateInstant({ status: val })}
                                options={[
                                    { value: '', label: 'All Statuses' },
                                    { value: 'connected', label: 'Connected' },
                                    { value: 'pending', label: 'Pending' },
                                    { value: 'error', label: 'Error' },
                                    { value: 'disconnected', label: 'Disconnected' },
                                ]}
                                searchPlaceholder="Search status…"
                            />
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="dash-tier" className="block text-xs font-semibold text-zinc-700">Tier Priority</label>
                            <SearchableSelect
                                id="dash-tier"
                                name="tier_priority"
                                ariaLabel="Filter by tier priority"
                                value={f.tier_priority}
                                onChange={(val) => updateInstant({ tier_priority: val })}
                                options={[
                                    { value: '', label: 'All Tiers' },
                                    ...Object.entries(projectTiers).map(([val, label]) => ({ value: val, label })),
                                ]}
                                searchPlaceholder="Search tier…"
                            />
                        </div>
                    </FilterDrawer>

                    <div className={`transition-opacity ${isFiltering ? 'opacity-60' : 'opacity-100'}`}>
                        {websiteRows.length === 0 ? (
                            <div className="px-6 py-12 text-center">
                                <p className="text-sm font-medium text-zinc-700">
                                    {user?.can_manage_websites
                                        ? 'No client websites match this filter yet.'
                                        : 'No websites are assigned to your account yet.'}
                                </p>
                                <p className="mt-1 text-xs text-zinc-500">
                                    {user?.can_manage_websites
                                        ? 'Connect a WordPress website using your ShieldPass API Key from Integration Settings.'
                                        : 'Request access to any client website and an Administrator or Project Manager can approve it.'}
                                </p>
                                {!user?.can_manage_websites && (
                                    <Link
                                        href="/access-requests"
                                        className="mt-4 inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800"
                                    >
                                        <Inbox className="h-3.5 w-3.5" aria-hidden="true" />
                                        <span>Request Website Access</span>
                                    </Link>
                                )}
                            </div>
                        ) : (
                            <div className="divide-y divide-zinc-100">
                                {websiteRows.map((site) => (
                                    <div
                                        key={site.id}
                                        className="flex flex-wrap items-center justify-between gap-4 px-5 py-3.5 transition hover:bg-zinc-50/70"
                                    >
                                        <div className="flex min-w-[220px] flex-1 items-center gap-3.5">
                                            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-zinc-200/80 bg-zinc-50 text-zinc-600">
                                                <Globe className="h-4 w-4" aria-hidden="true" />
                                            </span>
                                            <div className="min-w-0">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <Link
                                                        href={`/websites/${site.id}`}
                                                        className="truncate text-sm font-semibold text-zinc-950 hover:text-sky-700"
                                                    >
                                                        {site.name}
                                                    </Link>
                                                    <StatusBadge status={site.connection_status} />
                                                    <TierBadge tier={site.tier_priority} compact />
                                                    {user?.has_global_company_scope && site.company && <CompanyBadge company={site.company} fallback={null} />}
                                                    {site.branch && <BranchBadge branch={site.branch} fallback={null} />}
                                                    {site.total_updates_count > 0 && (
                                                        <span className="rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-800">
                                                            {site.total_updates_count} update(s)
                                                        </span>
                                                    )}
                                                </div>
                                                <p className="mt-0.5 truncate text-xs text-zinc-500">
                                                    {site.url}
                                                    {site.project ? ` • ${site.project.name}` : ''}
                                                    {site.wp_version ? ` • WP ${site.wp_version}` : ''}
                                                </p>
                                            </div>
                                        </div>

                                        <div className="flex items-center gap-2">
                                            <span className="rounded-lg bg-zinc-100 px-2.5 py-1 font-mono text-[11px] font-medium text-zinc-700">
                                                {site.wp_role || '—'}
                                            </span>
                                            <ActionIconButton
                                                icon={Eye}
                                                label={`View ${site.name} Details`}
                                                href={`/websites/${site.id}`}
                                                variant="neutral"
                                            />
                                            <OneClickLoginButton
                                                websiteId={site.id}
                                                websiteName={site.name}
                                                websiteUrl={site.url}
                                                platformType={site.platform_type}
                                                environment={site.environment}
                                                wpRole={site.wp_role}
                                                canWpLogin={site.can_login}
                                                canCpanelLogin={site.can_cpanel_login}
                                                cpanelAuthType={site.cpanel_auth_type}
                                                cpanelHostLabel={site.cpanel_host_label}
                                                canManage={site.can_manage}
                                                iconOnly
                                            />
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </div>
                <Pagination paginator={websites} />
            </section>

            {/* Recent Platform & WordPress Activity (Paginated) */}
            <section aria-label="Recent website and platform activity" className="space-y-3">
                <div className="flex items-center justify-between">
                    <h2 className="text-sm font-semibold text-zinc-950">Recent Activity</h2>
                    <Link
                        href="/activity-logs"
                        className="inline-flex items-center gap-1 text-xs font-semibold text-sky-700 hover:text-sky-800"
                    >
                        <span>Full activity log</span>
                        <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
                    </Link>
                </div>

                <ResponsiveTable
                    caption="Recent platform and website access events"
                    headers={['Time', 'Source', 'Actor', 'Website / IP', 'Event', 'Status', 'Message']}
                    isEmpty={activityRows.length === 0}
                    emptyText="No login or audit activity recorded yet."
                >
                    {activityRows.map((log) => (
                        <tr key={log.id} className="hover:bg-zinc-50/70">
                            <th scope="row" className="px-4 py-3 text-left text-xs font-medium text-zinc-500 whitespace-nowrap">
                                {formatDateTime(log.created_at)}
                            </th>
                            <td data-label="Source" className="px-4 py-3 whitespace-nowrap">
                                {log.source === 'wordpress' ? (
                                    <span className="inline-flex items-center gap-1 rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-semibold text-indigo-800">
                                        <Globe className="h-3 w-3" aria-hidden="true" /> WP
                                    </span>
                                ) : (
                                    <span className="inline-flex items-center gap-1 rounded-full bg-zinc-100 px-2 py-0.5 text-[11px] font-semibold text-zinc-700">
                                        <Server className="h-3 w-3" aria-hidden="true" /> Platform
                                    </span>
                                )}
                            </td>
                            <td data-label="Actor" className="px-4 py-3 text-xs font-medium text-zinc-800">
                                {log.actor?.name || log.metadata?.wp_actor_email || 'System'}
                            </td>
                            <td data-label="Website / IP" className="px-4 py-3 text-xs text-zinc-600">
                                <div>
                                    {log.website ? (
                                        <Link href={`/websites/${log.website.id}`} className="font-medium text-zinc-900 hover:text-sky-700">
                                            {log.website.name}
                                        </Link>
                                    ) : (
                                        <span className="text-zinc-400">—</span>
                                    )}
                                </div>
                                {log.ip_address && (
                                    <div className="mt-0.5 font-mono text-[11px] text-zinc-500">
                                        {log.ip_address}
                                    </div>
                                )}
                            </td>
                            <td data-label="Event" className="px-4 py-3 font-mono text-xs text-zinc-600">
                                {log.event}
                            </td>
                            <td data-label="Status" className="px-4 py-3">
                                <StatusBadge status={log.status} />
                            </td>
                            <td data-label="Message" className="px-4 py-3 text-xs text-zinc-600">
                                <button
                                    type="button"
                                    onClick={() => setSelectedLog(log)}
                                    className="group flex max-w-xs items-start gap-1.5 rounded-md text-left text-xs text-zinc-700 transition hover:text-sky-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-500"
                                    title="Click to inspect full log message"
                                >
                                    <Eye className="mt-0.5 h-3.5 w-3.5 shrink-0 text-zinc-400 group-hover:text-sky-600" aria-hidden="true" />
                                    <span className="line-clamp-2 break-words underline decoration-zinc-300 decoration-dotted underline-offset-2 group-hover:decoration-sky-500">
                                        {log.message}
                                    </span>
                                </button>
                            </td>
                        </tr>
                    ))}
                </ResponsiveTable>

                <Pagination paginator={recentActivities} />
            </section>

            <ActivityLogModal log={selectedLog} onClose={() => setSelectedLog(null)} />
        </AppLayout>
    );
}
