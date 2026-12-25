import { Check } from 'lucide-react';
import { useRef, useState } from 'react';
import { RowActions } from '@/components/admin/row-actions';
import type { RowAction } from '@/components/admin/row-actions';
import { TaskDialogs } from '@/components/tasks/task-dialogs';
import type { TaskDialog } from '@/components/tasks/task-dialogs';
import { TaskFacts } from '@/components/tasks/task-facts';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useCompleteTask } from '@/hooks/use-complete-task';
import type { Task, TaskRecord } from '@/types';

type Props = {
    task: Task;
    showOwner?: boolean;
    pageRecord?: Pick<TaskRecord, 'type' | 'id'>;
    /** After the task changed; `isGone` when it leaves the open tasks. */
    onChanged?: (isGone: boolean) => void;
};

/** An open task with a button to complete it and a menu to change it. */
export function TaskItem({ task, showOwner, pageRecord, onChanged }: Props) {
    const [dialog, setDialog] = useState<TaskDialog | null>(null);
    const menuButton = useRef<HTMLButtonElement>(null);
    const isGone = useRef(false);
    const { isCompleting, completeTask } = useCompleteTask(task, () =>
        onChanged?.(true),
    );
    const actions: RowAction[] = [];

    if (task.canUpdate) {
        actions.push(
            { label: 'Edit', onSelect: () => setDialog('edit') },
            { label: 'Cancel task', onSelect: () => setDialog('cancel') },
        );
    }

    if (task.canDelete) {
        actions.push({
            label: 'Delete',
            onSelect: () => setDialog('delete'),
            isDestructive: true,
        });
    }

    return (
        <li className="flex items-start gap-3 p-3">
            {task.canComplete && (
                <Button
                    variant="outline"
                    size="icon"
                    className="group size-8 shrink-0 rounded-full"
                    aria-label={`Complete ${task.title}`}
                    title="Complete"
                    disabled={isCompleting}
                    onClick={completeTask}
                >
                    {isCompleting ? (
                        <Spinner />
                    ) : (
                        <Check
                            aria-hidden="true"
                            className="text-muted-foreground group-hover:text-foreground"
                        />
                    )}
                </Button>
            )}
            <div className="min-w-0 flex-1 space-y-1">
                <p className="text-sm font-medium break-words">{task.title}</p>
                <TaskFacts
                    task={task}
                    showOwner={showOwner}
                    pageRecord={pageRecord}
                />
                {task.description && (
                    <p className="text-sm break-words whitespace-pre-line">
                        {task.description}
                    </p>
                )}
            </div>
            <RowActions
                label={`Actions for ${task.title}`}
                actions={actions}
                triggerRef={menuButton}
            />
            <TaskDialogs
                task={task}
                dialog={dialog}
                onClose={() => setDialog(null)}
                onChanged={(hasLeft) => {
                    isGone.current = hasLeft;

                    if (!hasLeft) {
                        onChanged?.(false);
                    }
                }}
                onReturnFocus={() => {
                    // Not before: an open dialog keeps the focus to itself.
                    if (isGone.current) {
                        onChanged?.(true);
                    } else {
                        menuButton.current?.focus();
                    }
                }}
            />
        </li>
    );
}
