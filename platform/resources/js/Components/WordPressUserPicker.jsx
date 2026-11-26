import { useMemo, useState } from 'react';
import { Check, Search, Shield, UserCheck } from 'lucide-react';

export default function WordPressUserPicker({
    users = [],
    defaultUserId = null,
    selectedUserId = '',
    selectedRole = 'administrator',
    wpRoles = {},
    onSelectUser,
    onSelectRoleFallback,
    label = 'WordPress Account & Role',
    emptyHint = 'Run Health Check or verify website connection to sync existing WordPress users.',
    idPrefix = 'wp-picker',
}) {
    const [search, setSearch] = useState('');

    const normalizedUsers = useMemo(
        () => (Array.isArray(users) ? users : []),
        [users]
    );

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

            {hasSyncedUsers ? (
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

                    {onSelectRoleFallback && (
                        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-zinc-100 bg-zinc-50/70 px-3 py-2 text-[11px] text-zinc-600">
                            <span>
                                {selectedNumericId
                                    ? 'Logs directly into the selected existing WordPress account.'
                                    : 'No specific WP user chosen — will match existing user by role.'}
                            </span>
                            {selectedNumericId && (
                                <button
                                    type="button"
                                    onClick={() => onSelectUser(null)}
                                    className="font-semibold text-zinc-700 underline underline-offset-2 hover:text-zinc-950"
                                >
                                    Match by role instead
                                </button>
                            )}
                        </div>
                    )}
                </div>
            ) : (
                <div className="rounded-xl border border-zinc-200 bg-zinc-50/60 p-3 space-y-2">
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

            {hasSyncedUsers && !selectedNumericId && onSelectRoleFallback && (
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
