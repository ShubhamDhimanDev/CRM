import { Link } from '@inertiajs/react';
import { index } from '@/actions/App/Modules/Platform/Http/Controllers/Admin/AuditLogController';
import { auditQuery } from '@/components/admin/audit/audit-filters';
import type { AuditEntry } from '@/types';

/** What the audit writer stores in place of a secret. */
const REDACTED = '[redacted]';

const sourceLabels: Record<AuditEntry['source'], string> = {
    web: 'in the browser',
    queue: 'in the background',
    console: 'from the server',
    webhook: 'by a webhook',
};

const actorTypeLabels: Record<AuditEntry['actorType'], string> = {
    user: 'A user',
    system: 'The system',
    customer: 'A customer',
    integration: 'An integration',
};

type Props = {
    entry: AuditEntry;
    timeFormat: Intl.DateTimeFormat;
};

/** `primary_team_id` reads "Primary team id"; permission names stay as they are. */
function fieldLabel(key: string): string {
    if (key.includes('.')) {
        return key;
    }

    const words = key.replaceAll('_', ' ');

    return words.charAt(0).toUpperCase() + words.slice(1);
}

function Value({ value }: { value: unknown }) {
    if (value === undefined || value === null || value === '') {
        return <span className="text-muted-foreground">Empty</span>;
    }

    if (value === REDACTED) {
        return <span className="text-muted-foreground italic">Hidden</span>;
    }

    if (typeof value === 'boolean') {
        return value ? 'Yes' : 'No';
    }

    if (typeof value === 'string' || typeof value === 'number') {
        return String(value);
    }

    return (
        <code className="text-xs whitespace-pre-wrap">
            {JSON.stringify(value, null, 2)}
        </code>
    );
}

/** One audit entry: who changed what, when, and the values around it. */
export function AuditEntryRow({ entry, timeFormat }: Props) {
    const { subject, before, after, context } = entry;
    const fields = [
        ...new Set([...Object.keys(before), ...Object.keys(after)]),
    ];
    const details = Object.entries(context);
    const actorType = actorTypeLabels[entry.actorType];

    return (
        <li className="space-y-2 rounded-lg border p-4 text-sm">
            <h3 className="text-base font-medium break-words">
                {entry.event}
                {subject && (
                    <span className="font-normal">
                        :{' '}
                        {subject.label ?? `${subject.typeLabel} ${subject.id}`}
                    </span>
                )}
            </h3>
            <p className="break-words text-muted-foreground">
                <time dateTime={entry.occurredAt}>
                    {timeFormat.format(new Date(entry.occurredAt))}
                </time>{' '}
                by{' '}
                {entry.actorType === 'user'
                    ? (entry.actorLabel ?? actorType)
                    : `${actorType}${entry.actorLabel ? ` (${entry.actorLabel})` : ''}`}{' '}
                {sourceLabels[entry.source]}
                {entry.ipAddress && ` from ${entry.ipAddress}`}
            </p>

            {(fields.length > 0 || details.length > 0) && (
                <details>
                    <summary className="w-fit cursor-pointer rounded-sm underline-offset-4 hover:underline">
                        Details
                        <span className="sr-only"> of {entry.event}</span>
                    </summary>
                    <div className="mt-3 space-y-4 overflow-x-auto">
                        {fields.length > 0 && (
                            <table className="w-full text-left">
                                <thead>
                                    <tr className="border-b text-muted-foreground">
                                        <th
                                            scope="col"
                                            className="py-2 pr-4 font-medium"
                                        >
                                            Field
                                        </th>
                                        <th
                                            scope="col"
                                            className="py-2 pr-4 font-medium"
                                        >
                                            Before
                                        </th>
                                        <th
                                            scope="col"
                                            className="py-2 font-medium"
                                        >
                                            After
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {fields.map((field) => (
                                        <tr
                                            key={field}
                                            className="border-b align-top last:border-b-0"
                                        >
                                            <th
                                                scope="row"
                                                className="py-2 pr-4 font-normal"
                                            >
                                                {fieldLabel(field)}
                                            </th>
                                            <td className="py-2 pr-4 break-words">
                                                <Value value={before[field]} />
                                            </td>
                                            <td className="py-2 break-words">
                                                <Value value={after[field]} />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                        {details.length > 0 && (
                            <dl className="grid gap-x-4 gap-y-1 sm:grid-cols-[auto_1fr]">
                                {details.map(([key, value]) => (
                                    <div key={key} className="contents">
                                        <dt className="text-muted-foreground">
                                            {fieldLabel(key)}
                                        </dt>
                                        <dd className="break-words">
                                            <Value value={value} />
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        )}
                    </div>
                </details>
            )}

            {subject?.id && (
                <Link
                    href={index({
                        query: auditQuery({
                            type: subject.type,
                            record: subject.id,
                        }),
                    })}
                    className="inline-block underline-offset-4 hover:underline"
                >
                    Everything about this record
                    <span className="sr-only">
                        : {subject.typeLabel} {subject.label ?? subject.id}
                    </span>
                </Link>
            )}
        </li>
    );
}
