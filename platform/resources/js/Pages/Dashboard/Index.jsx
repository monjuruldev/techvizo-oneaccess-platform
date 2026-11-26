import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Activity, CheckCircle2, Globe, KeyRound, Plus, Search, ShieldAlert, Users } from 'lucide-react';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import OneClickLoginButton from '@/Components/OneClickLoginButton';
import ResponsiveTable from '@/Components/ResponsiveTable';
import StatusBadge from '@/Components/StatusBadge';

export default function DashboardIndex({ stats, websites, recentActivities, filters }) {
    const { auth } = usePage().props;
    const user = auth?.user;
    const [search, setSearch] = useState(filters.search || '');
    const [platform, setPlatform] = useState(filters.platform || '');
    const [status, setStatus] = useState(filters.status || '');

    const applyFilters = (e) => {
        e.preventDefault();
        router.get('/dashboard', { search, platform, status }, { preserveState: true, replace: true });
    };

    const clearFilters = () => {
        setSearch('');
        setPlatform('');
        setStatus('');
        router.get('/dashboard', {}, { preserveState: true, replace: true });
    };

    const kpiCards = [
        {
            label: user?.can_manage_websites ? 'Total Registered Websites' : 'Assigned Client Websites',
            value: stats.total_websites,
            sub: `${stats.connected_websites} connected • ${stats.inactive_websites} inactive/pending`,
            icon: Globe,
            tone: 'text-sky-600 bg-sky-50',
        },
        {
            label: 'Active Connections',
            value: stats.connected_websites,
            sub: stats.total_websites > 0 ? `${Math.round((stats.connected_websites / stats.total_websites) * 100)}% ready for one-click login` : 'Connect your first WordPress site',
            icon: CheckCircle2,
            tone: 'text-emerald-600 bg-emerald-50',
        },
        ...(user?.can_manage_employees
            ? [
                  {
                      label: 'Active Employees',
                      value: `${stats.active_employees} / ${stats.total_employees}`,
                      sub: `${stats.total_projects} active client project(s)`,
                      icon: Users,
                      tone: 'text-indigo-600 bg-indigo-50',
                  },
              ]
            : [
                  {
                      label: 'Assigned Projects',
                      value: stats.total_projects,
                      sub: 'Active project workspaces',
                      icon: KeyRound,
                      tone: 'text-indigo-600 bg-indigo-50',
                  },
              ]),
        {
            label: 'Website Logins (24h)',
            value: stats.logins_24h,
            sub: user?.can_manage_security
                ? `${stats.security_events_24h} security alert(s) • ${stats.pending_revocations} pending revocation(s)`
                : 'Your one-click WordPress sessions',
            icon: stats.security_events_24h > 0 ? ShieldAlert : Activity,
            tone: stats.security_events_24h > 0 ? 'text-amber-600 bg-amber-50' : 'text-slate-700 bg-slate-100',
        },
    ];

    return (
        <AppLayout
            title="Centralised Access Dashboard"
            subtitle="One-click access to your authorised WordPress & WooCommerce client websites."
            actions={
                user?.can_manage_websites && (
                    <Link
                        href="/websites"
                        className="inline-flex min-h-[42px] items-center gap-2 rounded-xl bg-slate-900 px-4 text-sm font-semibold text-white transition hover:bg-sky-600"
                    >
                        <Plus className="h-4 w-4" aria-hidden="true" />
                        <span>Manage Websites</span>
                    </Link>
                )
            }
        >
            <Head title="Dashboard" />

            {/* Live KPI Cards */}
            <section aria-label="Platform overview metrics" className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                {kpiCards.map((card) => {
                    const Icon = card.icon;
                    return (
                        <div key={card.label} className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                            <div className="flex items-center justify-between">
                                <p className="text-xs font-semibold tracking-wide text-slate-500 uppercase">{card.label}</p>
                                <span className={`flex h-9 w-9 items-center justify-center rounded-xl ${card.tone}`}>
                                    <Icon className="h-4.5 w-4.5" aria-hidden="true" />
                                </span>
                            </div>
                            <p className="mt-3 text-3xl font-bold tracking-tight text-slate-900">{card.value}</p>
                            <p className="mt-1 text-xs text-slate-500">{card.sub}</p>
                        </div>
                    );
                })}
            </section>

            {/* Quick Search & Assigned Websites Launchpad */}
            <section aria-label="Assigned client websites" className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 className="text-lg font-bold text-slate-900">Your Authorised Client Websites</h2>
                        <p className="text-xs text-slate-500">
                            Click <strong>Login to WP</strong> to launch a short-lived, single-use signed WordPress session without entering credentials.
                        </p>
                    </div>
                    <Link href="/websites" className="text-sm font-semibold text-sky-700 hover:underline">
                        View all websites &rarr;
                    </Link>
                </div>

                <search>
                    <form
                        onSubmit={applyFilters}
                        method="GET"
                        action="/dashboard"
                        className="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs"
                    >
                        <div className="min-w-[220px] flex-1 space-y-1">
                            <label htmlFor="dash-search" className="block text-xs font-semibold text-slate-600">
                                Search Website or Project
                            </label>
                            <div className="relative">
                                <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                                <input
                                    id="dash-search"
                                    name="search"
                                    type="search"
                                    autoCorrect="off"
                                    autoCapitalize="none"
                                    spellCheck={false}
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Site name, domain, or client…"
                                    className="min-h-[42px] w-full rounded-lg border border-slate-300 pr-3 pl-9 text-sm text-slate-900"
                                />
                            </div>
                        </div>

                        <div className="w-40 space-y-1">
                            <label htmlFor="dash-platform" className="block text-xs font-semibold text-slate-600">
                                Platform
                            </label>
                            <select
                                id="dash-platform"
                                name="platform"
                                value={platform}
                                onChange={(e) => setPlatform(e.target.value)}
                                className="min-h-[42px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900"
                            >
                                <option value="">All Platforms</option>
                                <option value="wordpress">WordPress</option>
                                <option value="woocommerce">WooCommerce</option>
                            </select>
                        </div>

                        <div className="w-40 space-y-1">
                            <label htmlFor="dash-status" className="block text-xs font-semibold text-slate-600">
                                Connection
                            </label>
                            <select
                                id="dash-status"
                                name="status"
                                value={status}
                                onChange={(e) => setStatus(e.target.value)}
                                className="min-h-[42px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900"
                            >
                                <option value="">All Statuses</option>
                                <option value="connected">Connected</option>
                                <option value="pending">Pending</option>
                                <option value="error">Error</option>
                                <option value="disconnected">Disconnected</option>
                            </select>
                        </div>

                        <div className="flex items-center gap-2">
                            <button
                                type="submit"
                                className="min-h-[42px] rounded-lg bg-slate-900 px-4 text-sm font-semibold text-white hover:bg-sky-600"
                            >
                                Filter
                            </button>
                            {(search || platform || status) && (
                                <button
                                    type="button"
                                    onClick={clearFilters}
                                    className="min-h-[42px] rounded-lg border border-slate-300 bg-white px-3 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                >
                                    Reset
                                </button>
                            )}
                        </div>
                    </form>
                </search>

                <ResponsiveTable
                    caption="Authorised client websites"
                    headers={['Website', 'Project', 'Platform', 'Status', 'Permitted WP Role', 'Last Connected', 'Quick Access']}
                    isEmpty={websites.length === 0}
                    emptyText={
                        user?.can_manage_websites
                            ? 'No client websites registered yet. Go to Client Websites to register and connect a WordPress site.'
                            : 'No client websites are currently assigned to your account. Ask your Project Manager or Administrator to grant access.'
                    }
                >
                    {websites.map((site) => (
                        <tr key={site.id} className="hover:bg-slate-50/80">
                            <th scope="row" className="px-4 py-3.5 text-left font-medium text-slate-900">
                                <Link href={`/websites/${site.id}`} className="font-semibold text-slate-900 hover:text-sky-700">
                                    {site.name}
                                </Link>
                                <div className="text-xs font-normal text-slate-500">{site.url}</div>
                            </th>
                            <td data-label="Project" className="px-4 py-3.5 text-slate-600">
                                {site.project ? (
                                    <div>
                                        <div className="font-medium text-slate-800">{site.project.name}</div>
                                        <div className="text-xs text-slate-500">{site.project.client_name}</div>
                                    </div>
                                ) : (
                                    <span className="text-slate-400">Unassigned</span>
                                )}
                            </td>
                            <td data-label="Platform" className="px-4 py-3.5 capitalize">
                                <span className="rounded-md bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700">
                                    {site.platform_type}
                                </span>
                            </td>
                            <td data-label="Status" className="px-4 py-3.5">
                                <StatusBadge status={site.connection_status} />
                            </td>
                            <td data-label="WP Role" className="px-4 py-3.5">
                                <span className="rounded-md bg-sky-50 px-2 py-0.5 font-mono text-xs font-semibold text-sky-800">
                                    {site.wp_role || '—'}
                                </span>
                            </td>
                            <td data-label="Last Connected" className="px-4 py-3.5 text-xs text-slate-500 whitespace-nowrap">
                                {formatDateTime(site.last_connected_at)}
                            </td>
                            <td data-label="Quick Access" className="px-4 py-3.5 whitespace-nowrap">
                                <OneClickLoginButton
                                    websiteId={site.id}
                                    websiteName={site.name}
                                    disabled={!site.can_login}
                                    compact
                                />
                            </td>
                        </tr>
                    ))}
                </ResponsiveTable>
            </section>

            {/* Recent Login & Security Activities */}
            <section aria-label="Recent website login activities" className="space-y-3">
                <div className="flex items-center justify-between">
                    <h2 className="text-lg font-bold text-slate-900">Recent Access &amp; Login Activity</h2>
                    <Link href="/activity-logs" className="text-sm font-semibold text-sky-700 hover:underline">
                        Open full activity log &rarr;
                    </Link>
                </div>

                <ResponsiveTable
                    caption="Recent platform and website access events"
                    headers={['Time', 'Employee', 'Website', 'Event', 'Status', 'Details']}
                    isEmpty={recentActivities.length === 0}
                    emptyText="No login or audit activity recorded yet."
                >
                    {recentActivities.map((log) => (
                        <tr key={log.id} className="hover:bg-slate-50/70">
                            <th scope="row" className="px-4 py-3 text-left text-xs font-medium text-slate-500 whitespace-nowrap">
                                {formatDateTime(log.created_at)}
                            </th>
                            <td data-label="Employee" className="px-4 py-3 text-xs font-medium text-slate-800">
                                {log.actor ? log.actor.name : 'System'}
                            </td>
                            <td data-label="Website" className="px-4 py-3 text-xs text-slate-700">
                                {log.website ? log.website.name : '—'}
                            </td>
                            <td data-label="Event" className="px-4 py-3 font-mono text-xs text-slate-600">
                                {log.event}
                            </td>
                            <td data-label="Status" className="px-4 py-3">
                                <StatusBadge status={log.status} />
                            </td>
                            <td data-label="Details" className="px-4 py-3 text-xs text-slate-600">
                                {log.message}
                            </td>
                        </tr>
                    ))}
                </ResponsiveTable>
            </section>
        </AppLayout>
    );
}
