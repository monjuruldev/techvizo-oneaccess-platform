import { Link } from '@inertiajs/react';

export default function Pagination({ paginator = null, links: rawLinks = [] }) {
    const links = paginator?.links || rawLinks || [];
    const total = paginator?.total;
    const from = paginator?.from;
    const to = paginator?.to;
    const hasPages = links.length > 3;

    if (!hasPages && !total) return null;

    return (
        <nav
            aria-label="Pagination"
            className="mt-4 flex flex-wrap items-center justify-between gap-3 pt-1 text-xs text-zinc-500"
        >
            <div>
                {typeof total === 'number' && total > 0 ? (
                    <span>
                        Showing <strong className="font-semibold text-zinc-800">{from || 1}–{to || total}</strong> of{' '}
                        <strong className="font-semibold text-zinc-800">{total}</strong>
                    </span>
                ) : (
                    <span />
                )}
            </div>

            {hasPages && (
                <div className="flex flex-wrap items-center gap-1.5">
                    {links.map((link, idx) => {
                        const label = String(link.label)
                            .replace('&laquo; Previous', '← Prev')
                            .replace('Next &raquo;', 'Next →')
                            .replace('&laquo;', '←')
                            .replace('&raquo;', '→');

                        if (!link.url) {
                            return (
                                <span
                                    key={idx}
                                    className="inline-flex min-h-[34px] min-w-[34px] items-center justify-center rounded-xl border border-zinc-200/80 bg-zinc-50 px-2.5 text-xs font-medium text-zinc-400"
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
                                preserveState
                                aria-current={link.active ? 'page' : undefined}
                                className={`inline-flex min-h-[34px] min-w-[34px] items-center justify-center rounded-xl border px-2.5 text-xs font-semibold transition ${
                                    link.active
                                        ? 'border-zinc-950 bg-zinc-950 text-white'
                                        : 'border-zinc-200 bg-white text-zinc-700 hover:border-zinc-300 hover:bg-zinc-50 hover:text-zinc-950'
                                }`}
                            >
                                {label}
                            </Link>
                        );
                    })}
                </div>
            )}
        </nav>
    );
}
