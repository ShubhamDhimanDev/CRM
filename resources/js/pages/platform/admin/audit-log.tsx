import { Head } from '@inertiajs/react';
import { index } from '@/actions/App/Modules/Platform/Http/Controllers/Admin/AuditLogController';
import { AuditEntryRow } from '@/components/admin/audit/audit-entry-row';
import { AuditFilters } from '@/components/admin/audit/audit-filters';
import { CursorPagination } from '@/components/cursor-pagination';
import Heading from '@/components/heading';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import type { AuditLogPageProps } from '@/types';

export default function AuditLog({
    entries,
    filters,
    options,
    timezone,
    locale,
}: AuditLogPageProps) {
    useAdminBreadcrumbs('Audit log', index());

    const hasFilters = Object.values(filters).some(Boolean);
    const timeFormat = new Intl.DateTimeFormat(locale, {
        dateStyle: 'medium',
        timeStyle: 'medium',
        timeZone: timezone,
    });

    return (
        <>
            <Head title="Audit log" />
            <Heading
                variant="small"
                title="Audit log"
                description="Every change, newest first. Entries cannot be changed or deleted, and passwords and keys are never shown."
            />

            <AuditFilters
                filters={filters}
                options={options}
                timezone={timezone}
            />

            {filters.record !== null && (
                <p className="text-sm text-muted-foreground">
                    Showing one record only. Choose Clear to see everything.
                </p>
            )}

            {entries.data.length > 0 ? (
                <ul className="space-y-2" aria-label="Audit entries">
                    {entries.data.map((entry) => (
                        <AuditEntryRow
                            key={entry.id}
                            entry={entry}
                            timeFormat={timeFormat}
                        />
                    ))}
                </ul>
            ) : (
                <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                    {hasFilters
                        ? 'Nothing matches these filters.'
                        : 'Nothing has been recorded yet.'}
                </p>
            )}

            <CursorPagination page={entries} label="Pages of the audit log" />
        </>
    );
}
