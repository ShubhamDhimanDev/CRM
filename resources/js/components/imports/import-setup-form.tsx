import { useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import {
    cancel,
    start,
} from '@/actions/App/Modules/Platform/Http/Controllers/ImportController';
import { ConfirmActionDialog } from '@/components/admin/confirm-action-dialog';
import { ColumnMapping } from '@/components/imports/column-mapping';
import { ImportOptions } from '@/components/imports/import-options';
import { ImportPreview } from '@/components/imports/import-preview';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { fieldError } from '@/lib/form-errors';
import type { ImportOptionValue, ImportRun, ImportSetup } from '@/types';

type FormValues = {
    mapping: (string | null)[];
    options: Record<string, ImportOptionValue>;
};

/** Maps the columns of an uploaded file, sets the options and starts it. */
export function ImportSetupForm({
    run,
    setup,
}: {
    run: ImportRun;
    setup: ImportSetup;
}) {
    const { preview, fields, identifyingFields, options } = setup;
    const form = useForm<FormValues>({
        mapping: preview.mapping,
        options: Object.fromEntries(
            options.map((option) => [option.key, option.default]),
        ),
    });
    const { errors } = form;
    const formElement = useRef<HTMLFormElement>(null);
    const cancelButton = useRef<HTMLButtonElement>(null);
    const [isCancelling, setIsCancelling] = useState(false);

    const { mapping } = form.data;
    const labelOf = (key: string) =>
        fields.find((field) => field.key === key)?.label ?? key;
    const isIdentified = identifyingFields.some((key) => mapping.includes(key));
    const missing = fields.filter(
        ({ key, isRequired }) => isRequired && !mapping.includes(key),
    );
    const formError =
        fieldError(errors, 'mapping') ?? fieldError(errors, 'import');

    useEffect(() => {
        if (Object.keys(errors).length > 0) {
            formElement.current
                ?.querySelector<HTMLElement>('[aria-invalid="true"]')
                ?.focus();
        }
    }, [errors]);

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit(start(run.id), { preserveScroll: 'errors' });
    }

    return (
        <>
            <form
                ref={formElement}
                onSubmit={submit}
                className="space-y-8"
                noValidate
            >
                <section
                    aria-labelledby="import-columns"
                    className="min-w-0 space-y-3"
                >
                    <div className="space-y-1">
                        <h2
                            id="import-columns"
                            className="text-base font-medium"
                        >
                            Match the columns
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Choose where each column goes. Columns with a known
                            name are filled in already.
                        </p>
                    </div>
                    <ColumnMapping
                        preview={preview}
                        fields={fields}
                        mapping={mapping}
                        errors={errors}
                        onChange={(next) => form.setData('mapping', next)}
                    />
                    <div aria-live="polite" className="space-y-1 text-sm">
                        {!isIdentified && (
                            <p>
                                Choose a column for at least one of:{' '}
                                {identifyingFields.map(labelOf).join(', ')}.
                            </p>
                        )}
                        {missing.length > 0 && (
                            <p>
                                New records need these fields, so rows without
                                them are rejected:{' '}
                                {missing.map(({ label }) => label).join(', ')}.
                            </p>
                        )}
                    </div>
                </section>

                <section
                    aria-labelledby="import-options"
                    className="min-w-0 space-y-3"
                >
                    <h2 id="import-options" className="text-base font-medium">
                        Options
                    </h2>
                    <ImportOptions
                        options={options}
                        values={form.data.options}
                        errors={errors}
                        onChange={(key, value) =>
                            form.setData('options', {
                                ...form.data.options,
                                [key]: value,
                            })
                        }
                    />
                </section>

                <section
                    aria-labelledby="import-preview"
                    className="min-w-0 space-y-3"
                >
                    <h2 id="import-preview" className="text-base font-medium">
                        {preview.rows.length < run.counts.total
                            ? `First ${preview.rows.length} of ${run.counts.total.toLocaleString()} rows`
                            : `All ${run.counts.total.toLocaleString()} rows`}
                    </h2>
                    <ImportPreview {...preview} />
                </section>

                <div className="space-y-3">
                    <InputError role="alert" message={formError} />
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="submit"
                            disabled={form.processing || !isIdentified}
                        >
                            {form.processing && <Spinner />}
                            Start the import
                        </Button>
                        <Button
                            ref={cancelButton}
                            type="button"
                            variant="outline"
                            onClick={() => setIsCancelling(true)}
                        >
                            Cancel
                        </Button>
                    </div>
                </div>
            </form>

            {isCancelling && (
                <ConfirmActionDialog
                    title="Cancel this import?"
                    description="Nothing has been imported yet. To import the file later, upload it again."
                    submitLabel="Cancel the import"
                    action={cancel(run.id)}
                    onClose={() => setIsCancelling(false)}
                    onReturnFocus={() => cancelButton.current?.focus()}
                />
            )}
        </>
    );
}
