import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** A labelled value in a `<dl>` on a record page. */
export function Detail({
    label,
    children,
}: {
    label: string;
    children: ReactNode;
}) {
    return (
        <div className="min-w-0 text-sm">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="mt-0.5 break-words">{children}</dd>
        </div>
    );
}

/** The two columns of a record page on a wide screen; one below that. */
export function RecordColumns({
    isLeadingNarrow = false,
    children,
}: {
    /** Whether the first column is the side column, not the last. */
    isLeadingNarrow?: boolean;
    children: ReactNode;
}) {
    return (
        <div
            className={cn(
                'grid items-start gap-6',
                isLeadingNarrow
                    ? 'xl:grid-cols-[minmax(0,2fr)_minmax(0,5fr)]'
                    : 'xl:grid-cols-[minmax(0,5fr)_minmax(0,4fr)]',
            )}
        >
            {children}
        </div>
    );
}

/** One of the columns of `RecordColumns`. */
export function RecordColumn({ children }: { children: ReactNode }) {
    return <div className="min-w-0 space-y-6">{children}</div>;
}

/** A part of a record page with its heading. */
export function Section({
    id,
    title,
    children,
}: {
    id: string;
    title: string;
    children: ReactNode;
}) {
    return (
        <section
            aria-labelledby={id}
            className="@container space-y-4 panel p-5 md:p-6"
        >
            <h2 id={id} className="text-xl font-medium">
                {title}
            </h2>
            {children}
        </section>
    );
}
