import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { won } from '@/actions/App/Modules/Pipelines/Http/Controllers/DealCloseController';
import { FormDialog } from '@/components/admin/form-dialog';
import { MoneyField } from '@/components/money-field';
import { RequiredDealFields } from '@/components/pipelines/deals/required-deal-fields';
import { fieldError } from '@/lib/form-errors';
import { editableAmount } from '@/lib/money';
import {
    errorOutside,
    missingFields,
    startingValues,
} from '@/lib/required-fields';
import type {
    ClosingDeal,
    CustomFieldFormValues,
    CustomFieldLayoutItem,
} from '@/types';

type Props = {
    deal: ClosingDeal;
    /** The deal fields the won stage may have to ask for. */
    customFieldLayout: CustomFieldLayoutItem[];
    /** The page's props to bring up to date; leave out for all of them. */
    only?: string[];
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Closes a deal as won with its final value. */
export function WonDealDialog({
    deal,
    customFieldLayout,
    only,
    onClose,
    onReturnFocus,
}: Props) {
    const [fields, setFields] = useState<string[]>([]);
    const form = useForm({
        value: editableAmount(deal.value),
        custom_fields: {} as CustomFieldFormValues,
    });
    const valueError = fieldError(form.errors, 'value');

    /** Asks for the fields the server says are missing, next to the others. */
    function askFor(errors: object) {
        const added = missingFields(errors).filter(
            (field) => !fields.includes(field) && field !== 'value',
        );

        setFields([...fields, ...added]);
        form.setData((data) => ({
            ...data,
            custom_fields: {
                ...startingValues(customFieldLayout, added),
                ...data.custom_fields,
            },
        }));
    }

    return (
        <FormDialog
            title={`Mark ${deal.title} as won`}
            description="Its open tasks are cancelled. This cannot be undone."
            submitLabel="Mark as won"
            isProcessing={form.processing}
            error={errorOutside(form.errors, ['value', ...fields])}
            onSubmit={() =>
                form.submit(won(deal.id), {
                    only,
                    preserveScroll: true,
                    onSuccess: onClose,
                    onError: askFor,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <MoneyField
                id="won-value"
                label="Final value"
                error={valueError}
                description="What the customer agreed to pay. 0 is allowed."
                required
                value={form.data.value}
                onChange={(value) => form.setData('value', value)}
            />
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
