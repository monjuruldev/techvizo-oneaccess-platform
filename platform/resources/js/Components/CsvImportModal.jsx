import { useEffect, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    Download,
    FileSpreadsheet,
    Loader2,
    RefreshCw,
    Sparkles,
    Trash2,
    Upload,
} from 'lucide-react';
import ModalDialog from '@/Components/ModalDialog';

export const CSV_RESOURCE_META = {
    companies: {
        title: 'Companies',
        description: 'Bulk create or update tenant company workspaces with quotas and contact metadata.',
        columns: ['name*', 'code', 'status', 'contact_email', 'website_url', 'country', 'region', 'location', 'max_branches', 'max_websites', 'max_users', 'notes'],
    },
    branches: {
        title: 'Branches',
        description: 'Bulk create or update branches linked by company_code (or inside the active company workspace).',
        columns: ['name*', 'code', 'company_code', 'status', 'country', 'region', 'location', 'contact_email', 'notes'],
    },
    users: {
        title: 'Users',
        description: 'Bulk provision platform users across allowed roles with automatic company & branch scoping.',
        columns: ['name*', 'email*', 'role*', 'company_code', 'branch_code', 'job_title', 'department', 'phone', 'password', 'status'],
    },
    employees: {
        title: 'Employees',
        description: 'Bulk provision Employee accounts assigned to your companies and branches.',
        columns: ['name*', 'email*', 'company_code', 'branch_code*', 'job_title', 'department', 'phone', 'password', 'status'],
    },
    projects: {
        title: 'Projects',
        description: 'Bulk import client projects with company/branch scoping and tier priority classification.',
        columns: ['name*', 'code', 'client_name*', 'company_code', 'branch_code', 'tier_priority', 'status', 'description'],
    },
    websites: {
        title: 'Client Websites',
        description: 'Bulk register WordPress & WooCommerce websites (with optional cPanel hosting login) under companies, branches, and projects.',
        columns: ['name*', 'url*', 'company_code', 'branch_code', 'project_code', 'platform_type', 'environment', 'tier_priority', 'admin_path', 'is_active', 'cpanel_enabled', 'cpanel_url', 'cpanel_auth_type', 'cpanel_username', 'cpanel_password', 'cpanel_allow_employees', 'notes'],
    },
    permissions: {
        title: 'Website Permissions',
        description: 'Bulk grant WordPress role access (existing WP user or auto-create new WP user) for active employees across authorized websites.',
        columns: ['employee_email*', 'website_url*', 'wp_role*', 'wp_user_login', 'auto_create_wp_user', 'expires_at', 'notes'],
    },
    roles: {
        title: 'Roles & Permissions',
        description: 'Bulk create or update custom roles with pipe-delimited permission keys.',
        columns: ['slug*', 'name*', 'description', 'scope', 'hierarchy_level', 'permissions', 'is_active'],
    },
};

function formatBytes(bytes) {
    if (!bytes) return '0 B';
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

export default function CsvImportModal({
    open,
    onClose,
    resource,
    defaultCompanyId = '',
    defaultBranchId = '',
}) {
    const meta = CSV_RESOURCE_META[resource] || {
        title: 'Data',
        description: 'Upload a CSV file matching the demo template.',
        columns: [],
    };

    const { csrf_token: sharedCsrfToken } = usePage().props;
    const fileInputRef = useRef(null);
    const [file, setFile] = useState(null);
    const [isDragging, setIsDragging] = useState(false);
    const [duplicateMode, setDuplicateMode] = useState('require_unique');
    const [checkingPreflight, setCheckingPreflight] = useState(false);
    const [preflight, setPreflight] = useState(null);
    const [overrides, setOverrides] = useState({});
    const [dirtyOverrides, setDirtyOverrides] = useState(false);
    const [uploading, setUploading] = useState(false);
    const [error, setError] = useState('');
    const [summary, setSummary] = useState(null);

    const resolveCsrfToken = () =>
        sharedCsrfToken ||
        (typeof document !== 'undefined'
            ? document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
            : '');

    const resetState = () => {
        setFile(null);
        setIsDragging(false);
        setCheckingPreflight(false);
        setPreflight(null);
        setOverrides({});
        setDirtyOverrides(false);
        setError('');
        setSummary(null);
        if (fileInputRef.current) {
            fileInputRef.current.value = '';
        }
    };

    useEffect(() => {
        if (!open) {
            resetState();
        }
    }, [open]);

    const handleClose = () => {
        resetState();
        onClose();
    };

    const runPreflight = async (targetFile, nextOverrides = {}) => {
        if (!targetFile) return null;
        setCheckingPreflight(true);
        setError('');

        try {
            const csrf = resolveCsrfToken();
            const fd = new FormData();
            fd.append('csv_file', targetFile);
            if (Object.keys(nextOverrides).length > 0) {
                fd.append('overrides', JSON.stringify(nextOverrides));
            }

            const res = await fetch(`/csv-import/${resource}/preflight`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: fd,
            });

            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                const msg = data?.errors?.csv_file?.[0] || data?.message || `CSV check failed (HTTP ${res.status}).`;
                setError(msg);
                setPreflight(null);
                return null;
            }

            setPreflight(data);
            setDirtyOverrides(false);
            return data;
        } catch {
            setError('Network error occurred while checking CSV uniqueness.');
            return null;
        } finally {
            setCheckingPreflight(false);
        }
    };

    const acceptSelectedFile = (candidate) => {
        if (!candidate) return;
        const nameLower = String(candidate.name || '').toLowerCase();
        if (!nameLower.endsWith('.csv') && candidate.type !== 'text/csv') {
            setError('Please select or drop a valid .csv file.');
            return;
        }
        if (candidate.size > 5 * 1024 * 1024) {
            setError('CSV file exceeds the 5 MB upload limit.');
            return;
        }
        setError('');
        setSummary(null);
        setPreflight(null);
        setOverrides({});
        setDirtyOverrides(false);
        setFile(candidate);
        runPreflight(candidate, {});
    };

    const handleDragEnter = (e) => {
        e.preventDefault();
        e.stopPropagation();
        setIsDragging(true);
    };

    const handleDragOver = (e) => {
        e.preventDefault();
        e.stopPropagation();
        if (!isDragging) setIsDragging(true);
    };

    const handleDragLeave = (e) => {
        e.preventDefault();
        e.stopPropagation();
        if (e.currentTarget.contains(e.relatedTarget)) return;
        setIsDragging(false);
    };

    const handleDrop = (e) => {
        e.preventDefault();
        e.stopPropagation();
        setIsDragging(false);
        const dropped = e.dataTransfer?.files?.[0];
        if (dropped) {
            acceptSelectedFile(dropped);
        }
    };

    const updateOverrideValue = (rowNum, field, val) => {
        const key = String(rowNum);
        setOverrides((prev) => ({
            ...prev,
            [key]: {
                ...(prev[key] || {}),
                [field]: val,
            },
        }));
        setDirtyOverrides(true);
    };

    const applyAllSuggested = async () => {
        if (!preflight?.conflicts?.length) return;
        const next = { ...overrides };
        let changed = false;
        preflight.conflicts.forEach((c) => {
            if (c.suggested_value) {
                const key = String(c.row);
                next[key] = {
                    ...(next[key] || {}),
                    [c.field]: c.suggested_value,
                };
                changed = true;
            }
        });
        if (!changed) return;
        setOverrides(next);
        await runPreflight(file, next);
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        if (!file) {
            setError('Drag and drop a CSV file or click Browse before importing.');
            return;
        }

        // If user edited conflicting values, re-verify uniqueness before importing
        let latestReport = preflight;
        if (dirtyOverrides || !latestReport) {
            latestReport = await runPreflight(file, overrides);
            if (!latestReport) return;
        }

        const conflictsList = Array.isArray(latestReport?.conflicts) ? latestReport.conflicts : [];
        const hasBlocking = Boolean(latestReport?.has_blocking_conflicts);
        const mustChange = hasBlocking || (duplicateMode === 'require_unique' && conflictsList.length > 0);
        if (mustChange) {
            setError(
                hasBlocking
                    ? 'Please change the highlighted cross-entity or duplicate CSV values below so every code/identifier is unique before importing.'
                    : 'Matching existing records were detected. Please change the highlighted values below to unique values (or switch duplicate handling to Skip / Update existing).'
            );
            return;
        }

        setUploading(true);
        setError('');
        setSummary(null);

        try {
            const csrf = resolveCsrfToken();
            const fd = new FormData();
            fd.append('csv_file', file);
            fd.append('duplicate_mode', duplicateMode);
            if (Object.keys(overrides).length > 0) {
                fd.append('overrides', JSON.stringify(overrides));
            }
            if (defaultCompanyId && defaultCompanyId !== 'hq') {
                fd.append('default_company_id', String(defaultCompanyId));
            }
            if (defaultBranchId && defaultBranchId !== 'hq') {
                fd.append('default_branch_id', String(defaultBranchId));
            }

            const res = await fetch(`/csv-import/${resource}`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: fd,
            });

            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                const msg = data?.errors?.csv_file?.[0] || data?.message || `Import failed (HTTP ${res.status}).`;
                setError(msg);
                return;
            }

            const result = data.summary || null;
            setSummary(result);

            if (result && (result.created > 0 || result.updated > 0)) {
                router.reload({ preserveScroll: true });
            }
        } catch {
            setError('Network error occurred while uploading the CSV file.');
        } finally {
            setUploading(false);
        }
    };

    const conflicts = Array.isArray(preflight?.conflicts) ? preflight.conflicts : [];
    const hasConflicts = conflicts.length > 0;
    const hasBlockingConflicts = Boolean(preflight?.has_blocking_conflicts);
    const hasAnySuggested = conflicts.some((c) => Boolean(c.suggested_value));

    return (
        <ModalDialog
            open={open}
            onClose={handleClose}
            title={`Import ${meta.title} via CSV`}
            description={meta.description}
            maxWidth="max-w-2xl"
        >
            <form onSubmit={handleSubmit} className="space-y-4">
                {/* Demo CSV Download + Columns Guide */}
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-sky-200 bg-sky-50/70 px-4 py-3 text-xs text-sky-950">
                    <div className="min-w-0 flex-1 space-y-1">
                        <p className="font-semibold">Need the exact format? Download Demo CSV Template</p>
                        <p className="text-sky-900/80">
                            Columns marked with <code className="rounded bg-white px-1 font-mono text-[11px]">*</code> are required. Empty optional fields use defaults.
                        </p>
                    </div>
                    <a
                        href={`/csv-import/${resource}/demo`}
                        download={`shieldpass-${resource}-demo.csv`}
                        className="inline-flex min-h-[36px] shrink-0 items-center gap-1.5 rounded-xl border border-sky-300 bg-white px-3.5 text-xs font-semibold text-sky-900 shadow-2xs transition hover:bg-sky-100"
                    >
                        <Download className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Download Demo CSV</span>
                    </a>
                </div>

                {meta.columns.length > 0 && (
                    <div className="space-y-1.5">
                        <p className="text-[11px] font-semibold tracking-wider text-zinc-500 uppercase">Expected CSV Headers</p>
                        <div className="flex flex-wrap gap-1.5">
                            {meta.columns.map((col) => {
                                const isReq = col.endsWith('*');
                                return (
                                    <span
                                        key={col}
                                        className={`rounded-md px-2 py-0.5 font-mono text-[11px] font-medium ${
                                            isReq
                                                ? 'bg-zinc-900 text-white'
                                                : 'border border-zinc-200 bg-zinc-50 text-zinc-700'
                                        }`}
                                    >
                                        {col}
                                    </span>
                                );
                            })}
                        </div>
                    </div>
                )}

                {error && (
                    <div role="alert" className="flex items-start gap-2 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-medium text-rose-800">
                        <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-rose-600" aria-hidden="true" />
                        <span>{error}</span>
                    </div>
                )}

                {/* Drag & Drop Upload Zone */}
                <div
                    role="button"
                    tabIndex={0}
                    onClick={() => fileInputRef.current?.click()}
                    onKeyDown={(e) => {
                        if (e.key === 'Enter' || e.key === ' ') {
                            e.preventDefault();
                            fileInputRef.current?.click();
                        }
                    }}
                    onDragEnter={handleDragEnter}
                    onDragOver={handleDragOver}
                    onDragLeave={handleDragLeave}
                    onDrop={handleDrop}
                    className={`group flex cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed px-5 py-7 text-center transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sky-600 ${
                        isDragging
                            ? 'border-sky-500 bg-sky-50/80'
                            : file
                              ? 'border-emerald-300 bg-emerald-50/40 hover:border-emerald-400'
                              : 'border-zinc-300 bg-zinc-50/70 hover:border-zinc-400 hover:bg-zinc-100/60'
                    }`}
                >
                    <input
                        ref={fileInputRef}
                        type="file"
                        accept=".csv,text/csv,application/vnd.ms-excel"
                        className="sr-only"
                        aria-label={`Choose CSV file for ${meta.title}`}
                        onChange={(e) => acceptSelectedFile(e.target.files?.[0])}
                    />

                    {file ? (
                        <div className="flex flex-col items-center gap-2">
                            <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700">
                                <FileSpreadsheet className="h-5 w-5" aria-hidden="true" />
                            </span>
                            <div>
                                <p className="text-sm font-semibold text-zinc-950">{file.name}</p>
                                <p className="text-xs text-zinc-500">{formatBytes(file.size)} • Ready to import</p>
                            </div>
                            <button
                                type="button"
                                onClick={(e) => {
                                    e.stopPropagation();
                                    resetState();
                                }}
                                className="inline-flex items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-zinc-700 hover:bg-zinc-50"
                            >
                                <Trash2 className="h-3 w-3" aria-hidden="true" />
                                <span>Remove file</span>
                            </button>
                        </div>
                    ) : (
                        <div className="flex flex-col items-center gap-2">
                            <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-white text-zinc-700 shadow-xs ring-1 ring-zinc-200 group-hover:text-sky-600">
                                <Upload className="h-5 w-5" aria-hidden="true" />
                            </span>
                            <div>
                                <p className="text-sm font-semibold text-zinc-900">
                                    Drag and drop your CSV file here
                                </p>
                                <p className="mt-0.5 text-xs text-zinc-500">
                                    or <span className="font-semibold text-sky-700 underline">browse from your computer</span> (.csv up to 5 MB, max 2,000 rows)
                                </p>
                            </div>
                        </div>
                    )}
                </div>

                {/* Duplicate Mode */}
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-zinc-200/80 bg-zinc-50/70 px-4 py-2.5">
                    <label htmlFor={`csv-dup-${resource}`} className="text-xs font-semibold text-zinc-700">
                        When CSV unique values match existing records:
                    </label>
                    <select
                        id={`csv-dup-${resource}`}
                        value={duplicateMode}
                        onChange={(e) => setDuplicateMode(e.target.value)}
                        className="min-h-[34px] rounded-lg border border-zinc-300 bg-white px-2.5 text-xs font-medium text-zinc-900"
                    >
                        <option value="require_unique">Ask to change (require unique values)</option>
                        <option value="skip">Skip existing records</option>
                        <option value="update">Update existing records</option>
                    </select>
                </div>

                {/* Live Pre-flight Check Status & Interactive Unique Conflict Resolver */}
                {file && checkingPreflight && (
                    <div className="flex items-center gap-2 rounded-xl border border-zinc-200 bg-zinc-50 px-3.5 py-2.5 text-xs font-medium text-zinc-700">
                        <Loader2 className="h-4 w-4 animate-spin text-zinc-600" aria-hidden="true" />
                        <span>Checking CSV codes and unique fields against existing records…</span>
                    </div>
                )}

                {file && !checkingPreflight && preflight && !hasConflicts && (
                    <div className="flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50/70 px-3.5 py-2.5 text-xs font-medium text-emerald-900">
                        <CheckCircle2 className="h-4 w-4 shrink-0 text-emerald-600" aria-hidden="true" />
                        <span>
                            Verified {preflight.total_rows} row(s) — all required unique fields are unique and ready to import.
                        </span>
                    </div>
                )}

                {file && !checkingPreflight && hasConflicts && (
                    <div className="space-y-3 rounded-xl border border-amber-300 bg-amber-50/80 p-3.5 text-xs text-amber-950">
                        <div className="flex flex-wrap items-start justify-between gap-2">
                            <div className="min-w-0 flex-1 space-y-0.5">
                                <p className="flex items-center gap-1.5 font-semibold text-amber-950">
                                    <AlertTriangle className="h-4 w-4 shrink-0 text-amber-600" aria-hidden="true" />
                                    <span>
                                        {conflicts.length} Unique Value Conflict(s) Found — Change Required
                                    </span>
                                </p>
                                <p className="text-[11px] text-amber-900/85">
                                    {hasBlockingConflicts
                                        ? 'Company codes, branch codes, and within-CSV unique fields cannot match or duplicate each other. Edit each conflicting value below and click Re-check.'
                                        : 'One or more values match existing records. Enter a new unique value below and click Re-check (or switch mode above to Skip / Update existing).'}
                                </p>
                            </div>
                            <div className="flex shrink-0 items-center gap-1.5">
                                {hasAnySuggested && (
                                    <button
                                        type="button"
                                        onClick={applyAllSuggested}
                                        className="inline-flex min-h-[30px] items-center gap-1 rounded-lg border border-amber-300 bg-white px-2.5 text-[11px] font-semibold text-amber-900 hover:bg-amber-100"
                                    >
                                        <Sparkles className="h-3 w-3" aria-hidden="true" />
                                        <span>Use All Suggested</span>
                                    </button>
                                )}
                                <button
                                    type="button"
                                    onClick={() => runPreflight(file, overrides)}
                                    disabled={checkingPreflight}
                                    className="inline-flex min-h-[30px] items-center gap-1 rounded-lg bg-zinc-900 px-2.5 text-[11px] font-semibold text-white hover:bg-zinc-800"
                                >
                                    <RefreshCw className="h-3 w-3" aria-hidden="true" />
                                    <span>Re-check</span>
                                </button>
                            </div>
                        </div>

                        <div className="max-h-56 space-y-2 overflow-y-auto pr-0.5">
                            {conflicts.map((c) => {
                                const rowKey = String(c.row);
                                const currentOverride = overrides?.[rowKey]?.[c.field] ?? c.current_value;
                                return (
                                    <div
                                        key={`${c.row}-${c.field}`}
                                        className="space-y-1.5 rounded-xl border border-amber-200/90 bg-white p-2.5 shadow-2xs"
                                    >
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="flex items-center gap-1.5">
                                                <span className="rounded bg-rose-100 px-1.5 py-0.5 font-mono text-[10px] font-bold text-rose-800">
                                                    Row {c.row}
                                                </span>
                                                <span className="font-semibold text-zinc-900">{c.identifier}</span>
                                                <span className="rounded bg-zinc-100 px-1.5 py-0.5 font-mono text-[10px] text-zinc-600">
                                                    {c.field}
                                                </span>
                                            </div>
                                            {c.suggested_value && (
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        const next = {
                                                            ...overrides,
                                                            [rowKey]: {
                                                                ...(overrides[rowKey] || {}),
                                                                [c.field]: c.suggested_value,
                                                            },
                                                        };
                                                        setOverrides(next);
                                                        runPreflight(file, next);
                                                    }}
                                                    className="inline-flex items-center gap-1 rounded-md border border-sky-200 bg-sky-50 px-2 py-0.5 text-[10px] font-semibold text-sky-800 hover:bg-sky-100"
                                                >
                                                    Use {c.suggested_value}
                                                </button>
                                            )}
                                        </div>
                                        <p className="text-[11px] font-medium text-rose-700">{c.message}</p>
                                        <div className="flex items-center gap-2">
                                            <label
                                                htmlFor={`conflict-${resource}-${c.row}`}
                                                className="shrink-0 text-[11px] font-semibold text-zinc-600"
                                            >
                                                New {c.field}:
                                            </label>
                                            <input
                                                id={`conflict-${resource}-${c.row}`}
                                                type="text"
                                                value={currentOverride}
                                                onChange={(e) => updateOverrideValue(c.row, c.field, e.target.value)}
                                                placeholder={`Enter unique ${c.field}`}
                                                className={`min-h-[32px] w-full rounded-lg border px-2.5 text-xs focus:outline-none ${
                                                    c.field === 'code'
                                                        ? 'font-mono uppercase'
                                                        : 'font-mono'
                                                } border-amber-300 bg-amber-50/30 text-zinc-950 focus:border-zinc-900`}
                                            />
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                )}

                {/* Import Summary Results */}
                {summary && (
                    <div
                        role="status"
                        className={`space-y-3 rounded-xl border p-4 text-xs ${
                            summary.failed > 0
                                ? 'border-amber-200 bg-amber-50/70 text-amber-950'
                                : 'border-emerald-200 bg-emerald-50/70 text-emerald-950'
                        }`}
                    >
                        <div className="flex items-center gap-2 font-semibold">
                            {summary.failed > 0 ? (
                                <AlertTriangle className="h-4 w-4 text-amber-600" aria-hidden="true" />
                            ) : (
                                <CheckCircle2 className="h-4 w-4 text-emerald-600" aria-hidden="true" />
                            )}
                            <span>Import Completed ({summary.total_rows} row(s) processed)</span>
                        </div>

                        <div className="grid grid-cols-4 gap-2 text-center">
                            <div className="rounded-lg bg-white/90 px-2 py-1.5 ring-1 ring-zinc-200/70">
                                <p className="text-base font-bold text-emerald-700 tabular-nums">{summary.created}</p>
                                <p className="text-[10px] font-semibold text-zinc-500 uppercase">Created</p>
                            </div>
                            <div className="rounded-lg bg-white/90 px-2 py-1.5 ring-1 ring-zinc-200/70">
                                <p className="text-base font-bold text-sky-700 tabular-nums">{summary.updated}</p>
                                <p className="text-[10px] font-semibold text-zinc-500 uppercase">Updated</p>
                            </div>
                            <div className="rounded-lg bg-white/90 px-2 py-1.5 ring-1 ring-zinc-200/70">
                                <p className="text-base font-bold text-zinc-600 tabular-nums">{summary.skipped}</p>
                                <p className="text-[10px] font-semibold text-zinc-500 uppercase">Skipped</p>
                            </div>
                            <div className="rounded-lg bg-white/90 px-2 py-1.5 ring-1 ring-zinc-200/70">
                                <p className="text-base font-bold text-rose-700 tabular-nums">{summary.failed}</p>
                                <p className="text-[10px] font-semibold text-zinc-500 uppercase">Failed</p>
                            </div>
                        </div>

                        {Array.isArray(summary.failed_rows) && summary.failed_rows.length > 0 && (
                            <div className="max-h-36 space-y-1 overflow-y-auto rounded-lg border border-amber-200/80 bg-white p-2.5 text-[11px] text-rose-800">
                                {summary.failed_rows.map((fr, idx) => (
                                    <div key={`${fr.row}-${idx}`} className="flex items-start gap-2 border-b border-zinc-100 pb-1 last:border-0 last:pb-0">
                                        <span className="shrink-0 rounded bg-rose-50 px-1.5 py-0.5 font-mono font-semibold text-rose-700">
                                            Row {fr.row}
                                        </span>
                                        <span className="font-semibold text-zinc-800">{fr.identifier}:</span>
                                        <span className="text-rose-700">{fr.message}</span>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                )}

                <div className="flex justify-end gap-2.5 border-t border-zinc-100 pt-3">
                    <button
                        type="button"
                        onClick={handleClose}
                        className="min-h-[38px] rounded-xl border border-zinc-200 px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                    >
                        {summary ? 'Close' : 'Cancel'}
                    </button>
                    <button
                        type="submit"
                        disabled={uploading || checkingPreflight || !file}
                        className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800 disabled:opacity-50"
                    >
                        <Upload className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>
                            {uploading
                                ? 'Importing…'
                                : dirtyOverrides
                                  ? `Re-check & Import ${meta.title}`
                                  : `Import ${meta.title}`}
                        </span>
                    </button>
                </div>
            </form>
        </ModalDialog>
    );
}
