import { Link } from '@inertiajs/react';

export default function Pagination({ links = [] }) {
    if (!links || links.length <= 3) return null;

    return (
        <nav aria-label="Pagination" className="mt-4 flex flex-wrap items-center justify-end gap-1.5">
            {links.map((link, idx) => {
                const label = link.label
                    .replace('&laquo; Previous', '← Previous')
                    .replace('Next &raquo;', 'Next →');

                if (!link.url) {
                    return (
                        <span
                            key={idx}
                            className="inline-flex min-h-[38px] items-center rounded-lg border border-slate-200 bg-slate-50 px-3 text-xs font-medium text-slate-400"
                        >
                            {label}
                        </span>
                    );
                }

                return (
                    <Link
                        key={idx}
                        href={link.url}
                        preserveScroll
                        className={`inline-flex min-h-[38px] items-center rounded-lg border px-3 text-xs font-semibold transition ${
                            link.active
                                ? 'border-sky-600 bg-sky-600 text-white'
                                : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-100'
                        }`}
                    >
                        {label}
                    </Link>
                );
            })}
        </nav>
    );
}
