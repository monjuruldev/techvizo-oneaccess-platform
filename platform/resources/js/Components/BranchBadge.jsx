import { Building2 } from 'lucide-react';

export function buildBranchFilterOptions(branches = []) {
    return [
        { value: '', label: 'All Branches' },
        { value: 'hq', label: 'HQ / Server', sublabel: 'Global / Unassigned Branch' },
        ...branches.map((b) => ({
            value: String(b.id),
            label: b.name,
            sublabel: b.code,
        })),
    ];
}

export default function BranchBadge({ branch, fallback = 'HQ / Server' }) {
    if (!branch) {
        if (!fallback) return null;
        return (
            <span className="inline-flex items-center gap-1 rounded-full border border-zinc-200 bg-zinc-50 px-2 py-0.5 text-[11px] font-medium whitespace-nowrap text-zinc-500">
                <Building2 className="h-3 w-3 shrink-0 text-zinc-400" aria-hidden="true" />
                <span>{fallback}</span>
            </span>
        );
    }

    return (
        <span className="inline-flex items-center gap-1 rounded-full border border-indigo-200/80 bg-indigo-50/80 px-2 py-0.5 text-[11px] font-semibold whitespace-nowrap text-indigo-800">
            <Building2 className="h-3 w-3 shrink-0 text-indigo-500" aria-hidden="true" />
            <span>{branch.name}</span>
        </span>
    );
}
