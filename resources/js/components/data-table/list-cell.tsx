import { Money } from '@/components/money';
import { Badge } from '@/components/ui/badge';
import { formatDay } from '@/lib/list-filters';
import type { ListCellValue, ListFieldType } from '@/types';

const DAY = /^\d{4}-\d{2}-\d{2}$/;

function formatMoment(value: string): string {
    const date = new Date(value);

    return Number.isNaN(date.getTime())
        ? value
        : new Intl.DateTimeFormat(undefined, {
              dateStyle: 'medium',
              timeStyle: 'short',
          }).format(date);
}

/** The value of a column, by the column's type. */
export function ListCell({
    type,
    value,
}: {
    type: ListFieldType;
    value: ListCellValue | undefined;
}) {
    const isEmpty =
        value === null ||
        value === undefined ||
        value === '' ||
        (Array.isArray(value) && value.length === 0);

    if (isEmpty) {
        return (
            <span className="text-muted-foreground">
                <span aria-hidden="true">–</span>
                <span className="sr-only">Empty</span>
            </span>
        );
    }

    if (Array.isArray(value)) {
        return (
            <span className="flex flex-wrap gap-1">
                {value.map(({ label, colour }) => (
                    <Badge key={label} variant="outline">
                        {colour && (
                            <span
                                aria-hidden="true"
                                className="size-2 rounded-full"
                                style={{ backgroundColor: colour }}
                            />
                        )}
                        {label}
                    </Badge>
                ))}
            </span>
        );
    }

    if (typeof value === 'boolean') {
        return value ? 'Yes' : 'No';
    }

    if (type === 'date' && typeof value === 'string') {
        return (
            <time dateTime={value} className="whitespace-nowrap">
                {DAY.test(value) ? formatDay(value) : formatMoment(value)}
            </time>
        );
    }

    if (type === 'money' && typeof value === 'string') {
        return <Money amount={value} />;
    }

    return type === 'number' ? (
        <span className="tabular-nums">{value}</span>
    ) : (
        value
    );
}
