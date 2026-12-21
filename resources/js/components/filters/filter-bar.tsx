import { ListFilter, X } from 'lucide-react';
import { useRef, useState } from 'react';
import { FilterEditor } from '@/components/filters/filter-editor';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { describeFilter } from '@/lib/list-filters';
import type { ActiveListFilter, ListFilterDefinition } from '@/types';

type Props = {
    filters: ListFilterDefinition[];
    active: ActiveListFilter[];
    onChange: (active: ActiveListFilter[]) => void;
};

/** One filter in words, to change or remove. */
function FilterChip({
    filters,
    active,
    onChange,
    onRemove,
}: {
    filters: ListFilterDefinition[];
    active: ActiveListFilter;
    onChange: (active: ActiveListFilter) => void;
    onRemove: () => void;
}) {
    const [isOpen, setIsOpen] = useState(false);
    const description = describeFilter(
        filters.find(({ key }) => key === active.filter),
        active,
    );

    return (
        <li className="flex max-w-full items-center rounded-md border bg-secondary text-secondary-foreground">
            <Popover open={isOpen} onOpenChange={setIsOpen}>
                <PopoverTrigger asChild>
                    <Button
                        variant="ghost"
                        size="sm"
                        className="min-w-0 shrink rounded-r-none"
                        aria-label={`Change filter: ${description}`}
                    >
                        <span className="truncate">{description}</span>
                    </Button>
                </PopoverTrigger>
                <PopoverContent align="start" aria-label="Change filter">
                    <FilterEditor
                        filters={filters}
                        active={active}
                        onApply={(filter) => {
                            setIsOpen(false);
                            onChange(filter);
                        }}
                    />
                </PopoverContent>
            </Popover>
            <Button
                variant="ghost"
                size="icon"
                className="size-8 shrink-0 rounded-l-none"
                aria-label={`Remove filter: ${description}`}
                onClick={onRemove}
            >
                <X aria-hidden="true" />
            </Button>
        </li>
    );
}

/** The filters of a list: all of them must match. */
export function FilterBar({ filters, active, onChange }: Props) {
    const [isAdding, setIsAdding] = useState(false);
    const addButton = useRef<HTMLButtonElement>(null);

    /** The pressed button disappears, so the focus moves to one that stays. */
    function remove(remaining: ActiveListFilter[]) {
        addButton.current?.focus();
        onChange(remaining);
    }

    return (
        <div
            role="group"
            aria-label="Filters"
            className="flex min-w-0 flex-wrap items-center gap-2"
        >
            {active.length > 0 && (
                <ul className="contents">
                    {active.map((filter, position) => (
                        <FilterChip
                            key={`${position}-${filter.filter}`}
                            filters={filters}
                            active={filter}
                            onChange={(changed) =>
                                onChange(
                                    active.map((other) =>
                                        other === filter ? changed : other,
                                    ),
                                )
                            }
                            onRemove={() =>
                                remove(
                                    active.filter((other) => other !== filter),
                                )
                            }
                        />
                    ))}
                </ul>
            )}

            {filters.length > 0 && (
                <Popover open={isAdding} onOpenChange={setIsAdding}>
                    <PopoverTrigger asChild>
                        <Button ref={addButton} variant="outline" size="sm">
                            <ListFilter aria-hidden="true" />
                            Add a filter
                        </Button>
                    </PopoverTrigger>
                    <PopoverContent align="start" aria-label="Add a filter">
                        <FilterEditor
                            filters={filters}
                            onApply={(filter) => {
                                setIsAdding(false);
                                onChange([...active, filter]);
                            }}
                        />
                    </PopoverContent>
                </Popover>
            )}

            {active.length > 1 && (
                <Button variant="ghost" size="sm" onClick={() => remove([])}>
                    Clear all
                </Button>
            )}
        </div>
    );
}
