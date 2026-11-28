import { useId } from 'react';

/**
 * Accessible container-query responsive table (modern-web-guidance: responsive-table)
 */
export default function ResponsiveTable({ caption, headers, emptyText = 'No records found.', children, isEmpty = false }) {
    const captionId = useId();

    return (
        <div
            tabIndex={0}
            role="region"
            aria-labelledby={captionId}
            className="table-wrapper border border-slate-200 bg-white shadow-xs"
        >
            <table className="oa-table text-sm">
                <caption id={captionId} className="visually-hidden">
                    {caption}
                </caption>
                <thead className="bg-slate-50 text-xs font-semibold tracking-wider text-slate-600 uppercase">
                    <tr>
                        {headers.map((header, idx) => (
                            <th
                                key={typeof header === 'string' ? header : `col-${idx}`}
                                scope="col"
                                className="border-b border-slate-200 px-4 py-3 text-left whitespace-nowrap"
                            >
                                {header}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 text-slate-700">
                    {isEmpty ? (
                        <tr>
                            <td colSpan={headers.length} className="px-4 py-10 text-center text-sm text-slate-500">
                                {emptyText}
                            </td>
                        </tr>
                    ) : (
                        children
                    )}
                </tbody>
            </table>
        </div>
    );
}
