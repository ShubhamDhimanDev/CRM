import { Head, Link, useForm } from '@inertiajs/react';
import { useRef } from 'react';
import type { FormEvent } from 'react';
import {
    index,
    show,
    store,
} from '@/actions/App/Modules/Platform/Http/Controllers/ImportController';
import { FormField } from '@/components/admin/form-field';
import { SelectField } from '@/components/admin/select-field';
import { ListCell } from '@/components/data-table/list-cell';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { controlProps } from '@/lib/form-errors';
import type { ImportsIndexPageProps } from '@/types';

/** Uploads a CSV file and lists the user's own imports. */
export default function ImportsIndex({
    importers,
    selected,
    limits,
    runs,
}: ImportsIndexPageProps) {
    const form = useForm<{ importer: string; file: File | null }>({
        importer: selected,
        file: null,
    });
    const fileInput = useRef<HTMLInputElement>(null);

    function submit(event: FormEvent) {
        event.preventDefault();

        // Said at once instead of after a long upload.
        if ((form.data.file?.size ?? 0) > limits.megabytes * 1024 * 1024) {
            form.setError(
                'file',
                `The file is larger than ${limits.megabytes} MB.`,
            );
            fileInput.current?.focus();

            return;
        }

        form.submit(store(), {
            preserveScroll: true,
            onError: () => fileInput.current?.focus(),
        });
    }

    return (
        <>
            <Head title="Imports" />
            <div className="mx-auto w-full max-w-4xl space-y-8 px-4 py-6">
                <Heading
                    title="Import from a CSV file"
                    description="Upload a file, choose where its columns go and start. Nothing is imported before that."
                />

                <form onSubmit={submit} className="grid max-w-xl gap-5">
                    {importers.length > 1 && (
                        <SelectField
                            id="import-kind"
                            label="What to import"
                            options={importers.map(({ key, label }) => ({
                                value: key,
                                label,
                            }))}
                            value={form.data.importer}
                            onChange={(key) =>
                                key && form.setData('importer', key)
                            }
                            error={form.errors.importer}
                        />
                    )}
                    <FormField
                        id="import-file"
                        label="File"
                        description={`The first row holds the column names. Up to ${limits.megabytes} MB and ${limits.rows.toLocaleString()} rows. In Excel, save the sheet as "CSV UTF-8".`}
                        error={form.errors.file}
                    >
                        <Input
                            {...controlProps('import-file', form.errors.file)}
                            ref={fileInput}
                            type="file"
                            accept=".csv,.txt,text/csv,text/plain"
                            required
                            onChange={(event) =>
                                form.setData(
                                    'file',
                                    event.target.files?.[0] ?? null,
                                )
                            }
                        />
                    </FormField>
                    {form.progress && (
                        <progress
                            value={form.progress.percentage}
                            max={100}
                            className="h-2 w-full accent-primary"
                            aria-label="Upload progress"
                        />
                    )}
                    <div>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            Upload the file
                        </Button>
                    </div>
                </form>

                {runs.length > 0 && (
                    <section
                        aria-labelledby="recent-imports"
                        className="space-y-3"
                    >
                        <h2
                            id="recent-imports"
                            className="text-base font-medium"
                        >
                            Your recent imports
                        </h2>
                        <ul className="divide-y rounded-lg border">
                            {runs.map((run) => (
                                <li
                                    key={run.id}
                                    className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 p-3 text-sm sm:px-4"
                                >
                                    <div className="min-w-0">
                                        <Link
                                            href={show(run.id)}
                                            className="font-medium break-words underline-offset-4 hover:underline"
                                        >
                                            {run.fileName}
                                        </Link>
                                        <p className="text-muted-foreground">
                                            {run.importer} ·{' '}
                                            <ListCell
                                                type="date"
                                                value={run.createdAt}
                                            />
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-3">
                                        {run.counts.processed > 0 && (
                                            <span className="text-muted-foreground tabular-nums">
                                                {run.counts.created.toLocaleString()}{' '}
                                                created,{' '}
                                                {run.counts.updated.toLocaleString()}{' '}
                                                updated,{' '}
                                                {run.counts.rejected.toLocaleString()}{' '}
                                                rejected
                                            </span>
                                        )}
                                        <Badge variant="outline">
                                            {run.status.label}
                                        </Badge>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </>
    );
}

ImportsIndex.layout = {
    breadcrumbs: [{ title: 'Imports', href: index() }],
};
