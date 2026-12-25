import { router, useForm, usePoll } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { resume } from '@/actions/App/Modules/Catalogue/Http/Controllers/PriceChangeController';
import { ListCell } from '@/components/data-table/list-cell';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useCurrency } from '@/hooks/use-currency';
import { describePriceChange } from '@/lib/catalogue';
import { fieldError } from '@/lib/form-errors';
import type { PriceChange } from '@/types';

const POLL_INTERVAL = 3000;

/** Asks how far the change is, and at the end for the list's new prices. */
function useProgress(isOpen: boolean): void {
    const { start, stop } = usePoll(
        POLL_INTERVAL,
        { only: ['priceChange'] },
        { autoStart: false },
    );
    const wasOpen = useRef(false);

    useEffect(() => {
        if (!isOpen) {
            if (wasOpen.current) {
                wasOpen.current = false;
                router.reload({ only: ['rows'] });
            }

            return;
        }

        wasOpen.current = true;
        start();

        return stop;
    }, [isOpen, start, stop]);
}

function headline({ status, isOpen }: PriceChange): string {
    if (isOpen) {
        return status.value === 'running'
            ? 'Changing prices'
            : 'The price change is waiting to start';
    }

    return status.value === 'failed'
        ? 'The price change stopped'
        : 'Last price change';
}

/** The latest bulk price change: a panel while it needs attention, else a line. */
export function PriceChangeProgress({ change }: { change: PriceChange }) {
    const { counts, isOpen } = change;
    const currency = useCurrency();
    const resuming = useForm({});

    useProgress(isOpen);

    const words = describePriceChange(
        change.target.label,
        change.operation.value,
        change.value,
        currency,
    );
    const changed =
        counts.changed === 1
            ? '1 price changed'
            : `${counts.changed.toLocaleString()} prices changed`;

    return (
        <section
            aria-labelledby="price-change"
            className={
                change.status.value === 'completed'
                    ? 'text-sm text-muted-foreground'
                    : 'max-w-xl space-y-3 rounded-lg border p-4 text-sm'
            }
        >
            <h2
                id="price-change"
                aria-live="polite"
                className={
                    change.status.value === 'completed'
                        ? 'inline font-medium'
                        : 'text-base font-medium'
                }
            >
                {headline(change)}
            </h2>
            {change.status.value === 'completed' ? (
                <p className="inline">
                    {' '}
                    – {words}. {changed} by {change.startedBy},{' '}
                    <ListCell type="date" value={change.finishedAt} />
                </p>
            ) : (
                <>
                    <p>
                        {words}. Started by {change.startedBy}.
                    </p>
                    {change.failureReason && <p>{change.failureReason}</p>}
                    <progress
                        max={counts.total}
                        value={counts.processed}
                        aria-label="Items handled"
                        className="h-2 w-full accent-primary"
                    />
                    <p className="text-muted-foreground tabular-nums">
                        {counts.processed.toLocaleString()} of{' '}
                        {counts.total.toLocaleString()} items, {changed}
                    </p>
                    {isOpen && (
                        <p className="text-muted-foreground">
                            You can leave this page; it goes on without you.
                        </p>
                    )}
                    <InputError
                        role="alert"
                        message={fieldError(resuming.errors, 'price_change')}
                    />
                    {change.canResume && (
                        <Button
                            variant="outline"
                            size="sm"
                            disabled={resuming.processing}
                            onClick={() =>
                                resuming.submit(resume(change.id), {
                                    preserveScroll: true,
                                })
                            }
                        >
                            {resuming.processing && <Spinner />}
                            Go on where it stopped
                        </Button>
                    )}
                </>
            )}
        </section>
    );
}
