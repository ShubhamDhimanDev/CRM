import { usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';

/** How often the page asks whether the payment arrived, and for how long. */
const POLL_MS = 3_000;
const GIVE_UP_MS = 60_000;

/**
 * Looks again while a payment waits for the provider's confirmation.
 *
 * @param only The props that say so
 * @returns Whether it takes longer than usual, so the page no longer asks
 */
export function usePaymentConfirmation(
    isConfirming: boolean,
    only: string[],
): boolean {
    const [isSlow, setIsSlow] = useState(false);
    const { start, stop } = usePoll(POLL_MS, { only }, { autoStart: false });

    useEffect(() => {
        if (!isConfirming) {
            return;
        }

        start();

        const timeout = window.setTimeout(() => {
            stop();
            setIsSlow(true);
        }, GIVE_UP_MS);

        return () => {
            window.clearTimeout(timeout);
            stop();
        };
    }, [isConfirming, start, stop]);

    return isConfirming && isSlow;
}
