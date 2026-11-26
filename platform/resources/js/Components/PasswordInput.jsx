import { useId, useState } from 'react';
import { Eye, EyeOff } from 'lucide-react';

/**
 * Accessible password field with aria-pressed visibility toggle (modern-web-guidance: forms)
 */
export default function PasswordInput({
    id,
    name,
    label,
    value,
    onChange,
    autoComplete = 'current-password',
    required = false,
    minLength,
    hint,
    error,
    enterKeyHint,
}) {
    const fallbackId = useId();
    const inputId = id || fallbackId;
    const hintId = `${inputId}-hint`;
    const errId = `${inputId}-err`;
    const warnId = `${inputId}-warn`;
    const [visible, setVisible] = useState(false);

    const describedBy = [hint ? hintId : null, error ? errId : null].filter(Boolean).join(' ') || undefined;

    return (
        <div className="space-y-1.5">
            <label htmlFor={inputId} className="block text-sm font-semibold text-slate-800">
                {label}
                {required && <span className="ml-1 text-rose-600" aria-hidden="true">*</span>}
            </label>
            <div className="relative">
                <input
                    id={inputId}
                    name={name}
                    type={visible ? 'text' : 'password'}
                    value={value}
                    onChange={onChange}
                    autoComplete={autoComplete}
                    required={required}
                    minLength={minLength}
                    enterKeyHint={enterKeyHint}
                    aria-invalid={error ? 'true' : undefined}
                    aria-describedby={describedBy}
                    className={`min-h-[44px] w-full rounded-lg border bg-white py-2 pr-12 pl-3.5 text-slate-900 shadow-xs transition ${
                        error ? 'border-rose-500' : 'border-slate-300 hover:border-slate-400'
                    }`}
                />
                <button
                    type="button"
                    onClick={() => setVisible((v) => !v)}
                    aria-pressed={visible}
                    aria-label={visible ? 'Hide password' : 'Show password'}
                    aria-describedby={warnId}
                    className="absolute inset-y-1 right-1 inline-flex w-10 items-center justify-center rounded-md text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                >
                    {visible ? <EyeOff className="h-4 w-4" aria-hidden="true" /> : <Eye className="h-4 w-4" aria-hidden="true" />}
                </button>
                <span id={warnId} className="visually-hidden">
                    Warning: showing password displays characters on screen.
                </span>
            </div>
            {hint && (
                <p id={hintId} className="text-xs text-slate-500">
                    {hint}
                </p>
            )}
            {error && (
                <p id={errId} role="alert" className="text-xs font-medium text-rose-600">
                    {error}
                </p>
            )}
        </div>
    );
}
