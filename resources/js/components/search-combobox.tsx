import { useId, useState } from 'react';
import type { KeyboardEvent } from 'react';
import { Input } from '@/components/ui/input';
import { MAX_SEARCH_LENGTH } from '@/hooks/use-typed-search';
import type { SearchStatus } from '@/hooks/use-typed-search';
import { controlProps } from '@/lib/form-errors';
import { cn } from '@/lib/utils';

export type SearchOption = {
    key: string;
    title: string;
    detail?: string | null;
};

type Props<TOption extends SearchOption> = {
    /** The id of the text box; label it with a `FormField`. */
    id: string;
    /** What is found, in lower case, such as "contact". */
    noun: string;
    placeholder: string;
    text: string;
    options: TOption[];
    status: SearchStatus;
    error?: string;
    onSearch: (text: string) => void;
    onPick: (option: TOption) => void;
};

/** A text box that searches on the server, with what was found below it. */
export function SearchCombobox<TOption extends SearchOption>({
    id,
    noun,
    placeholder,
    text,
    options,
    status,
    error,
    onSearch,
    onPick,
}: Props<TOption>) {
    const [activeIndex, setActiveIndex] = useState(0);
    const listId = useId();
    const activePosition = Math.min(activeIndex, options.length - 1);

    function handleKey(event: KeyboardEvent<HTMLInputElement>) {
        // Enter also confirms a word in, for example, a Japanese keyboard.
        if (event.nativeEvent.isComposing) {
            return;
        }

        switch (event.key) {
            case 'ArrowDown':
            case 'ArrowUp':
                event.preventDefault();

                if (options.length > 0) {
                    const step = event.key === 'ArrowDown' ? 1 : -1;

                    setActiveIndex(
                        (activePosition + step + options.length) %
                            options.length,
                    );
                }

                break;
            case 'Enter':
                // Chooses a result; it does not send the form.
                event.preventDefault();

                if (status === 'done' && options.length > 0) {
                    onPick(options[activePosition]);
                }

                break;
        }
    }

    return (
        <div className="grid gap-2">
            <Input
                {...controlProps(id, error)}
                role="combobox"
                aria-expanded={options.length > 0}
                aria-controls={listId}
                aria-autocomplete="list"
                aria-activedescendant={
                    options.length > 0
                        ? `${listId}-${activePosition}`
                        : undefined
                }
                autoComplete="off"
                placeholder={placeholder}
                maxLength={MAX_SEARCH_LENGTH}
                value={text}
                onChange={(event) => {
                    setActiveIndex(0);
                    onSearch(event.target.value);
                }}
                onKeyDown={handleKey}
            />
            <ul
                id={listId}
                role="listbox"
                aria-label={`Each ${noun} found`}
                hidden={options.length === 0}
                className="rounded-md border p-1 text-sm"
            >
                {options.map((option, index) => (
                    <li
                        key={option.key}
                        id={`${listId}-${index}`}
                        role="option"
                        aria-selected={index === activePosition}
                        className={cn(
                            'cursor-default rounded-sm px-2 py-1.5',
                            index === activePosition &&
                                'bg-accent text-accent-foreground',
                        )}
                        onMouseEnter={() => setActiveIndex(index)}
                        onClick={() => onPick(option)}
                    >
                        <span className="block truncate font-medium">
                            {option.title}
                        </span>
                        {option.detail && (
                            <span className="block truncate text-muted-foreground">
                                {option.detail}
                            </span>
                        )}
                    </li>
                ))}
            </ul>
            <p
                role="status"
                className={cn(
                    'text-sm text-muted-foreground',
                    (status === 'short' || options.length > 0) && 'sr-only',
                )}
            >
                {status === 'searching' && 'Searching…'}
                {status === 'failed' &&
                    'The search did not work. Change the text to try again.'}
                {status === 'done' &&
                    (options.length === 0
                        ? `No ${noun} found.`
                        : `${options.length} found`)}
            </p>
        </div>
    );
}
