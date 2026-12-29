import { usePage } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import type { PropsWithChildren } from 'react';
import { AdminMenu } from '@/components/admin/admin-menu';
import Heading from '@/components/heading';
import { PageTransition } from '@/components/page-transition';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import type { AdminNavigationGroup } from '@/types';

type AdminPageProps = {
    adminNavigation?: AdminNavigationGroup[];
};

/**
 * The admin panel shell (DES-0002 "Admin panel"): a side menu built on the
 * server from the settings-section registry and the admin navigation items
 * the user may open (`adminNavigation`). On small screens a button above the
 * page opens the same menu in a sheet.
 */
export default function AdminLayout({ children }: PropsWithChildren) {
    const { component, props } = usePage<AdminPageProps>();
    const { adminNavigation = [] } = props;
    const { currentUrl, isCurrentOrParentUrl } = useCurrentUrl();
    const current = adminNavigation
        .flatMap(({ items }) => items)
        .find(({ href }) => isCurrentOrParentUrl(href));
    const [isMenuOpen, setIsMenuOpen] = useState(false);

    return (
        <div className="px-4 py-5 md:px-6">
            <Heading
                title="Admin"
                description="Manage the settings and modules of this workspace"
            />

            <div className="flex flex-col gap-6 lg:flex-row lg:gap-10">
                <Sheet open={isMenuOpen} onOpenChange={setIsMenuOpen}>
                    <SheetTrigger asChild>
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
                    </SheetTrigger>
                    <SheetContent
                        side="left"
                        className="w-[85%] gap-0"
                        onOpenAutoFocus={(event) => {
                            // Focus on the search field would open the keyboard.
                            event.preventDefault();
                            (event.currentTarget as HTMLElement).focus();
                        }}
                    >
                        <SheetHeader>
                            <SheetTitle>Admin menu</SheetTitle>
                            <SheetDescription className="sr-only">
                                The settings pages you can open
                            </SheetDescription>
                        </SheetHeader>
                        <div className="min-h-0 flex-1 overflow-y-auto px-4 pt-1 pb-6">
                            <AdminMenu
                                groups={adminNavigation}
                                current={current}
                                onNavigate={() => setIsMenuOpen(false)}
                            />
                        </div>
                    </SheetContent>
                </Sheet>

                {/* Stays in view beside a long page, and scrolls by itself. */}
                <aside className="sticky top-(--topbar-height) -m-1 scrollbar-none hidden max-h-[calc(100svh-var(--topbar-height)-1.5rem)] self-start overflow-y-auto p-1 lg:block lg:w-62 lg:shrink-0">
                    <AdminMenu groups={adminNavigation} current={current} />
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
