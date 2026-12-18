import { Link, usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import type { AdminNavigationGroup } from '@/types';

type AdminPageProps = {
    adminNavigation?: AdminNavigationGroup[];
};

/**
 * The admin panel shell (DES-0002 "Admin panel"): a side menu built on the
 * server from the settings-section registry and the admin navigation items
 * the user may open (`adminNavigation`), stacked above the page on small
 * screens.
 */
export default function AdminLayout({ children }: PropsWithChildren) {
    const { adminNavigation = [] } = usePage<AdminPageProps>().props;
    const { isCurrentOrParentUrl } = useCurrentUrl();

    return (
        <div className="px-4 py-6">
            <Heading
                title="Admin"
                description="Manage the settings and modules of this workspace"
            />

            <div className="flex flex-col lg:flex-row lg:gap-12">
                <aside className="w-full lg:w-56 lg:shrink-0">
                    <nav className="flex flex-col gap-4" aria-label="Admin">
                        {adminNavigation.map((group) => (
                            <div
                                key={group.key}
                                className="flex flex-col gap-1"
                            >
                                <h3 className="px-3 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                    {group.label}
                                </h3>
                                {group.items.map((item) => {
                                    const isActive = isCurrentOrParentUrl(
                                        item.href,
                                    );

                                    return (
                                        <Button
                                            key={item.key}
                                            size="sm"
                                            variant="ghost"
                                            asChild
                                            className={cn(
                                                'w-full justify-start',
                                                isActive && 'bg-muted',
                                            )}
                                        >
                                            <Link
                                                href={item.href}
                                                prefetch={
                                                    !item.confirmsPassword
                                                }
                                                aria-current={
                                                    isActive
                                                        ? 'page'
                                                        : undefined
                                                }
                                            >
                                                {item.label}
                                            </Link>
                                        </Button>
                                    );
                                })}
                            </div>
                        ))}
                    </nav>
                </aside>

                <Separator className="my-6 lg:hidden" />

                <div className="min-w-0 flex-1 md:max-w-3xl">
                    <section className="space-y-8">{children}</section>
                </div>
            </div>
        </div>
    );
}
