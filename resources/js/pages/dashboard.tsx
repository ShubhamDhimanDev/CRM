import { Deferred, Head, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { DashboardSections } from '@/components/dashboard/dashboard-sections';
import { EmptyState } from '@/components/empty-state';
import { NewTaskButton } from '@/components/tasks/new-task-button';
import { Skeleton } from '@/components/ui/skeleton';
import { dashboard } from '@/routes';
import type { RecordPanel, SalesFigures } from '@/types';

type Props = {
    hasSections: boolean;
    /** Read after the page has opened. */
    sections?: RecordPanel[];
};

export default function Dashboard({ hasSections, sections }: Props) {
    const { auth } = usePage().props;
    const sales = sections?.find(({ key }) => key === 'reporting.sales')
        ?.props as SalesFigures | undefined;

    return (
        <>
            <Head title="Dashboard" />
            <div className="flex flex-1 flex-col gap-6 px-4 py-5 md:px-6">
                <div className="flex flex-wrap items-center gap-x-10 gap-y-5">
                    <h1 className="text-display text-5xl uppercase md:text-6xl">
                        Dashboard
                    </h1>
                    {auth.permissions?.includes('activities.task.create') && (
                        <NewTaskButton />
                    )}
                    {sales && <Headlines sales={sales} />}
                </div>
                {hasSections ? (
                    <Deferred data="sections" fallback={<LoadingSections />}>
                        {sections && sections.length > 0 ? (
                            <DashboardSections sections={sections} />
                        ) : (
                            <NoFigures />
                        )}
                    </Deferred>
                ) : (
                    <NoFigures />
                )}
            </div>
        </>
    );
}

const number = new Intl.NumberFormat(undefined, { notation: 'compact' });

/** The figures to read at a glance; the sales section explains them. */
function Headlines({ sales }: { sales: SalesFigures }) {
    return (
        <dl className="flex animate-rise-in flex-wrap gap-x-7 gap-y-4 sm:gap-x-12 lg:ml-auto lg:pr-6 xl:gap-x-20">
            <Headline
                value={sales.open.count}
                label={`open ${sales.labels.plural.toLowerCase()}`}
            >
                {sales.newToday.count > 0 && (
                    <span className="rounded-full bg-status-good-soft px-2 py-0.5 text-xs font-medium text-status-good-text">
                        +{number.format(sales.newToday.count)} today
                    </span>
                )}
            </Headline>
            <Headline value={sales.won.count} label="won this month" />
            <Headline value={sales.response.waiting} label="not contacted" />
        </dl>
    );
}

function Headline({
    value,
    label,
    children,
}: {
    value: number;
    label: string;
    children?: ReactNode;
}) {
    return (
        <div className="flex flex-col gap-1 sm:flex-row sm:items-end sm:gap-2.5">
            <dd className="text-display text-4xl leading-none sm:text-5xl">
                {number.format(value)}
            </dd>
            <dt className="order-1 flex flex-col-reverse items-start gap-1 pb-0.5 text-sm text-muted-foreground sm:flex-col">
                {children}
                {label}
            </dt>
        </div>
    );
}

function NoFigures() {
    return (
        <EmptyState
            title="Nothing to show here"
            description="Your role has no figures on the dashboard. Choose a page from the menu."
        />
    );
}

function LoadingSections() {
    return (
        <div role="status" className="space-y-10">
            <span className="sr-only">Loading the figures</span>
            {[0, 1].map((row) => (
                <div key={row} className="space-y-5">
                    <Skeleton className="h-8 w-56" />
                    <div className="flex gap-4 overflow-hidden">
                        {Array.from({ length: 5 }, (_, index) => (
                            <div
                                key={index}
                                className="w-72 shrink-0 space-y-4 panel p-5"
                            >
                                <Skeleton className="size-14" />
                                <Skeleton className="h-5 w-40" />
                                <Skeleton className="h-4 w-52" />
                                <Skeleton className="h-8 w-full" />
                            </div>
                        ))}
                    </div>
                </div>
            ))}
        </div>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
