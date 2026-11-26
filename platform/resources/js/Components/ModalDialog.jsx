import { useEffect, useId, useRef } from 'react';
import { X } from 'lucide-react';

/**
 * Accessible native <dialog> modal following modern-web-guidance (dialog):
 * - Uses native showModal() (no redundant role="dialog" / aria-modal / manual focus trap)
 * - Uses level-1 heading referenced by aria-labelledby
 * - Resets dialog.returnValue on close
 * - Supports closedby="any" with pointer-coordinate fallback when native closedBy is unavailable
 */
export default function ModalDialog({
    open,
    onClose,
    title,
    description,
    maxWidth = 'max-w-xl',
    lightDismiss = true,
    children,
}) {
    const dialogRef = useRef(null);
    const titleId = useId();
    const descId = useId();

    useEffect(() => {
        const dialog = dialogRef.current;
        if (!dialog) return;

        if (open && !dialog.open) {
            dialog.showModal();
        } else if (!open && dialog.open) {
            dialog.close();
        }
    }, [open]);

    useEffect(() => {
        const dialog = dialogRef.current;
        if (!dialog) return;

        const handleClose = () => {
            dialog.returnValue = '';
            onClose();
        };

        dialog.addEventListener('close', handleClose);

        // Fallback light-dismiss when native HTMLDialogElement.closedBy is unsupported
        let cleanupFallback = null;
        if (lightDismiss && !('closedBy' in HTMLDialogElement.prototype)) {
            let pressedOutside = false;
            const isOutside = (e) => {
                const r = dialog.getBoundingClientRect();
                return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
            };
            const onDown = (e) => {
                pressedOutside = isOutside(e);
            };
            const onUp = (e) => {
                if (pressedOutside && isOutside(e) && dialog.open) {
                    dialog.close();
                }
            };
            dialog.addEventListener('pointerdown', onDown);
            dialog.addEventListener('pointerup', onUp);
            cleanupFallback = () => {
                dialog.removeEventListener('pointerdown', onDown);
                dialog.removeEventListener('pointerup', onUp);
            };
        }

        return () => {
            dialog.removeEventListener('close', handleClose);
            if (cleanupFallback) cleanupFallback();
        };
    }, [lightDismiss, onClose]);

    return (
        <dialog
            ref={dialogRef}
            aria-labelledby={titleId}
            aria-describedby={description ? descId : undefined}
            {...(lightDismiss ? { closedby: 'any' } : { closedby: 'closerequest' })}
            className={`m-auto w-[calc(100%-2rem)] ${maxWidth} rounded-2xl border border-slate-200 bg-white p-0 shadow-2xl`}
        >
            <div className="flex items-start justify-between gap-4 border-b border-slate-200 px-6 py-4">
                <div>
                    <h1 id={titleId} className="text-lg font-semibold text-slate-900">
                        {title}
                    </h1>
                    {description && (
                        <p id={descId} className="mt-0.5 text-sm text-slate-500">
                            {description}
                        </p>
                    )}
                </div>
                <button
                    type="button"
                    onClick={() => dialogRef.current?.close()}
                    aria-label="Close dialog"
                    className="inline-flex h-9 w-9 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-slate-900"
                >
                    <X className="h-5 w-5" aria-hidden="true" />
                </button>
            </div>
            <div className="max-h-[78vh] overflow-y-auto px-6 py-5">{children}</div>
        </dialog>
    );
}
