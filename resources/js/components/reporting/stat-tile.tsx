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
        <div className="@container flex min-w-0 flex-col gap-2 panel p-5">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="order-first text-display text-[clamp(1.5rem,14cqw,2.25rem)]">
                {value}
            </dd>
            {children && (
                <dd className="text-sm text-muted-foreground">{children}</dd>
            )}
            {link && (
                <dd className="mt-auto pt-2 text-sm">
                    <Link
                        href={link.href}
                        className="font-medium underline decoration-input underline-offset-4 transition-colors hover:decoration-current"
                    >
                        {link.label}
                    </Link>
                </dd>
            )}
        </div>
    );
}
