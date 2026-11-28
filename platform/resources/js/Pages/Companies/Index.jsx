import { useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Ban,
    Briefcase,
    Building2,
    Check,
    CheckCircle2,
    Clock,
    Copy,
    Edit3,
    Eye,
    FolderKanban,
    Globe,
    Inbox,
    KeyRound,
    Loader2,
    Mail,
    MapPin,
    Plus,
    RefreshCw,
    Search,
    ShieldCheck,
    Trash2,
    Upload,
    UserCheck,
    Users,
    XCircle,
} from 'lucide-react';
import ActionIconButton from '@/Components/ActionIconButton';
import AppLayout, { formatDateTime } from '@/Components/AppLayout';
import CountryRegionFields from '@/Components/CountryRegionFields';
import CsvImportModal from '@/Components/CsvImportModal';
import FilterDrawer, { FilterToggleButton } from '@/Components/FilterDrawer';
import ModalDialog from '@/Components/ModalDialog';
import Pagination from '@/Components/Pagination';
import PasswordInput from '@/Components/PasswordInput';
import ResponsiveTable from '@/Components/ResponsiveTable';
import SearchableSelect from '@/Components/SearchableSelect';
import StatusBadge from '@/Components/StatusBadge';
import ToggleSwitch from '@/Components/ToggleSwitch';
import UniqueCodeInput from '@/Components/UniqueCodeInput';
import useLiveFilter from '@/hooks/useLiveFilter';

export default function CompaniesIndex({
    companies,
    canManageCompanies = false,
    canReviewRegistrations = false,
    registrations = [],
    pendingRegistrationsCount = 0,
    initialTab = 'companies',
    filters = {},
}) {
    const { appName } = usePage().props;
    const brandName = appName || 'ShieldPax';
    const [activeTab, setActiveTab] = useState(
        canReviewRegistrations && (initialTab === 'registrations' || (pendingRegistrationsCount > 0 && initialTab === 'registrations'))
            ? 'registrations'
            : 'companies'
    );
    const [regStatusFilter, setRegStatusFilter] = useState('all');
    const [regSearch, setRegSearch] = useState('');
    const [approvingRegistration, setApprovingRegistration] = useState(null);
    const [rejectingRegistration, setRejectingRegistration] = useState(null);
    const [approveCodeState, setApproveCodeState] = useState({ checking: false, hasConflict: false });
    const [showCreate, setShowCreate] = useState(false);
    const [showCsvImport, setShowCsvImport] = useState(false);
    const [showFilters, setShowFilters] = useState(false);
    const [editingCompany, setEditingCompany] = useState(null);
    const [createCodeState, setCreateCodeState] = useState({ checking: false, hasConflict: false });
    const [editCodeState, setEditCodeState] = useState({ checking: false, hasConflict: false });
    const [suspendingCompany, setSuspendingCompany] = useState(null);
    const [rotatingCompany, setRotatingCompany] = useState(null);
    const [deletingCompany, setDeletingCompany] = useState(null);
    const [deleting, setDeleting] = useState(false);
    const [selectedIds, setSelectedIds] = useState([]);
    const [showBulkDelete, setShowBulkDelete] = useState(false);
    const [bulkDeleting, setBulkDeleting] = useState(false);
    const [copiedId, setCopiedId] = useState(null);

    const { values: f, isFiltering, updateInstant, updateDebounced, reset, dispatch } = useLiveFilter('/companies', {
        search: filters.search || '',
        status: filters.status || '',
    });

    const activeFilterCount = [f.status].filter(Boolean).length;

    const createForm = useForm({
        name: '',
        code: '',
        status: 'active',
        contact_email: '',
        website_url: '',
        location: '',
        country: '',
        region: '',
        max_branches: '',
        max_websites: '',
        max_users: '',
        notes: '',
        create_master_admin: false,
        master_admin_name: '',
        master_admin_email: '',
        master_admin_password: '',
        master_admin_password_confirmation: '',
    });

    const editForm = useForm({
        name: '',
        code: '',
        status: 'active',
        contact_email: '',
        website_url: '',
        location: '',
        country: '',
        region: '',
        max_branches: '',
        max_websites: '',
        max_users: '',
        notes: '',
    });

    const approveForm = useForm({
        company_code: '',
        max_branches: '',
        max_websites: '',
        max_users: '',
        review_note: '',
    });

    const rejectForm = useForm({
        review_note: '',
    });

    const openApproveRegistration = (reg) => {
        setApprovingRegistration(reg);
        approveForm.setData({
            company_code: reg.company_code || '',
            max_branches: '',
            max_websites: '',
            max_users: '',
            review_note: '',
        });
        approveForm.clearErrors();
    };

    const openRejectRegistration = (reg) => {
        setRejectingRegistration(reg);
        rejectForm.setData({ review_note: '' });
        rejectForm.clearErrors();
    };

    const handleApproveRegistration = (e) => {
        e.preventDefault();
        if (!approvingRegistration) return;
        approveForm.post(`/company-registrations/${approvingRegistration.id}/approve`, {
            preserveScroll: true,
            onSuccess: () => {
                setApprovingRegistration(null);
                approveForm.reset();
            },
        });
    };

    const handleRejectRegistration = (e) => {
        e.preventDefault();
        if (!rejectingRegistration) return;
        rejectForm.post(`/company-registrations/${rejectingRegistration.id}/reject`, {
            preserveScroll: true,
            onSuccess: () => {
                setRejectingRegistration(null);
                rejectForm.reset();
            },
        });
    };

    const openEdit = (company) => {
        setEditingCompany(company);
        editForm.setData({
            name: company.name || '',
            code: company.code || '',
            status: company.status || 'active',
            contact_email: company.contact_email || '',
            website_url: company.website_url || '',
            location: company.location || '',
            country: company.country || '',
            region: company.region || '',
            max_branches: company.max_branches ?? '',
            max_websites: company.max_websites ?? '',
            max_users: company.max_users ?? '',
            notes: company.notes || '',
        });
        editForm.clearErrors();
    };

    const handleCreate = (e) => {
        e.preventDefault();
        createForm.post('/companies', {
            preserveScroll: true,
            onSuccess: () => {
                createForm.reset();
                setShowCreate(false);
            },
        });
    };

    const handleUpdate = (e) => {
        e.preventDefault();
        if (!editingCompany) return;
        editForm.put(`/companies/${editingCompany.id}`, {
            preserveScroll: true,
            onSuccess: () => setEditingCompany(null),
        });
    };

    const handleSuspend = () => {
        if (!suspendingCompany) return;
        router.post(
            `/companies/${suspendingCompany.id}/suspend`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => setSuspendingCompany(null),
            }
        );
    };

    const handleRotateKey = () => {
        if (!rotatingCompany) return;
        router.post(
            `/companies/${rotatingCompany.id}/rotate-key`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => setRotatingCompany(null),
            }
        );
    };

    const handleDelete = () => {
        if (!deletingCompany || deleting) return;
        const targetId = deletingCompany.id;
        router.delete(`/companies/${targetId}`, {
            data: { force: true },
            preserveScroll: true,
            onStart: () => setDeleting(true),
            onSuccess: () => {
                setDeletingCompany(null);
                setSelectedIds((prev) => prev.filter((id) => id !== targetId));
            },
            onFinish: () => setDeleting(false),
        });
    };

    const companyRows = companies?.data || [];
    const visibleIds = companyRows.map((c) => c.id);
    const allSelected = visibleIds.length > 0 && visibleIds.every((id) => selectedIds.includes(id));

    const toggleSelectAll = () => {
        if (allSelected) {
            setSelectedIds((prev) => prev.filter((id) => !visibleIds.includes(id)));
        } else {
            setSelectedIds((prev) => Array.from(new Set([...prev, ...visibleIds])));
        }
    };

    const toggleSelectOne = (id) => {
        setSelectedIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
    };

    const handleBulkDelete = () => {
        if (bulkDeleting || selectedIds.length === 0) return;
        router.delete('/companies/bulk', {
            data: { ids: selectedIds, force: true },
            preserveScroll: true,
            onStart: () => setBulkDeleting(true),
            onSuccess: () => {
                setShowBulkDelete(false);
                setSelectedIds([]);
            },
            onFinish: () => setBulkDeleting(false),
        });
    };

    const selectedCompanies = companyRows.filter((c) => selectedIds.includes(c.id));

    const copyApiKey = async (company) => {
        if (!company?.api_key) return;
        try {
            await navigator.clipboard.writeText(company.api_key);
            setCopiedId(company.id);
            setTimeout(() => setCopiedId(null), 2000);
        } catch {
            // Clipboard unavailable
        }
    };

    const totalCompanies = companies?.total ?? companies?.data?.length ?? 0;
    const activeCount = (companies?.data || []).filter((c) => c.status === 'active').length;
    const suspendedCount = (companies?.data || []).filter((c) => c.status === 'suspended').length;

    const filteredRegistrations = (registrations || []).filter((reg) => {
        if (regStatusFilter !== 'all' && reg.status !== regStatusFilter) {
            return false;
        }
        const q = regSearch.trim().toLowerCase();
        if (!q) return true;
        return [
            reg.company_name,
            reg.company_code,
            reg.contact_email,
            reg.admin_name,
            reg.admin_email,
            reg.location,
            reg.country,
        ]
            .filter(Boolean)
            .some((field) => String(field).toLowerCase().includes(q));
    });

    return (
        <AppLayout
            title="Companies"
            subtitle="Multi-tenant company workspaces. Each company isolates its own Master Admin, branches, teams, projects, websites, and WordPress Auto-Connect key."
            actions={
                canManageCompanies && (
                    <div className="flex flex-wrap items-center justify-end gap-2">
                        {selectedIds.length > 0 && (
                            <button
                                type="button"
                                onClick={() => setShowBulkDelete(true)}
                                className="inline-flex min-h-[38px] items-center gap-1.5 whitespace-nowrap rounded-xl bg-rose-600 px-3.5 text-xs font-semibold text-white shadow-xs transition hover:bg-rose-700"
                            >
                                <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Delete Selected ({selectedIds.length})</span>
                            </button>
                        )}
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
                            <span>New Company</span>
                        </button>
                    </div>
                )
            }
        >
            <Head title="Companies" />

            {/* Overview Strip */}
            <div className="grid gap-4 sm:grid-cols-3">
                <div className="rounded-2xl border border-zinc-200/80 bg-white p-4 shadow-2xs">
                    <div className="flex items-center justify-between">
                        <p className="text-xs font-medium text-zinc-500">Registered Companies</p>
                        <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-sky-50 text-sky-700">
                            <Briefcase className="h-4 w-4" aria-hidden="true" />
                        </span>
                    </div>
                    <p className="mt-2 text-2xl font-semibold tracking-tight text-zinc-950">{totalCompanies}</p>
                    <p className="mt-0.5 text-[11px] text-zinc-400">
                        {activeCount} active{suspendedCount > 0 ? ` • ${suspendedCount} suspended` : ''}
                    </p>
                </div>

                <div className="rounded-2xl border border-zinc-200/80 bg-white p-4 shadow-2xs">
                    <div className="flex items-center justify-between">
                        <p className="text-xs font-medium text-zinc-500">Strict Tenant Isolation</p>
                        <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700">
                            <ShieldCheck className="h-4 w-4" aria-hidden="true" />
                        </span>
                    </div>
                    <p className="mt-2 text-sm font-semibold text-zinc-950">Company → Branch Scoping</p>
                    <p className="mt-0.5 text-[11px] leading-relaxed text-zinc-500">
                        Each company&apos;s Master Admin sees only their own company&apos;s branches and data — zero cross-company visibility.
                    </p>
                </div>

                <div className="rounded-2xl border border-zinc-200/80 bg-white p-4 shadow-2xs">
                    <div className="flex items-center justify-between">
                        <p className="text-xs font-medium text-zinc-500">Dedicated WP Auto-Connect</p>
                        <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-zinc-100 text-zinc-700">
                            <KeyRound className="h-4 w-4" aria-hidden="true" />
                        </span>
                    </div>
                    <p className="mt-2 text-sm font-semibold text-zinc-950">Company &amp; Branch API Keys</p>
                    <p className="mt-0.5 text-[11px] leading-relaxed text-zinc-500">
                        Connect WordPress sites using a company key or a specific branch key for instant workspace routing.
                    </p>
                </div>
            </div>

            {/* Pending Registrations Alert Banner */}
            {canReviewRegistrations && pendingRegistrationsCount > 0 && activeTab !== 'registrations' && (
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-200 bg-amber-50/90 px-4 py-3 text-xs text-amber-950">
                    <div className="flex items-center gap-2.5">
                        <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-amber-500/15 text-amber-700">
                            <Clock className="h-4 w-4" aria-hidden="true" />
                        </span>
                        <div>
                            <p className="font-semibold">
                                {pendingRegistrationsCount} company registration request{pendingRegistrationsCount === 1 ? '' : 's'} awaiting approval
                            </p>
                            <p className="text-[11px] text-amber-800">
                                Review applicant company &amp; Master Admin details and approve or reject workspace activation.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={() => setActiveTab('registrations')}
                        className="inline-flex min-h-[34px] items-center gap-1.5 rounded-xl bg-amber-600 px-3.5 text-xs font-semibold text-white transition hover:bg-amber-700"
                    >
                        <UserCheck className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Review Requests</span>
                    </button>
                </div>
            )}

            {/* Tab Switcher (Companies vs Registration Requests) */}
            {canReviewRegistrations && (
                <div className="flex flex-wrap items-center gap-2 border-b border-zinc-200/80 pb-3">
                    <button
                        type="button"
                        onClick={() => setActiveTab('companies')}
                        className={`inline-flex min-h-[38px] items-center gap-2 rounded-xl px-4 text-xs font-semibold transition ${
                            activeTab === 'companies'
                                ? 'bg-zinc-950 text-white shadow-2xs'
                                : 'border border-zinc-200 bg-white text-zinc-700 hover:bg-zinc-50'
                        }`}
                    >
                        <Briefcase className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Active Companies</span>
                        <span
                            className={`rounded-full px-1.5 py-0.5 text-[10px] font-bold ${
                                activeTab === 'companies' ? 'bg-white/20 text-white' : 'bg-zinc-100 text-zinc-600'
                            }`}
                        >
                            {totalCompanies}
                        </span>
                    </button>

                    <button
                        type="button"
                        onClick={() => setActiveTab('registrations')}
                        className={`inline-flex min-h-[38px] items-center gap-2 rounded-xl px-4 text-xs font-semibold transition ${
                            activeTab === 'registrations'
                                ? 'bg-zinc-950 text-white shadow-2xs'
                                : 'border border-zinc-200 bg-white text-zinc-700 hover:bg-zinc-50'
                        }`}
                    >
                        <Inbox className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Registration Requests</span>
                        {pendingRegistrationsCount > 0 ? (
                            <span className="rounded-full bg-amber-500 px-1.5 py-0.5 text-[10px] font-bold text-white">
                                {pendingRegistrationsCount} pending
                            </span>
                        ) : (
                            <span
                                className={`rounded-full px-1.5 py-0.5 text-[10px] font-bold ${
                                    activeTab === 'registrations' ? 'bg-white/20 text-white' : 'bg-zinc-100 text-zinc-600'
                                }`}
                            >
                                {registrations.length}
                            </span>
                        )}
                    </button>
                </div>
            )}

            {activeTab === 'registrations' && canReviewRegistrations ? (
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-zinc-200/80 bg-white p-3.5 shadow-2xs">
                        <div className="flex flex-wrap items-center gap-1.5">
                            {[
                                { key: 'all', label: 'All', count: registrations.length },
                                {
                                    key: 'pending',
                                    label: 'Pending',
                                    count: registrations.filter((r) => r.status === 'pending').length,
                                },
                                {
                                    key: 'approved',
                                    label: 'Approved',
                                    count: registrations.filter((r) => r.status === 'approved').length,
                                },
                                {
                                    key: 'rejected',
                                    label: 'Rejected',
                                    count: registrations.filter((r) => r.status === 'rejected').length,
                                },
                            ].map((pill) => (
                                <button
                                    key={pill.key}
                                    type="button"
                                    onClick={() => setRegStatusFilter(pill.key)}
                                    className={`inline-flex min-h-[34px] items-center gap-1.5 rounded-xl px-3 text-xs font-semibold transition ${
                                        regStatusFilter === pill.key
                                            ? 'bg-zinc-950 text-white'
                                            : 'border border-zinc-200 bg-white text-zinc-600 hover:bg-zinc-50'
                                    }`}
                                >
                                    <span>{pill.label}</span>
                                    <span
                                        className={`rounded-full px-1.5 py-0.5 text-[10px] font-bold ${
                                            regStatusFilter === pill.key
                                                ? 'bg-white/20 text-white'
                                                : 'bg-zinc-100 text-zinc-600'
                                        }`}
                                    >
                                        {pill.count}
                                    </span>
                                </button>
                            ))}
                        </div>

                        <div className="relative min-w-[220px] flex-1 sm:max-w-xs">
                            <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                            <input
                                type="search"
                                value={regSearch}
                                onChange={(e) => setRegSearch(e.target.value)}
                                placeholder="Search company or admin email…"
                                className="min-h-[38px] w-full rounded-xl border border-zinc-200 bg-zinc-50/40 pr-3 pl-9 text-xs focus:border-zinc-900 focus:bg-white focus:outline-none"
                            />
                        </div>
                    </div>

                    {filteredRegistrations.length === 0 ? (
                        <div className="rounded-2xl border border-dashed border-zinc-300 bg-white px-6 py-12 text-center">
                            <Inbox className="mx-auto h-8 w-8 text-zinc-300" aria-hidden="true" />
                            <p className="mt-3 text-sm font-semibold text-zinc-900">No company registration requests found</p>
                            <p className="mt-1 text-xs text-zinc-500">
                                New self-service registrations submitted from the {brandName} portal will appear here for approval.
                            </p>
                        </div>
                    ) : (
                        <ResponsiveTable
                            caption="Self-service company registration requests"
                            headers={[
                                'Company Details',
                                'Master Admin Applicant',
                                'Status',
                                'Submitted / Review',
                                'Actions',
                            ]}
                        >
                            {filteredRegistrations.map((reg) => (
                                <tr key={reg.id} className="border-t border-zinc-100 transition hover:bg-zinc-50/70">
                                    <th scope="row" className="px-4 py-3.5 text-left align-top font-normal">
                                        <div className="space-y-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="text-sm font-semibold text-zinc-950">{reg.company_name}</span>
                                                {reg.company_code && (
                                                    <span className="rounded-md bg-zinc-100 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-zinc-700">
                                                        {reg.company_code}
                                                    </span>
                                                )}
                                            </div>
                                            <div className="flex flex-wrap items-center gap-2 text-[11px] text-zinc-500">
                                                <span className="inline-flex items-center gap-1">
                                                    <Mail className="h-3 w-3 text-zinc-400" aria-hidden="true" />
                                                    <span>{reg.contact_email}</span>
                                                </span>
                                                {reg.website_url && (
                                                    <a
                                                        href={reg.website_url}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="inline-flex items-center gap-1 text-sky-700 hover:underline"
                                                    >
                                                        <Globe className="h-3 w-3" aria-hidden="true" />
                                                        <span>Website</span>
                                                    </a>
                                                )}
                                                {(reg.location || reg.country) && (
                                                    <span className="inline-flex items-center gap-1">
                                                        <MapPin className="h-3 w-3 text-zinc-400" aria-hidden="true" />
                                                        <span>{[reg.location, reg.country].filter(Boolean).join(', ')}</span>
                                                    </span>
                                                )}
                                            </div>
                                            {reg.notes && (
                                                <p className="max-w-md text-[11px] leading-relaxed text-zinc-500">{reg.notes}</p>
                                            )}
                                        </div>
                                    </th>

                                    <td data-label="Master Admin" className="px-4 py-3.5 align-top">
                                        <p className="text-xs font-semibold text-zinc-900">{reg.admin_name}</p>
                                        <p className="text-[11px] text-zinc-500">{reg.admin_email}</p>
                                    </td>

                                    <td data-label="Status" className="px-4 py-3.5 align-top">
                                        <StatusBadge status={reg.status} />
                                        {reg.approved_company && (
                                            <div className="mt-1.5">
                                                <Link
                                                    href={`/companies/${reg.approved_company.id}`}
                                                    className="inline-flex items-center gap-1 text-[11px] font-semibold text-sky-700 hover:underline"
                                                >
                                                    <span>{reg.approved_company.code}</span>
                                                </Link>
                                            </div>
                                        )}
                                    </td>

                                    <td data-label="Submitted / Review" className="px-4 py-3.5 align-top text-[11px] text-zinc-500">
                                        <p>Submitted: {formatDateTime(reg.created_at)}</p>
                                        {reg.ip_address && <p className="font-mono text-[10px] text-zinc-400">IP: {reg.ip_address}</p>}
                                        {reg.reviewed_at && (
                                            <p className="mt-1 text-zinc-600">
                                                Reviewed by <strong className="text-zinc-900">{reg.reviewer?.name || 'Admin'}</strong> on{' '}
                                                {formatDateTime(reg.reviewed_at)}
                                            </p>
                                        )}
                                        {reg.review_note && (
                                            <p className="mt-1 rounded-lg bg-zinc-100/80 px-2 py-1 text-[11px] text-zinc-700">
                                                Note: {reg.review_note}
                                            </p>
                                        )}
                                    </td>

                                    <td data-label="Actions" className="px-4 py-3.5 align-top">
                                        {reg.status === 'pending' ? (
                                            <div className="flex flex-wrap items-center justify-end gap-1.5">
                                                <button
                                                    type="button"
                                                    onClick={() => openApproveRegistration(reg)}
                                                    className="inline-flex min-h-[34px] items-center gap-1.5 rounded-xl bg-emerald-600 px-3 text-xs font-semibold text-white transition hover:bg-emerald-700"
                                                >
                                                    <CheckCircle2 className="h-3.5 w-3.5" aria-hidden="true" />
                                                    <span>Approve</span>
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => openRejectRegistration(reg)}
                                                    className="inline-flex min-h-[34px] items-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 px-3 text-xs font-semibold text-rose-700 transition hover:bg-rose-100"
                                                >
                                                    <XCircle className="h-3.5 w-3.5" aria-hidden="true" />
                                                    <span>Reject</span>
                                                </button>
                                            </div>
                                        ) : reg.approved_company ? (
                                            <div className="flex justify-end">
                                                <Link
                                                    href={`/companies/${reg.approved_company.id}`}
                                                    className="inline-flex min-h-[32px] items-center gap-1.5 rounded-xl border border-zinc-200 bg-white px-3 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                                                >
                                                    <Eye className="h-3.5 w-3.5" aria-hidden="true" />
                                                    <span>Open Company</span>
                                                </Link>
                                            </div>
                                        ) : (
                                            <span className="block text-right text-[11px] text-zinc-400">Closed</span>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </ResponsiveTable>
                    )}
                </div>
            ) : (
                <>
                    {/* Filter Bar */}
                    <search>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        dispatch(f);
                    }}
                    method="GET"
                    action="/companies"
                    className="flex flex-wrap items-center gap-3 rounded-2xl border border-zinc-200/80 bg-white p-3.5 shadow-2xs"
                >
                    <div className="min-w-[220px] flex-1">
                        <label htmlFor="co-search" className="sr-only">
                            Search Company Name, Code, Email, or Location
                        </label>
                        <div className="relative">
                            {isFiltering ? (
                                <Loader2 className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 animate-spin text-sky-600" aria-hidden="true" />
                            ) : (
                                <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                            )}
                            <input
                                id="co-search"
                                name="search"
                                type="search"
                                autoCorrect="off"
                                autoCapitalize="none"
                                spellCheck={false}
                                value={f.search}
                                onChange={(e) => updateDebounced({ search: e.target.value })}
                                placeholder="Live search company name, code, email, or location…"
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 bg-zinc-50/40 pr-3 pl-9 text-sm focus:border-zinc-900 focus:bg-white focus:outline-none"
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
                            onClick={() => reset({ search: '', status: '' })}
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
                title="Filter Companies"
                activeCount={activeFilterCount}
                isFiltering={isFiltering}
                onReset={() => reset({ search: f.search, status: '' })}
            >
                <div className="space-y-1.5">
                    <label htmlFor="co-status" className="block text-xs font-semibold text-zinc-700">
                        Company Status
                    </label>
                    <SearchableSelect
                        id="co-status"
                        name="status"
                        value={f.status}
                        onChange={(val) => updateInstant({ status: val })}
                        options={[
                            { value: '', label: 'All Statuses' },
                            { value: 'active', label: 'Active' },
                            { value: 'suspended', label: 'Suspended' },
                            { value: 'inactive', label: 'Inactive' },
                        ]}
                        searchPlaceholder="Search status…"
                    />
                </div>
            </FilterDrawer>

            {canManageCompanies && selectedIds.length > 0 && (
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-rose-200 bg-rose-50/80 px-4 py-2.5 text-xs text-rose-950">
                    <span className="font-semibold">
                        {selectedIds.length} company workspace{selectedIds.length === 1 ? '' : 's'} marked for deletion
                    </span>
                    <div className="flex items-center gap-2">
                        <button
                            type="button"
                            onClick={() => setSelectedIds([])}
                            className="min-h-[32px] rounded-lg border border-zinc-200 bg-white px-3 font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            Clear
                        </button>
                        <button
                            type="button"
                            onClick={() => setShowBulkDelete(true)}
                            className="inline-flex min-h-[32px] items-center gap-1.5 rounded-lg bg-rose-600 px-3 font-semibold text-white hover:bg-rose-700"
                        >
                            <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Delete Selected ({selectedIds.length})</span>
                        </button>
                    </div>
                </div>
            )}

            {/* Companies Table */}
            <ResponsiveTable
                caption="Registered tenant companies"
                headers={[
                    ...(canManageCompanies
                        ? [
                              <input
                                  key="select-all-companies"
                                  type="checkbox"
                                  aria-label="Select all companies on this page"
                                  checked={allSelected}
                                  onChange={toggleSelectAll}
                                  className="h-4 w-4 rounded border-zinc-300 text-zinc-950 focus:ring-zinc-900"
                              />,
                          ]
                        : []),
                    'Company',
                    'Status',
                    'Resources & Limits',
                    ...(canManageCompanies ? ['Company WP API Key'] : []),
                    'Created',
                    'Actions',
                ]}
                isEmpty={companyRows.length === 0}
                emptyText="No companies have been created yet. Click 'New Company' to onboard your first tenant organization."
            >
                {companyRows.map((company) => (
                    <tr key={company.id} className={selectedIds.includes(company.id) ? 'bg-sky-50/70' : 'hover:bg-zinc-50/70'}>
                        {canManageCompanies && (
                            <td data-label="Select" className="w-10 px-4 py-3.5 align-top">
                                <input
                                    type="checkbox"
                                    aria-label={`Select ${company.name}`}
                                    checked={selectedIds.includes(company.id)}
                                    onChange={() => toggleSelectOne(company.id)}
                                    className="mt-1 h-4 w-4 rounded border-zinc-300 text-zinc-950 focus:ring-zinc-900"
                                />
                            </td>
                        )}
                        <td data-label="Company" className="px-4 py-3.5 align-top">
                            <div className="flex items-start gap-3">
                                <span className="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-sky-200/80 bg-sky-50 text-sky-700">
                                    <Briefcase className="h-4 w-4" aria-hidden="true" />
                                </span>
                                <div className="min-w-0">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Link
                                            href={`/companies/${company.id}`}
                                            className="font-semibold text-zinc-950 transition hover:text-sky-700"
                                        >
                                            {company.name}
                                        </Link>
                                        <span className="rounded-md border border-zinc-200 bg-zinc-50 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-zinc-600">
                                            {company.code}
                                        </span>
                                    </div>
                                    <div className="mt-1 flex flex-wrap items-center gap-3 text-xs text-zinc-500">
                                        {(company.location || company.country || company.region) && (
                                            <span className="inline-flex items-center gap-1">
                                                <MapPin className="h-3 w-3 text-zinc-400" aria-hidden="true" />
                                                {[company.location, company.country, company.region].filter(Boolean).join(' • ')}
                                            </span>
                                        )}
                                        {company.contact_email && (
                                            <span className="inline-flex items-center gap-1">
                                                <Mail className="h-3 w-3 text-zinc-400" aria-hidden="true" />
                                                {company.contact_email}
                                            </span>
                                        )}
                                    </div>
                                    {company.notes && (
                                        <p className="mt-1 line-clamp-1 text-xs text-zinc-400">{company.notes}</p>
                                    )}
                                </div>
                            </div>
                        </td>

                        <td data-label="Status" className="px-4 py-3.5 align-top">
                            <StatusBadge status={company.status} />
                        </td>

                        <td data-label="Resources & Limits" className="px-4 py-3.5 align-top">
                            <div className="flex flex-wrap items-center gap-1.5">
                                <Link
                                    href={`/companies/${company.id}`}
                                    title="Branches"
                                    className="inline-flex items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2 py-1 text-xs font-medium text-zinc-700 transition hover:border-zinc-300 hover:bg-zinc-50"
                                >
                                    <Building2 className="h-3.5 w-3.5 text-indigo-500" aria-hidden="true" />
                                    <span>
                                        {company.branches_count}
                                        {company.max_branches ? `/${company.max_branches}` : ''}
                                    </span>
                                </Link>
                                <Link
                                    href={`/users?company_id=${company.id}`}
                                    title="Users"
                                    className="inline-flex items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2 py-1 text-xs font-medium text-zinc-700 transition hover:border-zinc-300 hover:bg-zinc-50"
                                >
                                    <Users className="h-3.5 w-3.5 text-zinc-500" aria-hidden="true" />
                                    <span>
                                        {company.users_count}
                                        {company.max_users ? `/${company.max_users}` : ''}
                                    </span>
                                </Link>
                                <Link
                                    href={`/projects?company_id=${company.id}`}
                                    title="Projects"
                                    className="inline-flex items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2 py-1 text-xs font-medium text-zinc-700 transition hover:border-zinc-300 hover:bg-zinc-50"
                                >
                                    <FolderKanban className="h-3.5 w-3.5 text-zinc-500" aria-hidden="true" />
                                    <span>{company.projects_count}</span>
                                </Link>
                                <Link
                                    href={`/websites?company_id=${company.id}`}
                                    title="Websites"
                                    className="inline-flex items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2 py-1 text-xs font-medium text-zinc-700 transition hover:border-zinc-300 hover:bg-zinc-50"
                                >
                                    <Globe className="h-3.5 w-3.5 text-sky-600" aria-hidden="true" />
                                    <span>
                                        {company.websites_count}
                                        {company.max_websites ? `/${company.max_websites}` : ''}
                                    </span>
                                </Link>
                            </div>
                        </td>

                        {canManageCompanies && (
                            <td data-label="Company WP API Key" className="px-4 py-3.5 align-top">
                                {company.api_key ? (
                                    <div className="flex items-center gap-1.5">
                                        <code className="max-w-[140px] truncate rounded-lg border border-zinc-200 bg-zinc-50 px-2 py-1 font-mono text-[11px] text-zinc-700">
                                            {company.api_key}
                                        </code>
                                        <ActionIconButton
                                            icon={copiedId === company.id ? Check : Copy}
                                            label={copiedId === company.id ? 'Copied Company API Key' : 'Copy Company WP API Key'}
                                            onClick={() => copyApiKey(company)}
                                            variant={copiedId === company.id ? 'success' : 'neutral'}
                                        />
                                        <ActionIconButton
                                            icon={RefreshCw}
                                            label={`Rotate API Key for ${company.name}`}
                                            onClick={() => setRotatingCompany(company)}
                                            variant="warning"
                                        />
                                    </div>
                                ) : (
                                    <span className="text-xs text-zinc-400">—</span>
                                )}
                            </td>
                        )}

                        <td data-label="Created" className="px-4 py-3.5 align-top text-xs whitespace-nowrap text-zinc-500">
                            {formatDateTime(company.created_at)}
                        </td>

                        <td data-label="Actions" className="px-4 py-3.5 align-top text-right whitespace-nowrap">
                            <div className="inline-flex items-center justify-end gap-1.5">
                                <ActionIconButton
                                    icon={Eye}
                                    label={`View ${company.name} Details`}
                                    href={`/companies/${company.id}`}
                                    variant="neutral"
                                />
                                {canManageCompanies && (
                                    <>
                                        <ActionIconButton
                                            icon={Edit3}
                                            label={`Edit ${company.name}`}
                                            onClick={() => openEdit(company)}
                                            variant="neutral"
                                        />
                                        {company.status === 'active' ? (
                                            <ActionIconButton
                                                icon={Ban}
                                                label={`Suspend ${company.name}`}
                                                onClick={() => setSuspendingCompany(company)}
                                                variant="warning"
                                            />
                                        ) : (
                                            <ActionIconButton
                                                icon={CheckCircle2}
                                                label={`Activate ${company.name}`}
                                                onClick={() => router.post(`/companies/${company.id}/activate`, {}, { preserveScroll: true })}
                                                variant="success"
                                            />
                                        )}
                                        <ActionIconButton
                                            icon={Trash2}
                                            label={`Delete ${company.name}`}
                                            onClick={() => setDeletingCompany(company)}
                                            variant="danger"
                                        />
                                    </>
                                )}
                            </div>
                        </td>
                    </tr>
                ))}
            </ResponsiveTable>

            <Pagination paginator={companies} />
                </>
            )}

            {/* Approve Company Registration Modal */}
            <ModalDialog
                open={Boolean(approvingRegistration)}
                onClose={() => setApprovingRegistration(null)}
                title={`Approve ${approvingRegistration?.company_name || 'Company'}?`}
                description="Approving provisions an active isolated company workspace, generates its WordPress Auto-Connect API key, and activates the Master Admin account immediately."
                maxWidth="max-w-xl"
            >
                {approvingRegistration && (
                    <form onSubmit={handleApproveRegistration} className="space-y-4">
                        <div className="rounded-xl border border-zinc-200 bg-zinc-50/70 p-3.5 text-xs">
                            <div className="grid gap-2 sm:grid-cols-2">
                                <div>
                                    <p className="text-[11px] text-zinc-500">Company</p>
                                    <p className="font-semibold text-zinc-950">{approvingRegistration.company_name}</p>
                                    <p className="text-[11px] text-zinc-500">{approvingRegistration.contact_email}</p>
                                </div>
                                <div>
                                    <p className="text-[11px] text-zinc-500">Master Admin Account</p>
                                    <p className="font-semibold text-zinc-950">{approvingRegistration.admin_name}</p>
                                    <p className="text-[11px] text-zinc-500">{approvingRegistration.admin_email}</p>
                                </div>
                            </div>
                        </div>

                        <UniqueCodeInput
                            id="approve-reg-code"
                            label="Company Code (optional — auto-generated if blank)"
                            entityType="company"
                            value={approveForm.data.company_code}
                            onChange={(val) => approveForm.setData('company_code', val)}
                            active={Boolean(approvingRegistration)}
                            placeholder={approvingRegistration.company_code || 'Auto-generated if empty'}
                            serverError={approveForm.errors.company_code}
                            onValidityChange={setApproveCodeState}
                        />

                        <div className="grid gap-3 sm:grid-cols-3">
                            <div className="space-y-1">
                                <label htmlFor="approve-max-branches" className="block text-xs font-semibold text-zinc-700">
                                    Max Branches
                                </label>
                                <input
                                    id="approve-max-branches"
                                    type="number"
                                    min="1"
                                    placeholder="Unlimited"
                                    value={approveForm.data.max_branches}
                                    onChange={(e) => approveForm.setData('max_branches', e.target.value)}
                                    className="min-h-[38px] w-full rounded-xl border border-zinc-200 px-3 text-xs"
                                />
                            </div>
                            <div className="space-y-1">
                                <label htmlFor="approve-max-websites" className="block text-xs font-semibold text-zinc-700">
                                    Max Websites
                                </label>
                                <input
                                    id="approve-max-websites"
                                    type="number"
                                    min="1"
                                    placeholder="Unlimited"
                                    value={approveForm.data.max_websites}
                                    onChange={(e) => approveForm.setData('max_websites', e.target.value)}
                                    className="min-h-[38px] w-full rounded-xl border border-zinc-200 px-3 text-xs"
                                />
                            </div>
                            <div className="space-y-1">
                                <label htmlFor="approve-max-users" className="block text-xs font-semibold text-zinc-700">
                                    Max Users
                                </label>
                                <input
                                    id="approve-max-users"
                                    type="number"
                                    min="1"
                                    placeholder="Unlimited"
                                    value={approveForm.data.max_users}
                                    onChange={(e) => approveForm.setData('max_users', e.target.value)}
                                    className="min-h-[38px] w-full rounded-xl border border-zinc-200 px-3 text-xs"
                                />
                            </div>
                        </div>

                        <div className="space-y-1">
                            <label htmlFor="approve-reg-note" className="block text-xs font-semibold text-zinc-700">
                                Approval Note <span className="font-normal text-zinc-400">(optional)</span>
                            </label>
                            <textarea
                                id="approve-reg-note"
                                rows={2}
                                placeholder="Welcome note included in approval audit & email…"
                                value={approveForm.data.review_note}
                                onChange={(e) => approveForm.setData('review_note', e.target.value)}
                                className="w-full rounded-xl border border-zinc-200 px-3 py-2 text-xs"
                            />
                        </div>

                        <div className="flex justify-end gap-2 pt-2">
                            <button
                                type="button"
                                onClick={() => setApprovingRegistration(null)}
                                className="min-h-[38px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                disabled={approveForm.processing || approveCodeState.checking || approveCodeState.hasConflict}
                                className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-emerald-600 px-4 text-xs font-semibold text-white hover:bg-emerald-700 disabled:opacity-60"
                            >
                                <CheckCircle2 className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>{approveForm.processing ? 'Approving…' : 'Approve & Activate Workspace'}</span>
                            </button>
                        </div>
                    </form>
                )}
            </ModalDialog>

            {/* Reject Company Registration Modal */}
            <ModalDialog
                open={Boolean(rejectingRegistration)}
                onClose={() => setRejectingRegistration(null)}
                title={`Reject ${rejectingRegistration?.company_name || 'Company'}?`}
                description="Rejecting declines this workspace application. No company or user account will be created."
                maxWidth="max-w-md"
            >
                {rejectingRegistration && (
                    <form onSubmit={handleRejectRegistration} className="space-y-4">
                        <div className="rounded-xl border border-rose-200/80 bg-rose-50/70 p-3 text-xs text-rose-950">
                            <p className="font-semibold">{rejectingRegistration.company_name}</p>
                            <p className="mt-0.5 text-[11px] text-rose-800">
                                Applicant: {rejectingRegistration.admin_name} ({rejectingRegistration.admin_email})
                            </p>
                        </div>

                        <div className="space-y-1">
                            <label htmlFor="reject-reg-note" className="block text-xs font-semibold text-zinc-700">
                                Rejection Reason <span className="font-normal text-zinc-400">(optional)</span>
                            </label>
                            <textarea
                                id="reject-reg-note"
                                rows={3}
                                autoFocus
                                placeholder="Explain why this company registration was declined…"
                                value={rejectForm.data.review_note}
                                onChange={(e) => rejectForm.setData('review_note', e.target.value)}
                                className="w-full rounded-xl border border-zinc-200 px-3 py-2 text-xs"
                            />
                        </div>

                        <div className="flex justify-end gap-2 pt-2">
                            <button
                                type="button"
                                onClick={() => setRejectingRegistration(null)}
                                className="min-h-[38px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                disabled={rejectForm.processing}
                                className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-rose-600 px-4 text-xs font-semibold text-white hover:bg-rose-700 disabled:opacity-60"
                            >
                                <XCircle className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>{rejectForm.processing ? 'Rejecting…' : 'Reject Registration'}</span>
                            </button>
                        </div>
                    </form>
                )}
            </ModalDialog>

            {/* Create Company Modal */}
            <ModalDialog
                open={showCreate}
                onClose={() => setShowCreate(false)}
                title="Create New Company"
                description="Provision an isolated multi-branch company workspace with its own WordPress Auto-Connect key and optional initial Master Admin."
                maxWidth="max-w-2xl"
            >
                <form onSubmit={handleCreate} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1">
                            <label htmlFor="create-co-name" className="block text-xs font-semibold text-zinc-700">
                                Company Name *
                            </label>
                            <input
                                id="create-co-name"
                                type="text"
                                required
                                value={createForm.data.name}
                                onChange={(e) => createForm.setData('name', e.target.value)}
                                placeholder="e.g. Acme Digital Ltd"
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm focus:border-zinc-950 focus:outline-none"
                            />
                            {createForm.errors.name && <p className="text-xs text-rose-600">{createForm.errors.name}</p>}
                        </div>

                        <UniqueCodeInput
                            id="create-co-code"
                            label="Company Code (optional)"
                            entityType="company"
                            value={createForm.data.code}
                            onChange={(val) => createForm.setData('code', val)}
                            active={showCreate}
                            placeholder="Auto-generated if empty"
                            serverError={createForm.errors.code}
                            onValidityChange={setCreateCodeState}
                        />
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1">
                            <label htmlFor="create-co-email" className="block text-xs font-semibold text-zinc-700">
                                Contact Email
                            </label>
                            <input
                                id="create-co-email"
                                type="email"
                                value={createForm.data.contact_email}
                                onChange={(e) => createForm.setData('contact_email', e.target.value)}
                                placeholder="ops@company.com"
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm focus:border-zinc-950 focus:outline-none"
                            />
                        </div>

                        <div className="space-y-1">
                            <label htmlFor="create-co-status" className="block text-xs font-semibold text-zinc-700">
                                Status
                            </label>
                            <select
                                id="create-co-status"
                                value={createForm.data.status}
                                onChange={(e) => createForm.setData('status', e.target.value)}
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 bg-white px-3 text-sm focus:border-zinc-950 focus:outline-none"
                            >
                                <option value="active">Active</option>
                                <option value="suspended">Suspended</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>

                    <CountryRegionFields
                        idPrefix="create-co"
                        data={createForm.data}
                        setData={createForm.setData}
                        errors={createForm.errors}
                        locationLabel="Location / HQ"
                        locationPlaceholder="e.g. London, UK"
                    />

                    <div className="space-y-1">
                        <label htmlFor="create-co-url" className="block text-xs font-semibold text-zinc-700">
                            Company Website URL
                        </label>
                        <input
                            id="create-co-url"
                            type="url"
                            value={createForm.data.website_url}
                            onChange={(e) => createForm.setData('website_url', e.target.value)}
                            placeholder="https://company.com"
                            className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm focus:border-zinc-950 focus:outline-none"
                        />
                        {createForm.errors.website_url && <p className="text-xs text-rose-600">{createForm.errors.website_url}</p>}
                    </div>

                    {/* Optional Resource Limits */}
                    <div className="rounded-xl border border-zinc-200/80 bg-zinc-50/60 p-3.5">
                        <p className="text-xs font-semibold text-zinc-800">Optional Resource Limits (leave blank for unlimited)</p>
                        <div className="mt-2.5 grid gap-3 sm:grid-cols-3">
                            <div className="space-y-1">
                                <label htmlFor="create-co-max-branches" className="block text-[11px] font-medium text-zinc-600">Max Branches</label>
                                <input
                                    id="create-co-max-branches"
                                    type="number"
                                    min={1}
                                    value={createForm.data.max_branches}
                                    onChange={(e) => createForm.setData('max_branches', e.target.value)}
                                    placeholder="Unlimited"
                                    className="min-h-[38px] w-full rounded-lg border border-zinc-200 bg-white px-3 text-xs"
                                />
                            </div>
                            <div className="space-y-1">
                                <label htmlFor="create-co-max-websites" className="block text-[11px] font-medium text-zinc-600">Max Websites</label>
                                <input
                                    id="create-co-max-websites"
                                    type="number"
                                    min={1}
                                    value={createForm.data.max_websites}
                                    onChange={(e) => createForm.setData('max_websites', e.target.value)}
                                    placeholder="Unlimited"
                                    className="min-h-[38px] w-full rounded-lg border border-zinc-200 bg-white px-3 text-xs"
                                />
                            </div>
                            <div className="space-y-1">
                                <label htmlFor="create-co-max-users" className="block text-[11px] font-medium text-zinc-600">Max Users</label>
                                <input
                                    id="create-co-max-users"
                                    type="number"
                                    min={1}
                                    value={createForm.data.max_users}
                                    onChange={(e) => createForm.setData('max_users', e.target.value)}
                                    placeholder="Unlimited"
                                    className="min-h-[38px] w-full rounded-lg border border-zinc-200 bg-white px-3 text-xs"
                                />
                            </div>
                        </div>
                    </div>

                    {/* Optional Initial Master Admin Provisioning */}
                    <div className="rounded-xl border border-zinc-200/80 bg-white p-3.5">
                        <ToggleSwitch
                            id="create-master-admin-toggle"
                            checked={createForm.data.create_master_admin}
                            onChange={(val) => createForm.setData('create_master_admin', val)}
                            label="Provision Initial Company Master Admin"
                            description="Automatically create a Master Admin user scoped to this new company."
                        />
                        {createForm.data.create_master_admin && (
                            <div className="mt-4 space-y-3 border-t border-zinc-100 pt-3.5">
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <div className="space-y-1">
                                        <label htmlFor="ma-name" className="block text-xs font-semibold text-zinc-700">Master Admin Name *</label>
                                        <input
                                            id="ma-name"
                                            type="text"
                                            required
                                            value={createForm.data.master_admin_name}
                                            onChange={(e) => createForm.setData('master_admin_name', e.target.value)}
                                            className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                                        />
                                        {createForm.errors.master_admin_name && <p className="text-xs text-rose-600">{createForm.errors.master_admin_name}</p>}
                                    </div>
                                    <div className="space-y-1">
                                        <label htmlFor="ma-email" className="block text-xs font-semibold text-zinc-700">Master Admin Email *</label>
                                        <input
                                            id="ma-email"
                                            type="email"
                                            required
                                            value={createForm.data.master_admin_email}
                                            onChange={(e) => createForm.setData('master_admin_email', e.target.value)}
                                            className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                                        />
                                        {createForm.errors.master_admin_email && <p className="text-xs text-rose-600">{createForm.errors.master_admin_email}</p>}
                                    </div>
                                </div>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <PasswordInput
                                        id="ma-pass"
                                        name="master_admin_password"
                                        label="Initial Password"
                                        autoComplete="new-password"
                                        required
                                        minLength={10}
                                        value={createForm.data.master_admin_password}
                                        onChange={(e) => createForm.setData('master_admin_password', e.target.value)}
                                        error={createForm.errors.master_admin_password}
                                    />
                                    <PasswordInput
                                        id="ma-pass-conf"
                                        name="master_admin_password_confirmation"
                                        label="Confirm Password"
                                        autoComplete="new-password"
                                        required
                                        minLength={10}
                                        value={createForm.data.master_admin_password_confirmation}
                                        onChange={(e) => createForm.setData('master_admin_password_confirmation', e.target.value)}
                                    />
                                </div>
                            </div>
                        )}
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="create-co-notes" className="block text-xs font-semibold text-zinc-700">
                            Notes
                        </label>
                        <textarea
                            id="create-co-notes"
                            rows={2}
                            value={createForm.data.notes}
                            onChange={(e) => createForm.setData('notes', e.target.value)}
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
                            {createForm.processing ? 'Creating…' : 'Create Company'}
                        </button>
                    </div>
                </form>
            </ModalDialog>

            {/* Edit Company Modal */}
            <ModalDialog
                open={Boolean(editingCompany)}
                onClose={() => setEditingCompany(null)}
                title={`Edit Company — ${editingCompany?.name || ''}`}
                description="Update company profile, operational status, or resource limits."
                maxWidth="max-w-xl"
            >
                <form onSubmit={handleUpdate} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1">
                            <label htmlFor="edit-co-name" className="block text-xs font-semibold text-zinc-700">Company Name *</label>
                            <input
                                id="edit-co-name"
                                type="text"
                                required
                                value={editForm.data.name}
                                onChange={(e) => editForm.setData('name', e.target.value)}
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                            />
                            {editForm.errors.name && <p className="text-xs text-rose-600">{editForm.errors.name}</p>}
                        </div>
                        <UniqueCodeInput
                            id="edit-co-code"
                            label="Company Code *"
                            entityType="company"
                            value={editForm.data.code}
                            onChange={(val) => editForm.setData('code', val)}
                            ignoreId={editingCompany?.id}
                            initialCode={editingCompany?.code || ''}
                            active={Boolean(editingCompany)}
                            required
                            serverError={editForm.errors.code}
                            onValidityChange={setEditCodeState}
                        />
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1">
                            <label htmlFor="edit-co-email" className="block text-xs font-semibold text-zinc-700">Contact Email</label>
                            <input
                                id="edit-co-email"
                                type="email"
                                value={editForm.data.contact_email}
                                onChange={(e) => editForm.setData('contact_email', e.target.value)}
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                            />
                        </div>
                        <div className="space-y-1">
                            <label htmlFor="edit-co-status" className="block text-xs font-semibold text-zinc-700">Status</label>
                            <select
                                id="edit-co-status"
                                value={editForm.data.status}
                                onChange={(e) => editForm.setData('status', e.target.value)}
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 bg-white px-3 text-sm"
                            >
                                <option value="active">Active</option>
                                <option value="suspended">Suspended</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>

                    <CountryRegionFields
                        idPrefix="edit-co"
                        data={editForm.data}
                        setData={editForm.setData}
                        errors={editForm.errors}
                        locationLabel="Location / HQ"
                        locationPlaceholder="e.g. London, UK"
                    />

                    <div className="space-y-1">
                        <label htmlFor="edit-co-url" className="block text-xs font-semibold text-zinc-700">Website URL</label>
                        <input
                            id="edit-co-url"
                            type="url"
                            value={editForm.data.website_url}
                            onChange={(e) => editForm.setData('website_url', e.target.value)}
                            className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm"
                        />
                    </div>

                    <div className="grid gap-3 sm:grid-cols-3">
                        <div className="space-y-1">
                            <label htmlFor="edit-co-max-branches" className="block text-xs font-semibold text-zinc-700">Max Branches</label>
                            <input
                                id="edit-co-max-branches"
                                type="number"
                                min={1}
                                value={editForm.data.max_branches}
                                onChange={(e) => editForm.setData('max_branches', e.target.value)}
                                placeholder="Unlimited"
                                className="min-h-[38px] w-full rounded-xl border border-zinc-200 px-3 text-xs"
                            />
                        </div>
                        <div className="space-y-1">
                            <label htmlFor="edit-co-max-websites" className="block text-xs font-semibold text-zinc-700">Max Websites</label>
                            <input
                                id="edit-co-max-websites"
                                type="number"
                                min={1}
                                value={editForm.data.max_websites}
                                onChange={(e) => editForm.setData('max_websites', e.target.value)}
                                placeholder="Unlimited"
                                className="min-h-[38px] w-full rounded-xl border border-zinc-200 px-3 text-xs"
                            />
                        </div>
                        <div className="space-y-1">
                            <label htmlFor="edit-co-max-users" className="block text-xs font-semibold text-zinc-700">Max Users</label>
                            <input
                                id="edit-co-max-users"
                                type="number"
                                min={1}
                                value={editForm.data.max_users}
                                onChange={(e) => editForm.setData('max_users', e.target.value)}
                                placeholder="Unlimited"
                                className="min-h-[38px] w-full rounded-xl border border-zinc-200 px-3 text-xs"
                            />
                        </div>
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="edit-co-notes" className="block text-xs font-semibold text-zinc-700">Notes</label>
                        <textarea
                            id="edit-co-notes"
                            rows={2}
                            value={editForm.data.notes}
                            onChange={(e) => editForm.setData('notes', e.target.value)}
                            className="w-full rounded-xl border border-zinc-200 px-3 py-2 text-sm"
                        />
                    </div>

                    <div className="flex justify-end gap-2 border-t border-zinc-100 pt-4">
                        <button
                            type="button"
                            onClick={() => setEditingCompany(null)}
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

            {/* Suspend Company Modal */}
            <ModalDialog
                open={Boolean(suspendingCompany)}
                onClose={() => setSuspendingCompany(null)}
                title={`Suspend ${suspendingCompany?.name || 'Company'}?`}
                description="Suspending immediately blocks login and terminates active sessions for all users assigned to this company."
                maxWidth="max-w-md"
            >
                <div className="flex justify-end gap-2 pt-2">
                    <button
                        type="button"
                        autoFocus
                        onClick={() => setSuspendingCompany(null)}
                        className="min-h-[38px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        onClick={handleSuspend}
                        className="min-h-[38px] rounded-xl bg-amber-600 px-4 text-xs font-semibold text-white hover:bg-amber-700"
                    >
                        Suspend Company
                    </button>
                </div>
            </ModalDialog>

            {/* Rotate Company API Key Modal */}
            <ModalDialog
                open={Boolean(rotatingCompany)}
                onClose={() => setRotatingCompany(null)}
                title="Rotate Company WordPress API Key?"
                description="Already-connected websites stay online. Only new auto-connections require the newly generated key."
                maxWidth="max-w-md"
            >
                <div className="flex justify-end gap-2 pt-2">
                    <button
                        type="button"
                        autoFocus
                        onClick={() => setRotatingCompany(null)}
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
            </ModalDialog>

            {/* Delete Company Modal */}
            <ModalDialog
                open={Boolean(deletingCompany)}
                onClose={() => setDeletingCompany(null)}
                title={`Delete ${deletingCompany?.name || 'Company'}?`}
                description="Deleting permanently removes this company and its exclusive branches, tenant-only users, projects, and websites."
                maxWidth="max-w-md"
            >
                <div className="space-y-4">
                    {(deletingCompany?.branches_count > 0 ||
                        deletingCompany?.users_count > 0 ||
                        deletingCompany?.projects_count > 0 ||
                        deletingCompany?.websites_count > 0) && (
                        <div className="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                            This will also remove <strong>{deletingCompany.branches_count} branch(es)</strong>,{' '}
                            <strong>{deletingCompany.projects_count} project(s)</strong>,{' '}
                            <strong>{deletingCompany.websites_count} website(s)</strong>, and exclusive users across{' '}
                            <strong>{deletingCompany.users_count} assigned account(s)</strong>. Shared multi-company accounts remain active.
                        </div>
                    )}
                    <div className="flex justify-end gap-2">
                        <button
                            type="button"
                            autoFocus
                            onClick={() => setDeletingCompany(null)}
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
                            {deleting ? 'Deleting…' : 'Delete Company'}
                        </button>
                    </div>
                </div>
            </ModalDialog>

            {/* Bulk Delete Selected Companies Modal */}
            <ModalDialog
                open={showBulkDelete}
                onClose={() => setShowBulkDelete(false)}
                title={`Delete ${selectedIds.length} Selected Compan${selectedIds.length === 1 ? 'y' : 'ies'}?`}
                description="This permanently removes all marked companies along with their exclusive branches, tenant-only users, projects, and websites."
                maxWidth="max-w-md"
            >
                <div className="space-y-4">
                    {selectedCompanies.length > 0 && (
                        <div className="max-h-44 overflow-y-auto rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900 space-y-1">
                            {selectedCompanies.map((c) => (
                                <p key={c.id}>
                                    <strong>{c.name}</strong> ({c.code}) — {c.branches_count} branch(es), {c.users_count} user(s), {c.websites_count} website(s)
                                </p>
                            ))}
                        </div>
                    )}
                    <div className="flex justify-end gap-2">
                        <button
                            type="button"
                            autoFocus
                            onClick={() => setShowBulkDelete(false)}
                            className="min-h-[38px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            disabled={bulkDeleting}
                            onClick={handleBulkDelete}
                            className="min-h-[38px] rounded-xl bg-rose-600 px-4 text-xs font-semibold text-white hover:bg-rose-700 disabled:opacity-60"
                        >
                            {bulkDeleting ? 'Deleting…' : `Delete Selected (${selectedIds.length})`}
                        </button>
                    </div>
                </div>
            </ModalDialog>

            <CsvImportModal
                open={showCsvImport}
                onClose={() => setShowCsvImport(false)}
                resource="companies"
            />
        </AppLayout>
    );
}
