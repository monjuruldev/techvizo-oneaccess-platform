export default function ToggleSwitch({
    id,
    checked = false,
    onChange,
    disabled = false,
    loading = false,
    label,
    description,
    badge = null,
    checkedLabel = 'On',
    uncheckedLabel = 'Off',
}) {
    const handleClick = () => {
        if (disabled || loading || !onChange) return;
        onChange(!checked);
    };

    return (
        <div className="flex items-start justify-between gap-4">
            {(label || description) && (
                <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-2">
                        {label && (
                            <label
                                htmlFor={id}
                                className={`text-sm font-medium ${disabled ? 'text-zinc-400' : 'cursor-pointer text-zinc-950'}`}
                            >
                                {label}
                            </label>
                        )}
                        {badge}
                    </div>
                    {description && (
                        <p className="mt-0.5 text-xs leading-relaxed text-zinc-500">{description}</p>
                    )}
                </div>
            )}

            <div className="flex shrink-0 items-center gap-2.5 pt-0.5">
                <span
                    className={`text-[11px] font-semibold tracking-wide uppercase ${
                        checked ? 'text-zinc-900' : 'text-zinc-400'
                    }`}
                >
                    {loading ? 'Saving…' : checked ? checkedLabel : uncheckedLabel}
                </span>

                <button
                    id={id}
                    type="button"
                    role="switch"
                    aria-checked={Boolean(checked)}
                    disabled={disabled || loading}
                    onClick={handleClick}
                    className={`relative inline-flex h-6 w-11 shrink-0 items-center rounded-full border transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sky-600 ${
                        disabled || loading ? 'cursor-not-allowed opacity-50' : 'cursor-pointer'
                    } ${
                        checked
                            ? 'border-zinc-950 bg-zinc-950'
                            : 'border-zinc-300 bg-zinc-200 hover:bg-zinc-300/80'
                    }`}
                >
                    <span
                        aria-hidden="true"
                        className={`inline-block h-4.5 w-4.5 rounded-full bg-white shadow-xs transition-transform ${
                            checked ? 'translate-x-5.5' : 'translate-x-0.5'
                        }`}
                    />
                </button>
            </div>
        </div>
    );
}
