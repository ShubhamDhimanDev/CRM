import { Link } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import { useSlidingIndicator } from '@/hooks/use-sliding-indicator';
import { cn, toUrl } from '@/lib/utils';

type LinkTarget = NonNullable<ComponentProps<typeof Link>['href']>;

type Props = {
    /** What the pages are, for screen readers. */
    label: string;
    items: { title: string; href: LinkTarget }[];
    /** The address of the page that is open. */
    current: LinkTarget | null;
    className?: string;
};

/** Links between the pages of one area, as a row of pills. */
export function PillNav({ label, items, current, className }: Props) {
    const active = current === null ? null : toUrl(current);
    const row = useSlidingIndicator<HTMLElement>(active);

    return (
        <nav
            ref={row}
            aria-label={label}
            className={cn(
                '-mx-4 scrollbar-none flex gap-1 overflow-x-auto px-4 py-1',
                className,
            )}
        >
            {items.map(({ title, href }) => {
                const url = toUrl(href);
                const isActive = url === active;

                return (
                    <Link
                        key={url}
                        href={href}
                        aria-current={isActive ? 'page' : undefined}
                        className={cn(
                            'relative flex h-10 shrink-0 items-center rounded-full px-5 text-sm transition-colors outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50',
                            isActive
                                ? 'font-medium text-sidebar-primary-foreground'
                                : 'bg-card hover:bg-accent',
                        )}
                    >
                        {isActive && (
                            <span
                                data-indicator
                                aria-hidden="true"
                                className="absolute inset-0 rounded-full bg-sidebar-primary"
                            />
                        )}
                        <span className="relative">{title}</span>
                    </Link>
                );
            })}
        </nav>
    );
}
