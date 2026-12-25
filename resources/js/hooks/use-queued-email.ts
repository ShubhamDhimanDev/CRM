import { usePoll } from '@inertiajs/react';
import { useEffect } from 'react';

/** How often the page asks whether a queued email went out. */
const EMAIL_POLL_MS = 15_000;

/**
 * Looks again while the email waits, because it can still fail.
 *
 * @param only The props that say so
 */
export function useQueuedEmail(isQueued: boolean, only: string[]): void {
    const { start, stop } = usePoll(
        EMAIL_POLL_MS,
        { only },
        { autoStart: false },
    );

    useEffect(() => {
        if (!isQueued) {
            return;
        }

        start();

        return stop;
    }, [isQueued, start, stop]);
}
