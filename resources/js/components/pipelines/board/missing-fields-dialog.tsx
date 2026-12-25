import { useForm } from '@inertiajs/react';
import { stage as moveToStage } from '@/actions/App/Modules/Pipelines/Http/Controllers/DealMoveController';
import { FormDialog } from '@/components/admin/form-dialog';
import { RequiredDealFields } from '@/components/pipelines/deals/required-deal-fields';
import { BOARD_PROPS } from '@/hooks/use-board-moves';
import type { IncompleteMove } from '@/hooks/use-board-moves';
import { errorOutside, startingValues } from '@/lib/required-fields';
import type { CustomFieldLayoutItem } from '@/types';

type Props = {
    move: IncompleteMove;
    customFieldLayout: CustomFieldLayoutItem[];
    onClose: () => void;
    onReturnFocus: () => void;
};

/**
 * Asks for the fields a stage requires and moves the deal again with them,
 * in one request: either both are saved or neither.
 */
export function MissingFieldsDialog({
    move: { card, to, fields },
    customFieldLayout,
    onClose,
    onReturnFocus,
}: Props) {
    const form = useForm({
        stage_id: to.id,
        value: '',
        custom_fields: startingValues(customFieldLayout, fields),
    });

    return (
        <FormDialog
            title={`Move ${card.title} to ${to.name}`}
            description={`${to.name} needs ${fields.length === 1 ? 'this field' : 'these fields'} filled in first.`}
            submitLabel="Save and move"
            isProcessing={form.processing}
            error={errorOutside(form.errors, fields)}
            onSubmit={() =>
                form.submit(moveToStage(card.id), {
                    only: BOARD_PROPS,
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <RequiredDealFields
                fields={fields}
                customFieldLayout={customFieldLayout}
                value={form.data.value}
                customFields={form.data.custom_fields}
                errors={form.errors}
                onValueChange={(value) => form.setData('value', value)}
                onCustomFieldsChange={(values) =>
                    form.setData('custom_fields', values)
                }
            />
        </FormDialog>
    );
}
