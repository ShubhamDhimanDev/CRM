import type { ImportSetup } from '@/types';

/** The first rows of the file as the CRM reads them. */
export function ImportPreview({ columns, rows }: ImportSetup['preview']) {
    return (
        <div
            role="region"
            aria-label="First rows of the file"
            tabIndex={0}
            className="max-h-96 overflow-auto rounded-lg border focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
        >
            <table className="w-full border-collapse text-sm">
                <thead className="sticky top-0 bg-muted">
                    <tr>
                        {columns.map((column, position) => (
                            <th
                                key={position}
                                scope="col"
                                className="h-10 px-3 text-left font-medium whitespace-nowrap"
                            >
                                {column}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((cells, row) => (
                        <tr key={row} className="border-t">
                            {cells.map((cell, position) => (
                                <td
                                    key={position}
                                    title={cell}
                                    className="max-w-64 truncate px-3 py-2"
                                >
                                    {cell}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
