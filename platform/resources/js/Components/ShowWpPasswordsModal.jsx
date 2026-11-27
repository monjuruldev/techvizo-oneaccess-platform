import { useEffect, useMemo, useState } from 'react';
import {
    AlertTriangle,
    Check,
    Clock,
    Copy,
    Eye,
    EyeOff,
    KeyRound,
    Lock,
    RefreshCw,
    Search,
    ShieldCheck,
} from 'lucide-react';
import { formatDateTime } from '@/Components/AppLayout';
import ModalDialog from '@/Components/ModalDialog';
import PasswordInput from '@/Components/PasswordInput';

function isPluginVersionAtLeast(current, minimum = '1.2.2') {
    if (!current || typeof current !== 'string') return false;
    const a = current.split('.').map((n) => parseInt(n, 10) || 0);
    const b = minimum.split('.').map((n) => parseInt(n, 10) || 0);
    const len = Math.max(a.length, b.length);
    for (let i = 0; i < len; i++) {
        const av = a[i] || 0;
        const bv = b[i] || 0;
        if (av > bv) return true;
        if (av < bv) return false;
    }
    return true;
}

const REASON_LABELS = {
    ephemeral_session_login: 'Ephemeral Login',
    ephemeral_logout: 'Post-Logout Rotation',
    ephemeral_session_expired: 'Session Expiry Rotation',
    scheduled_rotation: 'Scheduled Rotation',
    manual_rotation: 'Manual Rotation',
};

export default function ShowWpPasswordsModal({ open, onClose, website, wpRoles = {} }) {
    const [currentPassword, setCurrentPassword] = useState('');
    const [syncLive, setSyncLive] = useState(website?.connection_status === 'connected');
    const [loading, setLoading] = useState(false);
    const [rotatingUserId, setRotatingUserId] = useState(null);
    const [error, setError] = useState('');
    const [statusNote, setStatusNote] = useState('');
    const [unlocked, setUnlocked] = useState(false);
    const [credentials, setCredentials] = useState([]);
    const [pluginVersion, setPluginVersion] = useState(website?.plugin_version || '');
    const [visibleIds, setVisibleIds] = useState({});
    const [copiedId, setCopiedId] = useState(null);
    const [search, setSearch] = useState('');
    const [secondsLeft, setSecondsLeft] = useState(90);

    const lockAndWipe = () => {
        setUnlocked(false);
        setCredentials([]);
        setVisibleIds({});
        setCopiedId(null);
        setCurrentPassword('');
        setError('');
        setStatusNote('');
        setSearch('');
        setSecondsLeft(90);
    };

    const handleClose = () => {
        lockAndWipe();
        onClose();
    };

    // Auto-lock and wipe decrypted passwords from memory after 90 seconds
    useEffect(() => {
        if (!open || !unlocked) return undefined;
        const interval = setInterval(() => {
            setSecondsLeft((prev) => {
                if (prev <= 1) {
                    lockAndWipe();
                    return 90;
                }
                return prev - 1;
            });
        }, 1000);
        return () => clearInterval(interval);
    }, [open, unlocked]);

    // Ensure clean state whenever modal closes externally
    useEffect(() => {
        if (!open) {
            lockAndWipe();
        }
    }, [open]);

    const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    const fetchReveal = async (pwd, shouldSyncLive) => {
        setLoading(true);
        setError('');
        setStatusNote('');
        try {
            const res = await fetch(`/websites/${website.id}/wp-passwords/reveal`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    current_password: pwd,
                    sync_live: Boolean(shouldSyncLive),
                }),
            });

            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                const msg =
                    data?.errors?.current_password?.[0] ||
                    data?.message ||
                    `Unable to verify password (HTTP ${res.status}).`;
                setError(msg);
                return false;
            }

            setCredentials(Array.isArray(data.credentials) ? data.credentials : []);
            if (data.plugin_version !== undefined) {
                setPluginVersion(data.plugin_version || '');
            }
            setUnlocked(true);
            setSecondsLeft(90);
            if (shouldSyncLive) {
                setStatusNote('Synced latest rotated credentials from WordPress.');
            }
            return true;
        } catch {
            setError('Network request failed while verifying your password.');
            return false;
        } finally {
            setLoading(false);
        }
    };

    const handleUnlockSubmit = async (e) => {
        e.preventDefault();
        if (!currentPassword.trim()) {
            setError('Please enter your current ShieldPass password.');
            return;
        }
        await fetchReveal(currentPassword, syncLive);
    };

    const handleRotateWpUser = async (wpUserId) => {
        if (!currentPassword) {
            lockAndWipe();
            return;
        }
        setRotatingUserId(wpUserId);
        setError('');
        setStatusNote('');
        try {
            const res = await fetch(`/websites/${website.id}/wp-passwords/rotate`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    current_password: currentPassword,
                    wp_user_id: wpUserId,
                }),
            });

            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                setError(data?.message || `Failed to rotate WordPress password (HTTP ${res.status}).`);
                return;
            }

            if (Array.isArray(data.credentials)) {
                setCredentials(data.credentials);
            }
            if (data.plugin_version !== undefined) {
                setPluginVersion(data.plugin_version || '');
            }
            setVisibleIds((prev) => ({ ...prev, [wpUserId]: true }));
            setSecondsLeft(90);
            setStatusNote(data?.message || 'WordPress password rotated and updated in vault.');
        } catch {
            setError('Network error while contacting WordPress to rotate password.');
        } finally {
            setRotatingUserId(null);
        }
    };

    const toggleVisibility = (wpUserId) => {
        setVisibleIds((prev) => ({ ...prev, [wpUserId]: !prev[wpUserId] }));
    };

    const copyPassword = async (wpUserId, password) => {
        if (!password) return;
        try {
            await navigator.clipboard.writeText(password);
            setCopiedId(wpUserId);
            setTimeout(() => setCopiedId((curr) => (curr === wpUserId ? null : curr)), 2000);
        } catch {
            // Clipboard restricted
        }
    };

    const filteredCredentials = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) return credentials;
        return credentials.filter(
            (row) =>
                String(row.wp_user_login || '').toLowerCase().includes(q) ||
                String(row.wp_user_email || '').toLowerCase().includes(q) ||
                String(row.display_name || '').toLowerCase().includes(q) ||
                String(row.wp_role || '').toLowerCase().includes(q)
        );
    }, [credentials, search]);

    const storedCount = credentials.filter((c) => c.has_password).length;

    return (
        <ModalDialog
            open={open}
            onClose={handleClose}
            title={`WordPress Passwords — ${website.name}`}
            description="Restricted to Server Super Admin, Server Admin, and owning Company Admin. Current password verification required."
            maxWidth={unlocked ? 'max-w-3xl' : 'max-w-md'}
        >
            {!unlocked ? (
                <form onSubmit={handleUnlockSubmit} className="space-y-4">
                    <div className="flex items-start gap-2.5 rounded-xl border border-indigo-200 bg-indigo-50/70 px-3.5 py-3 text-xs text-indigo-950">
                        <ShieldCheck className="mt-0.5 h-4 w-4 shrink-0 text-indigo-600" aria-hidden="true" />
                        <div className="space-y-1">
                            <p className="font-semibold">Encrypted WordPress Password Vault</p>
                            <p className="text-indigo-900/90">
                                Enter <strong>your current ShieldPass password</strong> to reveal the latest ShieldPass-rotated WordPress account passwords for this website. Every access is recorded in the security audit log.
                            </p>
                        </div>
                    </div>

                    {error && (
                        <div role="alert" className="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-medium text-rose-800">
                            {error}
                        </div>
                    )}

                    <div className="space-y-1.5">
                        <label htmlFor="reveal-wp-current-password" className="block text-xs font-semibold text-zinc-800">
                            Your Current ShieldPass Password <span className="text-rose-600">*</span>
                        </label>
                        <PasswordInput
                            id="reveal-wp-current-password"
                            value={currentPassword}
                            onChange={(e) => setCurrentPassword(e.target.value)}
                            autoComplete="current-password"
                            placeholder="Enter your current account password"
                            required
                            autoFocus
                        />
                    </div>

                    {website.connection_status === 'connected' && (
                        <label className="flex items-center gap-2 text-xs text-zinc-600">
                            <input
                                type="checkbox"
                                checked={syncLive}
                                onChange={(e) => setSyncLive(e.target.checked)}
                                className="h-3.5 w-3.5 rounded border-zinc-300"
                            />
                            <span>Sync latest rotated passwords from WordPress before revealing</span>
                        </label>
                    )}

                    <div className="flex justify-end gap-2 border-t border-zinc-100 pt-3">
                        <button
                            type="button"
                            onClick={handleClose}
                            className="min-h-[38px] rounded-xl border border-zinc-200 px-3.5 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={loading}
                            className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800 disabled:opacity-60"
                        >
                            <KeyRound className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>{loading ? 'Verifying…' : 'Verify & Show WP Passwords'}</span>
                        </button>
                    </div>
                </form>
            ) : (
                <div className="space-y-4">
                    {/* Vault Header Controls */}
                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-emerald-200 bg-emerald-50/70 px-3.5 py-2.5 text-xs text-emerald-950">
                        <div className="flex flex-wrap items-center gap-2">
                            <ShieldCheck className="h-4 w-4 shrink-0 text-emerald-600" aria-hidden="true" />
                            <span>
                                <strong>Vault Unlocked</strong> ({storedCount} of {credentials.length} WP account(s) have a rotated password stored)
                            </span>
                        </div>
                        <div className="flex items-center gap-2">
                            <span className="inline-flex items-center gap-1 rounded-full bg-white px-2.5 py-0.5 font-mono text-[11px] font-semibold text-emerald-800 ring-1 ring-emerald-200 tabular-nums">
                                <Clock className="h-3 w-3" aria-hidden="true" />
                                Auto-locks in {secondsLeft}s
                            </span>
                            {website.connection_status === 'connected' && (
                                <button
                                    type="button"
                                    disabled={loading}
                                    onClick={() => fetchReveal(currentPassword, true)}
                                    className="inline-flex min-h-[30px] items-center gap-1 rounded-lg border border-emerald-300 bg-white px-2.5 text-[11px] font-semibold text-emerald-900 hover:bg-emerald-100 disabled:opacity-60"
                                >
                                    <RefreshCw className={`h-3 w-3 ${loading ? 'animate-spin' : ''}`} aria-hidden="true" />
                                    <span>Sync</span>
                                </button>
                            )}
                            <button
                                type="button"
                                onClick={lockAndWipe}
                                className="inline-flex min-h-[30px] items-center gap-1 rounded-lg bg-zinc-900 px-2.5 text-[11px] font-semibold text-white hover:bg-zinc-800"
                            >
                                <Lock className="h-3 w-3" aria-hidden="true" />
                                <span>Lock</span>
                            </button>
                        </div>
                    </div>

                    {error && (
                        <div role="alert" className="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-medium text-rose-800">
                            {error}
                        </div>
                    )}

                    {statusNote && (
                        <div role="status" className="rounded-xl border border-sky-200 bg-sky-50 px-3.5 py-2 text-xs font-medium text-sky-900">
                            {statusNote}
                        </div>
                    )}

                    {website.connection_status === 'connected' && !isPluginVersionAtLeast(pluginVersion, '1.2.2') && (
                        <div role="status" className="flex items-start gap-2.5 rounded-xl border border-amber-300 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-950">
                            <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-amber-600" aria-hidden="true" />
                            <div>
                                <p className="font-semibold">
                                    WordPress Plugin Update Required (Running {pluginVersion ? `v${pluginVersion}` : 'older version'} &rarr; Requires v1.2.2+)
                                </p>
                                <p className="mt-0.5 text-amber-900/90">
                                    To rotate and sync WordPress account passwords into this vault, update <strong>ShieldPass Connect</strong> on WordPress to <strong>v1.2.2+</strong> (in WP Admin &rarr; Plugins click <em>Check for updates / Update</em>, or upload <code>shieldpass-connect.zip</code>), then click <strong>Sync</strong>.
                                </p>
                            </div>
                        </div>
                    )}

                    {/* Live Search */}
                    <div className="relative">
                        <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                        <input
                            type="search"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Filter WordPress accounts by username, email, or role…"
                            aria-label="Filter WordPress accounts"
                            className="min-h-[38px] w-full rounded-xl border border-zinc-200 pr-3 pl-9 text-sm"
                        />
                    </div>

                    {/* WordPress Accounts List */}
                    <div className="max-h-[380px] space-y-2.5 overflow-y-auto pr-1">
                        {filteredCredentials.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-zinc-200 px-4 py-8 text-center text-xs text-zinc-500">
                                {credentials.length === 0
                                    ? 'No WordPress accounts synced yet. Run Sync Now on this website first.'
                                    : 'No WordPress accounts match your filter.'}
                            </div>
                        ) : (
                            filteredCredentials.map((row) => {
                                const isVisible = Boolean(visibleIds[row.wp_user_id]);
                                const isCopied = copiedId === row.wp_user_id;
                                const isRotating = rotatingUserId === row.wp_user_id;
                                const roleLabel = wpRoles[row.wp_role] || row.wp_role || 'User';

                                return (
                                    <div
                                        key={row.wp_user_id}
                                        className="rounded-xl border border-zinc-200/80 bg-white p-3.5 transition hover:border-zinc-300"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    <code className="rounded bg-zinc-100 px-2 py-0.5 font-mono text-xs font-semibold text-zinc-900">
                                                        @{row.wp_user_login}
                                                    </code>
                                                    <span className="rounded-full bg-sky-50 px-2 py-0.5 text-[11px] font-semibold text-sky-700">
                                                        {roleLabel}
                                                    </span>
                                                    {row.is_default && (
                                                        <span className="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700">
                                                            Default SSO
                                                        </span>
                                                    )}
                                                </div>
                                                {row.wp_user_email && (
                                                    <p className="mt-1 truncate text-xs text-zinc-500">{row.wp_user_email}</p>
                                                )}
                                            </div>

                                            {website.connection_status === 'connected' && (
                                                <button
                                                    type="button"
                                                    disabled={isRotating}
                                                    onClick={() => handleRotateWpUser(row.wp_user_id)}
                                                    className="inline-flex min-h-[30px] shrink-0 items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-2.5 text-[11px] font-semibold text-zinc-700 hover:bg-zinc-50 disabled:opacity-60"
                                                >
                                                    <RefreshCw className={`h-3 w-3 ${isRotating ? 'animate-spin' : ''}`} aria-hidden="true" />
                                                    <span>
                                                        {isRotating
                                                            ? 'Rotating…'
                                                            : row.has_password
                                                              ? 'Rotate Now'
                                                              : 'Rotate & Capture Password'}
                                                    </span>
                                                </button>
                                            )}
                                        </div>

                                        <div className="mt-2.5 border-t border-zinc-100 pt-2.5">
                                            {row.has_password && row.current_password ? (
                                                <div className="space-y-1.5">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <div className="min-w-0 flex-1 rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-1.5 font-mono text-xs text-zinc-900 select-all break-all">
                                                            {isVisible ? row.current_password : '••••••••••••••••••••••••'}
                                                        </div>
                                                        <button
                                                            type="button"
                                                            onClick={() => toggleVisibility(row.wp_user_id)}
                                                            aria-label={isVisible ? `Hide password for ${row.wp_user_login}` : `Show password for ${row.wp_user_login}`}
                                                            className="inline-flex min-h-[34px] items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2.5 text-xs font-semibold text-zinc-700 hover:bg-zinc-50"
                                                        >
                                                            {isVisible ? (
                                                                <>
                                                                    <EyeOff className="h-3.5 w-3.5" aria-hidden="true" />
                                                                    <span>Hide</span>
                                                                </>
                                                            ) : (
                                                                <>
                                                                    <Eye className="h-3.5 w-3.5" aria-hidden="true" />
                                                                    <span>Show</span>
                                                                </>
                                                            )}
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() => copyPassword(row.wp_user_id, row.current_password)}
                                                            className={`inline-flex min-h-[34px] items-center gap-1 rounded-lg border px-2.5 text-xs font-semibold transition ${
                                                                isCopied
                                                                    ? 'border-emerald-300 bg-emerald-50 text-emerald-700'
                                                                    : 'border-zinc-200 bg-white text-zinc-700 hover:bg-zinc-50'
                                                            }`}
                                                        >
                                                            {isCopied ? (
                                                                <>
                                                                    <Check className="h-3.5 w-3.5" aria-hidden="true" />
                                                                    <span>Copied</span>
                                                                </>
                                                            ) : (
                                                                <>
                                                                    <Copy className="h-3.5 w-3.5" aria-hidden="true" />
                                                                    <span>Copy</span>
                                                                </>
                                                            )}
                                                        </button>
                                                    </div>
                                                    <div className="flex flex-wrap items-center gap-2 text-[11px] text-zinc-500">
                                                        {row.rotated_at && <span>Last rotated: {formatDateTime(row.rotated_at)}</span>}
                                                        {row.rotation_reason && (
                                                            <span className="rounded bg-zinc-100 px-1.5 py-0.5 font-medium text-zinc-600">
                                                                {REASON_LABELS[row.rotation_reason] || row.rotation_reason}
                                                            </span>
                                                        )}
                                                    </div>
                                                </div>
                                            ) : (
                                                <p className="text-xs text-zinc-500">
                                                    Not yet rotated by ShieldPass — WordPress stores legacy passwords as one-way hashes. Click <strong>Rotate &amp; Capture Password</strong> above (or enable automatic password rotation) to store &amp; reveal the current password here.
                                                </p>
                                            )}
                                        </div>
                                    </div>
                                );
                            })
                        )}
                    </div>

                    <div className="flex justify-end border-t border-zinc-100 pt-3">
                        <button
                            type="button"
                            onClick={handleClose}
                            className="min-h-[38px] rounded-xl bg-zinc-950 px-4 text-xs font-semibold text-white hover:bg-zinc-800"
                        >
                            Close &amp; Lock Vault
                        </button>
                    </div>
                </div>
            )}
        </ModalDialog>
    );
}
