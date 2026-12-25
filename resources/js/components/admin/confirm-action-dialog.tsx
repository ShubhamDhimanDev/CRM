import { useForm } from '@inertiajs/react';
import type { RouteDefinition } from '@/wayfinder';
import { FormDialog } from '@/components/admin/form-dialog';
import { fieldError } from '@/lib/form-errors';

type Props = {
    title: string;
    description: string;
    submitLabel: string;
    action: RouteDefinition<'post'>;
    /** The error key the server refuses with, if it can. */
    errorKey?: string;
    onClose: () => void;
    onReturnFocus: () => void;
};

/**
 * Asks before a change that takes something away, such as archiving, and shows
 * why the server refused, if it did.
 */
export function ConfirmActionDialog({
    title,
    description,
    submitLabel,
    action,
    errorKey,
    onClose,
    onReturnFocus,
}: Props) {
    const form = useForm({});

    return (
        <FormDialog
            title={title}
            description={description}
            submitLabel={submitLabel}
            isDestructive
            isProcessing={form.processing}
            error={errorKey && fieldError(form.errors, errorKey)}
            onSubmit={() =>
                form.submit(action, {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        />
    );
}
