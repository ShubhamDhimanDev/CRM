import type { ReactNode } from 'react';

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
            <dd className="break-words">{children}</dd>
        </div>
    );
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
        <section aria-labelledby={id} className="space-y-3">
            <h2 id={id} className="text-base font-medium">
                {title}
            </h2>
            {children}
        </section>
    );
}
