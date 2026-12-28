import type { ReactNode } from 'react';
import { SectionHeader } from '@/components/dashboard/section-header';
import { EmptyState } from '@/components/empty-state';
import { Money } from '@/components/money';
import { OpenByStage } from '@/components/reporting/open-by-stage';
import { StatTile } from '@/components/reporting/stat-tile';
import { WonByMonth } from '@/components/reporting/won-by-month';
import { shortDuration } from '@/lib/duration';
import { cn } from '@/lib/utils';
import type { SalesFigures, SectionHeading } from '@/types';

const percent = new Intl.NumberFormat(undefined, {
    style: 'percent',
    maximumFractionDigits: 1,
});

/** The sales figures, worked out from the deals the user may see. */
export function SalesDashboard({
    heading,
    labels,
    recentDays,
    newToday,
    response,
    open,
    won,
    conversion,
}: SalesFigures & { heading: SectionHeading }) {
    const plural = labels.plural.toLowerCase();
    const hasWon = won.months.some(({ count }) => count > 0);

    return (
        <div>
            <SectionHeader heading={heading} />
            <dl className="grid stagger-children gap-4 sm:grid-cols-2 xl:grid-cols-5">
                <StatTile
                    label="New leads today"
                    value={newToday.count}
                    link={{ href: newToday.url, label: 'Show them' }}
                />
                <StatTile
                    label="Average time to first contact"
                    value={
                        response.averageSeconds === null
                            ? 'No data yet'
                            : shortDuration(response.averageSeconds)
                    }
                >
                    Online leads of the last {recentDays} days. Answered:{' '}
                    {response.answered}. Still waiting: {response.waiting}.
                </StatTile>
                <StatTile
                    label={`Open ${plural}`}
                    value={<Money amount={open.value} />}
                    link={{ href: open.url, label: `Show all ${open.count}` }}
                />
                <StatTile
                    label="Won this month"
                    value={<Money amount={won.value} />}
                    link={{ href: won.url, label: `Show all ${won.count}` }}
                />
                <StatTile
                    label="Conversion rate"
                    value={
                        conversion.rate === null
                            ? 'No data yet'
                            : percent.format(conversion.rate)
                    }
                >
                    {conversion.won} won of {conversion.closed} closed in the
                    last {recentDays} days.
                </StatTile>
            </dl>

            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Panel title="Won value per month" isDark>
                    {hasWon ? (
                        <WonByMonth
                            months={won.months}
                            plural={labels.plural}
                        />
                    ) : (
                        <EmptyState
                            title={`No ${plural} won in the last ${won.months.length} months`}
                        />
                    )}
                </Panel>
                <Panel title="Open value by stage">
                    {open.count > 0 ? (
                        <OpenByStage
                            pipelines={open.pipelines}
                            plural={labels.plural}
                        />
                    ) : (
                        <EmptyState title={`No open ${plural}`} />
                    )}
                </Panel>
            </div>
        </div>
    );
}

function Panel({
    title,
    isDark = false,
    children,
}: {
    title: string;
    isDark?: boolean;
    children: ReactNode;
}) {
    return (
        <section
            className={cn(
                'flex min-w-0 flex-col gap-5 panel p-5 md:p-6',
                isDark && 'bg-topbar text-topbar-foreground',
            )}
        >
            <h3 className="text-xl font-normal">{title}</h3>
            {children}
        </section>
    );
}
