import { Flag } from 'lucide-react';

const TIER_META = {
    tier_1: {
        cls: 'bg-rose-50 text-rose-800 border-rose-200',
        dot: 'bg-rose-500',
        label: 'Tier 1 (Critical)',
        short: 'Tier 1 • Critical',
    },
    tier_2: {
        cls: 'bg-amber-50 text-amber-800 border-amber-200',
        dot: 'bg-amber-500',
        label: 'Tier 2 (High)',
        short: 'Tier 2 • High',
    },
    tier_3: {
        cls: 'bg-sky-50 text-sky-800 border-sky-200',
        dot: 'bg-sky-500',
        label: 'Tier 3 (Standard)',
        short: 'Tier 3 • Standard',
    },
    tier_4: {
        cls: 'bg-zinc-100 text-zinc-700 border-zinc-200',
        dot: 'bg-zinc-400',
        label: 'Tier 4 (Low)',
        short: 'Tier 4 • Low',
    },
};

export default function TierBadge({ tier, compact = false }) {
    const key = String(tier || 'tier_3').toLowerCase();
    const meta = TIER_META[key] || TIER_META.tier_3;

    if (compact) {
        return (
            <span className={`inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[10px] font-semibold whitespace-nowrap ${meta.cls}`}>
                <span className={`h-1.5 w-1.5 rounded-full shrink-0 ${meta.dot}`} aria-hidden="true" />
                <span>{meta.short}</span>
            </span>
        );
    }

    return (
        <span className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap ${meta.cls}`}>
            <Flag className="h-3 w-3 shrink-0" aria-hidden="true" />
            <span>{meta.label}</span>
        </span>
    );
}
