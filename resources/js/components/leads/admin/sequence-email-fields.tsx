import { Trash2 } from 'lucide-react';
import { FormField } from '@/components/admin/form-field';
import { SelectField } from '@/components/admin/select-field';
import { MergeTextField } from '@/components/communications/admin/merge-text-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { controlProps } from '@/lib/form-errors';
import type { MergeFieldGroup, SequenceEmail } from '@/types';

/** An email while it is edited; `id` is null until it was saved. */
export type EditedSequenceEmail = {
    key: string;
    id: number | null;
    wait_value: string;
    wait_unit: SequenceEmail['wait_unit'];
    send_at: string;
    subject: string;
    body: string;
    sent: number;
    opened: number;
};

const UNITS = [
    { value: 'hours', label: 'Hours' },
    { value: 'days', label: 'Days' },
];

type Props = {
    email: EditedSequenceEmail;
    /** Counted from 1. */
    number: number;
    onChange: (change: Partial<EditedSequenceEmail>) => void;
    /** Null for the only email. */
    onRemove: (() => void) | null;
    /** By field, such as `subject`. */
    errorOf: (field: string) => string | undefined;
    mergeFields: MergeFieldGroup[];
    timezone: string;
    isReadOnly: boolean;
};

/** One email of a sequence: when it goes out and what it says. */
export function SequenceEmailFields({
    email,
    number,
    onChange,
    onRemove,
    errorOf,
    mergeFields,
    timezone,
    isReadOnly,
}: Props) {
    const id = `email-${email.key}`;

    return (
        <fieldset className="space-y-4 panel p-4">
            <legend className="sr-only">Email {number}</legend>
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="font-medium" aria-hidden="true">
                    Email {number}
                    {email.sent > 0 && (
                        <span className="ml-2 text-sm font-normal text-muted-foreground">
                            {email.sent} sent, {email.opened} opened
                        </span>
                    )}
                </p>
                {onRemove && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={onRemove}
                        disabled={isReadOnly}
                    >
                        <Trash2 aria-hidden="true" />
                        Remove
                        <span className="sr-only"> email {number}</span>
                    </Button>
                )}
            </div>

            <div className="grid gap-4 sm:grid-cols-3">
                <FormField
                    id={`${id}-wait`}
                    label="Send after"
                    error={errorOf('wait_value')}
                >
                    <Input
                        {...controlProps(`${id}-wait`, errorOf('wait_value'))}
                        type="number"
                        inputMode="numeric"
                        min={0}
                        value={email.wait_value}
                        onChange={(event) =>
                            onChange({ wait_value: event.target.value })
                        }
                        readOnly={isReadOnly}
                        required
                    />
                </FormField>
                <SelectField
                    id={`${id}-unit`}
                    label="Hours or days"
                    options={UNITS}
                    value={email.wait_unit}
                    onChange={(unit) =>
                        onChange({
                            wait_unit: unit === 'hours' ? 'hours' : 'days',
                        })
                    }
                    error={errorOf('wait_unit')}
                />
                {email.wait_unit === 'days' && (
                    <FormField
                        id={`${id}-at`}
                        label="At"
                        description={`Time in ${timezone}. Empty sends it at the time the deal entered the stage.`}
                        error={errorOf('send_at')}
                    >
                        <Input
                            {...controlProps(`${id}-at`, errorOf('send_at'))}
                            type="time"
                            value={email.send_at}
                            onChange={(event) =>
                                onChange({ send_at: event.target.value })
                            }
                            readOnly={isReadOnly}
                        />
                    </FormField>
                )}
            </div>

            <MergeTextField
                id={`${id}-subject`}
                label="Subject"
                value={email.subject}
                onChange={(subject) => onChange({ subject })}
                error={errorOf('subject')}
                mergeFields={mergeFields}
                isReadOnly={isReadOnly}
            />
            <MergeTextField
                id={`${id}-body`}
                label="Text"
                description={
                    <>
                        For bold write <code>**important**</code>, for a link{' '}
                        <code>[words](address)</code>. What prints when a field
                        is empty goes inside it:{' '}
                        <code>{'{{ contact.first_name | "there" }}'}</code>
                    </>
                }
                value={email.body}
                onChange={(body) => onChange({ body })}
                error={errorOf('body')}
                mergeFields={mergeFields}
                isMultiline
                isReadOnly={isReadOnly}
            />
        </fieldset>
    );
}
