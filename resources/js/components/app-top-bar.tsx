import { Link, usePage } from '@inertiajs/react';
import { CalendarDays } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { DaySchedule } from '@/components/dashboard/day-schedule';
import { NavUser } from '@/components/nav-user';
import { NotificationBell } from '@/components/notifications/notification-bell';
import { QuickSearch } from '@/components/quick-search';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useDaySchedule } from '@/hooks/use-day-schedule';
import { dashboard } from '@/routes';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

/**
 * The top of every signed-in page: the brand, a black bar that says where
 * the user is, and their notifications and account. On the dashboard the bar
 * also shows the tasks of the day that have a time.
 */
export function AppTopBar({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    const schedule = useDaySchedule();

    return (
        <header className="sticky top-0 z-30 flex h-(--topbar-height) shrink-0 items-center gap-2 bg-background/90 px-3 backdrop-blur-md md:gap-4 md:rounded-t-3xl md:px-5">
            <SidebarTrigger className="shrink-0 bg-card shadow-panel md:hidden" />
            <Link
                href={dashboard()}
                prefetch
                className="hidden max-w-52 min-w-0 shrink-0 items-center gap-3 rounded-full outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 md:flex"
            >
                <AppLogo />
            </Link>
            <div className="flex h-12 min-w-0 flex-1 items-center gap-2 rounded-full bg-topbar px-1.5 pl-5 text-topbar-foreground [--ring:var(--topbar-foreground)] md:h-14 md:gap-3 md:pl-7">
                <div className="min-w-0 flex-1 md:flex-initial">
                    <Breadcrumbs breadcrumbs={breadcrumbs} />
                </div>
                <TodayChip />
                {schedule && <DaySchedule schedule={schedule} />}
                <QuickSearch
                    className="ml-auto"
                    isCompact={schedule !== null}
                />
            </div>
            <div className="flex shrink-0 items-center gap-2">
                <NotificationBell />
                <NavUser />
            </div>
        </header>
    );
}

function TodayChip() {
    const { currency } = usePage().props;
    const today = new Date();

    return (
        <time
            dateTime={`${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`}
            className="hidden h-9 shrink-0 items-center gap-2 rounded-full bg-topbar-chip px-4 text-sm whitespace-nowrap sm:flex"
        >
            <CalendarDays aria-hidden="true" className="size-4" />
            <span className="sr-only">Today: </span>
            {today.toLocaleDateString(currency?.locale, {
                day: 'numeric',
                month: 'long',
            })}
        </time>
    );
}
