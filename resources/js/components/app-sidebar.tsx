import { Link } from '@inertiajs/react';
import AppLogo from '@/components/app-logo';
import { InstallAppButton } from '@/components/install-app-button';
import { NavMain } from '@/components/nav-main';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarTrigger,
    useSidebar,
} from '@/components/ui/sidebar';
import { useNavigation } from '@/hooks/use-navigation';
import { dashboard } from '@/routes';

/**
 * The main menu: a rail of round icons that opens to show the names, and a
 * sheet on a phone.
 */
export function AppSidebar() {
    const { groups } = useNavigation();
    const { isMobile, setOpenMobile } = useSidebar();

    return (
        <Sidebar collapsible="icon">
            <SidebarHeader className="px-4 pt-3 pb-4 group-data-[collapsible=icon]:items-center group-data-[collapsible=icon]:px-0">
                {isMobile ? (
                    <Link
                        href={dashboard()}
                        prefetch
                        className="flex min-w-0 items-center gap-3 rounded-full"
                        onClick={() => setOpenMobile(false)}
                    >
                        <AppLogo />
                    </Link>
                ) : (
                    <SidebarTrigger className="size-11 bg-card shadow-panel" />
                )}
            </SidebarHeader>

            <SidebarContent>
                <NavMain groups={groups} />
            </SidebarContent>

            <SidebarFooter className="px-2 pb-4">
                <InstallAppButton />
            </SidebarFooter>
        </Sidebar>
    );
}
