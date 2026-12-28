import { X } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { useTagSuggestions } from '@/hooks/use-tag-suggestions';
import { controlProps } from '@/lib/form-errors';
import { cn } from '@/lib/utils';

/** The limits of the server (`Tag::MAX_LENGTH`, `SyncRecordTags::MAX_NAMES`). */
const MAX_LENGTH = 50;
const MAX_TAGS = 50;

type Props = {
    /** The id of the text box; label it with a `FormField`. */
    id: string;
    /** Tag names; send them as `tags`. */
    value: string[];
    onChange: (value: string[]) => void;
    error?: string;
};

type Choice = { name: string; colour: string | null; isNew: boolean };

/** Tags are the same when they differ in case or spacing only. */
function normalized(name: string): string {
    return tidied(name).toLowerCase();
}

function tidied(name: string): string {
    return name.trim().replaceAll(/\s+/g, ' ');
}

/**
 * Adds and removes the tags of a record. Typing suggests existing tags; Enter
 * or a comma adds the chosen one, or the text as a new tag. Text left in the
 * box counts as a tag when the user moves on, so it is not lost on save.
 */
export function TagInput({ id, value, onChange, error }: Props) {
    const [text, setText] = useState('');
    const [isOpen, setIsOpen] = useState(false);
    const [activeIndex, setActiveIndex] = useState(-1);
    const [announcement, setAnnouncement] = useState('');
    const { tags, search } = useTagSuggestions();
    const textBox = useRef<HTMLInputElement>(null);
    const listId = useId();

    const chosen = new Set(value.map(normalized));
    const typed = normalized(text);
    const isFull = value.length >= MAX_TAGS;

    const choices: Choice[] = tags
        .filter(
            ({ name }) =>
                normalized(name).startsWith(typed) &&
                !chosen.has(normalized(name)),
        )
        .map(({ name, colour }) => ({ name, colour, isNew: false }));

    if (
        typed !== '' &&
        !chosen.has(typed) &&
        !choices.some(({ name }) => normalized(name) === typed)
    ) {
        choices.push({ name: tidied(text), colour: null, isNew: true });
    }

    const isListShown = isOpen && !isFull && choices.length > 0;

    function add(name: string) {
        // Typed in another case, an existing tag keeps its own spelling.
        const existing = tags.find(
            (tag) => normalized(tag.name) === normalized(name),
        );
        const tag = existing?.name ?? tidied(name);

        setText('');
        setActiveIndex(-1);

        if (tag !== '' && !isFull && !chosen.has(normalized(tag))) {
            onChange([...value, tag]);
            setAnnouncement(`${tag} added`);
        }

        search('');
    }

    function remove(name: string) {
        onChange(value.filter((tag) => tag !== name));
        setAnnouncement(`${name} removed`);
        // The pressed button disappears.
        textBox.current?.focus();
    }

    function handleKey(event: KeyboardEvent<HTMLInputElement>) {
        // Enter also confirms a word in, for example, a Japanese keyboard.
        if (event.nativeEvent.isComposing) {
            return;
        }

        switch (event.key) {
            case 'ArrowDown':
            case 'ArrowUp': {
                event.preventDefault();
                setIsOpen(true);

                const step = event.key === 'ArrowDown' ? 1 : -1;
                const start =
                    activeIndex === -1 && step === -1 ? 0 : activeIndex;

                if (choices.length > 0) {
                    setActiveIndex(
                        (start + step + choices.length) % choices.length,
                    );
                }

                break;
            }
            case 'Enter':
            case ',': {
                const active = isListShown ? choices[activeIndex] : undefined;

                if (event.key === ',' || active || typed !== '') {
                    event.preventDefault();
                    add(event.key === 'Enter' && active ? active.name : text);
                }

                break;
            }
            case 'Escape':
                // Closes the suggestions, not the dialog around the form.
                if (isListShown) {
                    event.preventDefault();
                    event.stopPropagation();
                    setIsOpen(false);
                    setActiveIndex(-1);
                }

                break;
        }
    }

    return (
        <div className="grid gap-2">
            {value.length > 0 && (
                <ul className="flex flex-wrap gap-1" aria-label="Chosen tags">
                    {value.map((name) => (
                        <li key={name}>
                            <Badge
                                variant="secondary"
                                className="max-w-full gap-1 pr-1"
                            >
                                <span className="truncate">{name}</span>
                                <button
                                    type="button"
                                    className="rounded-sm p-0.5 hover:bg-foreground/10 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                    aria-label={`Remove tag ${name}`}
                                    onClick={() => remove(name)}
                                >
                                    <X className="size-3" aria-hidden="true" />
                                </button>
                            </Badge>
                        </li>
                    ))}
                </ul>
            )}

            <div className="relative">
                <Input
                    {...controlProps(id, error)}
                    ref={textBox}
                    role="combobox"
                    aria-expanded={isListShown}
                    aria-controls={listId}
                    aria-autocomplete="list"
                    aria-activedescendant={
                        isListShown && activeIndex >= 0
                            ? `${listId}-${activeIndex}`
                            : undefined
                    }
                    autoComplete="off"
                    maxLength={MAX_LENGTH}
                    placeholder={
                        isFull
                            ? `At most ${MAX_TAGS} tags`
                            : 'Type to find or add a tag'
                    }
                    readOnly={isFull}
                    value={text}
                    onChange={(event) => {
                        setText(event.target.value);
                        setIsOpen(true);
                        setActiveIndex(-1);
                        search(event.target.value);
                    }}
                    onFocus={() => {
                        setIsOpen(true);
                        search(text);
                    }}
                    onBlur={() => {
                        setIsOpen(false);

                        if (typed !== '') {
                            add(text);
                        }
                    }}
                    onKeyDown={handleKey}
                />
                <ul
                    id={listId}
                    role="listbox"
                    aria-label="Tag suggestions"
                    hidden={!isListShown}
                    className="absolute z-50 mt-1 max-h-60 w-full overflow-y-auto rounded-2xl border bg-popover p-1.5 text-sm text-popover-foreground shadow-floating"
                >
                    {choices.map((choice, index) => (
                        <li
                            key={choice.isNew ? 'new' : choice.name}
                            id={`${listId}-${index}`}
                            role="option"
                            aria-selected={index === activeIndex}
                            className={cn(
                                'flex cursor-default items-center gap-2 rounded-sm px-2 py-1.5',
                                index === activeIndex &&
                                    'bg-accent text-accent-foreground',
                            )}
                            onMouseEnter={() => setActiveIndex(index)}
                            onMouseDown={(event) => {
                                // Keeps the focus, and so the text, in the box.
                                event.preventDefault();
                                add(choice.name);
                            }}
                        >
                            {choice.colour && (
                                <span
                                    aria-hidden="true"
                                    className="size-2 shrink-0 rounded-full"
                                    style={{ backgroundColor: choice.colour }}
                                />
                            )}
                            <span className="truncate">
                                {choice.isNew
                                    ? `Add “${choice.name}” as a new tag`
                                    : choice.name}
                            </span>
                        </li>
                    ))}
                </ul>
            </div>

            <p role="status" className="sr-only">
                {announcement}
            </p>
        </div>
    );
}
