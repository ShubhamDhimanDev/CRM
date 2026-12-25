import { Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { describeDetails } from '@/lib/automation-words';
import type { AutomationLogRow } from '@/types';

const STATES: Record<
    AutomationLogRow['state'],
    { label: string; variant: 'secondary' | 'outline' | 'destructive' }
> = {
    succeeded: { label: 'Done', variant: 'secondary' },
    skipped: { label: 'Left out', variant: 'outline' },
    failed: { label: 'Failed', variant: 'destructive' },
    waiting: { label: 'Waiting', variant: 'outline' },
    running: { label: 'Running', variant: 'secondary' },
    retrying: { label: 'Trying again', variant: 'outline' },
};

type Props = { row: AutomationLogRow; timeFormat: Intl.DateTimeFormat };

/** One step that ran or waits. */
export function LogRow({ row, timeFormat }: Props) {
    const { record } = row;
    const state = STATES[row.state];
    const time = row.ranAt ?? row.plannedAt;

    return (
        <li className="space-y-1 rounded-lg border p-4 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <h3 className="text-base font-medium break-words">
                    {row.step}
                </h3>
                <Badge variant={state.variant}>{state.label}</Badge>
            </div>
            {record && (
                <p className="break-words">
                    {record.type}
                    {record.title !== null && ': '}
                    {record.title !== null &&
                        (record.url === null ? (
                            record.title
                        ) : (
                            <Link
                                href={record.url}
                                className="underline underline-offset-4"
                            >
                                {record.title}
                            </Link>
                        ))}
                </p>
            )}
            <p className="break-words text-muted-foreground">
                {row.rule}
                {row.details.length > 0 && ` · ${describeDetails(row.details)}`}
            </p>
            {row.explanation && (
                <p className="break-words">{row.explanation}</p>
            )}
            {time !== null && (
                <p className="text-muted-foreground">
                    {row.ranAt === null && 'Planned for '}
                    <time dateTime={time}>
                        {timeFormat.format(new Date(time))}
                    </time>
                </p>
            )}
        </li>
    );
}
