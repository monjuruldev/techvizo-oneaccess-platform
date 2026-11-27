import { useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { ArrowUpRight, Globe, KeyRound, LogIn, Server, Settings2, ShieldCheck } from 'lucide-react';
import ActionIconButton from '@/Components/ActionIconButton';
import ModalDialog from '@/Components/ModalDialog';
import { getPlatformMeta } from '@/Components/PlatformBadge';

function CpanelMark({ className = 'h-5 w-5' }) {
    return (
        <svg viewBox="0 0 24 24" fill="none" className={className} aria-hidden="true">
            <text
                x="12"
                y="16"
                textAnchor="middle"
                fill="currentColor"
                fontSize="12.5"
                fontWeight="800"
                fontFamily="system-ui, -apple-system, sans-serif"
                letterSpacing="-0.5"
            >
                cP
            </text>
        </svg>
    );
}

const CPANEL_MODE_LABELS = {
    whm_token: 'WHM 1-Click SSO',
    credentials: 'Auto-Login',
    url_only: 'Portal Link',
};

const ENV_BADGE_STYLES = {
    production: 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200',
    staging: 'bg-amber-50 text-amber-800 ring-1 ring-amber-200',
    development: 'bg-sky-50 text-sky-800 ring-1 ring-sky-200',
};

/**
 * Login launcher trigger that opens an accessible modal popup displaying all available
 * login options for a website (WordPress Admin SSO, cPanel Hosting Login, etc.) with icons.
 */
export default function OneClickLoginButton({
    websiteId,
    websiteName,
    websiteUrl = '',
    platformType = 'wordpress',
    environment = '',
    wpRole = null,
    disabled = false,
    canWpLogin = undefined,
    canCpanelLogin = false,
    cpanelAuthType = 'credentials',
    cpanelHostLabel = '',
    canManage = false,
    onConfigureCpanel = null,
    compact = false,
    iconOnly = false,
}) {
    const [open, setOpen] = useState(false);
    const { csrf_token: sharedCsrfToken } = usePage().props;

    const wpAvailable = canWpLogin !== undefined ? Boolean(canWpLogin) : !disabled;
    const cpanelAvailable = Boolean(canCpanelLogin);
    const hasAnyLogin = wpAvailable || cpanelAvailable;
    const availableCount = (wpAvailable ? 1 : 0) + (cpanelAvailable ? 1 : 0);

    // Always prefer the live Inertia-shared CSRF token (stays fresh after SPA login/session regeneration)
    const csrfToken =
        sharedCsrfToken ||
        (typeof document !== 'undefined'
            ? document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
            : '');

    // Delay modal unmount so the browser finishes dispatching the native POST form into _blank first
    const closeAfterSubmit = () => {
        if (typeof window !== 'undefined') {
            window.setTimeout(() => setOpen(false), 250);
        }
    };

    const platformMeta = getPlatformMeta(platformType);
    const PlatformMark = platformMeta.Mark;

    const tooltipLabel = !hasAnyLogin
        ? `No active login method available (connect ${platformMeta.shortLabel} or configure cPanel)`
        : wpAvailable && cpanelAvailable
          ? `Login Options (${platformMeta.shortLabel} & cPanel) — ${websiteName}`
          : cpanelAvailable
            ? `Login Options (cPanel) — ${websiteName}`
            : `Login Options (${platformMeta.shortLabel}) — ${websiteName}`;

    const cpanelModeLabel = CPANEL_MODE_LABELS[cpanelAuthType] || 'Auto-Login';
    const wpLabel = platformMeta.adminLabel;

    return (
        <>
            {iconOnly ? (
                <div className="relative inline-flex">
                    <ActionIconButton
                        icon={LogIn}
                        label={tooltipLabel}
                        type="button"
                        onClick={() => setOpen(true)}
                        variant="primary"
                        disabled={!hasAnyLogin}
                    />
                    {cpanelAvailable && (
                        <span
                            title="cPanel Login Available"
                            aria-hidden="true"
                            className="pointer-events-none absolute -top-0.5 -right-0.5 h-2.5 w-2.5 rounded-full border-2 border-white bg-[#ff6c2c]"
                        />
                    )}
                </div>
            ) : (
                <button
                    type="button"
                    disabled={!hasAnyLogin}
                    onClick={() => setOpen(true)}
                    title={tooltipLabel}
                    className={`inline-flex items-center justify-center gap-1.5 rounded-xl font-semibold transition ${
                        compact ? 'min-h-[36px] px-3 text-xs' : 'min-h-[38px] px-3.5 text-xs'
                    } ${
                        !hasAnyLogin
                            ? 'cursor-not-allowed bg-slate-200 text-slate-500'
                            : 'bg-sky-600 text-white shadow-xs hover:bg-sky-700 active:bg-sky-800'
                    }`}
                >
                    <LogIn className="h-3.5 w-3.5" aria-hidden="true" />
                    <span>{availableCount > 1 ? 'Login Options' : 'Login'}</span>
                    {availableCount > 1 && (
                        <span className="rounded-full bg-white/20 px-1.5 py-0.5 text-[10px] font-bold tabular-nums">
                            {availableCount}
                        </span>
                    )}
                </button>
            )}

            {open && (
                <ModalDialog
                    open={open}
                    onClose={() => setOpen(false)}
                    title={`Login to ${websiteName}`}
                    description={websiteUrl || 'Choose a login portal below. Sessions open securely in a new tab.'}
                    maxWidth="max-w-md"
                >
                    <div className="space-y-3">
                        {environment && (
                            <div className="flex items-center justify-between rounded-xl border border-zinc-200/80 bg-zinc-50/70 px-3.5 py-2 text-xs">
                                <span className="font-medium text-zinc-500">Target Environment</span>
                                <span
                                    className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wide ${
                                        ENV_BADGE_STYLES[environment] || 'bg-zinc-100 text-zinc-700'
                                    }`}
                                >
                                    {environment}
                                </span>
                            </div>
                        )}
                        {/* 1. Primary Platform Admin / SSO Login Button */}
                        {wpAvailable ? (
                            <form
                                method="POST"
                                action={`/websites/${websiteId}/login`}
                                target="_blank"
                                onSubmit={closeAfterSubmit}
                            >
                                <input type="hidden" name="_token" value={csrfToken} />
                                <button
                                    type="submit"
                                    autoFocus
                                    className={`group flex w-full items-center gap-3.5 rounded-2xl border p-3.5 text-left transition hover:shadow-xs focus-visible:outline-2 focus-visible:outline-offset-2 ${platformMeta.cardBorderClass} ${platformMeta.focusClass}`}
                                >
                                    <span className={`flex h-11 w-11 shrink-0 items-center justify-center rounded-xl shadow-xs transition ${platformMeta.iconBgClass}`}>
                                        <PlatformMark className="h-6 w-6" />
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="flex flex-wrap items-center gap-1.5">
                                            <span className="text-sm font-semibold text-zinc-950">{wpLabel}</span>
                                            {wpRole && (
                                                <span className={`rounded-full px-2 py-0.5 font-mono text-[10px] font-semibold ${platformMeta.roleBadgeClass}`}>
                                                    {wpRole}
                                                </span>
                                            )}
                                        </span>
                                        <span className="mt-0.5 block text-xs text-zinc-600">
                                            {platformMeta.ssoSubtitle}
                                        </span>
                                    </span>
                                    <ArrowUpRight
                                        className={`h-4.5 w-4.5 shrink-0 transition group-hover:translate-x-0.5 group-hover:-translate-y-0.5 ${platformMeta.arrowClass}`}
                                        aria-hidden="true"
                                    />
                                </button>
                            </form>
                        ) : (
                            <div className="flex items-center gap-3.5 rounded-2xl border border-zinc-200/80 bg-zinc-50/70 p-3.5 opacity-75">
                                <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-zinc-200 text-zinc-500">
                                    <PlatformMark className="h-6 w-6" />
                                </span>
                                <div className="min-w-0 flex-1">
                                    <p className="text-sm font-semibold text-zinc-700">{wpLabel}</p>
                                    <p className="mt-0.5 text-xs text-zinc-500">
                                        Unavailable — {platformMeta.shortLabel} connection is not active or access role is not assigned.
                                    </p>
                                </div>
                            </div>
                        )}

                        {/* 2. cPanel Hosting Login Button */}
                        {cpanelAvailable && (
                            <form
                                method="POST"
                                action={`/websites/${websiteId}/cpanel-login`}
                                target="_blank"
                                onSubmit={closeAfterSubmit}
                            >
                                <input type="hidden" name="_token" value={csrfToken} />
                                <button
                                    type="submit"
                                    autoFocus={!wpAvailable}
                                    className="group flex w-full items-center gap-3.5 rounded-2xl border border-orange-200 bg-orange-50/60 p-3.5 text-left transition hover:border-[#ff6c2c] hover:bg-orange-50 hover:shadow-xs focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#ff6c2c]"
                                >
                                    <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-[#ff6c2c] text-white shadow-xs transition group-hover:bg-[#ea580c]">
                                        <CpanelMark className="h-6 w-6" />
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="flex flex-wrap items-center gap-1.5">
                                            <span className="text-sm font-semibold text-zinc-950">cPanel Hosting</span>
                                            <span className="inline-flex items-center gap-1 rounded-full bg-orange-100 px-2 py-0.5 text-[10px] font-semibold text-orange-900">
                                                {cpanelAuthType === 'whm_token' ? (
                                                    <ShieldCheck className="h-2.5 w-2.5" aria-hidden="true" />
                                                ) : (
                                                    <KeyRound className="h-2.5 w-2.5" aria-hidden="true" />
                                                )}
                                                <span>{cpanelModeLabel}</span>
                                            </span>
                                        </span>
                                        <span className="mt-0.5 block truncate font-mono text-[11px] text-zinc-600">
                                            {cpanelHostLabel || 'Open hosting control panel in new tab'}
                                        </span>
                                    </span>
                                    <ArrowUpRight
                                        className="h-4.5 w-4.5 shrink-0 text-[#ff6c2c] transition group-hover:translate-x-0.5 group-hover:-translate-y-0.5"
                                        aria-hidden="true"
                                    />
                                </button>
                            </form>
                        )}

                        {/* Quick Actions Footer */}
                        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-zinc-100 pt-3">
                            {websiteUrl ? (
                                <a
                                    href={websiteUrl}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    onClick={() => setOpen(false)}
                                    className="inline-flex items-center gap-1.5 text-xs font-semibold text-zinc-600 hover:text-zinc-950"
                                >
                                    <Globe className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>Open Live Website</span>
                                    <ArrowUpRight className="h-3 w-3" aria-hidden="true" />
                                </a>
                            ) : (
                                <span />
                            )}

                            {!cpanelAvailable && canManage && (
                                onConfigureCpanel ? (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setOpen(false);
                                            onConfigureCpanel();
                                        }}
                                        className="inline-flex items-center gap-1.5 rounded-lg border border-dashed border-orange-300 bg-orange-50/50 px-2.5 py-1 text-[11px] font-semibold text-orange-800 hover:bg-orange-50"
                                    >
                                        <Server className="h-3 w-3" aria-hidden="true" />
                                        <span>Add cPanel Login</span>
                                    </button>
                                ) : (
                                    <Link
                                        href={`/websites/${websiteId}`}
                                        onClick={() => setOpen(false)}
                                        className="inline-flex items-center gap-1.5 rounded-lg border border-dashed border-orange-300 bg-orange-50/50 px-2.5 py-1 text-[11px] font-semibold text-orange-800 hover:bg-orange-50"
                                    >
                                        <Settings2 className="h-3 w-3" aria-hidden="true" />
                                        <span>Configure cPanel</span>
                                    </Link>
                                )
                            )}
                        </div>
                    </div>
                </ModalDialog>
            )}
        </>
    );
}
