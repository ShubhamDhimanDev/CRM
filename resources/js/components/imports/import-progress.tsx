import { Link, useForm, usePoll } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import {
    cancel,
    index,
    resume,
} from '@/actions/App/Modules/Platform/Http/Controllers/ImportController';
import { ConfirmActionDialog } from '@/components/admin/confirm-action-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { fieldError } from '@/lib/form-errors';
import type { ImportRun } from '@/types';

const POLL_INTERVAL = 3000;

function headline(run: ImportRun): string {
    switch (run.status.value) {
        case 'running':
            return 'Importing';
        case 'completed':
            return 'The import is finished';
        case 'failed':
            return 'The import stopped';
        case 'cancelled':
            return 'The import was cancelled';
        default:
            return 'Waiting to start';
    }
}

/** How far a started import is, its counts, and the report at the end. */
export function ImportProgress({ run }: { run: ImportRun }) {
    const { counts } = run;
    const { start, stop } = usePoll(
        POLL_INTERVAL,
        { only: ['run'] },
        { autoStart: false },
    );
    const resuming = useForm({});
    const cancelButton = useRef<HTMLButtonElement>(null);
    const heading = useRef<HTMLHeadingElement>(null);
    const [isCancelling, setIsCancelling] = useState(false);
    const isAskingToCancel = isCancelling && run.isOpen;

    useEffect(() => {
        if (!run.isOpen) {
            return;
        }

        start();

        return stop;
    }, [run.isOpen, start, stop]);

    const facts = [
        { label: 'Created', count: counts.created },
        { label: 'Updated', count: counts.updated },
        { label: 'Rejected', count: counts.rejected },
    ];

    return (
        <section
            aria-labelledby="import-status"
            className="max-w-xl space-y-5 rounded-lg border p-4 sm:p-6"
        >
            <div className="space-y-2">
                <h2
                    ref={heading}
                    id="import-status"
                    tabIndex={-1}
                    aria-live="polite"
                    className="text-base font-medium outline-none"
                >
                    {headline(run)}
                </h2>
                {run.failureReason && (
                    <p className="text-sm">{run.failureReason}</p>
                )}
                {counts.processed > 0 || run.isOpen ? (
                    <>
                        <progress
                            max={counts.total}
                            value={counts.processed}
                            aria-label="Rows handled"
                            className="h-2 w-full accent-primary"
                        />
                        <p className="text-sm text-muted-foreground tabular-nums">
                            {counts.processed.toLocaleString()} of{' '}
                            {counts.total.toLocaleString()} rows
                        </p>
                    </>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        Nothing was imported.
                    </p>
                )}
            </div>

            {counts.processed > 0 && (
                <dl className="grid grid-cols-3 gap-4">
                    {facts.map(({ label, count }) => (
                        <div key={label}>
                            <dt className="text-sm text-muted-foreground">
                                {label}
                            </dt>
                            <dd className="text-lg font-medium tabular-nums">
                                {count.toLocaleString()}
                            </dd>
                        </div>
                    ))}
                </dl>
            )}

            {run.isOpen && (
                <p className="text-sm text-muted-foreground">
                    You can leave this page. You get a notification when it is
                    finished.
                </p>
            )}
            {run.reportUrl && (
                <p className="text-sm text-muted-foreground">
                    The report lists every row with its result, and why a row
                    was rejected. Correct those rows and import them again. It
                    is kept for 7 days.
                </p>
            )}

            <InputError
                role="alert"
                message={fieldError(resuming.errors, 'import')}
            />
            <div className="flex flex-wrap gap-2">
                {run.reportUrl && (
                    <Button asChild>
                        <a href={run.reportUrl} download>
                            <Download aria-hidden="true" />
                            Download the report
                        </a>
                    </Button>
                )}
                {run.canResume && (
                    <Button
                        variant="outline"
                        disabled={resuming.processing}
                        onClick={() =>
                            resuming.submit(resume(run.id), {
                                preserveScroll: true,
                            })
                        }
                    >
                        {resuming.processing && <Spinner />}
                        Go on where it stopped
                    </Button>
                )}
                {run.isOpen ? (
                    <Button
                        ref={cancelButton}
                        variant="outline"
                        onClick={() => setIsCancelling(true)}
                    >
                        Cancel the import
                    </Button>
                ) : (
                    <Button variant="outline" asChild>
                        <Link href={index()}>Import another file</Link>
                    </Button>
                )}
            </div>

            {isAskingToCancel && (
                <ConfirmActionDialog
                    title="Cancel this import?"
                    description="The other rows are not imported. Rows that were already imported stay."
                    submitLabel="Cancel the import"
                    action={cancel(run.id)}
                    onClose={() => setIsCancelling(false)}
                    onReturnFocus={() =>
                        (cancelButton.current ?? heading.current)?.focus()
                    }
                />
            )}
        </section>
    );
}
