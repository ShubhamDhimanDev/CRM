import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';

type Props = {
    label: string;
    value: ReactNode;
    /** What the figure is made of. */
    children?: ReactNode;
    link?: { href: string; label: string };
};

/** One figure of the dashboard. */
export function StatTile({ label, value, children, link }: Props) {
    return (
        <div className="flex min-w-0 flex-col gap-1 rounded-xl border bg-card p-4 text-card-foreground">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="text-2xl font-semibold break-words">{value}</dd>
            {children && (
                <dd className="text-sm text-muted-foreground">{children}</dd>
            )}
            {link && (
                <dd className="mt-auto pt-2 text-sm">
                    <Link
                        href={link.href}
                        className="underline underline-offset-4"
                    >
                        {link.label}
                    </Link>
                </dd>
            )}
        </div>
    );
}
