import { usePage } from '@inertiajs/react';
import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppTopBar } from '@/components/app-top-bar';
import { PageTransition } from '@/components/page-transition';
import type { AppLayoutProps } from '@/types';

/** Pages with a side menu or list of their own, which stays still between them. */
function areaOf(component: string): string | null {
    if (component.startsWith('settings/')) {
        return 'settings';
    }

    // The list of chats stays still while another chat opens beside it.
    if (component === 'communications/chats') {
        return 'chats';
    }

    return component.includes('/admin/') ? 'admin' : null;
}

/**
 * The signed-in app: one light shell on the tinted canvas, with the top bar,
 * the menu rail and the page. On a phone the shell fills the screen.
 */
export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    const { component, url } = usePage();

    return (
        <AppShell variant="sidebar">
            <div className="flex min-h-svh flex-col bg-background md:min-h-[calc(100svh-1.5rem)] md:rounded-3xl md:shadow-floating/20">
                <AppTopBar breadcrumbs={breadcrumbs} />
                <div className="flex min-w-0 flex-1">
                    <AppSidebar />
                    <AppContent
                        variant="sidebar"
                        className="min-w-0 overflow-x-clip"
                    >
                        <PageTransition
                            id={
                                areaOf(component) ??
                                `${component} ${url.split('?')[0]}`
                            }
                            className="flex flex-1 flex-col"
                        >
                            {children}
                        </PageTransition>
                    </AppContent>
                </div>
            </div>
        </AppShell>
    );
}
