import { useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { update } from '@/actions/App/Modules/Platform/Http/Controllers/Admin/NumberingController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { SelectField } from '@/components/admin/select-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useFocusInvalid } from '@/hooks/use-focus-invalid';
import { documentNumber } from '@/lib/document-number';
import { controlProps } from '@/lib/form-errors';
import type { ListOption, NumberSequenceRow } from '@/types';

type Props = {
    sequence: NumberSequenceRow;
    resetPeriods: ListOption[];
};

/**
 * How one kind of document is numbered. Raising the next number is confirmed
 * first, because it cannot be undone.
 */
export function NumberSequenceForm({ sequence, resetPeriods }: Props) {
    const [isConfirming, setIsConfirming] = useState(false);
    const formElement = useRef<HTMLFormElement>(null);
    const saveButton = useRef<HTMLButtonElement>(null);

    const form = useForm({
        pattern: sequence.pattern,
        reset_period: sequence.resetPeriod,
        next_number: '',
    });

    useFocusInvalid(formElement, form.processing);

    const id = (field: string) => `${sequence.key.replace('.', '-')}-${field}`;
    const raised = form.data.next_number.trim();
    const isRaised = /^\d+$/.test(raised);
    const example = documentNumber(
        form.data.pattern,
        isRaised ? String(Number(raised)) : String(sequence.nextNumber),
        sequence,
    );

    function save() {
        form.submit(update(sequence.key), {
            preserveScroll: true,
            onSuccess: () => form.setData('next_number', ''),
            onFinish: () => setIsConfirming(false),
        });
    }

    /** To the field the server refused, if it did. */
    function returnFocus() {
        const refused = formElement.current?.querySelector<HTMLElement>(
            '[aria-invalid="true"]',
        );

        (refused ?? saveButton.current)?.focus();
    }

    function submit(event: FormEvent) {
        event.preventDefault();

        if (raised === '') {
            save();
        } else {
            setIsConfirming(true);
        }
    }

    return (
        <section
            aria-labelledby={id('heading')}
            className="rounded-lg border p-4"
        >
            <form
                ref={formElement}
                onSubmit={submit}
                className="space-y-6"
                autoComplete="off"
            >
                <div className="space-y-1">
                    <h2 id={id('heading')} className="font-medium">
                        {sequence.label}
                    </h2>
                    <p
                        aria-live="polite"
                        className="text-sm break-all text-muted-foreground"
                    >
                        {example === null ? (
                            'The pattern needs {SEQ} once, for the number itself.'
                        ) : (
                            <>
                                Next number:{' '}
                                <span className="font-medium text-foreground">
                                    {example}
                                </span>
                            </>
                        )}
                    </p>
                </div>

                <FormField
                    id={id('pattern')}
                    label="Pattern"
                    labelContext={sequence.label}
                    error={form.errors.pattern}
                    description="Text with the codes listed at the top of this page."
                >
                    <Input
                        {...controlProps(id('pattern'), form.errors.pattern)}
                        value={form.data.pattern}
                        onChange={(event) =>
                            form.setData('pattern', event.target.value)
                        }
                        maxLength={100}
                        spellCheck={false}
                        className="font-mono"
                        required
                    />
                </FormField>

                <div className="grid gap-6 sm:grid-cols-2">
                    <SelectField
                        id={id('reset_period')}
                        label="Start at 1 again"
                        description="A new period needs its year, or year and month, in the pattern."
                        options={resetPeriods}
                        value={form.data.reset_period}
                        onChange={(value) =>
                            value !== null &&
                            form.setData('reset_period', value)
                        }
                        error={form.errors.reset_period}
                    />

                    <FormField
                        id={id('next_number')}
                        label="Raise the next number to"
                        labelContext={sequence.label}
                        error={form.errors.next_number}
                        description={`It is ${sequence.nextNumber} now. Leave empty to go on from there. Numbers cannot go back.`}
                    >
                        <Input
                            {...controlProps(
                                id('next_number'),
                                form.errors.next_number,
                            )}
                            type="number"
                            inputMode="numeric"
                            min={sequence.nextNumber}
                            step={1}
                            value={form.data.next_number}
                            onChange={(event) =>
                                form.setData('next_number', event.target.value)
                            }
                        />
                    </FormField>
                </div>

                <Button
                    ref={saveButton}
                    type="submit"
                    disabled={form.processing}
                >
                    {form.processing && <Spinner />}
                    Save
                    <span className="sr-only"> {sequence.label}</span>
                </Button>
            </form>

            {isConfirming && (
                <FormDialog
                    title="Raise the next number?"
                    description={`The next number becomes ${example ?? raised}. You cannot go back to a lower number later.`}
                    submitLabel="Raise and save"
                    isProcessing={form.processing}
                    onSubmit={save}
                    onClose={() => setIsConfirming(false)}
                    onReturnFocus={returnFocus}
                />
            )}
        </section>
    );
}
