import { usePage } from '@inertiajs/react';
import { Shield } from 'lucide-react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { iconFor } from '@/lib/icons';
import { index as adminIndex } from '@/routes/admin';
import type { NavItem, NavigationLink } from '@/types';

export type NavGroup = {
    title: string | null;
    items: NavItem[];
};

export type UseNavigationReturn = {
    /** Main menu groups, with an "Administration" group when the user has admin pages. */
    groups: NavGroup[];
    /** Every main menu item, flattened (for the header layout). */
    mainItems: NavItem[];
    /** User menu items. */
    userItems: NavItem[];
};

function toNavItem(link: NavigationLink): NavItem {
    return { title: link.label, href: link.href, icon: iconFor(link.icon) };
}

/**
 * The menus built on the server (`navigation` shared prop, DES-0002), as
 * the `NavItem`s the sidebar, header and user menu render.
 */
export function useNavigation(): UseNavigationReturn {
    const { navigation } = usePage().props;
    const { isCurrentOrParentUrl } = useCurrentUrl();

    const groups: NavGroup[] = (navigation?.main ?? []).map((group) => ({
        title: group.label,
        items: group.items.map(toNavItem),
    }));

    if (navigation?.hasAdmin) {
        groups.push({
            title: 'Administration',
            items: [
                {
                    title: 'Admin',
                    href: adminIndex(),
                    icon: Shield,
                    isActive: isCurrentOrParentUrl(adminIndex()),
                },
            ],
        });
    }

    return {
        groups,
        mainItems: groups.flatMap((group) => group.items),
        userItems: (navigation?.user ?? []).map(toNavItem),
    };
}
