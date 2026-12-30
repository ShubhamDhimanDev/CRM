import type { ListPageProps } from './lists';

export type TaskStatus = 'open' | 'completed' | 'cancelled';

/** The deal or contact a task is about. */
export type TaskRecord = {
    /** Its record type, such as `pipelines.deal`. */
    type: string;
    id: number;
    /** Null when the record was deleted. */
    title: string | null;
    /** Null when the user may not open it. */
    url: string | null;
};

export type Task = {
    id: number;
    title: string;
    type: string;
    typeLabel: string;
    description: string | null;
    status: TaskStatus;
    dueAt: string | null;
    /** `YYYY-MM-DD` in the time zone of the install. */
    dueDate: string | null;
    /** `HH:MM` in the time zone of the install; null when due on a day. */
    dueTime: string | null;
    isOverdue: boolean;
    owner: { id: number; name: string };
    contact: string | null;
    record: TaskRecord | null;
    canUpdate: boolean;
    canComplete: boolean;
    canDelete: boolean;
};

export type TaskTypeOption = { key: string; label: string };

export type TaskFormOptions = {
    types: TaskTypeOption[];
    owners: { id: number; name: string }[];
    /** The record types a task can be linked to. */
    recordTypes: string[];
};

export type TaskGroupKey = 'overdue' | 'today' | 'upcoming' | 'undated';

export type TaskGroup = {
    key: TaskGroupKey;
    /** All of them; `tasks` holds the first hundred. */
    total: number;
    tasks: Task[];
};

export type MyTasksPageProps = {
    groups: TaskGroup[];
    can: { create: boolean };
};

export type TaskListPageProps = ListPageProps & { can: { create: boolean } };

/** The open tasks of a deal or contact. */
export type RecordTasksResponse = {
    tasks: Task[];
    types: TaskTypeOption[];
    can: { view: boolean; create: boolean };
};

export type TaskTypeEntry = {
    key: string;
    label: string;
    counts_as_contact: boolean;
};

export type TaskTypesSettingsValues = { types: TaskTypeEntry[] };

/** `App\Modules\Activities\Data\Settings\PhoneSettings`. */
export type PhoneSettingsValues = {
    /** In E.164 form, such as `+61412345678`. */
    forward_to: string[];
    ring_seconds: number;
    missed_message: string;
};

export type AgendaSettingsValues = {
    enabled: boolean;
    /** `HH:MM` in the install timezone. */
    send_at: string;
};
