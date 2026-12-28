import { usePage } from '@inertiajs/react';
import type { DayTasksProps, RecordPanel } from '@/types';

/**
 * Today's tasks with a time, for the top bar of the dashboard. Null on other
 * pages, while the sections load, and on a day without such tasks.
 */
export function useDaySchedule(): Pick<
    DayTasksProps,
    'now' | 'schedule'
> | null {
    const { component, props } = usePage<{ sections?: RecordPanel[] }>();

    if (component !== 'dashboard') {
        return null;
    }

    const day = props.sections?.find(({ key }) => key === 'activities.day')
        ?.props as DayTasksProps | undefined;

    return day && day.schedule.length > 0 ? day : null;
}
