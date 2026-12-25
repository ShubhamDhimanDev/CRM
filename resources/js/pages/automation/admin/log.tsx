import { Head, Link, router } from '@inertiajs/react';
import { index } from '@/actions/App/Modules/Automation/Http/Controllers/Admin/LogController';
import { SelectField } from '@/components/admin/select-field';
import { LogRow } from '@/components/automation/admin/log-row';
import { CursorPagination } from '@/components/cursor-pagination';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import type { AutomationLogFilters, AutomationLogPageProps } from '@/types';

const VIEWS = [
    { show: 'runs', label: 'What ran' },
    { show: 'waiting', label: 'What waits' },
] as const;

const RESULTS = [
    { value: 'succeeded', label: 'Done' },
    { value: 'skipped', label: 'Left out' },
    { value: 'failed', label: 'Failed' },
];

/** The address of the log with these filters; the first page of it. */
function logWith({ show, rule, result }: AutomationLogFilters) {
    return index({
        query: {
            ...(show === 'waiting' && { show }),
            ...(rule !== null && { rule }),
            ...(show === 'runs' && result !== null && { result }),
        },
    });
}

/** What the automation rules did and still will do. */
export default function AutomationLog({
    rows,
    filters,
    rules,
    timezone,
    locale,
}: AutomationLogPageProps) {
    useAdminBreadcrumbs('Automation log', index());

    const isWaiting = filters.show === 'waiting';
    const hasFilters = filters.rule !== null || filters.result !== null;
    const timeFormat = new Intl.DateTimeFormat(locale, {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: timezone,
    });

    function change(values: Partial<AutomationLogFilters>) {
        router.visit(logWith({ ...filters, ...values }), {
            preserveState: true,
            preserveScroll: true,
        });
    }

    return (
        <>
            <Head title="Automation log" />
            <Heading
                variant="small"
                title="Automation log"
                description="What the automation rules did and what they still will do. Finished steps are kept for 90 days."
            />

            <nav className="flex flex-wrap gap-2" aria-label="Automation log">
                {VIEWS.map(({ show, label }) => (
                    <Button
                        key={show}
                        variant={filters.show === show ? 'secondary' : 'ghost'}
                        size="sm"
                        asChild
                    >
                        <Link
                            href={logWith({ ...filters, show })}
                            aria-current={
                                filters.show === show ? 'page' : undefined
                            }
                            preserveScroll
                        >
                            {label}
                        </Link>
                    </Button>
                ))}
            </nav>

            <div className="grid items-start gap-4 sm:grid-cols-2">
                <SelectField
                    id="log-rule"
                    label="Rule"
                    options={rules}
                    value={filters.rule === null ? null : String(filters.rule)}
                    onChange={(rule) =>
                        change({ rule: rule === null ? null : Number(rule) })
                    }
                    emptyLabel="Every rule"
                />
                {!isWaiting && (
                    <SelectField
                        id="log-result"
                        label="Result"
                        options={RESULTS}
                        value={filters.result}
                        onChange={(result) => change({ result })}
                        emptyLabel="Every result"
                    />
                )}
            </div>

            {rows.data.length > 0 ? (
                <ul
                    className="space-y-2"
                    aria-label={
                        isWaiting ? 'Steps that wait' : 'Steps that ran'
                    }
                >
                    {rows.data.map((row) => (
                        <LogRow
                            key={row.id}
                            row={row}
                            timeFormat={timeFormat}
                        />
                    ))}
                </ul>
            ) : (
                <EmptyState
                    title={isWaiting ? 'Nothing is waiting' : 'Nothing ran'}
                    description={
                        hasFilters
                            ? 'Nothing matches the choices above.'
                            : undefined
                    }
                />
            )}

            <CursorPagination
                page={rows}
                label="Pages of the automation log"
                newerLabel={isWaiting ? 'Earlier' : undefined}
                olderLabel={isWaiting ? 'Later' : undefined}
            />
            <p className="text-sm text-muted-foreground">
                Times are in {timezone} time.
            </p>
        </>
    );
}
