import { useForm } from '@inertiajs/react';
import { reopen } from '@/actions/App/Modules/Pipelines/Http/Controllers/DealCloseController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { controlProps, fieldError } from '@/lib/form-errors';
import type { DealDetails, StageOption } from '@/types';

type Props = {
    deal: DealDetails;
    /** The open stages of the deal's pipeline, in order. */
    stages: StageOption[];
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Puts a lost deal back in an open stage. */
export function ReopenDealDialog({
    deal,
    stages,
    onClose,
    onReturnFocus,
}: Props) {
    const form = useForm({ stage_id: stages.at(0)?.id ?? null });
    const stageError = fieldError(form.errors, 'stage_id');

    return (
        <FormDialog
            title={`Reopen ${deal.title}`}
            description="The timeline keeps the reason it was lost. Tasks that were cancelled stay cancelled."
            submitLabel="Reopen"
            isProcessing={form.processing}
            error={fieldError(form.errors, 'deal')}
            onSubmit={() =>
                form.submit(reopen(deal.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <FormField id="reopen-stage" label="Stage" error={stageError}>
                <Select
                    value={String(form.data.stage_id ?? '')}
                    onValueChange={(id) => form.setData('stage_id', Number(id))}
                >
                    <SelectTrigger
                        {...controlProps('reopen-stage', stageError)}
                        className="w-full"
                    >
                        <SelectValue placeholder="Choose a stage" />
                    </SelectTrigger>
                    <SelectContent>
                        {stages.map(({ id, name }) => (
                            <SelectItem key={id} value={String(id)}>
                                {name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </FormField>
        </FormDialog>
    );
}
