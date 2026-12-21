import { Link, router } from '@inertiajs/react';
import { LogOut } from 'lucide-react';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { UserInfo } from '@/components/user-info';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { useNavigation } from '@/hooks/use-navigation';
import { logout } from '@/routes';
import { unsubscribeFromPush } from '@/lib/push-device';
import { toUrl } from '@/lib/utils';
import type { User } from '@/types';

type Props = {
    user: User;
};

export function UserMenuContent({ user }: Props) {
    const cleanup = useMobileNavigation();
    const { userItems } = useNavigation();

    const handleLogout = () => {
        cleanup();
        router.flushAll();
        void unsubscribeFromPush();
    };

    return (
        <>
            <DropdownMenuLabel className="p-0 font-normal">
                <div className="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                    <UserInfo user={user} showEmail={true} />
                </div>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            {userItems.length > 0 && (
                <>
                    <DropdownMenuGroup>
                        {userItems.map((item) => (
                            <DropdownMenuItem key={toUrl(item.href)} asChild>
                                <Link
                                    className="block w-full cursor-pointer"
                                    href={item.href}
                                    prefetch
                                    onClick={cleanup}
                                >
                                    {item.icon && (
                                        <item.icon className="mr-2" />
                                    )}
                                    {item.title}
                                </Link>
                            </DropdownMenuItem>
                        ))}
                    </DropdownMenuGroup>
                    <DropdownMenuSeparator />
                </>
            )}
            <DropdownMenuItem asChild>
                <Link
                    className="block w-full cursor-pointer"
                    href={logout()}
                    as="button"
                    onClick={handleLogout}
                    data-test="logout-button"
                >
                    <LogOut className="mr-2" />
                    Log out
                </Link>
            </DropdownMenuItem>
        </>
    );
}
