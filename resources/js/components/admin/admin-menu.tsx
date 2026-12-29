import { Link, router } from '@inertiajs/react';
import { ChevronDown, Search } from 'lucide-react';
import { useState } from 'react';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { useSlidingIndicator } from '@/hooks/use-sliding-indicator';
import { cn } from '@/lib/utils';
import type { AdminNavigationGroup, AdminNavigationLink } from '@/types';

type Props = {
    groups: AdminNavigationGroup[];
    /** The link of the page that is open. */
    current: AdminNavigationLink | undefined;
    /** Called when a link of the menu is followed. */
    onNavigate?: () => void;
};

const rowClass =
    'relative flex h-10 w-full shrink-0 lg:h-9 items-center rounded-full px-4 text-sm transition-colors outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50';

/** The groups with only the links that contain every word of the search. */
function searchGroups(
    groups: AdminNavigationGroup[],
    search: string,
): AdminNavigationGroup[] {
    const words = search.toLowerCase().split(/\s+/).filter(Boolean);

    return groups
        .map((group) => ({
            ...group,
            items: group.items.filter(({ label }) => {
                const text = `${group.label} ${label}`.toLowerCase();

                return words.every((word) => text.includes(word));
            }),
        }))
        .filter(({ items }) => items.length > 0);
}

/**
 * The menu of the admin panel: a search field, and the groups of pages with
 * one group open at a time, first the group of the page that is open. A
 * group of one page is a plain link.
 */
export function AdminMenu({ groups, current, onNavigate }: Props) {
    const currentGroup =
        groups.find(({ items }) => items.some((item) => item === current))
            ?.key ?? null;
    const [search, setSearch] = useState('');
    const [openGroup, setOpenGroup] = useState(currentGroup);
    const [lastGroup, setLastGroup] = useState(currentGroup);
    const menu = useSlidingIndicator<HTMLElement>(current?.href ?? null);

    if (currentGroup !== lastGroup) {
        setLastGroup(currentGroup);
        setOpenGroup(currentGroup);
    }

    const isSearching = search.trim() !== '';
    const found = isSearching ? searchGroups(groups, search) : [];
    const foundCount = found.reduce((sum, { items }) => sum + items.length, 0);

    const followed = () => {
        setSearch('');
        onNavigate?.();
    };

    const link = (item: AdminNavigationLink, className?: string) => (
        <MenuLink
            key={item.key}
            item={item}
            isActive={item === current}
            onClick={followed}
            className={className}
        />
    );

    return (
        <nav ref={menu} aria-label="Admin" className="flex flex-col gap-3">
            <form
                role="search"
                className="sticky -top-1 z-10 -mx-1 bg-background p-1"
                onSubmit={(event) => {
                    event.preventDefault();

                    const first = found[0]?.items[0];

                    if (first) {
                        router.visit(first.href);
                        followed();
                    }
                }}
            >
                <Search
                    aria-hidden="true"
                    className="pointer-events-none absolute top-4 left-5 size-4 text-muted-foreground"
                />
                <Input
                    type="search"
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                    aria-label="Find a setting"
                    placeholder="Find a setting"
                    autoComplete="off"
                    className="pl-10"
                />
            </form>

            <p role="status" className="sr-only">
                {isSearching && `${foundCount} found`}
            </p>

            {isSearching ? (
                <div className="flex flex-col gap-4">
                    {found.map((group) => (
                        <div key={group.key} className="flex flex-col gap-0.5">
                            <h3 className="px-4 pb-1 font-sans text-xs font-medium text-muted-foreground">
                                {group.label}
                            </h3>
                            {group.items.map((item) => link(item))}
                        </div>
                    ))}
                    {found.length === 0 && (
                        <p className="px-4 text-sm text-muted-foreground">
                            No setting has this name.
                        </p>
                    )}
                </div>
            ) : (
                <div className="flex flex-col gap-0.5">
                    {groups.map((group) =>
                        group.items.length === 1 ? (
                            link(group.items[0], 'font-medium')
                        ) : (
                            <Collapsible
                                key={group.key}
                                open={openGroup === group.key}
                                onOpenChange={(isOpen) =>
                                    setOpenGroup(isOpen ? group.key : null)
                                }
                            >
                                <CollapsibleTrigger
                                    className={cn(
                                        rowClass,
                                        'group justify-between gap-2 font-medium hover:bg-card',
                                    )}
                                >
                                    <span className="truncate">
                                        {group.label}
                                    </span>
                                    <span className="flex shrink-0 items-center gap-2">
                                        {group.key === currentGroup && (
                                            <span
                                                aria-hidden="true"
                                                className="size-2 rounded-full bg-sidebar-primary group-data-[state=open]:hidden"
                                            />
                                        )}
                                        <ChevronDown
                                            aria-hidden="true"
                                            className="size-4 text-muted-foreground transition-transform group-data-[state=open]:rotate-180"
                                        />
                                    </span>
                                </CollapsibleTrigger>
                                <CollapsibleContent>
                                    <div className="ml-4 flex flex-col gap-0.5 pt-0.5 pb-2">
                                        {group.items.map((item) => link(item))}
                                    </div>
                                </CollapsibleContent>
                            </Collapsible>
                        ),
                    )}
                </div>
            )}
        </nav>
    );
}

function MenuLink({
    item,
    isActive,
    onClick,
    className,
}: {
    item: AdminNavigationLink;
    isActive: boolean;
    onClick: () => void;
    className?: string;
}) {
    return (
        <Link
            href={item.href}
            prefetch={!item.confirmsPassword}
            onClick={onClick}
            aria-current={isActive ? 'page' : undefined}
            className={cn(
                rowClass,
                isActive
                    ? 'font-medium text-sidebar-primary-foreground'
                    : 'hover:bg-card',
                className,
            )}
        >
            {isActive && (
                <span
                    data-indicator
                    aria-hidden="true"
                    className="absolute inset-0 rounded-full bg-sidebar-primary"
                />
            )}
            <span className="relative truncate">{item.label}</span>
        </Link>
    );
}
