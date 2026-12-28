import { useLayoutEffect, useRef } from 'react';
import type { ReactNode } from 'react';
import { prefersReducedMotion } from '@/lib/motion';
import { cn } from '@/lib/utils';

type Props = {
    /**
     * Names the page. The content comes in again only when it changes, so
     * not after a filter, a partial reload, a poll or a saved form.
     */
    id: string;
    /** For a part inside a page that already comes in as a whole. */
    skipsFirst?: boolean;
    className?: string;
    children: ReactNode;
};

/**
 * A short fade and rise of the page's content when another page opens. It
 * runs through the Web Animations API, which leaves no style behind: an
 * ancestor with a transform would move the board's dragged card and anything
 * with a fixed position. Inertia's own view transitions were not used because
 * the page takes no clicks while the browser shows its snapshots.
 */
export function PageTransition({
    id,
    skipsFirst = false,
    className,
    children,
}: Props) {
    const element = useRef<HTMLDivElement>(null);
    const shown = useRef<string | null>(skipsFirst ? id : null);

    useLayoutEffect(() => {
        if (shown.current === id) {
            return;
        }

        shown.current = id;

        if (!prefersReducedMotion()) {
            element.current?.animate(
                [
                    { opacity: 0, translate: '0 12px' },
                    { opacity: 1, translate: '0 0' },
                ],
                { duration: 230, easing: 'cubic-bezier(0.22, 1, 0.36, 1)' },
            );
        }
    }, [id]);

    return (
        <div ref={element} className={cn('min-w-0', className)}>
            {children}
        </div>
    );
}
