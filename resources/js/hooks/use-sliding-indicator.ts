import { useLayoutEffect, useRef } from 'react';
import type { RefObject } from 'react';
import { prefersReducedMotion } from '@/lib/motion';

type Place = { key: string; left: number; top: number; width: number };

/**
 * Lets the mark behind the active item of a menu slide over from the item
 * that was active before. Each item draws its own mark (`data-indicator`)
 * while it is active, so the menu is right without this animation too.
 */
export function useSlidingIndicator<TElement extends HTMLElement>(
    activeKey: string | null,
): RefObject<TElement | null> {
    const container = useRef<TElement>(null);
    const last = useRef<Place | null>(null);

    useLayoutEffect(() => {
        const mark =
            container.current?.querySelector<HTMLElement>('[data-indicator]');

        if (!container.current || !mark || activeKey === null) {
            last.current = null;

            return;
        }

        const outer = container.current.getBoundingClientRect();
        const box = mark.getBoundingClientRect();
        const place = {
            key: activeKey,
            left: box.left - outer.left,
            top: box.top - outer.top,
            width: box.width,
        };
        const from = last.current;

        last.current = place;

        if (from && from.key !== activeKey && !prefersReducedMotion()) {
            mark.animate(
                [
                    {
                        translate: `${from.left - place.left}px ${from.top - place.top}px`,
                        width: `${from.width}px`,
                    },
                    { translate: '0 0', width: `${place.width}px` },
                ],
                { duration: 320, easing: 'cubic-bezier(0.22, 1, 0.36, 1)' },
            );
        }
    }, [activeKey]);

    return container;
}
