import { useForm } from '@inertiajs/react';
import { update } from '@/actions/App/Modules/Pipelines/Http/Controllers/DealController';
import { FormDialog } from '@/components/admin/form-dialog';
import { DealFields } from '@/components/pipelines/deals/deal-fields';
import type { DealFieldValues } from '@/components/pipelines/deals/deal-fields';
import { editableAmount } from '@/lib/money';
import type { CustomFieldLayoutItem, DealDetails } from '@/types';

type Props = {
    deal: DealDetails;
    customFieldLayout: CustomFieldLayoutItem[];
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Changes a deal's title, value, priority, custom fields and tags. */
export function EditDealDialog({
    deal,
    customFieldLayout,
    onClose,
    onReturnFocus,
}: Props) {
    const form = useForm<DealFieldValues>({
        title: deal.title,
        value: editableAmount(deal.value),
        priority: deal.priority,
        custom_fields: deal.customFields,
        tags: deal.tags.map(({ name }) => name),
    });

    return (
        <FormDialog
            title={`Edit ${deal.title}`}
            description="Changes are saved together."
            submitLabel="Save"
            isProcessing={form.processing}
            onSubmit={() =>
                form.submit(update(deal.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <DealFields
                values={form.data}
                errors={form.errors}
                customFieldLayout={customFieldLayout}
                isTitleRequired
                onChange={(changes) =>
                    form.setData((data) => ({ ...data, ...changes }))
                }
            />
        </FormDialog>
    );
}
