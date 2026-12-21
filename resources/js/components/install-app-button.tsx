import { Download } from 'lucide-react';
import { useState, useSyncExternalStore } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useBrand } from '@/hooks/use-brand';
import {
    currentInstallOption,
    promptToInstall,
    subscribeToInstallOption,
} from '@/lib/install-app';

/**
 * Offers to install the CRM as an app, in the sidebar. Hidden where that is
 * not possible and once it is installed.
 */
export function InstallAppButton() {
    const { name } = useBrand();
    const option = useSyncExternalStore(
        subscribeToInstallOption,
        currentInstallOption,
        () => 'none' as const,
    );
    const [isHelpOpen, setIsHelpOpen] = useState(false);

    if (option === 'none') {
        return null;
    }

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <SidebarMenuButton
                    tooltip="Install app"
                    onClick={() => {
                        if (option === 'share-menu') {
                            setIsHelpOpen(true);
                        } else {
                            void promptToInstall();
                        }
                    }}
                >
                    <Download aria-hidden="true" />
                    <span>Install app</span>
                </SidebarMenuButton>
            </SidebarMenuItem>

            <Dialog open={isHelpOpen} onOpenChange={setIsHelpOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Install {name}</DialogTitle>
                        <DialogDescription>
                            Put it on your home screen to open it like any other
                            app.
                        </DialogDescription>
                    </DialogHeader>
                    <ol className="list-decimal space-y-2 pl-5 text-sm">
                        <li>
                            Tap the Share button of your browser: the square
                            with an arrow pointing up.
                        </li>
                        <li>Choose “Add to Home Screen”.</li>
                        <li>Tap “Add”.</li>
                    </ol>
                </DialogContent>
            </Dialog>
        </SidebarMenu>
    );
}
