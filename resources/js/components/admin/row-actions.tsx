import { MoreHorizontal } from 'lucide-react';
import type { Ref } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

export type RowAction = {
    label: string;
    onSelect: () => void;
    isDestructive?: boolean;
};

/**
 * The menu of changes to one row of an admin list. Not modal, because most
 * actions open a dialog, and two modal layers would fight over the focus.
 */
export function RowActions({
    label,
    actions,
    triggerRef,
}: {
    /** What the menu acts on, for screen readers: "Actions for Sam Lee". */
    label: string;
    actions: RowAction[];
    /** The menu button, to return the focus to after a dialog. */
    triggerRef?: Ref<HTMLButtonElement>;
}) {
    if (actions.length === 0) {
        return null;
    }

    return (
        <DropdownMenu modal={false}>
            <DropdownMenuTrigger asChild>
                <Button
                    ref={triggerRef}
                    variant="ghost"
                    size="icon"
                    className="size-8 shrink-0"
                    aria-label={label}
                >
                    <MoreHorizontal aria-hidden="true" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                {actions.map((action) => (
                    <DropdownMenuItem
                        key={action.label}
                        onSelect={action.onSelect}
                        className={
                            action.isDestructive
                                ? 'text-red-700 focus:text-red-700 dark:text-red-400 dark:focus:text-red-400'
                                : undefined
                        }
                    >
                        {action.label}
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
