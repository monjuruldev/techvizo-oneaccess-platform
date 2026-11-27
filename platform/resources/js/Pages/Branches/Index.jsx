import { useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Building2,
    Check,
    Copy,
    Edit3,
    Eye,
    FolderKanban,
    Globe,
    KeyRound,
    Loader2,
    MapPin,
    Mail,
    Plus,
    RefreshCw,
    Search,
    Trash2,
    Upload,
    Users,
} from 'lucide-react';
import ActionIconButton from '@/Components/ActionIconButton';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import CompanyBadge, { buildCompanyFilterOptions } from '@/Components/CompanyBadge';
import CountryRegionFields from '@/Components/CountryRegionFields';
import CsvImportModal from '@/Components/CsvImportModal';
import FilterDrawer, { FilterToggleButton } from '@/Components/FilterDrawer';
import ModalDialog from '@/Components/ModalDialog';
import Pagination from '@/Components/Pagination';
import ResponsiveTable from '@/Components/ResponsiveTable';
import SearchableSelect from '@/Components/SearchableSelect';
import StatusBadge from '@/Components/StatusBadge';
import UniqueCodeInput from '@/Components/UniqueCodeInput';
import useLiveFilter from '@/hooks/useLiveFilter';

export default function BranchesIndex({ branches, companies = [], canManageBranches = false, filters = {} }) {
    const { auth } = usePage().props;
    const user = auth?.user;
    const [showCreate, setShowCreate] = useState(false);
    const [showCsvImport, setShowCsvImport] = useState(false);
    const [showFilters, setShowFilters] = useState(false);
    const [editingBranch, setEditingBranch] = useState(null);
    const [createCodeState, setCreateCodeState] = useState({ checking: false, hasConflict: false });
    const [editCodeState, setEditCodeState] = useState({ checking: false, hasConflict: false });
    const [rotatingBranch, setRotatingBranch] = useState(null);
    const [deletingBranch, setDeletingBranch] = useState(null);
    const [deleting, setDeleting] = useState(false);
    const [copiedId, setCopiedId] = useState(null);

    const { values: f, isFiltering, updateInstant, updateDebounced, reset, dispatch } = useLiveFilter('/branches', {
        search: filters.search || '',
        status: filters.status || '',
        company_id: filters.company_id || '',
    });

    const activeFilterCount = [f.company_id, f.status].filter(Boolean).length;

    const createForm = useForm({
        company_id: '',
        name: '',
        code: '',
        status: 'active',
        location: '',
        country: '',
        region: '',
        contact_email: '',
        notes: '',
    });

    const editForm = useForm({
        company_id: '',
        name: '',
        code: '',
        status: 'active',
        location: '',
        country: '',
        region: '',
        contact_email: '',
        notes: '',
    });

    const openEdit = (branch) => {
        setEditingBranch(branch);
        editForm.setData({
            company_id: branch.company_id ? String(branch.company_id) : '',
            name: branch.name || '',
            code: branch.code || '',
            status: branch.status || 'active',
            location: branch.location || '',
            country: branch.country || '',
            region: branch.region || '',
            contact_email: branch.contact_email || '',
            notes: branch.notes || '',
        });
        editForm.clearErrors();
    };

    const handleCreate = (e) => {
        e.preventDefault();
        createForm.post('/branches', {
            preserveScroll: true,
            onSuccess: () => {
                createForm.reset();
                setShowCreate(false);
            },
        });
    };

    const handleUpdate = (e) => {
        e.preventDefault();
        if (!editingBranch) return;
        editForm.put(`/branches/${editingBranch.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setEditingBranch(null);
            },
        });
    };

    const handleRotateKey = () => {
        if (!rotatingBranch) return;
        router.post(
            `/branches/${rotatingBranch.id}/rotate-key`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => setRotatingBranch(null),
            }
        );
    };

    const handleDelete = () => {
        if (!deletingBranch || deleting) return;
        router.delete(`/branches/${deletingBranch.id}`, {
            preserveScroll: true,
            onStart: () => setDeleting(true),
            onSuccess: () => setDeletingBranch(null),
            onFinish: () => setDeleting(false),
        });
    };

    const copyApiKey = async (branch) => {
        if (!branch?.api_key) return;
        try {
            await navigator.clipboard.writeText(branch.api_key);
            setCopiedId(branch.id);
            setTimeout(() => setCopiedId(null), 2000);
        } catch {
            // Fallback ignored
        }
    };

    const totalBranches = branches?.total ?? branches?.data?.length ?? 0;
    const activeCount = (branches?.data || []).filter((b) => b.status === 'active').length;

    return (
        <AppLayout
            title="Branches"
            subtitle="Organize sub-accounts by branch. Each branch isolates its own team, projects, websites, and dedicated WordPress Auto-Connect API key."
            actions={
                canManageBranches && (
                    <div className="flex flex-wrap items-center justify-end gap-2">
                        <button
                            type="button"
                            onClick={() => setShowCsvImport(true)}
                            className="inline-flex min-h-[38px] items-center gap-1.5 whitespace-nowrap rounded-xl border border-zinc-200 bg-white px-3.5 text-xs font-semibold text-zinc-700 shadow-2xs transition hover:bg-zinc-50"
                        >
                            <Upload className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>CSV Import</span>
                        </button>
                        <button
                            type="button"
                            onClick={() => setShowCreate(true)}
                            className="inline-flex min-h-[38px] items-center gap-1.5 whitespace-nowrap rounded-xl bg-zinc-950 px-3.5 text-xs font-semibold text-white shadow-xs transition hover:bg-zinc-800"
                        >
                            <Plus className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>New Branch</span>
                        </button>
                    </div>
                )
            }
        >
            <Head title="Branches" />

            {/* Compact Overview Strip */}
            <div className="grid gap-4 sm:grid-cols-3">
                <div className="rounded-2xl border border-zinc-200/80 bg-white p-4 shadow-2xs">
                    <div className="flex items-center justify-between">
                        <p className="text-xs font-medium text-zinc-500">Total Branches</p>
                        <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-zinc-100 text-zinc-700">
                            <Building2 className="h-4 w-4" aria-hidden="true" />
                        </span>
                    </div>
                    <p className="mt-2 text-2xl font-semibold tracking-tight text-zinc-950">{totalBranches}</p>
                    <p className="mt-0.5 text-[11px] text-zinc-400">{activeCount} active on this page</p>
                </div>

                <div className="rounded-2xl border border-zinc-200/80 bg-white p-4 shadow-2xs">
                    <div className="flex items-center justify-between">
                        <p className="text-xs font-medium text-zinc-500">Data Isolation</p>
                        <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700">
                            <KeyRound className="h-4 w-4" aria-hidden="true" />
                        </span>
                    </div>
                    <p className="mt-2 text-sm font-semibold text-zinc-950">Strict Branch Scoping</p>
                    <p className="mt-0.5 text-[11px] leading-relaxed text-zinc-500">
                        Branch Admins, Team Leads, and Employees only see their assigned branch data.
                    </p>
                </div>

                <div className="rounded-2xl border border-zinc-200/80 bg-white p-4 shadow-2xs">
                    <div className="flex items-center justify-between">
                        <p className="text-xs font-medium text-zinc-500">Master &amp; Server Oversight</p>
                        <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-sky-50 text-sky-700">
                            <Globe className="h-4 w-4" aria-hidden="true" />
                        </span>
                    </div>
                    <p className="mt-2 text-sm font-semibold text-zinc-950">Per-Branch WP Auto-Connect</p>
                    <p className="mt-0.5 text-[11px] leading-relaxed text-zinc-500">
                        Paste a branch&apos;s API key into the WP plugin to auto-bind new sites straight to that branch.
                    </p>
                </div>
            </div>

            {/* Filter Bar */}
            <search>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        dispatch(f);
                    }}
                    method="GET"
                    action="/branches"
                    className="flex flex-wrap items-center gap-3 rounded-2xl border border-zinc-200/80 bg-white p-3.5 shadow-2xs"
                >
                    <div className="min-w-[220px] flex-1">
                        <label htmlFor="br-search" className="sr-only">
                            Search Branch Name, Code, or Location
                        </label>
                        <div className="relative">
                            {isFiltering ? (
                                <Loader2 className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 animate-spin text-sky-600" aria-hidden="true" />
                            ) : (
                                <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                            )}
                            <input
                                id="br-search"
                                name="search"
                                type="search"
                                value={f.search}
                                onChange={(e) => updateDebounced({ search: e.target.value })}
                                placeholder="Live search branch name, code, or location…"
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 bg-zinc-50/40 pr-3 pl-9 text-sm text-zinc-900 focus:border-zinc-900 focus:bg-white focus:outline-none"
                            />
                        </div>
                    </div>

                    <FilterToggleButton
                        activeCount={activeFilterCount}
                        onClick={() => setShowFilters(true)}
                        isFiltering={isFiltering}
                    />

                    {(f.search || activeFilterCount > 0) && (
                        <button
                            type="button"
                            onClick={() => reset({ search: '', status: '', company_id: '' })}
                            className="min-h-[40px] rounded-xl border border-zinc-200 bg-white px-3.5 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            Reset
                        </button>
                    )}
                </form>
            </search>

            <FilterDrawer
                open={showFilters}
                onClose={() => setShowFilters(false)}
                title="Filter Branches"
                activeCount={activeFilterCount}
                isFiltering={isFiltering}
                onReset={() => reset({ search: f.search, status: '', company_id: '' })}
            >
                {user?.has_global_company_scope && (
                    <div className="space-y-1.5">
                        <label htmlFor="br-company" className="block text-xs font-semibold text-zinc-700">
                            Company
                        </label>
                        <SearchableSelect
                            id="br-company"
                            name="company_id"
                            value={f.company_id}
                            onChange={(val) => updateInstant({ company_id: val })}
                            options={buildCompanyFilterOptions(companies)}
                            searchPlaceholder="Search company…"
                        />
                    </div>
                )}

                <div className="space-y-1.5">
                    <label htmlFor="br-status" className="block text-xs font-semibold text-zinc-700">
                        Branch Status
                    </label>
                    <SearchableSelect
                        id="br-status"
                        name="status"
                        value={f.status}
                        onChange={(val) => updateInstant({ status: val })}
                        options={[
                            { value: '', label: 'All Statuses' },
                            { value: 'active', label: 'Active' },
                            { value: 'inactive', label: 'Inactive' },
                        ]}
                        searchPlaceholder="Search status…"
                    />
                </div>
            </FilterDrawer>

            {/* Branches Table */}
            <ResponsiveTable
                caption="Company branches"
                headers={[
                    'Branch',
                    ...(user?.has_global_company_scope ? ['Company'] : []),
                    'Status',
                    'Resources',
                    ...(canManageBranches ? ['Branch WP API Key'] : []),
                    'Created',
                    'Actions',
                ]}
                isEmpty={(branches?.data || []).length === 0}
                emptyText="No branches found. Create your first branch to segment teams, projects, and websites."
            >
                {(branches?.data || []).map((branch) => (
                    <tr key={branch.id} className="hover:bg-zinc-50/70">
                        <td data-label="Branch" className="px-4 py-3.5 align-top">
                            <div className="flex items-start gap-3">
                                <span className="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-zinc-200 bg-zinc-50 text-zinc-700">
                                    <Building2 className="h-4 w-4" aria-hidden="true" />
                                </span>
                                <div className="min-w-0">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Link
                                            href={`/branches/${branch.id}`}
                                            className="font-semibold text-zinc-950 transition hover:text-sky-700"
                                        >
                                            {branch.name}
                                        </Link>
                                        <span className="rounded-md border border-zinc-200 bg-zinc-50 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-zinc-600">
                                            {branch.code}
                                        </span>
                                    </div>
                                    <div className="mt-1 flex flex-wrap items-center gap-3 text-xs text-zinc-500">
                                        {(branch.location || branch.country || branch.region) && (
                                            <span className="inline-flex items-center gap-1">
                                                <MapPin className="h-3 w-3 text-zinc-400" aria-hidden="true" />
                                                {[branch.location, branch.country, branch.region].filter(Boolean).join(' • ')}
                                            </span>
                                        )}
                                        {branch.contact_email && (
                                            <span className="inline-flex items-center gap-1">
                                                <Mail className="h-3 w-3 text-zinc-400" aria-hidden="true" />
                                                {branch.contact_email}
                                            </span>
                                        )}
                                    </div>
                                    {branch.notes && (
                                        <p className="mt-1 line-clamp-1 text-xs text-zinc-400">{branch.notes}</p>
                                    )}
                                </div>
                            </div>
                        </td>

                        {user?.has_global_company_scope && (
                            <td data-label="Company" className="px-4 py-3.5 align-top">
                                {branch.company ? (
                                    <Link href={`/companies/${branch.company.id}`} className="hover:opacity-80">
                                        <CompanyBadge company={branch.company} />
                                    </Link>
                                ) : (
                                    <CompanyBadge company={null} />
                                )}
                            </td>
                        )}

                        <td data-label="Status" className="px-4 py-3.5 align-top">
                            <StatusBadge status={branch.status} />
                        </td>

                        <td data-label="Resources" className="px-4 py-3.5 align-top">
                            <div className="flex flex-wrap items-center gap-1.5">
                                <Link
                                    href={`/users?branch_id=${branch.id}`}
                                    className="inline-flex items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2 py-1 text-xs font-medium text-zinc-700 transition hover:border-zinc-300 hover:bg-zinc-50"
                                >
                                    <Users className="h-3.5 w-3.5 text-zinc-400" aria-hidden="true" />
                                    <span>{branch.users_count}</span>
                                </Link>
                                <Link
                                    href={`/projects?branch_id=${branch.id}`}
                                    className="inline-flex items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2 py-1 text-xs font-medium text-zinc-700 transition hover:border-zinc-300 hover:bg-zinc-50"
                                >
                                    <FolderKanban className="h-3.5 w-3.5 text-zinc-400" aria-hidden="true" />
                                    <span>{branch.projects_count}</span>
                                </Link>
                                <Link
                                    href={`/websites?branch_id=${branch.id}`}
                                    className="inline-flex items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2 py-1 text-xs font-medium text-zinc-700 transition hover:border-zinc-300 hover:bg-zinc-50"
                                >
                                    <Globe className="h-3.5 w-3.5 text-zinc-400" aria-hidden="true" />
                                    <span>{branch.websites_count}</span>
                                </Link>
                            </div>
                        </td>

                        {canManageBranches && (
                            <td data-label="Branch WP API Key" className="px-4 py-3.5 align-top">
                                {branch.api_key ? (
                                    <div className="flex items-center gap-1.5">
                                        <code className="max-w-[140px] truncate rounded-lg border border-zinc-200 bg-zinc-50 px-2 py-1 font-mono text-[11px] text-zinc-700">
                                            {branch.api_key}
                                        </code>
                                        <ActionIconButton
                                            icon={copiedId === branch.id ? Check : Copy}
                                            label={copiedId === branch.id ? 'Copied Branch API Key' : 'Copy Branch WP API Key'}
                                            onClick={() => copyApiKey(branch)}
                                            variant={copiedId === branch.id ? 'success' : 'neutral'}
                                        />
                                        <ActionIconButton
                                            icon={RefreshCw}
                                            label={`Rotate API Key for ${branch.name}`}
                                            onClick={() => setRotatingBranch(branch)}
                                            variant="warning"
                                        />
                                    </div>
                                ) : (
                                    <span className="text-xs text-zinc-400">—</span>
                                )}
                            </td>
                        )}

                        <td data-label="Created" className="px-4 py-3.5 align-top text-xs whitespace-nowrap text-zinc-500">
                            {formatDateTime(branch.created_at)}
                        </td>

                        <td data-label="Actions" className="px-4 py-3.5 align-top text-right whitespace-nowrap">
                            <div className="inline-flex items-center justify-end gap-1.5">
                                <ActionIconButton
                                    icon={Eye}
                                    label={`View ${branch.name} Details`}
                                    href={`/branches/${branch.id}`}
                                    variant="neutral"
                                />
                                {canManageBranches && (
                                    <>
                                        <ActionIconButton
                                            icon={Edit3}
                                            label={`Edit ${branch.name}`}
                                            onClick={() => openEdit(branch)}
                                            variant="neutral"
                                        />
                                        <ActionIconButton
                                            icon={Trash2}
                                            label={`Delete ${branch.name}`}
                                            onClick={() => setDeletingBranch(branch)}
                                            variant="danger"
                                        />
                                    </>
                                )}
                            </div>
                        </td>
                    </tr>
                ))}
            </ResponsiveTable>

            <Pagination paginator={branches} />

            {/* Create Branch Modal */}
            <ModalDialog
                open={showCreate}
                onClose={() => setShowCreate(false)}
                title="Create New Branch"
                description="Each branch receives an isolated workspace and its own dedicated WordPress Auto-Connect API key."
            >
                <form onSubmit={handleCreate} className="space-y-4">
                    {user?.has_global_company_scope && (
                        <div className="space-y-1">
                            <div className="flex items-center justify-between gap-2">
                                <label htmlFor="create-branch-company" className="block text-xs font-semibold text-zinc-700">
                                    Company
                                </label>
                                {companies.length === 0 && (
                                    <Link href="/companies" className="text-[11px] font-semibold text-sky-700 hover:underline">
                                        + Create a company first
                                    </Link>
                                )}
                            </div>
                            <SearchableSelect
                                id="create-branch-company"
                                name="company_id"
                                value={createForm.data.company_id}
                                onChange={(val) => createForm.setData('company_id', val)}
                                options={[
                                    { value: '', label: 'Server / Unassigned Company' },
                                    ...companies.map((c) => ({ value: String(c.id), label: c.name, sublabel: c.code })),
                                ]}
                                searchPlaceholder="Search company…"
                            />
                            {createForm.errors.company_id && (
                                <p className="text-xs text-rose-600">{createForm.errors.company_id}</p>
                            )}
                        </div>
                    )}

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1">
                            <label htmlFor="create-branch-name" className="block text-xs font-semibold text-zinc-700">
                                Branch Name *
                            </label>
                            <input
                                id="create-branch-name"
                                type="text"
                                required
                                value={createForm.data.name}
                                onChange={(e) => createForm.setData('name', e.target.value)}
                                placeholder="e.g. Dhaka Operations, UK Office"
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm focus:border-zinc-950 focus:outline-none"
                            />
                            {createForm.errors.name && <p className="text-xs text-rose-600">{createForm.errors.name}</p>}
                        </div>

                        <UniqueCodeInput
                            id="create-branch-code"
                            label="Branch Code (optional)"
                            entityType="branch"
                            value={createForm.data.code}
                            onChange={(val) => createForm.setData('code', val)}
                            active={showCreate}
                            placeholder="Auto-generated if empty"
                            serverError={createForm.errors.code}
                            onValidityChange={setCreateCodeState}
                        />
                    </div>

                    <CountryRegionFields
                        idPrefix="create-branch"
                        data={createForm.data}
                        setData={createForm.setData}
                        errors={createForm.errors}
                        locationLabel="Location / City"
                        locationPlaceholder="e.g. London, UK"
                    />

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1">
                            <label htmlFor="create-branch-email" className="block text-xs font-semibold text-zinc-700">
                                Contact Email
                            </label>
                            <input
                                id="create-branch-email"
                                type="email"
                                value={createForm.data.contact_email}
                                onChange={(e) => createForm.setData('contact_email', e.target.value)}
                                placeholder="branch@company.com"
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm focus:border-zinc-950 focus:outline-none"
                            />
                            {createForm.errors.contact_email && (
                                <p className="text-xs text-rose-600">{createForm.errors.contact_email}</p>
                            )}
                        </div>

                        <div className="space-y-1">
                            <label htmlFor="create-branch-status" className="block text-xs font-semibold text-zinc-700">
                                Status
                            </label>
                            <select
                                id="create-branch-status"
                                value={createForm.data.status}
                                onChange={(e) => createForm.setData('status', e.target.value)}
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 bg-white px-3 text-sm focus:border-zinc-950 focus:outline-none"
                            >
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="create-branch-notes" className="block text-xs font-semibold text-zinc-700">
                            Notes
                        </label>
                        <textarea
                            id="create-branch-notes"
                            rows={2}
                            value={createForm.data.notes}
                            onChange={(e) => createForm.setData('notes', e.target.value)}
                            placeholder="Optional branch notes or operational details…"
                            className="w-full rounded-xl border border-zinc-200 px-3 py-2 text-sm focus:border-zinc-950 focus:outline-none"
                        />
                    </div>

                    <div className="flex justify-end gap-2 border-t border-zinc-100 pt-4">
                        <button
                            type="button"
                            onClick={() => setShowCreate(false)}
                            className="min-h-[38px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={createForm.processing || createCodeState.checking || createCodeState.hasConflict}
                            className="min-h-[38px] rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800 disabled:opacity-60"
                        >
                            {createForm.processing ? 'Creating…' : 'Create Branch'}
                        </button>
                    </div>
                </form>
            </ModalDialog>

            {/* Edit Branch Modal */}
            <ModalDialog
                open={Boolean(editingBranch)}
                onClose={() => setEditingBranch(null)}
                title={`Edit Branch — ${editingBranch?.name || ''}`}
                description="Update branch details, code, or operational status."
            >
                <form onSubmit={handleUpdate} className="space-y-4">
                    {user?.has_global_company_scope && (
                        <div className="space-y-1">
                            <label htmlFor="edit-branch-company" className="block text-xs font-semibold text-zinc-700">
                                Company
                            </label>
                            <SearchableSelect
                                id="edit-branch-company"
                                name="company_id"
                                value={editForm.data.company_id}
                                onChange={(val) => editForm.setData('company_id', val)}
                                options={[
                                    { value: '', label: 'Server / Unassigned Company' },
                                    ...companies.map((c) => ({ value: String(c.id), label: c.name, sublabel: c.code })),
                                ]}
                                searchPlaceholder="Search company…"
                            />
                            {editForm.errors.company_id && (
                                <p className="text-xs text-rose-600">{editForm.errors.company_id}</p>
                            )}
                        </div>
                    )}

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1">
                            <label htmlFor="edit-branch-name" className="block text-xs font-semibold text-zinc-700">
                                Branch Name *
                            </label>
                            <input
                                id="edit-branch-name"
                                type="text"
                                required
                                value={editForm.data.name}
                                onChange={(e) => editForm.setData('name', e.target.value)}
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm focus:border-zinc-950 focus:outline-none"
                            />
                            {editForm.errors.name && <p className="text-xs text-rose-600">{editForm.errors.name}</p>}
                        </div>

                        <UniqueCodeInput
                            id="edit-branch-code"
                            label="Branch Code *"
                            entityType="branch"
                            value={editForm.data.code}
                            onChange={(val) => editForm.setData('code', val)}
                            ignoreId={editingBranch?.id}
                            initialCode={editingBranch?.code || ''}
                            active={Boolean(editingBranch)}
                            required
                            serverError={editForm.errors.code}
                            onValidityChange={setEditCodeState}
                        />
                    </div>

                    <CountryRegionFields
                        idPrefix="edit-branch"
                        data={editForm.data}
                        setData={editForm.setData}
                        errors={editForm.errors}
                        locationLabel="Location / City"
                        locationPlaceholder="e.g. London, UK"
                    />

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1">
                            <label htmlFor="edit-branch-email" className="block text-xs font-semibold text-zinc-700">
                                Contact Email
                            </label>
                            <input
                                id="edit-branch-email"
                                type="email"
                                value={editForm.data.contact_email}
                                onChange={(e) => editForm.setData('contact_email', e.target.value)}
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm focus:border-zinc-950 focus:outline-none"
                            />
                            {editForm.errors.contact_email && (
                                <p className="text-xs text-rose-600">{editForm.errors.contact_email}</p>
                            )}
                        </div>

                        <div className="space-y-1">
                            <label htmlFor="edit-branch-status" className="block text-xs font-semibold text-zinc-700">
                                Status
                            </label>
                            <select
                                id="edit-branch-status"
                                value={editForm.data.status}
                                onChange={(e) => editForm.setData('status', e.target.value)}
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 bg-white px-3 text-sm focus:border-zinc-950 focus:outline-none"
                            >
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="edit-branch-notes" className="block text-xs font-semibold text-zinc-700">
                            Notes
                        </label>
                        <textarea
                            id="edit-branch-notes"
                            rows={2}
                            value={editForm.data.notes}
                            onChange={(e) => editForm.setData('notes', e.target.value)}
                            className="w-full rounded-xl border border-zinc-200 px-3 py-2 text-sm focus:border-zinc-950 focus:outline-none"
                        />
                    </div>

                    <div className="flex justify-end gap-2 border-t border-zinc-100 pt-4">
                        <button
                            type="button"
                            onClick={() => setEditingBranch(null)}
                            className="min-h-[38px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={editForm.processing || editCodeState.checking || editCodeState.hasConflict}
                            className="min-h-[38px] rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800 disabled:opacity-60"
                        >
                            {editForm.processing ? 'Saving…' : 'Save Changes'}
                        </button>
                    </div>
                </form>
            </ModalDialog>

            {/* Rotate Branch API Key Modal */}
            <ModalDialog
                open={Boolean(rotatingBranch)}
                onClose={() => setRotatingBranch(null)}
                title="Rotate Branch WordPress API Key?"
                description="Existing connected WordPress sites will stay online. Only new site auto-connections will require the newly generated branch key."
                maxWidth="max-w-md"
            >
                <div className="space-y-4">
                    <p className="text-sm text-zinc-600">
                        Rotate the WordPress Auto-Connect API key for{' '}
                        <strong className="font-semibold text-zinc-950">{rotatingBranch?.name}</strong>? The previous key will immediately stop accepting new site registrations.
                    </p>
                    <div className="flex justify-end gap-2">
                        <button
                            type="button"
                            onClick={() => setRotatingBranch(null)}
                            className="min-h-[38px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            onClick={handleRotateKey}
                            className="min-h-[38px] rounded-xl bg-amber-600 px-4 text-xs font-semibold text-white hover:bg-amber-700"
                        >
                            Rotate Key
                        </button>
                    </div>
                </div>
            </ModalDialog>

            {/* Delete Branch Modal */}
            <ModalDialog
                open={Boolean(deletingBranch)}
                onClose={() => setDeletingBranch(null)}
                title="Delete Branch?"
                description="Branches can only be deleted once all employees, projects, and websites have been reassigned."
                maxWidth="max-w-md"
            >
                <div className="space-y-4">
                    <p className="text-sm text-zinc-600">
                        Are you sure you want to permanently delete{' '}
                        <strong className="font-semibold text-zinc-950">{deletingBranch?.name}</strong>?
                    </p>
                    {(deletingBranch?.users_count > 0 ||
                        deletingBranch?.projects_count > 0 ||
                        deletingBranch?.websites_count > 0) && (
                        <div className="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                            This branch currently holds{' '}
                            <strong>{deletingBranch.users_count} employee(s)</strong>,{' '}
                            <strong>{deletingBranch.projects_count} project(s)</strong>, and{' '}
                            <strong>{deletingBranch.websites_count} website(s)</strong>. Reassign them before deleting.
                        </div>
                    )}
                    <div className="flex justify-end gap-2">
                        <button
                            type="button"
                            onClick={() => setDeletingBranch(null)}
                            className="min-h-[38px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            disabled={deleting}
                            onClick={handleDelete}
                            className="min-h-[38px] rounded-xl bg-rose-600 px-4 text-xs font-semibold text-white hover:bg-rose-700 disabled:opacity-60"
                        >
                            {deleting ? 'Deleting…' : 'Delete Branch'}
                        </button>
                    </div>
                </div>
            </ModalDialog>

            <CsvImportModal
                open={showCsvImport}
                onClose={() => setShowCsvImport(false)}
                resource="branches"
                defaultCompanyId={f.company_id}
            />
        </AppLayout>
    );
}
