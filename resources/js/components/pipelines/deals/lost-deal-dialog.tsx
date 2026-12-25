import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import {
    lost,
    reasons as lostReasons,
} from '@/actions/App/Modules/Pipelines/Http/Controllers/DealCloseController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { RequiredDealFields } from '@/components/pipelines/deals/required-deal-fields';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { Textarea } from '@/components/ui/textarea';
import { useLoaded } from '@/hooks/use-loaded';
import { controlProps, fieldError } from '@/lib/form-errors';
import {
    errorOutside,
    missingFields,
    startingValues,
} from '@/lib/required-fields';
import type {
    ClosingDeal,
    CustomFieldFormValues,
    CustomFieldLayoutItem,
    LostReasonOption,
} from '@/types';

type Props = {
    deal: ClosingDeal;
    /** The deal fields the lost stage may have to ask for. */
    customFieldLayout: CustomFieldLayoutItem[];
    /** The page's props to bring up to date; leave out for all of them. */
    only?: string[];
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Closes a deal as lost for a reason, with a note when the reason asks for one. */
export function LostDealDialog({
    deal,
    customFieldLayout,
    only,
    onClose,
    onReturnFocus,
}: Props) {
    const [fields, setFields] = useState<string[]>([]);
    const { data, hasFailed } = useLoaded<{ reasons: LostReasonOption[] }>(
        lostReasons(),
    );
    const form = useForm({
        lost_reason_id: null as number | null,
        lost_note: '',
        value: '',
        custom_fields: {} as CustomFieldFormValues,
    });
    const reasons = data?.reasons;
    const needsNote =
        reasons?.find(({ id }) => id === form.data.lost_reason_id)
            ?.requiresNote ?? false;
    const reasonError = fieldError(form.errors, 'lost_reason_id');
    const noteError = fieldError(form.errors, 'lost_note');

    /** Asks for the fields the server says are missing, next to the others. */
    function askFor(errors: object) {
        const added = missingFields(errors).filter(
            (field) => !fields.includes(field),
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
            title={`Mark ${deal.title} as lost`}
            description="Its open tasks are cancelled. The timeline keeps the reason and the note."
            submitLabel="Mark as lost"
            isProcessing={form.processing || !reasons || reasons.length === 0}
            error={
                hasFailed
                    ? 'The reasons could not be loaded. Close this and try again.'
                    : errorOutside(form.errors, [
                          'lost_reason_id',
                          'lost_note',
                          ...fields,
                      ])
            }
            onSubmit={() =>
                form.submit(lost(deal.id), {
                    only,
                    preserveScroll: true,
                    onSuccess: onClose,
                    onError: askFor,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            {reasons === undefined ? (
                !hasFailed && (
                    <div role="status">
                        <span className="sr-only">Loading the reasons</span>
                        <Skeleton className="h-9" />
                    </div>
                )
            ) : reasons.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    There are no reasons to choose from. An admin adds them
                    under Lost reasons.
                </p>
            ) : (
                <FormField id="lost-reason" label="Reason" error={reasonError}>
                    <Select
                        value={
                            form.data.lost_reason_id === null
                                ? ''
                                : String(form.data.lost_reason_id)
                        }
                        onValueChange={(id) =>
                            form.setData('lost_reason_id', Number(id))
                        }
                    >
                        <SelectTrigger
                            {...controlProps('lost-reason', reasonError)}
                            className="w-full"
                        >
                            <SelectValue placeholder="Choose a reason" />
                        </SelectTrigger>
                        <SelectContent>
                            {reasons.map(({ id, label }) => (
                                <SelectItem key={id} value={String(id)}>
                                    {label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </FormField>
            )}
            <FormField
                id="lost-note"
                label={needsNote ? 'Note' : 'Note (optional)'}
                error={noteError}
            >
                <Textarea
                    {...controlProps('lost-note', noteError)}
                    maxLength={1000}
                    required={needsNote}
                    value={form.data.lost_note}
                    onChange={(event) =>
                        form.setData('lost_note', event.target.value)
                    }
                />
            </FormField>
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
