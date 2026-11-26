import { useEffect, useId, useState } from 'react';
import { useForm } from '@inertiajs/react';
import { KeyRound, ShieldCheck } from 'lucide-react';
import ModalDialog from '@/Components/ModalDialog';

export default function RotateSecretModal({
    open,
    onClose,
    postUrl,
    title = 'Authorize Secret Rotation',
    description = 'Confirm with a Super Administrator password to rotate this secret.',
    safeNote = 'Your active connected websites will stay connected without interruption.',
    submitLabel = 'Confirm & Rotate Secret',
}) {
    const pwdId = useId();
    const [flashError, setFlashError] = useState('');

    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({
        super_admin_password: '',
    });

    const handleClose = () => {
        reset();
        clearErrors();
        setFlashError('');
        onClose();
    };

    useEffect(() => {
        if (!open) {
            reset();
            clearErrors();
            setFlashError('');
        }
    }, [open]);

    const handleSubmit = (e) => {
        e.preventDefault();
        setFlashError('');
        post(postUrl, {
            preserveScroll: true,
            onSuccess: (page) => {
                if (page?.props?.flash?.error) {
                    setFlashError(page.props.flash.error);
                    return;
                }
                handleClose();
            },
        });
    };

    return (
        <ModalDialog open={open} onClose={handleClose} title={title} description={description} maxWidth="max-w-md">
            <form onSubmit={handleSubmit} className="space-y-4">
                {safeNote && (
                    <div className="flex items-start gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs text-emerald-900">
                        <ShieldCheck className="mt-0.5 h-4 w-4 shrink-0 text-emerald-700" aria-hidden="true" />
                        <span>{safeNote}</span>
                    </div>
                )}

                {flashError && (
                    <div role="alert" className="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-medium text-rose-800">
                        {flashError}
                    </div>
                )}

                <div className="space-y-1.5">
                    <label htmlFor={pwdId} className="block text-sm font-semibold text-zinc-900">
                        Super Administrator Password <span className="text-rose-600">*</span>
                    </label>
                    <input
                        id={pwdId}
                        type="password"
                        required
                        autoFocus
                        autoComplete="current-password"
                        placeholder="Enter Super Admin password"
                        value={data.super_admin_password}
                        onChange={(e) => setData('super_admin_password', e.target.value)}
                        className="min-h-[44px] w-full rounded-xl border border-zinc-300 px-3.5 text-sm"
                    />
                    {errors.super_admin_password && (
                        <p role="alert" className="text-xs font-medium text-rose-600">
                            {errors.super_admin_password}
                        </p>
                    )}
                </div>

                <div className="flex justify-end gap-3 border-t border-zinc-200 pt-4">
                    <button
                        type="button"
                        onClick={handleClose}
                        className="min-h-[40px] rounded-xl border border-zinc-300 px-4 text-sm font-semibold text-zinc-700 hover:bg-zinc-50"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        disabled={processing}
                        className="inline-flex min-h-[40px] items-center gap-1.5 rounded-xl bg-zinc-950 px-4 text-sm font-semibold text-white hover:bg-zinc-800 disabled:opacity-60"
                    >
                        <KeyRound className="h-4 w-4" aria-hidden="true" />
                        <span>{processing ? 'Authorizing…' : submitLabel}</span>
                    </button>
                </div>
            </form>
        </ModalDialog>
    );
}
