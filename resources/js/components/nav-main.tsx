import { Link } from '@inertiajs/react';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { NavGroup } from '@/hooks/use-navigation';
import { useSlidingIndicator } from '@/hooks/use-sliding-indicator';
import { toUrl } from '@/lib/utils';

export function NavMain({ groups }: { groups: NavGroup[] }) {
    const { isCurrentUrl } = useCurrentUrl();
    const { setOpenMobile } = useSidebar();
    const isActive = (item: NavGroup['items'][number]) =>
        item.isActive ?? isCurrentUrl(item.href);
    const active = groups.flatMap(({ items }) => items).find(isActive);
    const menu = useSlidingIndicator<HTMLElement>(
        active ? toUrl(active.href) : null,
    );

    return (
        <nav ref={menu} aria-label="Main" className="flex flex-col gap-4">
            {groups.map((group, groupIndex) => (
                <SidebarGroup
                    key={group.title ?? `group-${groupIndex}`}
                    className="px-3 py-0"
                >
                    {group.title && (
                        <SidebarGroupLabel>{group.title}</SidebarGroupLabel>
                    )}
                    <SidebarMenu>
                        {group.items.map((item) => (
                            <SidebarMenuItem key={toUrl(item.href)}>
                                {isActive(item) && (
                                    <span
                                        data-indicator
                                        aria-hidden="true"
                                        className="absolute inset-0 rounded-full bg-sidebar-primary"
                                    />
                                )}
                                <SidebarMenuButton
                                    asChild
                                    isActive={isActive(item)}
                                    tooltip={{ children: item.title }}
                                >
                                    <Link
                                        href={item.href}
                                        prefetch
                                        aria-current={
                                            isActive(item) ? 'page' : undefined
                                        }
                                        onClick={() => setOpenMobile(false)}
                                    >
                                        {item.icon && <item.icon />}
                                        <span>{item.title}</span>
                                    </Link>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        ))}
                    </SidebarMenu>
                </SidebarGroup>
            ))}
        </nav>
    );
}
