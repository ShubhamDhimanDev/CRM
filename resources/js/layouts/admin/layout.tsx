import { Link, usePage } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import { PageTransition } from '@/components/page-transition';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useSlidingIndicator } from '@/hooks/use-sliding-indicator';
import { cn } from '@/lib/utils';
import type { AdminNavigationGroup } from '@/types';

type AdminPageProps = {
    adminNavigation?: AdminNavigationGroup[];
};

/**
 * The admin panel shell (DES-0002 "Admin panel"): a side menu built on the
 * server from the settings-section registry and the admin navigation items
 * the user may open (`adminNavigation`), and one menu button above the page
 * on small screens.
 */
export default function AdminLayout({ children }: PropsWithChildren) {
    const { component, props } = usePage<AdminPageProps>();
    const { adminNavigation = [] } = props;
    const { currentUrl, isCurrentOrParentUrl } = useCurrentUrl();
    const current = adminNavigation
        .flatMap(({ items }) => items)
        .find(({ href }) => isCurrentOrParentUrl(href));
    const menu = useSlidingIndicator<HTMLElement>(current?.href ?? null);

    return (
        <div className="px-4 py-5 md:px-6">
            <Heading
                title="Admin"
                description="Manage the settings and modules of this workspace"
            />

            <div className="flex flex-col gap-6 lg:flex-row lg:gap-10">
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button
                            variant="outline"
                            className="justify-between lg:hidden"
                        >
                            <span className="truncate">
                                <span className="sr-only">Admin menu: </span>
                                {current?.label ?? 'Admin menu'}
                            </span>
                            <ChevronDown aria-hidden="true" />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        align="start"
                        className="w-(--radix-dropdown-menu-trigger-width)"
                    >
                        {adminNavigation.map((group) => (
                            <DropdownMenuGroup key={group.key}>
                                <DropdownMenuLabel className="text-xs text-muted-foreground">
                                    {group.label}
                                </DropdownMenuLabel>
                                {group.items.map((item) => (
                                    <DropdownMenuItem key={item.key} asChild>
                                        <Link
                                            href={item.href}
                                            aria-current={
                                                item === current
                                                    ? 'page'
                                                    : undefined
                                            }
                                            className="w-full aria-[current]:bg-accent aria-[current]:font-medium"
                                        >
                                            {item.label}
                                        </Link>
                                    </DropdownMenuItem>
                                ))}
                            </DropdownMenuGroup>
                        ))}
                    </DropdownMenuContent>
                </DropdownMenu>

                <aside className="hidden lg:block lg:w-56 lg:shrink-0">
                    <nav
                        ref={menu}
                        className="flex flex-col gap-5"
                        aria-label="Admin"
                    >
                        {adminNavigation.map((group) => (
                            <div
                                key={group.key}
                                className="flex flex-col gap-0.5"
                            >
                                <h3 className="px-4 pb-1 font-sans text-xs font-medium text-muted-foreground">
                                    {group.label}
                                </h3>
                                {group.items.map((item) => {
                                    const isActive = isCurrentOrParentUrl(
                                        item.href,
                                    );

                                    return (
                                        <Link
                                            key={item.key}
                                            href={item.href}
                                            prefetch={!item.confirmsPassword}
                                            aria-current={
                                                isActive ? 'page' : undefined
                                            }
                                            className={cn(
                                                'relative flex h-10 items-center rounded-full px-4 text-sm transition-colors outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50',
                                                isActive
                                                    ? 'font-medium text-sidebar-primary-foreground'
                                                    : 'hover:bg-card',
                                            )}
                                        >
                                            {isActive && (
                                                <span
                                                    data-indicator
                                                    aria-hidden="true"
                                                    className="absolute inset-0 rounded-full bg-sidebar-primary"
                                                />
                                            )}
                                            <span className="relative truncate">
                                                {item.label}
                                            </span>
                                        </Link>
                                    );
                                })}
                            </div>
                        ))}
                    </nav>
                </aside>

                <PageTransition
                    id={`${component} ${currentUrl}`}
                    skipsFirst
                    className="flex-1 xl:max-w-5xl"
                >
                    <section
                        className={cn(
                            'space-y-8',
                            // One form; other pages bring their own cards.
                            component.includes('/admin/settings/') &&
                                'panel p-5 md:p-8',
                        )}
                    >
                        {children}
                    </section>
                </PageTransition>
            </div>
        </div>
    );
}
