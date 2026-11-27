import { useEffect, useMemo, useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import {
    Building2,
    Globe,
    Lock,
    Plus,
    RotateCcw,
    Save,
    Server,
    ShieldCheck,
    Trash2,
    Upload,
    Users,
} from 'lucide-react';
import AppLayout from '@/Components/AppLayout';
import CsvImportModal from '@/Components/CsvImportModal';
import ModalDialog from '@/Components/ModalDialog';
import ToggleSwitch from '@/Components/ToggleSwitch';

const SCOPE_META = {
    server: {
        label: 'Server',
        badge: 'border-zinc-300 bg-zinc-900 text-white',
        icon: Server,
    },
    all_branches: {
        label: 'Company (All Branches)',
        badge: 'border-sky-200 bg-sky-50 text-sky-800',
        icon: Globe,
    },
    branch: {
        label: 'Specific Branch',
        badge: 'border-emerald-200 bg-emerald-50 text-emerald-800',
        icon: Building2,
    },
};

const SUPER_ADMIN_ONLY_PERMS = ['settings.manage', 'roles.manage'];

export default function RolesIndex({ roles = [], permissionsCatalog = {}, roleScopes = {} }) {
    const [selectedId, setSelectedId] = useState(roles[0]?.id ?? null);
    const [showCreate, setShowCreate] = useState(false);
    const [showCsvImport, setShowCsvImport] = useState(false);
    const [confirmReset, setConfirmReset] = useState(false);
    const [confirmDelete, setConfirmDelete] = useState(false);

    const selectedRole = useMemo(
        () => roles.find((r) => r.id === selectedId) || roles[0] || null,
        [roles, selectedId]
    );

    const groupedPermissions = useMemo(() => {
        const groups = {};
        Object.entries(permissionsCatalog).forEach(([key, meta]) => {
            const groupName = meta.group || 'General';
            if (!groups[groupName]) groups[groupName] = [];
            groups[groupName].push({ key, ...meta });
        });
        return Object.entries(groups);
    }, [permissionsCatalog]);

    const editForm = useForm({
        name: selectedRole?.name || '',
        description: selectedRole?.description || '',
        scope: selectedRole?.scope || 'branch',
        hierarchy_level: selectedRole?.hierarchy_level ?? 20,
        permissions: selectedRole?.permissions || [],
        is_active: selectedRole?.is_active ?? true,
    });

    useEffect(() => {
        if (!selectedRole) return;
        editForm.setData({
            name: selectedRole.name || '',
            description: selectedRole.description || '',
            scope: selectedRole.scope || 'branch',
            hierarchy_level: selectedRole.hierarchy_level ?? 20,
            permissions: Array.isArray(selectedRole.permissions) ? [...selectedRole.permissions] : [],
            is_active: Boolean(selectedRole.is_active),
        });
        editForm.clearErrors();
    }, [selectedRole?.id, selectedRole?.updated_at, JSON.stringify(selectedRole?.permissions), selectedRole?.name]);

    const createForm = useForm({
        name: '',
        slug: '',
        description: '',
        scope: 'branch',
        hierarchy_level: 30,
        permissions: ['websites.view_all', 'projects.view'],
        is_active: true,
    });

    const isSuperAdminRole = selectedRole?.slug === 'super_admin';

    const toggleEditPermission = (permKey) => {
        if (isSuperAdminRole || SUPER_ADMIN_ONLY_PERMS.includes(permKey)) return;
        const current = editForm.data.permissions || [];
        if (current.includes(permKey)) {
            editForm.setData(
                'permissions',
                current.filter((p) => p !== permKey)
            );
        } else {
            editForm.setData('permissions', [...current, permKey]);
        }
    };

    const toggleEditGroup = (items, enable) => {
        if (isSuperAdminRole) return;
        const editableKeys = items
            .map((i) => i.key)
            .filter((k) => !SUPER_ADMIN_ONLY_PERMS.includes(k));
        const current = new Set(editForm.data.permissions || []);
        editableKeys.forEach((k) => {
            if (enable) current.add(k);
            else current.delete(k);
        });
        editForm.setData('permissions', Array.from(current));
    };

    const toggleCreatePermission = (permKey) => {
        if (SUPER_ADMIN_ONLY_PERMS.includes(permKey)) return;
        const current = createForm.data.permissions || [];
        if (current.includes(permKey)) {
            createForm.setData(
                'permissions',
                current.filter((p) => p !== permKey)
            );
        } else {
            createForm.setData('permissions', [...current, permKey]);
        }
    };

    const handleSaveRole = (e) => {
        e.preventDefault();
        if (!selectedRole) return;
        editForm.put(`/roles/${selectedRole.id}`, {
            preserveScroll: true,
        });
    };

    const handleResetDefaults = () => {
        if (!selectedRole) return;
        router.post(
            `/roles/${selectedRole.id}/reset`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => setConfirmReset(false),
            }
        );
    };

    const [deletingRole, setDeletingRole] = useState(false);

    const handleDeleteRole = () => {
        if (!selectedRole || deletingRole) return;
        router.delete(`/roles/${selectedRole.id}`, {
            preserveScroll: true,
            onStart: () => setDeletingRole(true),
            onSuccess: () => {
                setConfirmDelete(false);
                const fallback = roles.find((r) => r.id !== selectedRole.id);
                setSelectedId(fallback?.id ?? null);
            },
            onFinish: () => setDeletingRole(false),
        });
    };

    const handleCreateRole = (e) => {
        e.preventDefault();
        createForm.post('/roles', {
            preserveScroll: true,
            onSuccess: () => {
                createForm.reset();
                setShowCreate(false);
            },
        });
    };

    const totalCatalogCount = Object.keys(permissionsCatalog).length;

    return (
        <AppLayout
            title="Role Manager"
            subtitle="Super Admin control center for server, master, and branch role hierarchies and granular permission policies."
            actions={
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
                        <span>Create Custom Role</span>
                    </button>
                </div>
            }
        >
            <Head title="Role Manager" />

            <div className="grid gap-6 lg:grid-cols-12">
                {/* Left Pane: Roles List */}
                <aside className="space-y-2.5 lg:col-span-4">
                    <div className="flex items-center justify-between px-1">
                        <h2 className="text-xs font-semibold tracking-wider text-zinc-500 uppercase">
                            Roles ({roles.length})
                        </h2>
                        <span className="inline-flex items-center gap-1 rounded-full border border-zinc-200 bg-white px-2 py-0.5 text-[10px] font-semibold text-zinc-600">
                            <ShieldCheck className="h-3 w-3 text-zinc-900" aria-hidden="true" />
                            Super Admin Only
                        </span>
                    </div>

                    <div className="space-y-2">
                        {roles.map((role) => {
                            const active = selectedRole?.id === role.id;
                            const scopeMeta = SCOPE_META[role.scope] || SCOPE_META.branch;
                            const ScopeIcon = scopeMeta.icon;
                            return (
                                <button
                                    key={role.id}
                                    type="button"
                                    onClick={() => setSelectedId(role.id)}
                                    className={`w-full rounded-2xl border p-4 text-left transition ${
                                        active
                                            ? 'border-zinc-950 bg-white shadow-sm ring-1 ring-zinc-950/10'
                                            : 'border-zinc-200/80 bg-white/80 hover:border-zinc-300 hover:bg-white'
                                    }`}
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                <span className="truncate text-sm font-semibold text-zinc-950">
                                                    {role.name}
                                                </span>
                                                {role.is_system ? (
                                                    <span className="rounded-md bg-zinc-100 px-1.5 py-0.5 text-[10px] font-semibold text-zinc-600">
                                                        System
                                                    </span>
                                                ) : (
                                                    <span className="rounded-md bg-sky-50 px-1.5 py-0.5 text-[10px] font-semibold text-sky-700">
                                                        Custom
                                                    </span>
                                                )}
                                                {!role.is_active && (
                                                    <span className="rounded-md bg-rose-50 px-1.5 py-0.5 text-[10px] font-semibold text-rose-700">
                                                        Inactive
                                                    </span>
                                                )}
                                            </div>
                                            <p className="mt-0.5 font-mono text-[11px] text-zinc-400">{role.slug}</p>
                                        </div>
                                        <span className="shrink-0 rounded-lg border border-zinc-200 bg-zinc-50 px-2 py-0.5 text-[11px] font-semibold text-zinc-700">
                                            Lv {role.hierarchy_level}
                                        </span>
                                    </div>

                                    {role.description && (
                                        <p className="mt-2 line-clamp-2 text-xs leading-relaxed text-zinc-500">
                                            {role.description}
                                        </p>
                                    )}

                                    <div className="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-zinc-100 pt-2.5 text-[11px]">
                                        <span
                                            className={`inline-flex items-center gap-1 rounded-full border px-2 py-0.5 font-semibold ${scopeMeta.badge}`}
                                        >
                                            <ScopeIcon className="h-3 w-3" aria-hidden="true" />
                                            {scopeMeta.label}
                                        </span>
                                        <div className="flex items-center gap-3 text-zinc-500">
                                            <span className="inline-flex items-center gap-1">
                                                <Users className="h-3 w-3" aria-hidden="true" />
                                                {role.users_count}
                                            </span>
                                            <span>
                                                {role.slug === 'super_admin'
                                                    ? `${totalCatalogCount}/${totalCatalogCount}`
                                                    : `${(role.permissions || []).length}/${totalCatalogCount}`}{' '}
                                                perms
                                            </span>
                                        </div>
                                    </div>
                                </button>
                            );
                        })}
                    </div>
                </aside>

                {/* Right Pane: Selected Role Editor */}
                <section className="lg:col-span-8">
                    {selectedRole ? (
                        <form onSubmit={handleSaveRole} className="space-y-5">
                            {/* Role Metadata Card */}
                            <div className="rounded-2xl border border-zinc-200/80 bg-white p-6 shadow-2xs">
                                <div className="flex flex-wrap items-start justify-between gap-4 border-b border-zinc-100 pb-4">
                                    <div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <h2 className="text-base font-semibold text-zinc-950">{selectedRole.name}</h2>
                                            <code className="rounded-md border border-zinc-200 bg-zinc-50 px-2 py-0.5 font-mono text-xs text-zinc-600">
                                                {selectedRole.slug}
                                            </code>
                                        </div>
                                        <p className="mt-1 text-xs text-zinc-500">
                                            {selectedRole.users_count} user account(s) currently assigned to this role.
                                        </p>
                                    </div>

                                    <div className="flex flex-wrap items-center gap-2">
                                        {selectedRole.is_system && !isSuperAdminRole && (
                                            <button
                                                type="button"
                                                onClick={() => setConfirmReset(true)}
                                                className="inline-flex min-h-[36px] items-center gap-1.5 rounded-xl border border-zinc-200 bg-white px-3 text-xs font-semibold text-zinc-700 transition hover:bg-zinc-50"
                                            >
                                                <RotateCcw className="h-3.5 w-3.5" aria-hidden="true" />
                                                <span>Reset Defaults</span>
                                            </button>
                                        )}
                                        {!selectedRole.is_system && (
                                            <button
                                                type="button"
                                                onClick={() => setConfirmDelete(true)}
                                                className="inline-flex min-h-[36px] items-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 px-3 text-xs font-semibold text-rose-700 transition hover:bg-rose-100"
                                            >
                                                <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                                                <span>Delete Role</span>
                                            </button>
                                        )}
                                    </div>
                                </div>

                                {isSuperAdminRole && (
                                    <div className="mt-4 flex items-start gap-2.5 rounded-xl border border-zinc-200 bg-zinc-50 p-3.5 text-xs text-zinc-700">
                                        <Lock className="mt-0.5 h-4 w-4 shrink-0 text-zinc-500" aria-hidden="true" />
                                        <div>
                                            <p className="font-semibold text-zinc-900">Protected Server Super Admin Role</p>
                                            <p className="mt-0.5 leading-relaxed text-zinc-600">
                                                You can customize the display label and description, while full permissions, Server scope, and Level 100 remain locked to prevent server lockout.
                                            </p>
                                        </div>
                                    </div>
                                )}

                                <div className="mt-5 grid gap-4 sm:grid-cols-2">
                                    <div className="space-y-1">
                                        <label htmlFor="role-name" className="block text-xs font-semibold text-zinc-700">
                                            Display Name *
                                        </label>
                                        <input
                                            id="role-name"
                                            type="text"
                                            required
                                            value={editForm.data.name}
                                            onChange={(e) => editForm.setData('name', e.target.value)}
                                            className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm text-zinc-900 focus:border-zinc-950 focus:outline-none"
                                        />
                                        {editForm.errors.name && <p className="text-xs text-rose-600">{editForm.errors.name}</p>}
                                    </div>

                                    <div className="space-y-1">
                                        <label htmlFor="role-scope" className="block text-xs font-semibold text-zinc-700">
                                            Data Scope
                                        </label>
                                        <select
                                            id="role-scope"
                                            value={editForm.data.scope}
                                            disabled={selectedRole.is_system}
                                            onChange={(e) => editForm.setData('scope', e.target.value)}
                                            className="min-h-[40px] w-full rounded-xl border border-zinc-200 bg-white px-3 text-sm text-zinc-900 disabled:bg-zinc-50 disabled:text-zinc-500"
                                        >
                                            {Object.entries(roleScopes).map(([val, label]) => (
                                                <option key={val} value={val}>
                                                    {label}
                                                </option>
                                            ))}
                                        </select>
                                        {selectedRole.is_system && (
                                            <p className="text-[11px] text-zinc-400">Built-in system role scopes are fixed.</p>
                                        )}
                                    </div>
                                </div>

                                <div className="mt-4 grid gap-4 sm:grid-cols-3">
                                    <div className="space-y-1 sm:col-span-2">
                                        <label htmlFor="role-desc" className="block text-xs font-semibold text-zinc-700">
                                            Description
                                        </label>
                                        <input
                                            id="role-desc"
                                            type="text"
                                            value={editForm.data.description}
                                            onChange={(e) => editForm.setData('description', e.target.value)}
                                            placeholder="Brief summary of this role's responsibilities"
                                            className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm text-zinc-900 focus:border-zinc-950 focus:outline-none"
                                        />
                                    </div>

                                    <div className="space-y-1">
                                        <label htmlFor="role-level" className="block text-xs font-semibold text-zinc-700">
                                            Hierarchy Level
                                        </label>
                                        <input
                                            id="role-level"
                                            type="number"
                                            min={1}
                                            max={isSuperAdminRole ? 100 : 95}
                                            disabled={isSuperAdminRole}
                                            value={editForm.data.hierarchy_level}
                                            onChange={(e) => editForm.setData('hierarchy_level', Number(e.target.value))}
                                            className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm text-zinc-900 disabled:bg-zinc-50 disabled:text-zinc-500"
                                        />
                                    </div>
                                </div>

                                {!selectedRole.is_system && (
                                    <div className="mt-4 rounded-xl border border-zinc-200/80 bg-zinc-50/70 p-3.5">
                                        <ToggleSwitch
                                            id="role-active"
                                            checked={editForm.data.is_active}
                                            onChange={(val) => editForm.setData('is_active', val)}
                                            label="Role Active"
                                            description="Inactive custom roles remain listed for existing users but cannot be assigned to new employees."
                                            checkedLabel="Active"
                                            uncheckedLabel="Inactive"
                                        />
                                    </div>
                                )}
                            </div>

                            {/* Granular Permission Matrix */}
                            <div className="rounded-2xl border border-zinc-200/80 bg-white p-6 shadow-2xs">
                                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-100 pb-4">
                                    <div>
                                        <h3 className="text-sm font-semibold text-zinc-950">Granular Permissions</h3>
                                        <p className="mt-0.5 text-xs text-zinc-500">
                                            Changes take effect immediately across routes, navigation, and authorization checks.
                                        </p>
                                    </div>
                                    <span className="rounded-full border border-zinc-200 bg-zinc-50 px-3 py-1 text-xs font-semibold text-zinc-700">
                                        {isSuperAdminRole
                                            ? `${totalCatalogCount} / ${totalCatalogCount} enabled`
                                            : `${(editForm.data.permissions || []).length} / ${totalCatalogCount} enabled`}
                                    </span>
                                </div>

                                <div className="mt-5 space-y-6">
                                    {groupedPermissions.map(([groupName, items]) => {
                                        const editableItems = items.filter((i) => !SUPER_ADMIN_ONLY_PERMS.includes(i.key));
                                        const allEditableChecked =
                                            editableItems.length > 0 &&
                                            editableItems.every((i) => (editForm.data.permissions || []).includes(i.key));

                                        return (
                                            <div key={groupName} className="space-y-3">
                                                <div className="flex items-center justify-between">
                                                    <h4 className="text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                                        {groupName}
                                                    </h4>
                                                    {!isSuperAdminRole && editableItems.length > 0 && (
                                                        <button
                                                            type="button"
                                                            onClick={() => toggleEditGroup(items, !allEditableChecked)}
                                                            className="text-[11px] font-semibold text-zinc-600 transition hover:text-zinc-950"
                                                        >
                                                            {allEditableChecked ? 'Clear group' : 'Enable all'}
                                                        </button>
                                                    )}
                                                </div>

                                                <div className="divide-y divide-zinc-100 rounded-xl border border-zinc-200/80 bg-zinc-50/40 px-4">
                                                    {items.map((perm) => {
                                                        const isExclusive = SUPER_ADMIN_ONLY_PERMS.includes(perm.key);
                                                        const checked = isSuperAdminRole
                                                            ? true
                                                            : (editForm.data.permissions || []).includes(perm.key);
                                                        const disabled = isSuperAdminRole || isExclusive;

                                                        return (
                                                            <div key={perm.key} className="py-3">
                                                                <ToggleSwitch
                                                                    id={`perm-${perm.key}`}
                                                                    checked={checked}
                                                                    disabled={disabled}
                                                                    onChange={() => toggleEditPermission(perm.key)}
                                                                    label={perm.label}
                                                                    description={perm.description}
                                                                    badge={
                                                                        isExclusive ? (
                                                                            <span className="inline-flex items-center gap-1 rounded-md border border-zinc-200 bg-white px-1.5 py-0.5 text-[10px] font-semibold text-zinc-500">
                                                                                <Lock className="h-2.5 w-2.5" aria-hidden="true" />
                                                                                Super Admin Exclusive
                                                                            </span>
                                                                        ) : null
                                                                    }
                                                                />
                                                            </div>
                                                        );
                                                    })}
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>

                                <div className="mt-6 flex flex-wrap items-center justify-end gap-3 border-t border-zinc-100 pt-5">
                                    <button
                                        type="submit"
                                        disabled={editForm.processing}
                                        className="inline-flex min-h-[42px] items-center gap-2 rounded-xl bg-zinc-950 px-5 text-xs font-semibold text-white shadow-xs transition hover:bg-zinc-800 disabled:opacity-60"
                                    >
                                        <Save className="h-4 w-4" aria-hidden="true" />
                                        <span>{editForm.processing ? 'Saving Policy…' : 'Save Role Changes'}</span>
                                    </button>
                                </div>
                            </div>
                        </form>
                    ) : (
                        <div className="rounded-2xl border border-zinc-200 bg-white p-10 text-center text-sm text-zinc-500">
                            Select a role on the left to configure its scope and permissions.
                        </div>
                    )}
                </section>
            </div>

            {/* Create Custom Role Modal */}
            <ModalDialog
                open={showCreate}
                onClose={() => setShowCreate(false)}
                title="Create Custom Role"
                description="Define a custom role with a data scope (Server, All Branches, or Specific Branch) and granular permissions."
                maxWidth="max-w-2xl"
            >
                <form onSubmit={handleCreateRole} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1">
                            <label htmlFor="new-role-name" className="block text-xs font-semibold text-zinc-700">
                                Role Name *
                            </label>
                            <input
                                id="new-role-name"
                                type="text"
                                required
                                value={createForm.data.name}
                                onChange={(e) => createForm.setData('name', e.target.value)}
                                placeholder="e.g. Branch QA Lead, Regional Auditor"
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm focus:border-zinc-950 focus:outline-none"
                            />
                            {createForm.errors.name && <p className="text-xs text-rose-600">{createForm.errors.name}</p>}
                        </div>

                        <div className="space-y-1">
                            <label htmlFor="new-role-slug" className="block text-xs font-semibold text-zinc-700">
                                Slug (optional)
                            </label>
                            <input
                                id="new-role-slug"
                                type="text"
                                value={createForm.data.slug}
                                onChange={(e) => createForm.setData('slug', e.target.value)}
                                placeholder="auto_generated_from_name"
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 font-mono text-sm focus:border-zinc-950 focus:outline-none"
                            />
                            {createForm.errors.slug && <p className="text-xs text-rose-600">{createForm.errors.slug}</p>}
                        </div>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="space-y-1 sm:col-span-2">
                            <label htmlFor="new-role-scope" className="block text-xs font-semibold text-zinc-700">
                                Scope *
                            </label>
                            <select
                                id="new-role-scope"
                                value={createForm.data.scope}
                                onChange={(e) => createForm.setData('scope', e.target.value)}
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 bg-white px-3 text-sm focus:border-zinc-950 focus:outline-none"
                            >
                                {Object.entries(roleScopes).map(([val, label]) => (
                                    <option key={val} value={val}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div className="space-y-1">
                            <label htmlFor="new-role-level" className="block text-xs font-semibold text-zinc-700">
                                Hierarchy (1–95)
                            </label>
                            <input
                                id="new-role-level"
                                type="number"
                                min={1}
                                max={95}
                                value={createForm.data.hierarchy_level}
                                onChange={(e) => createForm.setData('hierarchy_level', Number(e.target.value))}
                                className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm focus:border-zinc-950 focus:outline-none"
                            />
                        </div>
                    </div>

                    <div className="space-y-1">
                        <label htmlFor="new-role-desc" className="block text-xs font-semibold text-zinc-700">
                            Description
                        </label>
                        <input
                            id="new-role-desc"
                            type="text"
                            value={createForm.data.description}
                            onChange={(e) => createForm.setData('description', e.target.value)}
                            placeholder="What can users with this role do?"
                            className="min-h-[40px] w-full rounded-xl border border-zinc-200 px-3 text-sm focus:border-zinc-950 focus:outline-none"
                        />
                    </div>

                    <div className="space-y-3 border-t border-zinc-100 pt-3">
                        <p className="text-xs font-semibold text-zinc-700">Initial Permissions</p>
                        <div className="max-h-64 space-y-4 overflow-y-auto pr-1">
                            {groupedPermissions.map(([groupName, items]) => {
                                const assignableItems = items.filter((i) => !SUPER_ADMIN_ONLY_PERMS.includes(i.key));
                                if (assignableItems.length === 0) return null;
                                return (
                                    <div key={groupName} className="space-y-2">
                                        <p className="text-[11px] font-semibold tracking-wider text-zinc-400 uppercase">
                                            {groupName}
                                        </p>
                                        <div className="divide-y divide-zinc-100 rounded-xl border border-zinc-200 bg-zinc-50/40 px-3.5">
                                            {assignableItems.map((perm) => (
                                                <div key={perm.key} className="py-2.5">
                                                    <ToggleSwitch
                                                        id={`create-perm-${perm.key}`}
                                                        checked={(createForm.data.permissions || []).includes(perm.key)}
                                                        onChange={() => toggleCreatePermission(perm.key)}
                                                        label={perm.label}
                                                        description={perm.description}
                                                    />
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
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
                            disabled={createForm.processing}
                            className="min-h-[38px] rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800 disabled:opacity-60"
                        >
                            {createForm.processing ? 'Creating…' : 'Create Role'}
                        </button>
                    </div>
                </form>
            </ModalDialog>

            {/* Reset System Role Defaults Modal */}
            <ModalDialog
                open={confirmReset}
                onClose={() => setConfirmReset(false)}
                title="Restore Default Permissions?"
                description="Reset this built-in system role back to its recommended factory permission matrix."
                maxWidth="max-w-md"
            >
                <div className="space-y-4">
                    <p className="text-sm text-zinc-600">
                        Restore default permissions for <strong className="font-semibold text-zinc-950">{selectedRole?.name}</strong>? Any custom permission toggles on this role will be overwritten.
                    </p>
                    <div className="flex justify-end gap-2">
                        <button
                            type="button"
                            onClick={() => setConfirmReset(false)}
                            className="min-h-[38px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            onClick={handleResetDefaults}
                            className="min-h-[38px] rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800"
                        >
                            Restore Defaults
                        </button>
                    </div>
                </div>
            </ModalDialog>

            {/* Delete Custom Role Modal */}
            <ModalDialog
                open={confirmDelete}
                onClose={() => setConfirmDelete(false)}
                title="Delete Custom Role?"
                description="Custom roles can only be deleted when no users are assigned to them."
                maxWidth="max-w-md"
            >
                <div className="space-y-4">
                    <p className="text-sm text-zinc-600">
                        Permanently delete custom role <strong className="font-semibold text-zinc-950">{selectedRole?.name}</strong>?
                    </p>
                    {selectedRole?.users_count > 0 && (
                        <div className="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                            {selectedRole.users_count} user(s) still have this role. Reassign them before deleting.
                        </div>
                    )}
                    <div className="flex justify-end gap-2">
                        <button
                            type="button"
                            onClick={() => setConfirmDelete(false)}
                            className="min-h-[38px] rounded-xl border border-zinc-200 bg-white px-4 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            disabled={deletingRole}
                            onClick={handleDeleteRole}
                            className="min-h-[38px] rounded-xl bg-rose-600 px-4 text-xs font-semibold text-white hover:bg-rose-700 disabled:opacity-60"
                        >
                            {deletingRole ? 'Deleting…' : 'Delete Role'}
                        </button>
                    </div>
                </div>
            </ModalDialog>

            <CsvImportModal
                open={showCsvImport}
                onClose={() => setShowCsvImport(false)}
                resource="roles"
            />
        </AppLayout>
    );
}
