import { useHttp } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import { show } from '@/actions/App/Modules/Activities/Http/Controllers/TaskController';
import { TaskDialogs } from '@/components/tasks/task-dialogs';
import type { TaskDialog } from '@/components/tasks/task-dialogs';
import { TaskFacts } from '@/components/tasks/task-facts';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useCompleteTask } from '@/hooks/use-complete-task';
import type { Task } from '@/types';

type DetailsProps = {
    task: Task;
    onClose: () => void;
    onChoose: (dialog: TaskDialog) => void;
    onReturnFocus: () => void;
};

function TaskDetailsDialog({
    task,
    onClose,
    onChoose,
    onReturnFocus,
}: DetailsProps) {
    const { isCompleting, completeTask } = useCompleteTask(task, onClose);
    const isOpen = task.status === 'open';

    return (
        <Dialog open onOpenChange={(isShown) => !isShown && onClose()}>
            <DialogContent
                className="max-h-[90vh] overflow-y-auto"
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    onReturnFocus();
                }}
            >
                <DialogHeader>
                    <DialogTitle className="break-words">
                        {task.title}
                    </DialogTitle>
                    <DialogDescription className="break-words whitespace-pre-line">
                        {task.description ?? 'No description.'}
                    </DialogDescription>
                </DialogHeader>
                <TaskFacts task={task} showOwner />
                <DialogFooter className="flex-wrap gap-2">
                    {task.canDelete && (
                        <Button
                            variant="outline"
                            onClick={() => onChoose('delete')}
                        >
                            Delete
                        </Button>
                    )}
                    {isOpen && task.canUpdate && (
                        <>
                            <Button
                                variant="outline"
                                onClick={() => onChoose('cancel')}
                            >
                                Cancel task
                            </Button>
                            <Button
                                variant="outline"
                                onClick={() => onChoose('edit')}
                            >
                                Edit
                            </Button>
                        </>
                    )}
                    {isOpen && task.canComplete && (
                        <Button disabled={isCompleting} onClick={completeTask}>
                            Complete
                        </Button>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/** A task's title in the list: opens the task with what can be done to it. */
export function TaskOpener({ id, title }: { id: number; title: string }) {
    const [task, setTask] = useState<Task | null>(null);
    const [dialog, setDialog] = useState<TaskDialog | null>(null);
    const button = useRef<HTMLButtonElement>(null);
    const request = useHttp<Record<string, never>, { task: Task }>({});

    function open() {
        request
            .submit(show(id))
            .then((response) => setTask(response.task))
            .catch(() => toast.error('The task could not be opened.'));
    }

    function close() {
        setTask(null);
        setDialog(null);
    }

    const returnFocus = () => button.current?.focus();

    return (
        <>
            <button
                ref={button}
                type="button"
                disabled={request.processing}
                onClick={open}
                className="cursor-pointer text-left font-medium underline-offset-4 hover:underline disabled:opacity-60"
            >
                {title}
            </button>
            {task && dialog === null && (
                <TaskDetailsDialog
                    task={task}
                    onClose={close}
                    onChoose={setDialog}
                    onReturnFocus={returnFocus}
                />
            )}
            {task && (
                <TaskDialogs
                    task={task}
                    dialog={dialog}
                    onClose={close}
                    onChanged={close}
                    onReturnFocus={returnFocus}
                />
            )}
        </>
    );
}
