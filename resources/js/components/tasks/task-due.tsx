import { CircleAlert } from 'lucide-react';
import { formatTime } from '@/lib/format-time';
import { formatDay } from '@/lib/list-filters';
import type { Task } from '@/types';

/** When a task is due, in the time zone of the install. */
export function TaskDue({ task }: { task: Task }) {
    if (task.dueAt === null || task.dueDate === null) {
        return 'No due date';
    }

    const due = (
        <time dateTime={task.dueAt}>
            {formatDay(task.dueDate)}
            {task.dueTime && `, ${formatTime(task.dueTime)}`}
        </time>
    );

    return task.isOverdue ? (
        <span className="inline-flex items-center gap-1 font-medium text-red-700 dark:text-red-400">
            <CircleAlert aria-hidden="true" className="size-4" />
            <span>Overdue: {due}</span>
        </span>
    ) : (
        <span>Due {due}</span>
    );
}
