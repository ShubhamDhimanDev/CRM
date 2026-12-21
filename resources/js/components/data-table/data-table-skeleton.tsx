import { Skeleton } from '@/components/ui/skeleton';

/** Stands in for a table while its rows load. */
export function DataTableSkeleton({
    columns,
    rows = 8,
}: {
    /** How many columns the table will have. */
    columns: number;
    rows?: number;
}) {
    return (
        <div role="status" className="overflow-hidden rounded-lg border">
            <span className="sr-only">Loading</span>
            {Array.from({ length: rows }, (_row, row) => (
                <div
                    key={row}
                    className="flex gap-4 border-b px-4 py-4 last:border-b-0"
                >
                    {Array.from({ length: columns }, (_column, column) => (
                        <Skeleton key={column} className="h-4 min-w-0 flex-1" />
                    ))}
                </div>
            ))}
        </div>
    );
}
