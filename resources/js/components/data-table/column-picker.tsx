import { Columns3 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { ListColumnDefinition } from '@/types';

type Props = {
    columns: ListColumnDefinition[];
    /** The visible column keys in order. */
    visible: string[];
    defaults: string[];
    onChange: (visible: string[]) => void;
};

/**
 * Shows and hides columns. The menu stays open, to change several at once;
 * the last visible column cannot be hidden.
 */
export function ColumnPicker({ columns, visible, defaults, onChange }: Props) {
    const isDefault = visible.join() === defaults.join();

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="outline" size="sm">
                    <Columns3 aria-hidden="true" />
                    Columns
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                className="max-h-(--radix-dropdown-menu-content-available-height) overflow-y-auto"
            >
                {columns.map(({ key, label }) => {
                    const isVisible = visible.includes(key);

                    return (
                        <DropdownMenuCheckboxItem
                            key={key}
                            checked={isVisible}
                            disabled={isVisible && visible.length === 1}
                            onSelect={(event) => event.preventDefault()}
                            onCheckedChange={(checked) =>
                                onChange(
                                    checked
                                        ? [...visible, key]
                                        : visible.filter(
                                              (shown) => shown !== key,
                                          ),
                                )
                            }
                        >
                            {label}
                        </DropdownMenuCheckboxItem>
                    );
                })}
                <DropdownMenuSeparator />
                <DropdownMenuItem
                    disabled={isDefault}
                    onSelect={() => onChange(defaults)}
                >
                    Back to the standard columns
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
