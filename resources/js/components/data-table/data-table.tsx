import {
    createColumnHelper,
    tableFeatures,
    useTable,
} from '@tanstack/react-table';
import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';
import { useMemo } from 'react';
import type { ReactNode } from 'react';
import { ListCell } from '@/components/data-table/list-cell';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { ListColumnDefinition, ListRow, ListSort } from '@/types';

/** The server sorts, filters and pages, so the table only lays out rows. */
const features = tableFeatures({});

/** Custom cells by column key, such as a link on the name. */
export type CellRenderers<TRow extends ListRow> = Record<
    string,
    (row: TRow) => ReactNode
>;

type Props<TRow extends ListRow> = {
    /** What the table lists, for screen readers: "Deals". */
    label: string;
    /** The visible columns in order. The first one names the row. */
    columns: ListColumnDefinition[];
    rows: TRow[];
    /** Keep it outside the component, or every render rebuilds the columns. */
    renderers?: CellRenderers<TRow>;
    sort: ListSort | null;
    onSort: (sort: ListSort) => void;
    isLoading?: boolean;
};

const ariaSort = { asc: 'ascending', desc: 'descending' } as const;

function SortButton({
    column,
    sort,
    onSort,
}: {
    column: ListColumnDefinition;
    sort: ListSort | null;
    onSort: (sort: ListSort) => void;
}) {
    const direction = sort?.column === column.key ? sort.direction : null;
    const Icon =
        direction === null
            ? ArrowUpDown
            : direction === 'asc'
              ? ArrowUp
              : ArrowDown;

    return (
        <Button
            variant="ghost"
            size="sm"
            className="-ml-3 font-normal"
            onClick={() =>
                onSort({
                    column: column.key,
                    direction: direction === 'asc' ? 'desc' : 'asc',
                })
            }
        >
            {column.label}
            <Icon
                aria-hidden="true"
                className={cn(direction === null && 'text-muted-foreground')}
            />
        </Button>
    );
}

/** A table of records with sortable headers. */
export function DataTable<TRow extends ListRow>({
    label,
    columns,
    rows,
    renderers,
    sort,
    onSort,
    isLoading = false,
}: Props<TRow>) {
    const columnDefinitions = useMemo(() => {
        const helper = createColumnHelper<typeof features, TRow>();

        return columns.map(({ key, label: header, type }) =>
            helper.display({
                id: key,
                header,
                cell: ({ row }) =>
                    renderers?.[key]?.(row.original) ?? (
                        <ListCell type={type} value={row.original.cells[key]} />
                    ),
            }),
        );
    }, [columns, renderers]);

    const table = useTable({
        features,
        columns: columnDefinitions,
        data: rows,
        getRowId: (row) => String(row.id),
    });

    return (
        <div
            role="region"
            aria-label={label}
            aria-busy={isLoading}
            tabIndex={0}
            className={cn(
                'overflow-x-auto panel transition-opacity focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none',
                isLoading && 'opacity-60',
            )}
        >
            <table className="w-full border-collapse text-sm">
                <thead>
                    <tr className="border-b">
                        {columns.map((column) => (
                            <th
                                key={column.key}
                                scope="col"
                                aria-sort={
                                    sort?.column === column.key
                                        ? ariaSort[sort.direction]
                                        : undefined
                                }
                                className="h-12 px-4 text-left font-normal whitespace-nowrap text-muted-foreground first:pl-6"
                            >
                                {column.sortable ? (
                                    <SortButton
                                        column={column}
                                        sort={sort}
                                        onSort={onSort}
                                    />
                                ) : (
                                    column.label
                                )}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {table.getRowModel().rows.map((row) => (
                        <tr
                            key={row.id}
                            className="border-b transition-colors last:border-b-0 hover:bg-well"
                        >
                            {row.getAllCells().map((cell, position) =>
                                position === 0 ? (
                                    <th
                                        key={cell.id}
                                        scope="row"
                                        className="py-3 pr-4 pl-6 text-left font-medium"
                                    >
                                        <table.FlexRender cell={cell} />
                                    </th>
                                ) : (
                                    <td key={cell.id} className="px-4 py-3">
                                        <table.FlexRender cell={cell} />
                                    </td>
                                ),
                            )}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
