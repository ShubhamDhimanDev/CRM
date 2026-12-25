import { ChevronDown } from 'lucide-react';
import { Fragment } from 'react';
import type { RefObject } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { SavedView } from '@/types';

const NO_VIEW = 'none';

type Props = {
    views: SavedView[];
    active: SavedView | undefined;
    /** Whether filters, sorting or columns differ from the active view. */
    isChanged: boolean;
    /** The plain list, such as "All deals". */
    allLabel: string;
    /** The menu button, to move the focus to when a view goes away. */
    menuButton: RefObject<HTMLButtonElement | null>;
    /** Opens a view, or the plain list for null. */
    onOpen: (view: SavedView | null) => void;
};

/** Switches between the plain list and the personal and shared views. */
export function SavedViewPicker({
    views,
    active,
    isChanged,
    allLabel,
    menuButton,
    onOpen,
}: Props) {
    const groups = [
        {
            label: 'My views',
            views: views.filter(({ visibility }) => visibility === 'personal'),
        },
        {
            label: 'Shared views',
            views: views.filter(({ visibility }) => visibility === 'shared'),
        },
    ].filter((group) => group.views.length > 0);

    return (
        <div className="flex min-w-0 items-center gap-2">
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        ref={menuButton}
                        variant="outline"
                        size="sm"
                        className="min-w-0"
                    >
                        <span className="sr-only">View: </span>
                        <span className="truncate">
                            {active?.name ?? allLabel}
                        </span>
                        <ChevronDown aria-hidden="true" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start" className="max-w-72">
                    <DropdownMenuRadioGroup
                        value={active ? String(active.id) : NO_VIEW}
                        onValueChange={(value) =>
                            onOpen(
                                views.find(({ id }) => String(id) === value) ??
                                    null,
                            )
                        }
                    >
                        <DropdownMenuRadioItem value={NO_VIEW}>
                            {allLabel}
                        </DropdownMenuRadioItem>
                        {groups.map((group) => (
                            <Fragment key={group.label}>
                                <DropdownMenuSeparator />
                                <DropdownMenuLabel>
                                    {group.label}
                                </DropdownMenuLabel>
                                {group.views.map((view) => (
                                    <DropdownMenuRadioItem
                                        key={view.id}
                                        value={String(view.id)}
                                    >
                                        {view.name}
                                    </DropdownMenuRadioItem>
                                ))}
                            </Fragment>
                        ))}
                    </DropdownMenuRadioGroup>
                </DropdownMenuContent>
            </DropdownMenu>
            {active && isChanged && (
                <Button
                    variant="ghost"
                    size="sm"
                    onClick={() => {
                        // This button disappears, so the focus moves first.
                        menuButton.current?.focus();
                        onOpen(active);
                    }}
                >
                    Undo changes
                </Button>
            )}
        </div>
    );
}
