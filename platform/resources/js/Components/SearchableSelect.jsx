import { useEffect, useId, useMemo, useRef, useState } from 'react';
import { Check, ChevronDown, Search, X } from 'lucide-react';

/**
 * Accessible, viewport-aware searchable dropdown select component.
 * Every filter dropdown embeds a live search <input type="search"> so users can
 * filter options instantly by label, code, or sublabel.
 */
export default function SearchableSelect({
    id,
    name,
    value = '',
    onChange,
    options = [],
    placeholder = 'Select…',
    searchPlaceholder = 'Type to search…',
    emptyText = 'No matching options',
    disabled = false,
    clearable = false,
    compact = false,
    className = '',
    ariaLabel,
}) {
    const generatedId = useId();
    const triggerId = id || generatedId;
    const listboxId = `${triggerId}-listbox`;

    const rootRef = useRef(null);
    const triggerRef = useRef(null);
    const searchInputRef = useRef(null);

    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [activeIndex, setActiveIndex] = useState(0);
    const [placement, setPlacement] = useState({ vertical: 'bottom', align: 'left' });

    const normalizedOptions = useMemo(
        () =>
            options.map((opt) =>
                typeof opt === 'string'
                    ? { value: opt, label: opt, sublabel: '' }
                    : {
                          value: String(opt.value ?? ''),
                          label: String(opt.label ?? ''),
                          sublabel: opt.sublabel ? String(opt.sublabel) : '',
                      }
            ),
        [options]
    );

    const stringValue = String(value ?? '');
    const selectedOption = useMemo(
        () => normalizedOptions.find((o) => o.value === stringValue) || null,
        [normalizedOptions, stringValue]
    );

    const filteredOptions = useMemo(() => {
        const q = query.trim().toLowerCase();
        if (!q) return normalizedOptions;
        return normalizedOptions.filter(
            (o) =>
                o.label.toLowerCase().includes(q) ||
                o.sublabel.toLowerCase().includes(q) ||
                o.value.toLowerCase().includes(q)
        );
    }, [normalizedOptions, query]);

    useEffect(() => {
        if (!open) return;

        // Viewport-aware placement check: flip above if near bottom edge, align right if near right edge
        const rect = triggerRef.current?.getBoundingClientRect();
        if (rect && typeof window !== 'undefined') {
            const spaceBelow = window.innerHeight - rect.bottom;
            const spaceAbove = rect.top;
            const vertical = spaceBelow < 280 && spaceAbove > spaceBelow ? 'top' : 'bottom';
            const spaceRight = window.innerWidth - rect.left;
            const align = spaceRight < 260 && rect.right > 260 ? 'right' : 'left';
            setPlacement({ vertical, align });
        }

        const idx = filteredOptions.findIndex((o) => o.value === stringValue);
        setActiveIndex(idx >= 0 ? idx : 0);

        requestAnimationFrame(() => {
            searchInputRef.current?.focus();
        });
    }, [open]);

    useEffect(() => {
        setActiveIndex(0);
    }, [query]);

    useEffect(() => {
        if (!open) return;
        const onPointerDown = (e) => {
            if (rootRef.current && !rootRef.current.contains(e.target)) {
                setOpen(false);
                setQuery('');
            }
        };
        const onKeyDown = (e) => {
            if (e.key === 'Escape') {
                setOpen(false);
                setQuery('');
                triggerRef.current?.focus();
            }
        };
        document.addEventListener('pointerdown', onPointerDown);
        document.addEventListener('keydown', onKeyDown);
        return () => {
            document.removeEventListener('pointerdown', onPointerDown);
            document.removeEventListener('keydown', onKeyDown);
        };
    }, [open]);

    const selectOption = (opt) => {
        onChange?.(opt.value);
        setOpen(false);
        setQuery('');
        triggerRef.current?.focus();
    };

    const handleSearchKeyDown = (e) => {
        if (e.nativeEvent?.isComposing) return;

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            setActiveIndex((i) => Math.min(filteredOptions.length - 1, i + 1));
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            setActiveIndex((i) => Math.max(0, i - 1));
        } else if (e.key === 'Enter') {
            e.preventDefault();
            if (filteredOptions[activeIndex]) {
                selectOption(filteredOptions[activeIndex]);
            }
        }
    };

    const heightClass = compact ? 'min-h-[38px] text-xs rounded-xl' : 'min-h-[42px] text-sm rounded-lg';

    return (
        <div ref={rootRef} className={`relative ${className}`}>
            {name && <input type="hidden" name={name} value={stringValue} />}

            <div className="relative flex items-center">
                <button
                    ref={triggerRef}
                    id={triggerId}
                    type="button"
                    disabled={disabled}
                    aria-label={ariaLabel}
                    aria-haspopup="listbox"
                    aria-expanded={open}
                    aria-controls={listboxId}
                    onClick={() => !disabled && setOpen((prev) => !prev)}
                    className={`flex w-full items-center justify-between gap-2 border border-slate-300 bg-white px-3 text-left transition hover:border-slate-400 focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-sky-600 disabled:cursor-not-allowed disabled:bg-zinc-50 disabled:text-zinc-400 ${
                        clearable && stringValue !== '' && !disabled ? 'pr-12' : ''
                    } ${heightClass}`}
                >
                    <span className={`truncate ${selectedOption && selectedOption.value !== '' ? 'font-medium text-zinc-900' : 'text-zinc-600'}`}>
                        {selectedOption ? selectedOption.label : placeholder}
                    </span>
                    <ChevronDown
                        className={`h-4 w-4 shrink-0 text-zinc-400 transition-transform ${open ? 'rotate-180 text-zinc-700' : ''}`}
                        aria-hidden="true"
                    />
                </button>
                {clearable && stringValue !== '' && !disabled && (
                    <button
                        type="button"
                        aria-label="Clear selection"
                        onClick={() => onChange?.('')}
                        className="absolute right-8 rounded p-1 text-zinc-400 hover:bg-zinc-100 hover:text-zinc-700"
                    >
                        <X className="h-3.5 w-3.5" aria-hidden="true" />
                    </button>
                )}
            </div>

            {open && (
                <div
                    className={`absolute z-50 min-w-[220px] w-full overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-xl ring-1 ring-zinc-950/5 ${
                        placement.vertical === 'top' ? 'bottom-full mb-1.5' : 'top-full mt-1.5'
                    } ${placement.align === 'right' ? 'right-0' : 'left-0'}`}
                >
                    {/* Embedded Live Search Input */}
                    <div className="border-b border-zinc-100 bg-zinc-50/70 p-2">
                        <div className="relative">
                            <Search className="pointer-events-none absolute top-1/2 left-2.5 h-3.5 w-3.5 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                            <input
                                ref={searchInputRef}
                                type="search"
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                                onKeyDown={handleSearchKeyDown}
                                autoCorrect="off"
                                autoCapitalize="none"
                                spellCheck={false}
                                placeholder={searchPlaceholder}
                                aria-label={searchPlaceholder}
                                className="min-h-[34px] w-full rounded-lg border border-zinc-200 bg-white pr-2.5 pl-8 text-xs text-zinc-900 placeholder:text-zinc-400 focus:border-zinc-950 focus:outline-none"
                            />
                        </div>
                    </div>

                    {/* Options Listbox */}
                    <ul
                        id={listboxId}
                        role="listbox"
                        aria-labelledby={triggerId}
                        className="max-h-56 overflow-y-auto p-1"
                    >
                        {filteredOptions.length === 0 ? (
                            <li className="px-3 py-4 text-center text-xs text-zinc-400">{emptyText}</li>
                        ) : (
                            filteredOptions.map((opt, idx) => {
                                const isSelected = opt.value === stringValue;
                                const isActive = idx === activeIndex;
                                return (
                                    <li key={`${opt.value}-${idx}`} role="presentation">
                                        <button
                                            type="button"
                                            role="option"
                                            aria-selected={isSelected}
                                            onMouseEnter={() => setActiveIndex(idx)}
                                            onClick={() => selectOption(opt)}
                                            className={`flex w-full items-center justify-between gap-2 rounded-lg px-2.5 py-2 text-left text-xs transition ${
                                                isSelected
                                                    ? 'bg-zinc-950 font-semibold text-white'
                                                    : isActive
                                                      ? 'bg-zinc-100 text-zinc-950'
                                                      : 'text-zinc-700 hover:bg-zinc-50'
                                            }`}
                                        >
                                            <span className="min-w-0">
                                                <span className="block truncate">{opt.label}</span>
                                                {opt.sublabel && (
                                                    <span
                                                        className={`block truncate text-[10px] ${
                                                            isSelected ? 'text-zinc-300' : 'text-zinc-400'
                                                        }`}
                                                    >
                                                        {opt.sublabel}
                                                    </span>
                                                )}
                                            </span>
                                            {isSelected && <Check className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />}
                                        </button>
                                    </li>
                                );
                            })
                        )}
                    </ul>
                </div>
            )}
        </div>
    );
}
