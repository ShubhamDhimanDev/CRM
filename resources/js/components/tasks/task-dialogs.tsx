import { useForm } from '@inertiajs/react';
import {
    cancel,
    destroy,
} from '@/actions/App/Modules/Activities/Http/Controllers/TaskController';
import { FormDialog } from '@/components/admin/form-dialog';
import { TaskFormDialog } from '@/components/tasks/task-form-dialog';
import { fieldError } from '@/lib/form-errors';
import type { Task } from '@/types';

export type TaskDialog = 'edit' | 'cancel' | 'delete';

type Props = {
    task: Task;
    dialog: TaskDialog | null;
    onClose: () => void;
    /** After the task changed; `isGone` when it is no longer open. */
    onChanged: (isGone: boolean) => void;
    onReturnFocus: () => void;
};

const confirmations = {
    cancel: {
        title: (title: string) => `Cancel ${title}?`,
        description:
            'Use this when the task no longer needs doing. It cannot be opened again.',
        submitLabel: 'Cancel task',
        route: cancel,
    },
    delete: {
        title: (title: string) => `Delete ${title}?`,
        description: 'The task disappears from every list.',
        submitLabel: 'Delete task',
        route: destroy,
    },
};

/** The dialogs that change one task. */
export function TaskDialogs({
    task,
    dialog,
    onClose,
    onChanged,
    onReturnFocus,
}: Props) {
    const form = useForm({});

    function close() {
        form.clearErrors();
        onClose();
    }

    if (dialog === null) {
        return null;
    }

    if (dialog === 'edit') {
        return (
            <TaskFormDialog
                task={task}
                onClose={onClose}
                onSaved={() => onChanged(false)}
                onReturnFocus={onReturnFocus}
            />
        );
    }

    const { title, description, submitLabel, route } = confirmations[dialog];

    return (
        <FormDialog
            title={title(task.title)}
            description={description}
            submitLabel={submitLabel}
            isDestructive
            isProcessing={form.processing}
            error={fieldError(form.errors, 'task')}
            onSubmit={() =>
                form.submit(route(task.id), {
                    preserveScroll: true,
                    onSuccess: () => {
                        close();
                        onChanged(true);
                    },
                })
            }
            onClose={close}
            onReturnFocus={onReturnFocus}
        />
    );
}
