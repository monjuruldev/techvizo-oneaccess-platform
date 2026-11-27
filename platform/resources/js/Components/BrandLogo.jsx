/**
 * Production ShieldPass icon & full horizontal logo image components.
 * Uses crisp SVG/PNG brand assets from /brand/ and gracefully supports white-label platform_name overrides.
 */
export function BrandMark({ className = 'h-9 w-9', variant = 'badge', alt = 'ShieldPass' }) {
    if (variant === 'outline-light' || variant === 'outline-dark') {
        const strokeColor = variant === 'outline-dark' ? '#FFFFFF' : '#09090B';
        const boltColor = variant === 'outline-dark' ? '#0EA5E9' : '#0284C7';

        return (
            <svg viewBox="0 0 44 48" fill="none" className={className} aria-hidden="true">
                <path
                    d="M22 2.8L38.2 8.8V21.6C38.2 32.1 31.2 39.1 22 42.6C12.8 39.1 5.8 32.1 5.8 21.6V8.8L22 2.8Z"
                    stroke={strokeColor}
                    strokeWidth="4"
                    strokeLinejoin="round"
                />
                <path
                    d="M24.2 8.6L14.6 24H20.2L17.2 33.2H26.4L24 25L28.8 19H22.6L24.2 8.6Z"
                    fill={boltColor}
                />
            </svg>
        );
    }

    return (
        <img
            src="/brand/shieldpass-icon.svg"
            alt={alt}
            decoding="async"
            className={`${className} shrink-0 rounded-xl object-contain select-none`}
        />
    );
}

const SIZE_CLASSES = {
    xs: 'h-6',
    sm: 'h-7',
    md: 'h-8',
    lg: 'h-10',
    xl: 'h-11',
};

const ICON_SIZE_CLASSES = {
    xs: 'h-6 w-6',
    sm: 'h-7 w-7',
    md: 'h-8 w-8',
    lg: 'h-10 w-10',
    xl: 'h-11 w-11',
};

const DEFAULT_BRAND_NAMES = new Set(['', 'shieldpass', 'oneaccess', 'techvizo/rmb oneaccess']);

export default function BrandLogo({
    name = 'ShieldPass',
    subtitle = null,
    size = 'md',
    dark = false,
    className = '',
}) {
    const cleanName = (name || 'ShieldPass').trim();
    const isDefaultBrand = DEFAULT_BRAND_NAMES.has(cleanName.toLowerCase());
    const heightClass = SIZE_CLASSES[size] || SIZE_CLASSES.md;
    const iconSizeClass = ICON_SIZE_CLASSES[size] || ICON_SIZE_CLASSES.md;

    if (isDefaultBrand) {
        return (
            <div className={`inline-flex min-w-0 flex-col justify-center ${className}`}>
                <img
                    src={dark ? '/brand/shieldpass-logo-dark.svg' : '/brand/shieldpass-logo-light.svg'}
                    alt="ShieldPass"
                    decoding="async"
                    className={`${heightClass} w-auto max-w-full object-contain object-left select-none`}
                />
                {subtitle && (
                    <p
                        className={`mt-1 truncate text-[11px] font-medium leading-tight ${
                            dark ? 'text-zinc-400' : 'text-zinc-500'
                        }`}
                    >
                        {subtitle}
                    </p>
                )}
            </div>
        );
    }

    return (
        <div className={`flex min-w-0 items-center gap-2.5 ${className}`}>
            <BrandMark className={`${iconSizeClass} shadow-2xs`} alt={cleanName} />
            <div className="min-w-0 leading-tight">
                <p
                    className={`truncate font-extrabold tracking-tight ${
                        size === 'lg' || size === 'xl' ? 'text-lg' : 'text-sm'
                    } ${dark ? 'text-white' : 'text-zinc-950'}`}
                >
                    {cleanName}
                </p>
                {subtitle && (
                    <p className={`truncate text-[11px] font-medium ${dark ? 'text-zinc-400' : 'text-zinc-500'}`}>
                        {subtitle}
                    </p>
                )}
            </div>
        </div>
    );
}
