import { useEffect, useRef, useState } from 'react';
import { AlertCircle, CheckCircle2, Loader2 } from 'lucide-react';

export function normalizeCodeSlug(value) {
    return String(value || '')
        .trim()
        .toUpperCase()
        .replace(/[^A-Z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
}

/**
 * Live debounced availability check for Company & Branch codes.
 * Checks uniqueness across BOTH companies and branches so a company code and branch code can never be the same.
 */
export function useLiveCodeCheck({ entityType, value, ignoreId = null, initialCode = '', active = true }) {
    const [state, setState] = useState({
        checking: false,
        available: null,
        hasConflict: false,
        normalizedCode: '',
        conflictType: null,
        message: '',
    });

    useEffect(() => {
        if (!active) {
            setState({
                checking: false,
                available: null,
                hasConflict: false,
                normalizedCode: '',
                conflictType: null,
                message: '',
            });
            return undefined;
        }

        const raw = String(value || '').trim();
        if (!raw) {
            setState({
                checking: false,
                available: null,
                hasConflict: false,
                normalizedCode: '',
                conflictType: null,
                message: '',
            });
            return undefined;
        }

        const normalized = normalizeCodeSlug(raw);
        const normalizedInitial = normalizeCodeSlug(initialCode);
        if (ignoreId && normalizedInitial && normalized === normalizedInitial) {
            setState({
                checking: false,
                available: true,
                hasConflict: false,
                normalizedCode: normalized,
                conflictType: null,
                message: '',
            });
            return undefined;
        }

        const controller = new AbortController();
        setState((prev) => ({
            ...prev,
            checking: true,
            normalizedCode: normalized,
            message: '',
        }));

        const timer = setTimeout(async () => {
            try {
                const params = new URLSearchParams({
                    type: entityType,
                    code: raw,
                });
                if (ignoreId) {
                    params.set('ignore_id', String(ignoreId));
                }

                const res = await fetch(`/codes/check?${params.toString()}`, {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    signal: controller.signal,
                });

                if (!res.ok) {
                    setState((prev) => ({ ...prev, checking: false }));
                    return;
                }

                const payload = await res.json();
                setState({
                    checking: false,
                    available: Boolean(payload.available),
                    hasConflict: !payload.available,
                    normalizedCode: payload.normalized_code || normalized,
                    conflictType: payload.conflict_type || null,
                    message: payload.message || '',
                });
            } catch (err) {
                if (err?.name !== 'AbortError') {
                    setState((prev) => ({ ...prev, checking: false }));
                }
            }
        }, 220);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [entityType, value, ignoreId, initialCode, active]);

    return state;
}

export default function UniqueCodeInput({
    id,
    label,
    entityType,
    value,
    onChange,
    ignoreId = null,
    initialCode = '',
    active = true,
    required = false,
    placeholder = 'Auto-generated if empty',
    serverError = '',
    onValidityChange,
}) {
    const check = useLiveCodeCheck({
        entityType,
        value,
        ignoreId,
        initialCode,
        active,
    });

    const onValidityRef = useRef(onValidityChange);
    onValidityRef.current = onValidityChange;

    useEffect(() => {
        onValidityRef.current?.({
            checking: check.checking,
            hasConflict: check.hasConflict,
            message: check.message,
        });
    }, [check.checking, check.hasConflict, check.message]);

    const displayError = serverError || (check.hasConflict ? check.message : '');
    const showAvailable = !displayError && !check.checking && check.available === true && check.message;

    return (
        <div className="space-y-1">
            <div className="flex items-center justify-between gap-2">
                <label htmlFor={id} className="block text-xs font-semibold text-zinc-700">
                    {label}
                </label>
                {check.checking && (
                    <span className="inline-flex items-center gap-1 text-[11px] font-medium text-zinc-500">
                        <Loader2 className="h-3 w-3 animate-spin" aria-hidden="true" />
                        Checking…
                    </span>
                )}
            </div>
            <input
                id={id}
                type="text"
                required={required}
                value={value}
                onChange={(e) => onChange(e.target.value)}
                placeholder={placeholder}
                aria-invalid={Boolean(displayError)}
                className={`min-h-[40px] w-full rounded-xl border px-3 font-mono text-sm uppercase focus:outline-none ${
                    displayError
                        ? 'border-rose-400 bg-rose-50/40 text-rose-950 focus:border-rose-600'
                        : showAvailable
                          ? 'border-emerald-400 bg-emerald-50/20 text-zinc-900 focus:border-emerald-600'
                          : 'border-zinc-200 focus:border-zinc-950'
                }`}
            />
            {displayError ? (
                <p role="alert" className="flex items-start gap-1 text-xs font-medium text-rose-600">
                    <AlertCircle className="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                    <span>{displayError}</span>
                </p>
            ) : showAvailable ? (
                <p className="flex items-center gap-1 text-[11px] font-medium text-emerald-700">
                    <CheckCircle2 className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                    <span>{check.message}</span>
                </p>
            ) : (
                <p className="text-[11px] text-zinc-400">
                    Must be unique across both companies and branches.
                </p>
            )}
        </div>
    );
}
