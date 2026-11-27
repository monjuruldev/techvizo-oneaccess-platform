export function getInitials(name) {
    return (String(name || 'U'))
        .trim()
        .split(/\s+/)
        .map((part) => part[0] || '')
        .slice(0, 2)
        .join('')
        .toUpperCase() || 'U';
}

const SIZE_CLASSES = {
    xs: 'h-7 w-7 text-[10px] rounded-lg',
    sm: 'h-8 w-8 text-xs rounded-lg',
    md: 'h-10 w-10 text-xs rounded-xl',
    lg: 'h-14 w-14 text-base rounded-2xl',
    xl: 'h-20 w-20 text-xl rounded-2xl',
};

export default function UserAvatar({
    user = null,
    name = null,
    avatarUrl = null,
    size = 'sm',
    className = '',
}) {
    const resolvedName = name ?? user?.name ?? 'User';
    const resolvedUrl = avatarUrl ?? user?.avatar_url ?? null;
    const sizeCls = SIZE_CLASSES[size] || SIZE_CLASSES.sm;

    if (resolvedUrl) {
        return (
            <img
                src={resolvedUrl}
                alt={resolvedName}
                className={`shrink-0 object-cover ring-1 ring-zinc-200/80 ${sizeCls} ${className}`}
            />
        );
    }

    return (
        <span
            aria-hidden="true"
            className={`inline-flex shrink-0 items-center justify-center bg-zinc-900 font-semibold text-white ${sizeCls} ${className}`}
        >
            {getInitials(resolvedName)}
        </span>
    );
}
