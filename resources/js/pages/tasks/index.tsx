import { Head, Link } from '@inertiajs/react';
import { useRef } from 'react';
import {
    all,
    index,
} from '@/actions/App/Modules/Activities/Http/Controllers/TaskController';
import { EmptyState } from '@/components/empty-state';
import { TaskItem } from '@/components/tasks/task-item';
import { TasksHeader } from '@/components/tasks/tasks-header';
import { cn } from '@/lib/utils';
import type { MyTasksPageProps, TaskGroupKey } from '@/types';

const groupLabels: Record<TaskGroupKey, string> = {
    overdue: 'Overdue',
    today: 'Today',
    upcoming: 'Upcoming',
    undated: 'No due date',
};

export default function MyTasks({ groups, can }: MyTasksPageProps) {
    const content = useRef<HTMLDivElement>(null);
    const filledGroups = groups.filter(({ total }) => total > 0);

    return (
        <>
            <Head title="My tasks" />
            <div className="mx-auto w-full max-w-4xl space-y-6 px-4 py-6">
                <TasksHeader
                    current="mine"
                    description="The open tasks you have to do."
                    canCreate={can.create}
                />

                <div
                    ref={content}
                    tabIndex={-1}
                    className="space-y-8 outline-none"
                >
                    {filledGroups.length === 0 && (
                        <EmptyState
                            title="You have no open tasks"
                            description="Tasks that are given to you appear here."
                        />
                    )}

                    {filledGroups.map(({ key, total, tasks }) => (
                        <section
                            key={key}
                            aria-labelledby={`tasks-${key}`}
                            className="space-y-3"
                        >
                            <h2
                                id={`tasks-${key}`}
                                className={cn(
                                    'text-base font-medium',
                                    key === 'overdue' &&
                                        'text-red-700 dark:text-red-400',
                                )}
                            >
                                {groupLabels[key]} ({total})
                            </h2>
                            <ul
                                className={cn(
                                    'divide-y rounded-lg border',
                                    key === 'overdue' &&
                                        'border-red-700/40 dark:border-red-400/40',
                                )}
                            >
                                {tasks.map((task) => (
                                    <TaskItem
                                        key={task.id}
                                        task={task}
                                        onChanged={(isGone) => {
                                            if (isGone) {
                                                // The button that had the focus goes.
                                                content.current?.focus();
                                            }
                                        }}
                                    />
                                ))}
                            </ul>
                            {total > tasks.length && (
                                <p className="text-sm text-muted-foreground">
                                    The first {tasks.length} are shown.{' '}
                                    <Link
                                        href={all()}
                                        className="underline underline-offset-4"
                                    >
                                        See all tasks
                                    </Link>
                                </p>
                            )}
                        </section>
                    ))}
                </div>
            </div>
        </>
    );
}

MyTasks.layout = {
    breadcrumbs: [{ title: 'Tasks', href: index() }],
};
