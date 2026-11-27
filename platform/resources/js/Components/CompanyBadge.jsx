import { Briefcase } from 'lucide-react';

export function buildCompanyFilterOptions(companies = []) {
    return [
        { value: '', label: 'All Companies' },
        { value: 'hq', label: 'Server / Unassigned', sublabel: 'Global platform scope' },
        ...companies.map((c) => ({
            value: String(c.id),
            label: c.name,
            sublabel: c.code,
        })),
    ];
}

export default function CompanyBadge({ company, fallback = 'Server / Global' }) {
    if (!company) {
        if (!fallback) return null;
        return (
            <span className="inline-flex items-center gap-1 rounded-full border border-zinc-200 bg-zinc-50 px-2 py-0.5 text-[11px] font-medium whitespace-nowrap text-zinc-500">
                <Briefcase className="h-3 w-3 shrink-0 text-zinc-400" aria-hidden="true" />
                <span>{fallback}</span>
            </span>
        );
    }

    return (
        <span className="inline-flex items-center gap-1 rounded-full border border-sky-200/80 bg-sky-50/80 px-2 py-0.5 text-[11px] font-semibold whitespace-nowrap text-sky-900">
            <Briefcase className="h-3 w-3 shrink-0 text-sky-600" aria-hidden="true" />
            <span>{company.name}</span>
        </span>
    );
}
