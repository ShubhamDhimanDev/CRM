import { useRef } from 'react';
import { forRecord } from '@/actions/App/Modules/Activities/Http/Controllers/TaskController';
import type { PickedRecord } from '@/components/record-picker';
import { QuickAddTask } from '@/components/tasks/quick-add-task';
import { TaskItem } from '@/components/tasks/task-item';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useLoaded } from '@/hooks/use-loaded';
import type { RecordTasksResponse } from '@/types';

/**
 * The open tasks of a deal or contact, with a line to add one. It loads them
 * itself, so a page of any module can show it; give it the record's id as
 * its `key`. Users without access to tasks see nothing.
 */
export function RecordTasks({ record }: { record: PickedRecord }) {
    const { data, hasFailed, load } = useLoaded<RecordTasksResponse>(
        forRecord({ target: record.type, id: record.id }),
    );
    const list = useRef<HTMLDivElement>(null);

    if (data && !data.can.view && !data.can.create) {
        return null;
    }

    return (
        <section aria-labelledby="record-tasks" className="space-y-3">
            <h2 id="record-tasks" className="text-base font-medium">
                Open tasks
            </h2>

            {data?.can.create && (
                <QuickAddTask
                    record={record}
                    types={data.types}
                    onAdded={load}
                />
            )}

            {hasFailed && (
                <div
                    role="alert"
                    className="flex flex-wrap items-center gap-2 text-sm"
                >
                    The tasks could not be loaded.
                    <Button variant="outline" size="sm" onClick={load}>
                        Try again
                    </Button>
                </div>
            )}

            {data === undefined && !hasFailed && (
                <div role="status" className="space-y-2">
                    <span className="sr-only">Loading the tasks</span>
                    <Skeleton className="h-14" />
                    <Skeleton className="h-14" />
                </div>
            )}

            {data?.can.view && (
                <div
                    ref={list}
                    tabIndex={-1}
                    className="rounded-lg outline-none"
                >
                    {data.tasks.length > 0 ? (
                        <ul className="divide-y rounded-lg border">
                            {data.tasks.map((task) => (
                                <TaskItem
                                    key={task.id}
                                    task={task}
                                    showOwner
                                    pageRecord={record}
                                    onChanged={(isGone) => {
                                        if (isGone) {
                                            // The button that had the focus goes.
                                            list.current?.focus();
                                        }

                                        load();
                                    }}
                                />
                            ))}
                        </ul>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            There are no open tasks.
                        </p>
                    )}
                </div>
            )}
        </section>
    );
}
