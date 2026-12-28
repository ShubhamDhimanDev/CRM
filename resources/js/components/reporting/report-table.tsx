import { Money } from '@/components/money';
import { shortDuration } from '@/lib/duration';
import { formatPercent } from '@/lib/percent';
import type { ReportTableData } from '@/types';

const headings = [
    'Leads',
    'First contact',
    'Won',
    'Lost',
    'Win rate',
    'Won value',
];

/** The figures of a report split by one thing, such as the source. */
export function ReportTable({ table }: { table: ReportTableData }) {
    return (
        <section className="space-y-3">
            <h3 className="text-xl font-normal">{table.label}</h3>
            {table.rows.length === 0 ? (
                <p className="panel p-6 text-sm text-muted-foreground">
                    Nothing came in or was closed in this period.
                </p>
            ) : (
                <div
                    role="region"
                    aria-label={table.label}
                    tabIndex={0}
                    className="overflow-x-auto panel focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                >
                    <table className="w-full border-collapse text-sm">
                        <thead>
                            <tr className="border-b text-muted-foreground">
                                <th
                                    scope="col"
                                    className="h-12 pr-4 pl-6 text-left font-normal"
                                >
                                    {table.nameLabel}
                                </th>
                                {headings.map((heading) => (
                                    <th
                                        key={heading}
                                        scope="col"
                                        className="h-12 px-4 text-right font-normal whitespace-nowrap last:pr-6"
                                    >
                                        {heading}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="tabular-nums [&_td]:px-4 [&_td]:py-3 [&_td]:text-right [&_td]:whitespace-nowrap [&_td:last-child]:pr-6">
                            {table.rows.map((row, position) => (
                                <tr
                                    // Two groups can have the same name.
                                    key={position}
                                    className="border-b transition-colors last:border-b-0 hover:bg-well"
                                >
                                    <th
                                        scope="row"
                                        className="max-w-72 min-w-40 py-3 pr-4 pl-6 text-left font-medium break-words"
                                    >
                                        {row.name}
                                    </th>
                                    <td>{row.leads}</td>
                                    <td>
                                        {row.responseSeconds === null
                                            ? '-'
                                            : shortDuration(
                                                  row.responseSeconds,
                                              )}
                                    </td>
                                    <td>{row.won}</td>
                                    <td>{row.lost}</td>
                                    <td>
                                        {row.winRate === null
                                            ? '-'
                                            : formatPercent(row.winRate)}
                                    </td>
                                    <td>
                                        <Money amount={row.value} />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );
}
