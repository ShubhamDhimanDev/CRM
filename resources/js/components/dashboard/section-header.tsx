import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type { SectionHeading } from '@/types';

type Props = {
    heading: SectionHeading;
    /** The number behind the section, with the list that holds them all. */
    count?: { value: number; label: string; href: string };
    /** Filters. */
    children?: ReactNode;
};

const number = new Intl.NumberFormat();

/** The heading of a dashboard section, its count and its filters. */
export function SectionHeader({ heading, count, children }: Props) {
    return (
        <div className="mb-4 flex flex-wrap items-center gap-x-7 gap-y-3">
            <h2 id={heading.id} className="text-2xl font-normal">
                {heading.label}
            </h2>
            {count && (
                <Link
                    href={count.href}
                    className="border-b border-foreground pb-0.5 text-sm text-muted-foreground transition-colors hover:text-foreground"
                >
                    <span className="text-base font-medium text-foreground tabular-nums">
                        {number.format(count.value)}
                    </span>{' '}
                    {count.label}
                </Link>
            )}
            {children}
        </div>
    );
}
