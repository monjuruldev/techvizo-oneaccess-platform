import { useEffect, useMemo, useState } from 'react';

export function useClientPagination(items = [], pageSize = 10) {
    const [page, setPage] = useState(1);
    const total = items.length;
    const totalPages = Math.max(1, Math.ceil(total / pageSize));

    useEffect(() => {
        if (page > totalPages) {
            setPage(1);
        }
    }, [page, totalPages]);

    const pagedItems = useMemo(() => {
        const start = (page - 1) * pageSize;
        return items.slice(start, start + pageSize);
    }, [items, page, pageSize]);

    const from = total === 0 ? 0 : (page - 1) * pageSize + 1;
    const to = Math.min(total, page * pageSize);

    return { page, setPage, totalPages, total, from, to, pagedItems };
}

export default function ClientPaginationBar({ page, totalPages, total, from, to, onPageChange }) {
    if (total === 0) return null;

    const windowPages = Array.from(new Set([1, page - 1, page, page + 1, totalPages]))
        .filter((p) => p >= 1 && p <= totalPages)
        .sort((a, b) => a - b);

    return (
        <nav aria-label="List pagination" className="mt-3 flex flex-wrap items-center justify-between gap-3 pt-1 text-xs text-zinc-500">
            <span>
                Showing <strong className="font-semibold text-zinc-800">{from}–{to}</strong> of{' '}
                <strong className="font-semibold text-zinc-800">{total}</strong>
            </span>

            {totalPages > 1 && (
                <div className="flex flex-wrap items-center gap-1.5">
                    <button
                        type="button"
                        disabled={page <= 1}
                        onClick={() => onPageChange(page - 1)}
                        className="inline-flex min-h-[34px] items-center rounded-xl border border-zinc-200 bg-white px-2.5 text-xs font-semibold text-zinc-700 hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-45"
                    >
                        ← Prev
                    </button>

                    {windowPages.map((num, idx) => {
                        const prev = idx > 0 ? windowPages[idx - 1] : 0;
                        return (
                            <span key={num} className="inline-flex items-center gap-1.5">
                                {prev > 0 && num - prev > 1 && (
                                    <span className="px-1 text-zinc-400">…</span>
                                )}
                                <button
                                    type="button"
                                    onClick={() => onPageChange(num)}
                                    aria-current={num === page ? 'page' : undefined}
                                    className={`inline-flex min-h-[34px] min-w-[34px] items-center justify-center rounded-xl border px-2.5 text-xs font-semibold transition ${
                                        num === page
                                            ? 'border-zinc-950 bg-zinc-950 text-white'
                                            : 'border-zinc-200 bg-white text-zinc-700 hover:bg-zinc-50'
                                    }`}
                                >
                                    {num}
                                </button>
                            </span>
                        );
                    })}

                    <button
                        type="button"
                        disabled={page >= totalPages}
                        onClick={() => onPageChange(page + 1)}
                        className="inline-flex min-h-[34px] items-center rounded-xl border border-zinc-200 bg-white px-2.5 text-xs font-semibold text-zinc-700 hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-45"
                    >
                        Next →
                    </button>
                </div>
            )}
        </nav>
    );
}
