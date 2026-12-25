import { useEffect, useEffectEvent, useRef } from 'react';
import type { RefObject } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

type Props = {
    /** Names the next page; changes after each page that loads. */
    cursor: string;
    isLoading: boolean;
    hasFailed: boolean;
    label: string;
    failedMessage: string;
    /** The element that scrolls; leave out for the page itself. */
    scroller?: RefObject<HTMLElement | null>;
    onLoad: () => void;
};

/**
 * The end of a list that loads more when it comes near. The button does the
 * same for anyone who does not scroll, and after a failed request.
 */
export function LoadMore({
    cursor,
    isLoading,
    hasFailed,
    label,
    failedMessage,
    scroller,
    onLoad,
}: Props) {
    const end = useRef<HTMLDivElement>(null);
    const loadAtEnd = useEffectEvent(onLoad);

    // A new observer per page reports at once whether the end is in view, so
    // short entries keep loading until the list is full.
    useEffect(() => {
        if (isLoading || hasFailed || end.current === null) {
            return;
        }

        const observer = new IntersectionObserver(
            (entries) => {
                if (entries.some((entry) => entry.isIntersecting)) {
                    loadAtEnd();
                }
            },
            { root: scroller?.current ?? null, rootMargin: '200px 0px' },
        );

        observer.observe(end.current);

        return () => observer.disconnect();
    }, [cursor, isLoading, hasFailed, scroller]);

    return (
        <div ref={end} className="pt-2 text-center">
            {hasFailed && (
                <p role="alert" className="pb-1 text-sm text-destructive">
                    {failedMessage}
                </p>
            )}
            <Button
                variant="ghost"
                size="sm"
                disabled={isLoading}
                onClick={onLoad}
            >
                {isLoading && <Spinner />}
                {hasFailed ? 'Try again' : label}
            </Button>
        </div>
    );
}
