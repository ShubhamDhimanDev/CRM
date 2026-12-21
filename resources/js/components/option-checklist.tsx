import { useState } from 'react';
import type { ReactNode } from 'react';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import type { ListOption } from '@/types';

/** From this many options on, the list can be searched. */
const SEARCHABLE_FROM = 9;

type Props = {
    options: ListOption[];
    /** What is chosen, for screen readers. */
    label: string;
    value: string[];
    onChange: (value: string[]) => void;
    /** The most options that may be chosen. */
    max?: number | null;
    /** Searches elsewhere, such as on the server, instead of in `options`. */
    onSearch?: (search: string) => void;
    error?: string;
    /** The ids of its help text and error. */
    describedBy?: string;
    className?: string;
    renderLabel?: (option: ListOption) => ReactNode;
};

/** Any number of options, as a searchable group of checkboxes. */
export function OptionChecklist({
    options,
    label,
    value,
    onChange,
    max = null,
    onSearch,
    error,
    describedBy,
    className,
    renderLabel,
}: Props) {
    const [search, setSearch] = useState('');
    const isFull = max !== null && value.length >= max;
    const found = onSearch
        ? options
        : options.filter((option) =>
              option.label.toLowerCase().includes(search.trim().toLowerCase()),
          );

    return (
        <fieldset
            className={cn('grid gap-2', className)}
            aria-describedby={describedBy}
            data-invalid={error ? true : undefined}
        >
            <legend className="sr-only">{label}</legend>
            {(onSearch || options.length >= SEARCHABLE_FROM) && (
                <Input
                    type="search"
                    aria-label={`Find in ${label}`}
                    placeholder="Find"
                    value={search}
                    onChange={(event) => {
                        setSearch(event.target.value);
                        onSearch?.(event.target.value);
                    }}
                    onKeyDown={(event) => {
                        // Searching must not send the form around it.
                        if (event.key === 'Enter') {
                            event.preventDefault();
                        }
                    }}
                />
            )}
            {found.length > 0 ? (
                <ul className="max-h-48 space-y-1 overflow-y-auto p-1">
                    {found.map((option) => {
                        const isChosen = value.includes(option.value);

                        return (
                            <li key={option.value}>
                                <label className="flex items-center gap-2 py-1 text-sm">
                                    <Checkbox
                                        checked={isChosen}
                                        disabled={isFull && !isChosen}
                                        onCheckedChange={(checked) =>
                                            onChange(
                                                checked === true
                                                    ? [...value, option.value]
                                                    : value.filter(
                                                          (chosen) =>
                                                              chosen !==
                                                              option.value,
                                                      ),
                                            )
                                        }
                                    />
                                    {renderLabel
                                        ? renderLabel(option)
                                        : option.label}
                                </label>
                            </li>
                        );
                    })}
                </ul>
            ) : (
                <p className="text-sm text-muted-foreground">
                    There is nothing to choose.
                </p>
            )}
        </fieldset>
    );
}
