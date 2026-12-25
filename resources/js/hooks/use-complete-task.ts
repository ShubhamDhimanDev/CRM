import { useForm } from '@inertiajs/react';
import { toast } from 'sonner';
import { complete } from '@/actions/App/Modules/Activities/Http/Controllers/TaskController';
import { fieldError } from '@/lib/form-errors';
import type { Task } from '@/types';

export type UseCompleteTaskReturn = {
    isCompleting: boolean;
    completeTask: () => void;
};

/** Completes a task; a refusal, such as "already completed", is a toast. */
export function useCompleteTask(
    task: Task,
    onCompleted: () => void,
): UseCompleteTaskReturn {
    const form = useForm({});

    return {
        isCompleting: form.processing,
        completeTask: () =>
            form.submit(complete(task.id), {
                preserveScroll: true,
                onSuccess: onCompleted,
                onError: (errors) => {
                    toast.error(
                        fieldError(errors, 'task') ??
                            'The task could not be completed.',
                    );
                },
            }),
    };
}
