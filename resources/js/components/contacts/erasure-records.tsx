import { Link } from '@inertiajs/react';
import type { ErasureRecord } from '@/types';

/** Records named when a contact is erased, with a link where there is one. */
export function ErasureRecords({ records }: { records: ErasureRecord[] }) {
    return (
        <ul className="list-disc space-y-1 pl-5">
            {records.map((record, position) => (
                <li key={position} className="break-words">
                    {record.label}
                    {record.name && record.url && (
                        <>
                            {' '}
                            <Link
                                href={record.url}
                                className="font-medium underline underline-offset-4"
                            >
                                {record.name}
                            </Link>
                        </>
                    )}
                </li>
            ))}
        </ul>
    );
}
