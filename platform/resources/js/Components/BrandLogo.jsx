import { usePage } from '@inertiajs/react';

/**
 * Dynamic White-Label Platform & Organisation Logo and Icon Components.
 * Reads live `branding` and `appName` props from Inertia shared state (or optional explicit overrides),
 * supporting custom uploaded Light Logo, Dark Logo, Square Icon/Favicon, Platform Name, and Tagline.
 */
export function BrandMark({ className = 'h-9 w-9', variant = 'badge', alt = null }) {
    const page = usePage();
    const branding = page?.props?.branding || {};
    const resolvedAlt = alt || branding.platform_name || page?.props?.appName || 'Platform';

    if (variant === 'outline-light' || variant === 'outline-dark') {
        if (branding.has_custom_icon && branding.icon_url) {
            return (
                <img
                    src={branding.icon_url}
                    alt={resolvedAlt}
                    decoding="async"
                    className={`${className} shrink-0 rounded-xl object-contain select-none`}
                />
            );
        }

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
            src={branding.icon_url || '/brand/shieldpass-icon.svg'}
            alt={resolvedAlt}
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

const BUILTIN_BRAND_NAMES = new Set(['', 'shieldpass', 'shieldpax']);

export default function BrandLogo({
    name = null,
    subtitle = null,
    size = 'md',
    dark = false,
    className = '',
}) {
    const page = usePage();
    const branding = page?.props?.branding || {};
    const cleanName = (name || branding.platform_name || page?.props?.appName || 'ShieldPass').trim();
    const normalizedBrand = cleanName.toLowerCase();
    const isShieldPax = normalizedBrand === 'shieldpax';
    const isBuiltinBrand = BUILTIN_BRAND_NAMES.has(normalizedBrand);
    const heightClass = SIZE_CLASSES[size] || SIZE_CLASSES.md;
    const iconSizeClass = ICON_SIZE_CLASSES[size] || ICON_SIZE_CLASSES.md;

    const customLogoUrl = dark
        ? (branding.has_custom_logo_dark
            ? branding.logo_dark_url
            : branding.has_custom_logo_light
              ? branding.logo_light_url
              : null)
        : (branding.has_custom_logo_light
            ? branding.logo_light_url
            : branding.has_custom_logo_dark
              ? branding.logo_dark_url
              : null);

    // Hide generic tagline subtitle beneath a logo graphic that already embeds its own tagline (e.g. ShieldPax SVG)
    const displaySubtitle =
        subtitle && !(isShieldPax && branding.tagline && subtitle === branding.tagline)
            ? subtitle
            : null;

    // 1. Custom uploaded full logo always takes priority globally (works on light or dark themes)
    if (customLogoUrl) {
        return (
            <div className={`inline-flex min-w-0 flex-col justify-center ${className}`}>
                <img
                    src={customLogoUrl}
                    alt={cleanName}
                    decoding="async"
                    className={`${heightClass} w-auto max-w-full shrink-0 object-contain object-left select-none`}
                />
                {displaySubtitle && (
                    <p
                        className={`mt-1 truncate text-[11px] font-medium leading-tight ${
                            dark ? 'text-zinc-400' : 'text-zinc-500'
                        }`}
                    >
                        {displaySubtitle}
                    </p>
                )}
            </div>
        );
    }

    // 2. Built-in vector lockups (ShieldPass or ShieldPax) when no custom override logo is uploaded
    if (isBuiltinBrand && (!branding.has_custom_icon || isShieldPax)) {
        const builtinSrc = dark
            ? (branding.logo_dark_url || (isShieldPax ? '/brand/shieldpax-logo-dark.svg' : '/brand/shieldpass-logo-dark.svg'))
            : (branding.logo_light_url || (isShieldPax ? '/brand/shieldpax-logo-light.svg' : '/brand/shieldpass-logo-light.svg'));

        return (
            <div className={`inline-flex min-w-0 flex-col justify-center ${className}`}>
                <img
                    src={builtinSrc}
                    alt={cleanName}
                    decoding="async"
                    className={`${heightClass} w-auto max-w-full shrink-0 object-contain object-left select-none`}
                />
                {displaySubtitle && (
                    <p
                        className={`mt-1 truncate text-[11px] font-medium leading-tight ${
                            dark ? 'text-zinc-400' : 'text-zinc-500'
                        }`}
                    >
                        {displaySubtitle}
                    </p>
                )}
            </div>
        );
    }

    // 3. White-label dynamic name + (custom or default) icon mark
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
