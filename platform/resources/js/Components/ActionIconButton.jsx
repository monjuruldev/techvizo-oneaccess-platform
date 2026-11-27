import { useCallback, useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { Link } from '@inertiajs/react';

const VARIANTS = {
    neutral: 'border border-zinc-200 bg-white text-zinc-600 hover:border-zinc-300 hover:bg-zinc-100 hover:text-zinc-950',
    primary: 'border border-sky-600 bg-sky-600 text-white shadow-2xs hover:bg-sky-700',
    dark: 'border border-zinc-950 bg-zinc-950 text-white shadow-2xs hover:bg-zinc-800',
    info: 'border border-sky-200 bg-sky-50 text-sky-700 hover:border-sky-300 hover:bg-sky-100',
    success: 'border border-emerald-200 bg-emerald-50 text-emerald-700 hover:border-emerald-300 hover:bg-emerald-100',
    successSolid: 'border border-emerald-600 bg-emerald-600 text-white shadow-2xs hover:bg-emerald-700',
    warning: 'border border-amber-200 bg-amber-50 text-amber-800 hover:border-amber-300 hover:bg-amber-100',
    danger: 'border border-rose-200 bg-rose-50 text-rose-700 hover:border-rose-300 hover:bg-rose-100',
};

/**
 * Compact icon-only action control with an accessible, viewport-aware portal tooltip.
 * Satisfies WCAG 1.4.13 (dismissible via Escape, hoverable tooltip, persistent while focused/hovered)
 * and renders via document.body portal so scrollable tables never clip the tooltip.
 */
export default function ActionIconButton({
    icon: Icon,
    label,
    variant = 'neutral',
    href = null,
    external = false,
    onClick,
    type = 'button',
    disabled = false,
    className = '',
}) {
    const triggerRef = useRef(null);
    const hideTimerRef = useRef(null);
    const [open, setOpen] = useState(false);
    const [coords, setCoords] = useState({ top: 0, left: 0, placement: 'top' });

    const updatePosition = useCallback(() => {
        const el = triggerRef.current;
        if (!el || typeof window === 'undefined') return;
        const rect = el.getBoundingClientRect();
        const centerX = rect.left + rect.width / 2;
        const clampedX = Math.max(64, Math.min(window.innerWidth - 64, centerX));
        const showBelow = rect.top < 46;
        setCoords({
            top: showBelow ? rect.bottom + 8 : rect.top - 8,
            left: clampedX,
            placement: showBelow ? 'bottom' : 'top',
        });
    }, []);

    const show = useCallback(() => {
        clearTimeout(hideTimerRef.current);
        updatePosition();
        setOpen(true);
    }, [updatePosition]);

    const scheduleHide = useCallback(() => {
        clearTimeout(hideTimerRef.current);
        hideTimerRef.current = setTimeout(() => setOpen(false), 75);
    }, []);

    const cancelHide = useCallback(() => {
        clearTimeout(hideTimerRef.current);
    }, []);

    useEffect(() => {
        if (!open) return;
        const onKeyDown = (e) => {
            if (e.key === 'Escape') {
                setOpen(false);
            }
        };
        const onScrollOrResize = () => updatePosition();
        document.addEventListener('keydown', onKeyDown);
        window.addEventListener('scroll', onScrollOrResize, true);
        window.addEventListener('resize', onScrollOrResize);
        return () => {
            document.removeEventListener('keydown', onKeyDown);
            window.removeEventListener('scroll', onScrollOrResize, true);
            window.removeEventListener('resize', onScrollOrResize);
        };
    }, [open, updatePosition]);

    useEffect(() => () => clearTimeout(hideTimerRef.current), []);

    const baseClasses = `inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sky-600 ${
        disabled
            ? 'cursor-not-allowed border border-zinc-200 bg-zinc-100 text-zinc-400'
            : VARIANTS[variant] || VARIANTS.neutral
    } ${className}`;

    const iconNode = Icon ? <Icon className="h-4 w-4" aria-hidden="true" /> : null;

    const triggerProps = {
        ref: triggerRef,
        'aria-label': label,
        onMouseEnter: show,
        onMouseLeave: scheduleHide,
        onFocus: show,
        onBlur: () => setOpen(false),
        className: baseClasses,
    };

    const tooltipNode =
        open && label && typeof document !== 'undefined'
            ? createPortal(
                  <div
                      aria-hidden="true"
                      onMouseEnter={cancelHide}
                      onMouseLeave={scheduleHide}
                      style={{
                          position: 'fixed',
                          top: `${coords.top}px`,
                          left: `${coords.left}px`,
                          transform:
                              coords.placement === 'top'
                                  ? 'translate(-50%, -100%)'
                                  : 'translate(-50%, 0)',
                      }}
                      className="z-[9999] max-w-[240px] rounded-lg bg-zinc-950 px-2.5 py-1.5 text-center text-[11px] font-medium leading-tight whitespace-nowrap text-white shadow-lg ring-1 ring-white/10"
                  >
                      {label}
                  </div>,
                  document.body
              )
            : null;

    if (href && !disabled) {
        if (external) {
            return (
                <>
                    <a href={href} {...triggerProps}>
                        {iconNode}
                    </a>
                    {tooltipNode}
                </>
            );
        }
        return (
            <>
                <Link href={href} {...triggerProps}>
                    {iconNode}
                </Link>
                {tooltipNode}
            </>
        );
    }

    return (
        <>
            <span
                onMouseEnter={disabled ? show : undefined}
                onMouseLeave={disabled ? scheduleHide : undefined}
                className="inline-flex"
            >
                <button
                    {...triggerProps}
                    type={type}
                    disabled={disabled}
                    onClick={onClick}
                >
                    {iconNode}
                </button>
            </span>
            {tooltipNode}
        </>
    );
}
