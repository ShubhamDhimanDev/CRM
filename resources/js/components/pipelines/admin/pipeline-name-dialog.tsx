import { useForm } from '@inertiajs/react';
import {
    store,
    update,
} from '@/actions/App/Modules/Pipelines/Http/Controllers/Admin/PipelineController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { Input } from '@/components/ui/input';
import { controlProps, fieldError } from '@/lib/form-errors';
import type { AdminPipeline } from '@/types';

type Props = {
    /** The pipeline to rename; leave out to add one. */
    pipeline?: AdminPipeline;
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Adds a pipeline (it starts with New, Won and Lost) or renames one. */
export function PipelineNameDialog({
    pipeline,
    onClose,
    onReturnFocus,
}: Props) {
    const form = useForm({ name: pipeline?.name ?? '' });

    return (
        <FormDialog
            title={pipeline ? `Rename ${pipeline.name}` : 'Add a pipeline'}
            description={
                pipeline
                    ? 'The new name shows on the board and in filters.'
                    : 'A new pipeline starts with the stages New, Won and Lost. Add and rename stages afterwards.'
            }
            submitLabel={pipeline ? 'Save' : 'Add pipeline'}
            isProcessing={form.processing}
            error={
                fieldError(form.errors, 'pipeline') ??
                fieldError(form.errors, 'stages')
            }
            onSubmit={() =>
                form.submit(pipeline ? update(pipeline.id) : store(), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <FormField id="pipeline-name" label="Name" error={form.errors.name}>
                <Input
                    {...controlProps('pipeline-name', form.errors.name)}
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    maxLength={100}
                    required
                />
            </FormField>
        </FormDialog>
    );
}
