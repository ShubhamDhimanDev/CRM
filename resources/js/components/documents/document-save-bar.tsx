import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Money } from '@/components/money';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { DocumentBuilder } from '@/hooks/use-document-builder';

type Props = {
    builder: DocumentBuilder;
    currency: string;
    /** A server error that belongs to no field. */
    error?: string;
    /** The way on from the form, next to the save button. */
    children: ReactNode;
};

/** The bar at the bottom of the form: the total, its state and saving. */
export function DocumentSaveBar({ builder, currency, error, children }: Props) {
    const { calculation, hasChanges, isSaving, values } = builder;

    return (
        <div className="sticky bottom-3 z-20 space-y-2 rounded-3xl bg-popover px-5 py-3 text-popover-foreground shadow-floating">
            <InputError role="alert" message={error} />
            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                <div className="min-w-0 text-sm">
                    <p className="font-semibold">
                        Total{' '}
                        <Money
                            amount={calculation.totals.total}
                            currency={currency}
                        />
                    </p>
                    <div className="flex flex-wrap items-center gap-x-2 text-muted-foreground">
                        <p role="status">
                            {calculation.status === 'updating' &&
                                'Updating the totals…'}
                            {calculation.status === 'refused' &&
                                'Correct the marked fields to update the totals.'}
                            {calculation.status === 'failed' &&
                                'The totals could not be updated.'}
                            {calculation.status === 'current' &&
                                (hasChanges
                                    ? 'Not saved yet'
                                    : 'All changes saved')}
                        </p>
                        {calculation.status === 'failed' && (
                            <Button
                                type="button"
                                variant="link"
                                size="sm"
                                className="h-auto p-0"
                                onClick={() => calculation.recalculate(values)}
                            >
                                Try again
                            </Button>
                        )}
                    </div>
                </div>
                <div className="flex flex-wrap gap-2">
                    {children}
                    <Button type="submit" disabled={isSaving}>
                        {isSaving && <Spinner />}
                        Save draft
                    </Button>
                </div>
            </div>
        </div>
    );
}
