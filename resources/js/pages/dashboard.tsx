import { Deferred, Head } from '@inertiajs/react';
import { DashboardSections } from '@/components/dashboard/dashboard-sections';
import { EmptyState } from '@/components/empty-state';
import { Skeleton } from '@/components/ui/skeleton';
import { dashboard } from '@/routes';
import type { RecordPanel } from '@/types';

type Props = {
    hasSections: boolean;
    /** Read after the page has opened. */
    sections?: RecordPanel[];
};

export default function Dashboard({ hasSections, sections }: Props) {
    return (
        <>
            <Head title="Dashboard" />
            <div className="flex flex-1 flex-col gap-6 p-4">
                <h1 className="sr-only">Dashboard</h1>
                {hasSections ? (
                    <Deferred data="sections" fallback={<LoadingFigures />}>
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

function NoFigures() {
    return (
        <EmptyState
            title="Nothing to show here"
            description="Your role has no figures on the dashboard. Choose a page from the menu."
        />
    );
}

function LoadingFigures() {
    return (
        <div role="status" className="space-y-6">
            <span className="sr-only">Loading the figures</span>
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                {Array.from({ length: 5 }, (_, index) => (
                    <Skeleton key={index} className="h-32 rounded-xl" />
                ))}
            </div>
            <div className="grid gap-6 lg:grid-cols-2">
                <Skeleton className="h-72 rounded-xl" />
                <Skeleton className="h-72 rounded-xl" />
            </div>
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
