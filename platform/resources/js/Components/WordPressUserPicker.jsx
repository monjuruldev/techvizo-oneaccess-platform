import { useMemo, useState } from 'react';
import { Check, Search, Shield, Sparkles, UserCheck, UserPlus } from 'lucide-react';

export default function WordPressUserPicker({
    users = [],
    defaultUserId = null,
    selectedUserId = '',
    selectedRole = 'administrator',
    wpRoles = {},
    onSelectUser,
    onSelectRoleFallback,
    allowCreateRole = false,
    autoCreateWpUser = false,
    onToggleAutoCreate = null,
    label = 'WordPress Account & Role',
    emptyHint = 'Run Health Check or verify website connection to sync existing WordPress users.',
    idPrefix = 'wp-picker',
}) {
    const [search, setSearch] = useState('');

    const normalizedUsers = useMemo(
        () => (Array.isArray(users) ? users : []),
        [users]
    );

    const roleCounts = useMemo(() => {
        const counts = {};
        normalizedUsers.forEach((u) => {
            const r = String(u.wp_role || '').toLowerCase();
            if (r) counts[r] = (counts[r] || 0) + 1;
        });
        return counts;
    }, [normalizedUsers]);

    const filteredUsers = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) return normalizedUsers;
        return normalizedUsers.filter((u) =>
            String(u.user_login || '').toLowerCase().includes(q) ||
            String(u.display_name || '').toLowerCase().includes(q) ||
            String(u.user_email || '').toLowerCase().includes(q) ||
            String(u.wp_role || '').toLowerCase().includes(q) ||
            String(u.role_label || '').toLowerCase().includes(q)
        );
    }, [normalizedUsers, search]);

    const selectedNumericId = selectedUserId ? Number(selectedUserId) : null;
    const hasSyncedUsers = normalizedUsers.length > 0;
    const isCreateMode = Boolean(allowCreateRole && autoCreateWpUser);

    const switchToExistingMode = () => {
        if (onToggleAutoCreate) {
            onToggleAutoCreate(false);
        }
    };

    const switchToCreateRoleMode = () => {
        if (onToggleAutoCreate) {
            onToggleAutoCreate(true);
        } else if (onSelectRoleFallback) {
            onSelectRoleFallback(selectedRole || 'editor');
        }
    };

    return (
        <div className="space-y-2.5">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <span className="text-sm font-semibold text-zinc-900">{label}</span>
                {hasSyncedUsers && (
                    <span className="text-[11px] font-medium text-zinc-500">
                        {normalizedUsers.length} WordPress user{normalizedUsers.length === 1 ? '' : 's'} synced
                    </span>
                )}
            </div>

            {/* Mode Switcher: Map Existing WP User vs Create New WP Role Account */}
            {allowCreateRole && onToggleAutoCreate && (
                <div className="grid grid-cols-2 gap-1.5 rounded-xl border border-zinc-200 bg-zinc-100/70 p-1">
                    <button
                        type="button"
                        onClick={switchToExistingMode}
                        className={`inline-flex min-h-[34px] items-center justify-center gap-1.5 rounded-lg px-2.5 text-xs font-semibold transition ${
                            !isCreateMode
                                ? 'bg-white text-zinc-950 shadow-2xs'
                                : 'text-zinc-600 hover:text-zinc-950'
                        }`}
                    >
                        <UserCheck className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Existing WP User</span>
                    </button>
                    <button
                        type="button"
                        onClick={switchToCreateRoleMode}
                        className={`inline-flex min-h-[34px] items-center justify-center gap-1.5 rounded-lg px-2.5 text-xs font-semibold transition ${
                            isCreateMode
                                ? 'bg-zinc-950 text-white shadow-2xs'
                                : 'text-zinc-600 hover:text-zinc-950'
                        }`}
                    >
                        <UserPlus className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Create Role Account</span>
                    </button>
                </div>
            )}

            {/* MODE B: CREATE / PROVISION WORDPRESS ROLE ACCOUNT */}
            {isCreateMode ? (
                <div className="space-y-3 rounded-xl border border-emerald-200 bg-emerald-50/40 p-3.5">
                    <div className="flex items-start gap-2.5">
                        <span className="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-emerald-600 text-white">
                            <Sparkles className="h-3.5 w-3.5" aria-hidden="true" />
                        </span>
                        <div className="text-xs leading-relaxed text-emerald-950">
                            <p className="font-semibold">Create / Provision WordPress Role Account</p>
                            <p className="text-[11px] text-emerald-800/90">
                                Choose any WordPress role below (even if this website currently only has an Administrator). ShieldPass creates a dedicated SSO-only managed WordPress user with that role and automatically locks it when access is revoked.
                            </p>
                        </div>
                    </div>

                    <div className="grid gap-2 sm:grid-cols-2">
                        {Object.entries(wpRoles).map(([roleKey, roleLabel]) => {
                            const active = selectedRole === roleKey;
                            const count = roleCounts[roleKey] || 0;
                            return (
                                <button
                                    key={roleKey}
                                    type="button"
                                    onClick={() => {
                                        if (onSelectRoleFallback) {
                                            onSelectRoleFallback(roleKey);
                                        }
                                    }}
                                    className={`flex items-center justify-between gap-2 rounded-xl border px-3 py-2.5 text-left transition ${
                                        active
                                            ? 'border-zinc-950 bg-white ring-1 ring-zinc-950'
                                            : 'border-zinc-200 bg-white/80 hover:border-zinc-300 hover:bg-white'
                                    }`}
                                >
                                    <div className="min-w-0">
                                        <p className="truncate text-xs font-semibold text-zinc-950">{roleLabel}</p>
                                        <p className="mt-0.5 text-[10px]">
                                            {count > 0 ? (
                                                <span className="text-zinc-500">{count} existing on site • new managed user</span>
                                            ) : (
                                                <span className="font-semibold text-emerald-700">Not on site — will auto-create</span>
                                            )}
                                        </p>
                                    </div>
                                    <span
                                        className={`flex h-5 w-5 shrink-0 items-center justify-center rounded-full border ${
                                            active
                                                ? 'border-zinc-950 bg-zinc-950 text-white'
                                                : 'border-zinc-300 bg-white'
                                        }`}
                                    >
                                        {active && <Check className="h-3 w-3" aria-hidden="true" />}
                                    </span>
                                </button>
                            );
                        })}
                    </div>
                </div>
            ) : hasSyncedUsers ? (
                /* MODE A: PICK EXISTING SYNCED WORDPRESS USER */
                <div className="overflow-hidden rounded-xl border border-zinc-200 bg-white">
                    <div className="relative border-b border-zinc-100 bg-zinc-50/60 p-2">
                        <Search className="pointer-events-none absolute top-1/2 left-4.5 h-3.5 w-3.5 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                        <input
                            id={`${idPrefix}-search`}
                            type="search"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Search WordPress users by username, name, email, or role…"
                            className="min-h-[36px] w-full rounded-lg border border-zinc-200 bg-white pr-3 pl-8 text-xs text-zinc-900 placeholder:text-zinc-400 focus:border-zinc-900 focus:outline-hidden"
                        />
                    </div>

                    <div className="max-h-52 divide-y divide-zinc-100 overflow-y-auto">
                        {filteredUsers.map((wpUser) => {
                            const isSelected = selectedNumericId === Number(wpUser.id);
                            const isDefault = defaultUserId && Number(defaultUserId) === Number(wpUser.id);
                            const roleLabel = wpUser.role_label || wpRoles[wpUser.wp_role] || wpUser.wp_role;

                            return (
                                <button
                                    key={wpUser.id}
                                    type="button"
                                    onClick={() => onSelectUser(wpUser)}
                                    className={`flex w-full items-center justify-between gap-3 px-3.5 py-2.5 text-left transition ${
                                        isSelected ? 'bg-zinc-950/[0.04]' : 'hover:bg-zinc-50'
                                    }`}
                                >
                                    <div className="min-w-0 flex-1">
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            <span className="truncate text-xs font-semibold text-zinc-950">
                                                {wpUser.display_name || wpUser.user_login}
                                            </span>
                                            <span className="rounded bg-zinc-100 px-1.5 py-0.5 font-mono text-[10px] font-medium text-zinc-700">
                                                @{wpUser.user_login}
                                            </span>
                                            {isDefault && (
                                                <span className="inline-flex items-center gap-0.5 rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700 ring-1 ring-emerald-200">
                                                    <UserCheck className="h-2.5 w-2.5" aria-hidden="true" />
                                                    Default User
                                                </span>
                                            )}
                                            {wpUser.is_shieldpass_managed && (
                                                <span className="rounded-full bg-sky-50 px-2 py-0.5 text-[10px] font-semibold text-sky-700">
                                                    ShieldPass Managed
                                                </span>
                                            )}
                                        </div>
                                        <p className="mt-0.5 truncate text-[11px] text-zinc-500">
                                            {wpUser.user_email || 'No email'}
                                        </p>
                                    </div>

                                    <div className="flex shrink-0 items-center gap-2">
                                        <span className="inline-flex items-center gap-1 rounded-md border border-zinc-200 bg-white px-2 py-0.5 text-[11px] font-medium text-zinc-700">
                                            <Shield className="h-3 w-3 text-zinc-400" aria-hidden="true" />
                                            {roleLabel}
                                        </span>
                                        <span
                                            className={`flex h-5 w-5 items-center justify-center rounded-full border ${
                                                isSelected
                                                    ? 'border-zinc-950 bg-zinc-950 text-white'
                                                    : 'border-zinc-300 bg-white'
                                            }`}
                                        >
                                            {isSelected && <Check className="h-3 w-3" aria-hidden="true" />}
                                        </span>
                                    </div>
                                </button>
                            );
                        })}

                        {filteredUsers.length === 0 && (
                            <p className="px-3.5 py-6 text-center text-xs text-zinc-500">
                                No WordPress users match &ldquo;{search}&rdquo;.
                            </p>
                        )}
                    </div>

                    {(onSelectRoleFallback || (allowCreateRole && onToggleAutoCreate)) && (
                        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-zinc-100 bg-zinc-50/70 px-3 py-2 text-[11px] text-zinc-600">
                            <span>
                                {selectedNumericId
                                    ? 'Logs directly into the selected existing WordPress account.'
                                    : 'No specific WP user chosen — will match existing user by role.'}
                            </span>
                            <div className="flex items-center gap-3">
                                {selectedNumericId && onSelectRoleFallback && (
                                    <button
                                        type="button"
                                        onClick={() => onSelectUser(null)}
                                        className="font-semibold text-zinc-700 underline underline-offset-2 hover:text-zinc-950"
                                    >
                                        Match by role
                                    </button>
                                )}
                                {allowCreateRole && onToggleAutoCreate && (
                                    <button
                                        type="button"
                                        onClick={switchToCreateRoleMode}
                                        className="inline-flex items-center gap-1 font-semibold text-emerald-700 hover:text-emerald-900"
                                    >
                                        <UserPlus className="h-3 w-3" aria-hidden="true" />
                                        <span>Missing role? Create it</span>
                                    </button>
                                )}
                            </div>
                        </div>
                    )}
                </div>
            ) : (
                <div className="rounded-xl border border-zinc-200 bg-zinc-50/60 p-3 space-y-2.5">
                    <p className="text-xs text-zinc-600">{emptyHint}</p>
                    {onSelectRoleFallback && (
                        <div>
                            <label htmlFor={`${idPrefix}-fallback-role`} className="mb-1 block text-xs font-medium text-zinc-700">
                                WordPress Role Fallback
                            </label>
                            <select
                                id={`${idPrefix}-fallback-role`}
                                value={selectedRole}
                                onChange={(e) => onSelectRoleFallback(e.target.value)}
                                className="min-h-[38px] w-full rounded-lg border border-zinc-300 bg-white px-3 text-sm"
                            >
                                {Object.entries(wpRoles).map(([val, text]) => (
                                    <option key={val} value={val}>{text}</option>
                                ))}
                            </select>
                        </div>
                    )}
                </div>
            )}

            {!isCreateMode && hasSyncedUsers && !selectedNumericId && onSelectRoleFallback && (
                <div className="space-y-1">
                    <label htmlFor={`${idPrefix}-role-select`} className="block text-xs font-medium text-zinc-700">
                        Role Filter (Match existing user with role)
                    </label>
                    <select
                        id={`${idPrefix}-role-select`}
                        value={selectedRole}
                        onChange={(e) => onSelectRoleFallback(e.target.value)}
                        className="min-h-[38px] w-full rounded-lg border border-zinc-300 bg-white px-3 text-sm"
                    >
                        {Object.entries(wpRoles).map(([val, text]) => (
                            <option key={val} value={val}>{text}</option>
                        ))}
                    </select>
                </div>
            )}
        </div>
    );
}
