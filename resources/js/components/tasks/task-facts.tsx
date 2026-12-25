import { Link } from '@inertiajs/react';
import { TaskDue } from '@/components/tasks/task-due';
import type { Task, TaskRecord } from '@/types';

type Props = {
    task: Task;
    showOwner?: boolean;
    /** The record whose page this is on; a link to it is left out. */
    pageRecord?: Pick<TaskRecord, 'type' | 'id'>;
};

/** A task's due time, type, owner and what it is about, in small print. */
export function TaskFacts({ task, showOwner = false, pageRecord }: Props) {
    const { record } = task;
    const isElsewhere =
        record !== null &&
        !(record.type === pageRecord?.type && record.id === pageRecord.id);
    const title = record?.title ?? 'Deleted record';

    return (
        <div className="flex flex-wrap gap-x-3 gap-y-1 text-sm text-muted-foreground">
            {task.status === 'open' ? (
                <TaskDue task={task} />
            ) : (
                <span>
                    {task.status === 'completed' ? 'Completed' : 'Cancelled'}
                </span>
            )}
            <span>{task.typeLabel}</span>
            {showOwner && <span>{task.owner.name}</span>}
            {isElsewhere &&
                (record.url ? (
                    <Link
                        href={record.url}
                        className="min-w-0 break-words text-foreground underline underline-offset-4"
                    >
                        {title}
                    </Link>
                ) : (
                    <span className="min-w-0 break-words">{title}</span>
                ))}
            {pageRecord === undefined &&
                task.contact &&
                task.contact !== record?.title && (
                    <span className="min-w-0 break-words">{task.contact}</span>
                )}
        </div>
    );
}
