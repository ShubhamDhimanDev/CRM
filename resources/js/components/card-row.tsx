import type { ReactNode } from 'react';

/**
 * Cards in one row that scrolls sideways, with the last one cut off so it
 * shows that there are more. The links in the cards take the focus.
 */
export function CardRow({
    label,
    children,
}: {
    label: string;
    children: ReactNode;
}) {
    return (
        <ul
            aria-label={label}
            className="-mx-4 scrollbar-none flex stagger-children snap-x scroll-px-4 gap-4 overflow-x-auto px-4 pt-1.5 pb-6 md:-mx-6 md:scroll-px-6 md:px-6"
        >
            {children}
        </ul>
    );
}
