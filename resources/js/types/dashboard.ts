import type { ScoreBandBadge } from './leads';
import type { DealPriority } from './pipelines';
import type { Task } from './tasks';

/** The heading a dashboard section shows, from the server's registry. */
export type SectionHeading = { id: string; label: string };

export type NewLead = {
    /** The deal's id. */
    id: number;
    title: string;
    contact: string;
    stage: string;
    /** Null for a deal without attribution. */
    source: string | null;
    /** Null while leads are not scored. */
    band: ScoreBandBadge | null;
    /** From a form the customer did not finish. */
    isIncomplete: boolean;
    priority: DealPriority;
    /** A decimal string; null when the deal has no value yet. */
    value: string | null;
    createdAt: string | null;
};

export type NewLeadsProps = {
    /** What deals are called here, in the plural. */
    plural: string;
    /** Every open deal the user can see; `leads` holds the latest. */
    total: number;
    url: string;
    leads: NewLead[];
};

/** `time` is `HH:MM` in the time zone of the install. */
export type ScheduledTask = { id: number; title: string; time: string };

export type DayTasksProps = {
    /** `HH:MM` in the time zone of the install. */
    now: string;
    overdueTotal: number;
    todayTotal: number;
    /** The first overdue ones, then the first of today. */
    tasks: Task[];
    /** Today's tasks with a time, also those whose time has passed. */
    schedule: ScheduledTask[];
};
