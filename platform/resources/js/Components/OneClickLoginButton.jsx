import { ExternalLink } from 'lucide-react';
import ActionIconButton from '@/Components/ActionIconButton';

/**
 * Triggers a CSRF-protected POST request to issue a short-lived signed SSO token
 * and opens the WordPress admin session in a new browser tab via POST handoff.
 */
export default function OneClickLoginButton({ websiteId, websiteName, disabled = false, compact = false, iconOnly = false }) {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const tooltipLabel = disabled
        ? 'Website must be connected and active'
        : `One-Click WP Login — ${websiteName}`;

    return (
        <form
            method="POST"
            action={`/websites/${websiteId}/login`}
            target="_blank"
            className="inline-flex"
        >
            <input type="hidden" name="_token" value={csrfToken} />
            {iconOnly ? (
                <ActionIconButton
                    icon={ExternalLink}
                    label={tooltipLabel}
                    type="submit"
                    variant="primary"
                    disabled={disabled}
                />
            ) : (
                <button
                    type="submit"
                    disabled={disabled}
                    title={tooltipLabel}
                    className={`inline-flex items-center justify-center gap-1.5 rounded-lg font-semibold transition ${
                        compact ? 'min-h-[36px] px-3 text-xs' : 'min-h-[42px] px-4 text-sm'
                    } ${
                        disabled
                            ? 'cursor-not-allowed bg-slate-200 text-slate-500'
                            : 'bg-sky-600 text-white shadow-xs hover:bg-sky-700 active:bg-sky-800'
                    }`}
                >
                    <ExternalLink className={compact ? 'h-3.5 w-3.5' : 'h-4 w-4'} aria-hidden="true" />
                    <span>Login to WP</span>
                </button>
            )}
        </form>
    );
}
