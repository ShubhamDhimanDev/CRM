import type { ReactNode } from 'react';

type Props = {
    title: string;
    description?: ReactNode;
    /** What to do about it, usually a button. */
    children?: ReactNode;
};

/** Shown in place of a list that has nothing in it. */
export function EmptyState({ title, description, children }: Props) {
    return (
        <div className="grid justify-items-center gap-3 panel-empty p-10 text-center text-sm">
            <p className="font-display text-lg">{title}</p>
            {description && (
                <p className="max-w-prose text-muted-foreground">
                    {description}
                </p>
            )}
            {children}
        </div>
    );
}
