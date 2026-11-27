import { useId } from 'react';

/**
 * Production ShieldPass interlocking S-Shield vector icon.
 * Uses React useId() so multiple marks on the same page never clash gradient IDs.
 */
export function BrandMark({ className = 'h-9 w-9', variant = 'badge' }) {
    const rawId = useId();
    const gradId = `sp-grad-${rawId.replace(/[^a-zA-Z0-9_-]/g, '')}`;

    if (variant === 'plain-light') {
        return (
            <svg viewBox="0 0 48 48" fill="none" className={className} aria-hidden="true">
                <defs>
                    <linearGradient id={gradId} x1="8" y1="44" x2="40" y2="20" gradientUnits="userSpaceOnUse">
                        <stop offset="0%" stopColor="#10B981" />
                        <stop offset="100%" stopColor="#06B6D4" />
                    </linearGradient>
                </defs>
                <path
                    d="M38.5 18.8V12.2L24 5.8L9.5 12.2V22.4C9.5 25.2 11 27.6 13.4 29.1L23.5 35.2V38.4L29.4 33.2L23.5 28.4V31.2L15.5 26.3C14.4 25.6 13.8 24.5 13.8 23.2V15.1L24 10.6L34.2 15.1V18.8H38.5Z"
                    fill="#0F172A"
                />
                <path
                    d="M9.5 29.6C10.8 37.4 16.6 43.4 24 46.6C31.9 43.2 38.5 36.4 38.5 27.4C38.5 24.8 37.1 22.4 34.8 21L24.6 14.8V11.8L18.8 16.9L24.6 21.6V18.9L32.4 23.6C33.5 24.3 34.2 25.4 34.2 26.8C34.2 33.6 29.5 39.1 24 41.8C18.9 39.4 14.9 34.9 13.8 29.6H9.5Z"
                    fill={`url(#${gradId})`}
                />
            </svg>
        );
    }

    if (variant === 'plain-dark') {
        return (
            <svg viewBox="0 0 48 48" fill="none" className={className} aria-hidden="true">
                <defs>
                    <linearGradient id={gradId} x1="8" y1="44" x2="40" y2="20" gradientUnits="userSpaceOnUse">
                        <stop offset="0%" stopColor="#10B981" />
                        <stop offset="100%" stopColor="#06B6D4" />
                    </linearGradient>
                </defs>
                <path
                    d="M38.5 18.8V12.2L24 5.8L9.5 12.2V22.4C9.5 25.2 11 27.6 13.4 29.1L23.5 35.2V38.4L29.4 33.2L23.5 28.4V31.2L15.5 26.3C14.4 25.6 13.8 24.5 13.8 23.2V15.1L24 10.6L34.2 15.1V18.8H38.5Z"
                    fill="#FFFFFF"
                />
                <path
                    d="M9.5 29.6C10.8 37.4 16.6 43.4 24 46.6C31.9 43.2 38.5 36.4 38.5 27.4C38.5 24.8 37.1 22.4 34.8 21L24.6 14.8V11.8L18.8 16.9L24.6 21.6V18.9L32.4 23.6C33.5 24.3 34.2 25.4 34.2 26.8C34.2 33.6 29.5 39.1 24 41.8C18.9 39.4 14.9 34.9 13.8 29.6H9.5Z"
                    fill={`url(#${gradId})`}
                />
            </svg>
        );
    }

    return (
        <svg viewBox="0 0 64 64" fill="none" className={className} aria-hidden="true">
            <defs>
                <linearGradient id={gradId} x1="16" y1="48" x2="48" y2="24" gradientUnits="userSpaceOnUse">
                    <stop offset="0%" stopColor="#10B981" />
                    <stop offset="100%" stopColor="#06B6D4" />
                </linearGradient>
            </defs>
            <rect width="64" height="64" rx="16" fill="#0F172A" />
            <path
                d="M46.5 24.8V18.2L32 11.8L17.5 18.2V28.4C17.5 31.2 19 33.6 21.4 35.1L31.5 41.2V44.4L37.4 39.2L31.5 34.4V37.2L23.5 32.3C22.4 31.6 21.8 30.5 21.8 29.2V21.1L32 16.6L42.2 21.1V24.8H46.5Z"
                fill="#FFFFFF"
            />
            <path
                d="M17.5 35.6C18.8 43.4 24.6 49.4 32 52.6C39.9 49.2 46.5 42.4 46.5 33.4C46.5 30.8 45.1 28.4 42.8 27L32.6 20.8V17.8L26.8 22.9L32.6 27.6V24.9L40.4 29.6C41.5 30.3 42.2 31.4 42.2 32.8C42.2 39.6 37.5 45.1 32 47.8C26.9 45.4 22.9 40.9 21.8 35.6H17.5Z"
                fill={`url(#${gradId})`}
            />
        </svg>
    );
}

export default function BrandLogo({
    name = 'ShieldPass',
    subtitle = 'Access & SSO Control',
    iconClassName = 'h-9 w-9',
    dark = false,
}) {
    return (
        <div className="flex min-w-0 items-center gap-3">
            <BrandMark className={`${iconClassName} shrink-0 shadow-2xs`} variant="badge" />
            <div className="min-w-0 leading-tight">
                <p className={`truncate text-sm font-bold tracking-tight ${dark ? 'text-white' : 'text-zinc-950'}`}>
                    {name}
                </p>
                {subtitle && (
                    <p className={`truncate text-[11px] ${dark ? 'text-slate-400' : 'text-zinc-400'}`}>
                        {subtitle}
                    </p>
                )}
            </div>
        </div>
    );
}
