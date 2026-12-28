import { usePage } from '@inertiajs/react';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserMenuContent } from '@/components/user-menu-content';
import { useInitials } from '@/hooks/use-initials';

/** The account menu at the end of the top bar. */
export function NavUser() {
    const { auth } = usePage().props;
    const getInitials = useInitials();

    if (!auth.user) {
        return null;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                aria-label={`Account menu, ${auth.user.name}`}
                className="rounded-full shadow-panel transition-[box-shadow,scale] outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 active:scale-95"
                data-test="sidebar-menu-button"
            >
                <Avatar className="size-10 md:size-11">
                    <AvatarImage src={auth.user.avatar} alt="" />
                    <AvatarFallback className="bg-card text-sm font-medium text-card-foreground">
                        {getInitials(auth.user.name)}
                    </AvatarFallback>
                </Avatar>
            </DropdownMenuTrigger>
            <DropdownMenuContent className="w-64" align="end" sideOffset={8}>
                <UserMenuContent user={auth.user} />
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
