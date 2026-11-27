import { useEffect } from 'react';
import { Loader2, RotateCcw, SlidersHorizontal, X } from 'lucide-react';

export function FilterToggleButton({
    activeCount = 0,
    onClick,
    isFiltering = false,
    label = 'Filters',
    className = '',
}) {
    const hasActive = activeCount > 0;

    return (
        <button
            type="button"
            onClick={onClick}
            aria-haspopup="dialog"
            className={`inline-flex min-h-[40px] shrink-0 items-center gap-2 rounded-xl border px-3.5 text-xs font-semibold transition ${
                hasActive
                    ? 'border-zinc-950 bg-zinc-950 text-white hover:bg-zinc-800'
                    : 'border-zinc-200 bg-white text-zinc-800 hover:border-zinc-300 hover:bg-zinc-50'
            } ${className}`}
        >
            {isFiltering ? (
                <Loader2 className="h-3.5 w-3.5 animate-spin" aria-hidden="true" />
            ) : (
                <SlidersHorizontal className="h-3.5 w-3.5" aria-hidden="true" />
            )}
            <span>{label}</span>
            {hasActive && (
                <span className="inline-flex h-5 min-w-[20px] items-center justify-center rounded-full bg-white px-1.5 text-[10px] font-bold text-zinc-950 tabular-nums">
                    {activeCount}
                </span>
            )}
        </button>
    );
}

export default function FilterDrawer({
    open,
    onClose,
    title = 'Filters',
    subtitle = 'Refine results in real time. Changes apply automatically.',
    activeCount = 0,
    onReset = null,
    isFiltering = false,
    children,
}) {
    useEffect(() => {
        if (!open) return;
        const onKeyDown = (e) => {
            if (e.key === 'Escape') {
                onClose();
            }
        };
        document.addEventListener('keydown', onKeyDown);
        return () => document.removeEventListener('keydown', onKeyDown);
    }, [open, onClose]);

    return (
        <div
            aria-hidden={!open}
            className={`fixed inset-0 z-50 overflow-hidden transition-opacity duration-300 ${
                open ? 'pointer-events-auto opacity-100' : 'pointer-events-none opacity-0'
            }`}
        >
            {/* Translucent backdrop */}
            <div
                onClick={onClose}
                className="absolute inset-0 bg-zinc-950/35 backdrop-blur-[1px]"
            />

            {/* Right-hand slide-over panel */}
            <aside
                role="dialog"
                aria-modal={open ? 'true' : undefined}
                aria-label={title}
                className={`fixed inset-y-0 right-0 flex w-full max-w-sm flex-col border-l border-zinc-200 bg-white shadow-2xl transition-transform duration-300 ease-out sm:max-w-md ${
                    open ? 'translate-x-0' : 'translate-x-full'
                }`}
            >
                {/* Sticky Header */}
                <div className="flex items-start justify-between gap-3 border-b border-zinc-100 px-5 py-4">
                    <div className="flex items-center gap-3">
                        <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-zinc-950 text-white">
                            <SlidersHorizontal className="h-4 w-4" aria-hidden="true" />
                        </span>
                        <div>
                            <div className="flex items-center gap-2">
                                <h2 className="text-sm font-semibold text-zinc-950">{title}</h2>
                                {activeCount > 0 && (
                                    <span className="rounded-full bg-zinc-900 px-2 py-0.5 text-[10px] font-bold text-white tabular-nums">
                                        {activeCount} active
                                    </span>
                                )}
                                {isFiltering && (
                                    <Loader2 className="h-3.5 w-3.5 animate-spin text-zinc-500" aria-hidden="true" />
                                )}
                            </div>
                            {subtitle && <p className="mt-0.5 text-xs text-zinc-500">{subtitle}</p>}
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        aria-label="Close filters"
                        className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 hover:text-zinc-900"
                    >
                        <X className="h-4 w-4" aria-hidden="true" />
                    </button>
                </div>

                {/* Scrollable Filter Controls */}
                <div className="flex-1 space-y-4 overflow-y-auto px-5 pt-5 pb-28">
                    {children}
                </div>

                {/* Sticky Footer */}
                <div className="flex items-center justify-between gap-3 border-t border-zinc-100 bg-zinc-50/80 px-5 py-3.5">
                    {onReset ? (
                        <button
                            type="button"
                            disabled={activeCount === 0}
                            onClick={onReset}
                            className="inline-flex min-h-[38px] items-center gap-1.5 rounded-xl border border-zinc-200 bg-white px-3.5 text-xs font-semibold text-zinc-700 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-45"
                        >
                            <RotateCcw className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Reset All</span>
                        </button>
                    ) : (
                        <span />
                    )}

                    <button
                        type="button"
                        onClick={onClose}
                        className="inline-flex min-h-[38px] items-center justify-center rounded-xl bg-zinc-950 px-5 text-xs font-semibold text-white transition hover:bg-zinc-800"
                    >
                        Done
                    </button>
                </div>
            </aside>
        </div>
    );
}
