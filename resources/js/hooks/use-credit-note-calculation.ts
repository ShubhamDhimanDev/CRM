import { useHttp } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { calculate } from '@/actions/App/Modules/Billing/Http/Controllers/CreditNoteController';
import type { CreditNotePreview } from '@/types';

/** Waits for a pause in typing before it asks the server. */
const DELAY = 400;

/** What is credited with tax, by the id of the invoice line. */
export type CreditAmounts = Record<string, string>;

const isEmpty = (amounts: CreditAmounts) =>
    Object.values(amounts).every((amount) => amount.trim() === '');

/**
 * The tax and totals of a new credit note. The server works them out while
 * the user types, exactly as it does on issuing; until its answer comes the
 * last ones stay.
 */
export function useCreditNoteCalculation(invoiceId: number) {
    const [preview, setPreview] = useState<CreditNotePreview | null>(null);
    const [status, setStatus] = useState<'current' | 'updating' | 'failed'>(
        'current',
    );
    const [errors, setErrors] = useState<Record<string, string>>({});
    const request = useHttp<Record<string, never>, CreditNotePreview>({});
    const timer = useRef<number | undefined>(undefined);
    const latest = useRef(0);

    useEffect(() => () => window.clearTimeout(timer.current), []);

    function recalculate(amounts: CreditAmounts) {
        const number = ++latest.current;

        // An older, slower answer must not replace a newer one.
        const settle = (
            figures: CreditNotePreview | null,
            result: 'current' | 'failed' = 'current',
            found: Record<string, string> = {},
        ) => {
            if (latest.current === number) {
                setPreview(figures);
                setStatus(result);
                setErrors(found);
            }
        };

        window.clearTimeout(timer.current);

        if (isEmpty(amounts)) {
            settle(null);

            return;
        }

        setStatus('updating');
        timer.current = window.setTimeout(() => {
            request.transform(() => ({ amounts }));
            request
                .submit(calculate(invoiceId), {
                    onSuccess: (figures) => settle(figures),
                    onError: (refused) =>
                        settle(
                            null,
                            'current',
                            refused as Record<string, string>,
                        ),
                })
                .catch(() => settle(null, 'failed'));
        }, DELAY);
    }

    return { preview, status, errors, recalculate };
}
