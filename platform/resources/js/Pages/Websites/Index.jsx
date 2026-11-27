import { useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { KeyRound, Loader2, Plus, RefreshCw, Search, ShieldCheck } from 'lucide-react';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import BranchBadge from '@/Components/BranchBadge';
import ModalDialog from '@/Components/ModalDialog';
import OneClickLoginButton from '@/Components/OneClickLoginButton';
import Pagination from '@/Components/Pagination';
import ResponsiveTable from '@/Components/ResponsiveTable';
import StatusBadge from '@/Components/StatusBadge';
import TierBadge from '@/Components/TierBadge';
import useLiveFilter from '@/hooks/useLiveFilter';

export default function WebsitesIndex({ websites, projects, branches = [], projectTiers = {}, filters = {}, platforms }) {
    const { auth } = usePage().props;
    const user = auth?.user;
    const [showCreate, setShowCreate] = useState(false);

    const { values: f, isFiltering, updateInstant, updateDebounced, reset, dispatch } = useLiveFilter('/websites', {
        search: filters.search || '',
        status: filters.status || '',
        platform: filters.platform || '',
        project_id: filters.project_id || '',
        tier_priority: filters.tier_priority || '',
        branch_id: filters.branch_id || '',
    });

    const form = useForm({
        name: '',
        url: 'https://',
        project_id: '',
        branch_id: '',
        platform_type: 'wordpress',
        environment: 'production',
        admin_path: '/wp-admin/',
        notes: '',
    });

    const handleFilter = (e) => {
        e.preventDefault();
        dispatch(f);
    };

    const handleCreate = (e) => {
        e.preventDefault();
        form.post('/websites', {
            onSuccess: () => {
                form.reset();
                setShowCreate(false);
            },
        });
    };

    return (
        <AppLayout
            title="Client Websites"
            subtitle="Register WordPress & WooCommerce client sites, monitor connection health, and launch one-click admin sessions."
            actions={
                user?.can_manage_websites ? (
                    <button
                        type="button"
                        onClick={() => setShowCreate(true)}
                        className="inline-flex min-h-[42px] items-center gap-2 rounded-xl bg-slate-900 px-4 text-sm font-semibold text-white hover:bg-sky-600"
                    >
                        <Plus className="h-4 w-4" aria-hidden="true" />
                        <span>Add Client Website</span>
                    </button>
                ) : (
                    <Link
                        href="/access-requests"
                        className="inline-flex min-h-[42px] items-center gap-2 rounded-xl bg-slate-900 px-4 text-sm font-semibold text-white hover:bg-sky-600"
                    >
                        <KeyRound className="h-4 w-4" aria-hidden="true" />
                        <span>Request Website Access</span>
                    </Link>
                )
            }
        >
            <Head title="Client Websites" />

            <search>
                <form
                    onSubmit={handleFilter}
                    method="GET"
                    action="/websites"
                    className="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs"
                >
                    <div className="min-w-[220px] flex-1 space-y-1">
                        <label htmlFor="ws-search" className="block text-xs font-semibold text-slate-600">
                            Search Name, Domain, or Site Key
                        </label>
                        <div className="relative">
                            {isFiltering ? (
                                <Loader2 className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 animate-spin text-sky-600" aria-hidden="true" />
                            ) : (
                                <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
                            )}
                            <input
                                id="ws-search"
                                name="search"
                                type="search"
                                autoCorrect="off"
                                autoCapitalize="none"
                                spellCheck={false}
                                value={f.search}
                                onChange={(e) => updateDebounced({ search: e.target.value })}
                                placeholder="Live filter client websites…"
                                className="min-h-[42px] w-full rounded-lg border border-slate-300 pr-3 pl-9 text-sm"
                            />
                        </div>
                    </div>

                    {branches.length > 0 && (
                        <div className="w-40 space-y-1">
                            <label htmlFor="ws-branch" className="block text-xs font-semibold text-slate-600">Branch</label>
                            <select
                                id="ws-branch"
                                name="branch_id"
                                value={f.branch_id}
                                onChange={(e) => updateInstant({ branch_id: e.target.value })}
                                className="min-h-[42px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm"
                            >
                                <option value="">All Branches</option>
                                <option value="hq">HQ / Server</option>
                                {branches.map((b) => (
                                    <option key={b.id} value={String(b.id)}>{b.name}</option>
                                ))}
                            </select>
                        </div>
                    )}

                    <div className="w-40 space-y-1">
                        <label htmlFor="ws-project" className="block text-xs font-semibold text-slate-600">Project</label>
                        <select
                            id="ws-project"
                            name="project_id"
                            value={f.project_id}
                            onChange={(e) => updateInstant({ project_id: e.target.value })}
                            className="min-h-[42px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm"
                        >
                            <option value="">All Projects</option>
                            {projects.map((p) => (
                                <option key={p.id} value={String(p.id)}>{p.name}</option>
                            ))}
                        </select>
                    </div>

                    <div className="w-44 space-y-1">
                        <label htmlFor="ws-tier" className="block text-xs font-semibold text-slate-600">Tier Priority</label>
                        <select
                            id="ws-tier"
                            name="tier_priority"
                            value={f.tier_priority}
                            onChange={(e) => updateInstant({ tier_priority: e.target.value })}
                            className="min-h-[42px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm"
                        >
                            <option value="">All Tiers</option>
                            {Object.entries(projectTiers).map(([val, label]) => (
                                <option key={val} value={val}>{label}</option>
                            ))}
                        </select>
                    </div>

                    <div className="w-36 space-y-1">
                        <label htmlFor="ws-platform" className="block text-xs font-semibold text-slate-600">Platform</label>
                        <select
                            id="ws-platform"
                            name="platform"
                            value={f.platform}
                            onChange={(e) => updateInstant({ platform: e.target.value })}
                            className="min-h-[42px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm"
                        >
                            <option value="">All</option>
                            {Object.entries(platforms).map(([val, label]) => (
                                <option key={val} value={val}>{label}</option>
                            ))}
                        </select>
                    </div>

                    <div className="w-36 space-y-1">
                        <label htmlFor="ws-status" className="block text-xs font-semibold text-slate-600">Status</label>
                        <select
                            id="ws-status"
                            name="status"
                            value={f.status}
                            onChange={(e) => updateInstant({ status: e.target.value })}
                            className="min-h-[42px] w-full rounded-lg border border-slate-300 bg-white px-3 text-sm"
                        >
                            <option value="">All</option>
                            <option value="connected">Connected</option>
                            <option value="pending">Pending</option>
                            <option value="error">Error</option>
                            <option value="disconnected">Disconnected</option>
                        </select>
                    </div>

                    {(f.search || f.project_id || f.tier_priority || f.platform || f.status || f.branch_id) && (
                        <button
                            type="button"
                            onClick={() => reset({ search: '', project_id: '', tier_priority: '', platform: '', status: '', branch_id: '' })}
                            className="min-h-[42px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            Reset
                        </button>
                    )}
                </form>
            </search>

            <ResponsiveTable
                caption="Registered client websites"
                headers={['Website', 'Project', 'Platform / Env', 'Status & Telemetry', 'Updates', 'Assigned', 'Actions']}
                isEmpty={websites.data.length === 0}
                emptyText="No client websites match the current filter. Click 'Add Client Website' or connect directly from the WordPress plugin."
            >
                {websites.data.map((site) => (
                    <tr key={site.id} className="hover:bg-slate-50/80">
                        <th scope="row" className="px-4 py-3.5 text-left font-medium">
                            <div className="flex flex-wrap items-center gap-2">
                                <Link href={`/websites/${site.id}`} className="font-semibold text-slate-900 hover:text-sky-700">
                                    {site.name}
                                </Link>
                                {site.branch && <BranchBadge branch={site.branch} fallback={null} />}
                            </div>
                            <div className="text-xs font-normal text-slate-500">{site.url}</div>
                        </th>
                        <td data-label="Project" className="px-4 py-3.5 text-xs text-slate-600">
                            {site.project ? (
                                <div className="space-y-1">
                                    <div className="font-semibold text-slate-800">{site.project.name}</div>
                                    <div>{site.project.client_name}</div>
                                    <TierBadge tier={site.project.tier_priority} compact />
                                </div>
                            ) : (
                                <span className="text-slate-400">—</span>
                            )}
                        </td>
                        <td data-label="Platform" className="px-4 py-3.5 text-xs">
                            <span className="inline-block rounded-md bg-slate-100 px-2 py-0.5 font-semibold text-slate-700 capitalize">
                                {site.platform_type}
                            </span>
                            <div className="mt-1 text-slate-500 capitalize">{site.environment}</div>
                        </td>
                        <td data-label="Status" className="px-4 py-3.5">
                            <StatusBadge status={site.connection_status} />
                            {site.wp_version && (
                                <div className="mt-1 text-[11px] text-slate-500">
                                    WP {site.wp_version} • Plugin {site.plugin_version || '—'}
                                    {site.last_health_latency_ms ? ` • ${site.last_health_latency_ms}ms` : ''}
                                </div>
                            )}
                            {site.last_error && (
                                <div className="mt-1 max-w-xs truncate text-[11px] text-rose-600" title={site.last_error}>
                                    {site.last_error}
                                </div>
                            )}
                        </td>
                        <td data-label="Updates" className="px-4 py-3.5 text-xs whitespace-nowrap">
                            {site.connection_status === 'connected' ? (
                                site.total_updates_count > 0 ? (
                                    <Link href={`/websites/${site.id}`} className="inline-flex items-center gap-1 rounded-full border border-amber-300 bg-amber-50 px-2.5 py-0.5 font-semibold text-amber-800 hover:bg-amber-100">
                                        {site.total_updates_count} update(s)
                                    </Link>
                                ) : (
                                    <span className="inline-flex items-center rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 font-semibold text-emerald-800">
                                        Up to date
                                    </span>
                                )
                            ) : (
                                <span className="text-slate-400">—</span>
                            )}
                            {site.plugins_count > 0 && (
                                <div className="mt-1 text-[11px] text-slate-500">
                                    {site.plugins_count} plugins • {site.themes_count} themes
                                </div>
                            )}
                        </td>
                        <td data-label="Assigned" className="px-4 py-3.5 text-xs font-semibold text-slate-700">
                            {site.assigned_employees_count} user(s)
                        </td>
                        <td data-label="Actions" className="px-4 py-3.5 whitespace-nowrap">
                            <div className="flex flex-wrap items-center justify-end gap-2">
                                <OneClickLoginButton
                                    websiteId={site.id}
                                    websiteName={site.name}
                                    disabled={!site.can_login}
                                    compact
                                />
                                {site.can_manage && (
                                    <button
                                        type="button"
                                        onClick={() => router.post(`/websites/${site.id}/health-check`)}
                                        title="Run connection health check"
                                        className="inline-flex min-h-[36px] items-center gap-1 rounded-lg border border-slate-300 bg-white px-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                                    >
                                        <RefreshCw className="h-3.5 w-3.5" aria-hidden="true" />
                                        <span>Check</span>
                                    </button>
                                )}
                                <Link
                                    href={`/websites/${site.id}`}
                                    className="inline-flex min-h-[36px] items-center rounded-lg border border-slate-300 bg-white px-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                                >
                                    Details
                                </Link>
                            </div>
                        </td>
                    </tr>
                ))}
            </ResponsiveTable>

            <Pagination paginator={websites} />

            {/* Register New Client Website Modal */}
            <ModalDialog
                open={showCreate}
                onClose={() => setShowCreate(false)}
                title="Register Client Website"
                description="Generates unique encrypted integration credentials & a one-time pairing token for Techvizo/RMB Connect."
            >
                <form onSubmit={handleCreate} method="POST" action="/websites" className="space-y-4">
                    <div className="space-y-1.5">
                        <label htmlFor="site-name" className="block text-sm font-semibold text-slate-800">
                            Website Name <span className="text-rose-600">*</span>
                        </label>
                        <input
                            id="site-name"
                            name="name"
                            type="text"
                            required
                            autoFocus
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            placeholder="e.g. Acme Store Production"
                            className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5"
                        />
                        {form.errors.name && <p role="alert" className="text-xs text-rose-600">{form.errors.name}</p>}
                    </div>

                    <div className="space-y-1.5">
                        <label htmlFor="site-url" className="block text-sm font-semibold text-slate-800">
                            WordPress Site URL <span className="text-rose-600">*</span>
                        </label>
                        <input
                            id="site-url"
                            name="url"
                            type="url"
                            required
                            autoCorrect="off"
                            autoCapitalize="none"
                            spellCheck={false}
                            value={form.data.url}
                            onChange={(e) => form.setData('url', e.target.value)}
                            placeholder="https://client-website.com"
                            className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5"
                        />
                        {form.errors.url && <p role="alert" className="text-xs text-rose-600">{form.errors.url}</p>}
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <label htmlFor="site-platform" className="block text-sm font-semibold text-slate-800">
                                Platform Type <span className="text-rose-600">*</span>
                            </label>
                            <select
                                id="site-platform"
                                name="platform_type"
                                value={form.data.platform_type}
                                onChange={(e) => form.setData('platform_type', e.target.value)}
                                className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3"
                            >
                                {Object.entries(platforms).map(([val, label]) => (
                                    <option key={val} value={val}>{label}</option>
                                ))}
                            </select>
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="site-env" className="block text-sm font-semibold text-slate-800">
                                Environment
                            </label>
                            <select
                                id="site-env"
                                name="environment"
                                value={form.data.environment}
                                onChange={(e) => form.setData('environment', e.target.value)}
                                className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3"
                            >
                                <option value="production">Production</option>
                                <option value="staging">Staging</option>
                                <option value="development">Development</option>
                            </select>
                        </div>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <label htmlFor="site-project" className="block text-sm font-semibold text-slate-800">
                                Client Project
                            </label>
                            <select
                                id="site-project"
                                name="project_id"
                                value={form.data.project_id}
                                onChange={(e) => form.setData('project_id', e.target.value)}
                                className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3"
                            >
                                <option value="">No project assigned</option>
                                {projects.map((p) => (
                                    <option key={p.id} value={p.id}>{p.name} ({p.client_name})</option>
                                ))}
                            </select>
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="site-admin-path" className="block text-sm font-semibold text-slate-800">
                                WP Admin Redirect Path
                            </label>
                            <input
                                id="site-admin-path"
                                name="admin_path"
                                type="text"
                                autoCorrect="off"
                                autoCapitalize="none"
                                spellCheck={false}
                                value={form.data.admin_path}
                                onChange={(e) => form.setData('admin_path', e.target.value)}
                                className="min-h-[44px] w-full rounded-lg border border-slate-300 px-3.5"
                            />
                        </div>
                    </div>

                    {branches.length > 0 && (
                        <div className="space-y-1.5">
                            <label htmlFor="site-branch" className="block text-sm font-semibold text-slate-800">
                                Branch Assignment
                            </label>
                            <select
                                id="site-branch"
                                name="branch_id"
                                value={form.data.branch_id}
                                onChange={(e) => form.setData('branch_id', e.target.value)}
                                className="min-h-[44px] w-full rounded-lg border border-slate-300 bg-white px-3"
                            >
                                <option value="">HQ / Server (or inherit from selected Project)</option>
                                {branches.map((b) => (
                                    <option key={b.id} value={String(b.id)}>
                                        {b.name} ({b.code})
                                    </option>
                                ))}
                            </select>
                        </div>
                    )}

                    <div className="space-y-1.5">
                        <label htmlFor="site-notes" className="block text-sm font-semibold text-slate-800">
                            Notes
                        </label>
                        <textarea
                            id="site-notes"
                            name="notes"
                            rows={2}
                            value={form.data.notes}
                            onChange={(e) => form.setData('notes', e.target.value)}
                            className="w-full rounded-lg border border-slate-300 p-3 text-sm"
                        />
                    </div>

                    <div className="flex items-center justify-end gap-3 border-t border-slate-200 pt-4">
                        <button
                            type="button"
                            onClick={() => setShowCreate(false)}
                            className="min-h-[42px] rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="inline-flex min-h-[42px] items-center gap-2 rounded-xl bg-sky-600 px-5 text-sm font-semibold text-white hover:bg-sky-700 disabled:opacity-60"
                        >
                            <ShieldCheck className="h-4 w-4" aria-hidden="true" />
                            <span>{form.processing ? 'Registering…' : 'Register & Generate Credentials'}</span>
                        </button>
                    </div>
                </form>
            </ModalDialog>
        </AppLayout>
    );
}
