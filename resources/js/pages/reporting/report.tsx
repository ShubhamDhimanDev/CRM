import { Head, router, usePage } from '@inertiajs/react';
import {
    exportMethod,
    show,
} from '@/actions/App/Modules/Reporting/Http/Controllers/ReportController';
import Heading from '@/components/heading';
import { Money } from '@/components/money';
import { PillNav } from '@/components/pill-nav';
import { ReportExportButtons } from '@/components/reporting/report-export-buttons';
import { ReportPeriodPicker } from '@/components/reporting/report-period-picker';
import { ReportTable } from '@/components/reporting/report-table';
import { StatTile } from '@/components/reporting/stat-tile';
import { shortDuration } from '@/lib/duration';
import { formatPercent } from '@/lib/percent';
import type {
    ListOption,
    ReportFigures,
    ReportLink,
    ReportPeriodState,
    ReportTableData,
} from '@/types';

type Props = {
    report: ReportLink;
    reports: ReportLink[];
    period: ReportPeriodState;
    periods: ListOption[];
    total: ReportFigures;
    /** The totals of the period before. */
    before: ReportFigures;
    tables: ReportTableData[];
    canExport: boolean;
};

const NOTHING = 'No data yet';

/** A report for the period in the address. */
export default function Report({
    report,
    reports,
    period,
    periods,
    total,
    before,
    tables,
    canExport,
}: Props) {
    const { errors } = usePage().props;
    // What the address says, so switching reports and exporting keep it.
    const query: Record<string, string> =
        period.choice === 'custom'
            ? { period: 'custom', from: period.from, to: period.to }
            : { period: period.choice };
    const urlOf = (type: string) => show.url({ report: type }, { query });

    return (
        <>
            <Head title={report.label} />
            <div className="w-full space-y-6 px-4 py-5 md:px-6">
                <Heading
                    title="Reports"
                    description="Worked out from the deals you can see."
                />
                <PillNav
                    label="Reports"
                    items={reports.map(({ type, label }) => ({
                        title: label,
                        href: urlOf(type),
                    }))}
                    current={urlOf(report.type)}
                />
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <ReportPeriodPicker
                        // Starts again when the address changes, as with Back.
                        key={`${period.choice}:${period.from}:${period.to}`}
                        period={period}
                        options={periods}
                        errors={errors}
                        onChange={(chosen) =>
                            router.get(
                                show.url({ report: report.type }),
                                chosen,
                                { preserveScroll: true, preserveState: true },
                            )
                        }
                    />
                    {canExport && (
                        <ReportExportButtons
                            urlFor={(format) =>
                                exportMethod.url(
                                    { report: report.type, format },
                                    { query },
                                )
                            }
                        />
                    )}
                </div>

                <p className="text-sm text-muted-foreground">
                    {period.label}, compared with {period.before}.
                </p>

                <dl className="grid stagger-children gap-4 sm:grid-cols-2 xl:grid-cols-5">
                    <StatTile label="New leads" value={total.leads}>
                        Before: {before.leads}
                    </StatTile>
                    <StatTile
                        label="Average time to first contact"
                        value={duration(total)}
                    >
                        Before: {duration(before)}
                    </StatTile>
                    <StatTile
                        label="Won value"
                        value={<Money amount={total.value} />}
                    >
                        Before: <Money amount={before.value} />
                    </StatTile>
                    <StatTile label="Won" value={total.won}>
                        Before: {before.won}
                    </StatTile>
                    <StatTile label="Win rate" value={winRate(total)}>
                        Before: {winRate(before)}
                    </StatTile>
                </dl>

                {tables.map((table) => (
                    <ReportTable key={table.key} table={table} />
                ))}

                <p className="max-w-3xl text-sm text-muted-foreground">
                    Leads are the deals that came in during the period. Won and
                    lost deals count on the day they were closed. Won value is
                    what the won deals are worth, not the money received. The
                    time to first contact is of leads from website forms and
                    ads.
                </p>
            </div>
        </>
    );
}

function duration({ responseSeconds }: ReportFigures): string {
    return responseSeconds === null ? NOTHING : shortDuration(responseSeconds);
}

function winRate({ winRate }: ReportFigures): string {
    return winRate === null ? NOTHING : formatPercent(winRate);
}

Report.layout = {
    breadcrumbs: [{ title: 'Reports', href: show() }],
};
