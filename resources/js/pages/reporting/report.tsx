import { Head, Link, router, usePage } from '@inertiajs/react';
import { index as adSpendIndex } from '@/actions/App/Modules/Reporting/Http/Controllers/AdSpendController';
import {
    exportMethod,
    show,
} from '@/actions/App/Modules/Reporting/Http/Controllers/ReportController';
import type { ReactNode } from 'react';
import Heading from '@/components/heading';
import { Money } from '@/components/money';
import { ReportExportButtons } from '@/components/reporting/report-export-buttons';
import { ReportPeriodPicker } from '@/components/reporting/report-period-picker';
import { ReportTable } from '@/components/reporting/report-table';
import { ReportNav } from '@/components/reporting/report-nav';
import { StatTile } from '@/components/reporting/stat-tile';
import { shortDuration } from '@/lib/duration';
import { formatPercent } from '@/lib/percent';
import { formatTimes } from '@/lib/times';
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
    canViewAdSpend: boolean;
    /** Whether this user gets the ad figures when there are any. */
    showsAdSpend: boolean;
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
    canViewAdSpend,
    showsAdSpend,
    canExport,
}: Props) {
    const { errors } = usePage().props;
    // What the address says, so switching reports and exporting keep it.
    const query: Record<string, string> =
        period.choice === 'custom'
            ? { period: 'custom', from: period.from, to: period.to }
            : { period: period.choice };
    const hasAds = total.ads !== null || before.ads !== null;
    const urlOf = (type: string) => show.url({ report: type }, { query });

    return (
        <>
            <Head title={report.label} />
            <div className="w-full space-y-6 px-4 py-5 md:px-6">
                <Heading
                    title="Reports"
                    description="Worked out from the deals you can see."
                />
                <ReportNav
                    reports={reports}
                    urlOf={urlOf}
                    hasAdSpend={canViewAdSpend}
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

                {hasAds && (
                    <dl className="grid stagger-children gap-4 sm:grid-cols-3">
                        <StatTile
                            label="Ad spend"
                            value={amount(total.ads?.spend)}
                        >
                            Before: {amount(before.ads?.spend)}
                        </StatTile>
                        <StatTile
                            label="Cost per lead"
                            value={amount(total.ads?.costPerLead)}
                        >
                            Before: {amount(before.ads?.costPerLead)}
                        </StatTile>
                        <StatTile
                            label="Return on ad spend"
                            value={
                                formatTimes(total.ads?.returnOnSpend) ?? NOTHING
                            }
                        >
                            Before:{' '}
                            {formatTimes(before.ads?.returnOnSpend) ?? NOTHING}
                        </StatTile>
                    </dl>
                )}

                {!hasAds && showsAdSpend && report.type === 'sources' && (
                    <p className="text-sm text-muted-foreground">
                        No ad spend is entered for this period.{' '}
                        <Link
                            href={adSpendIndex()}
                            className="font-medium text-foreground underline decoration-input underline-offset-4 transition-colors hover:decoration-current"
                        >
                            Enter ad spend
                        </Link>{' '}
                        to see the cost per lead and the return on it.
                    </p>
                )}

                {tables.map((table) => (
                    <ReportTable key={table.key} table={table} />
                ))}

                <p className="max-w-3xl text-sm text-muted-foreground">
                    Leads are the deals that came in during the period. Won and
                    lost deals count on the day they were closed. Won value is
                    what the won deals are worth, not the money received. The
                    time to first contact is of leads from website forms and
                    ads.
                    {hasAds &&
                        ' The cost per lead and the return on ad spend count only the leads and the won value of the channels or campaigns the money was spent on. A return of 4x means that 4 was won for every 1 spent.'}
                </p>
            </div>
        </>
    );
}

function amount(value: string | null | undefined): ReactNode {
    return value ? <Money amount={value} /> : NOTHING;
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
