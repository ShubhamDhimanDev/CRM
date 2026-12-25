import { Link, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useId, useState } from 'react';
import type { KeyboardEvent } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { useQuickSearch } from '@/hooks/use-quick-search';
import { MAX_SEARCH_LENGTH } from '@/hooks/use-typed-search';
import { cn } from '@/lib/utils';

/**
 * The search in the top bar: finds contacts, deals and other records as the
 * user types, and opens the chosen one. Ctrl or Cmd and K opens it anywhere.
 */
export function QuickSearch({ className }: { className?: string }) {
    const [isOpen, setIsOpen] = useState(false);

    useEffect(() => {
        function handleKey(event: globalThis.KeyboardEvent) {
            const isShortcut =
                event.key.toLowerCase() === 'k' &&
                (event.metaKey || event.ctrlKey) &&
                !event.shiftKey &&
                !event.altKey;

            // Another open dialog may hold unsaved input.
            if (isShortcut && !document.querySelector('[role="dialog"]')) {
                event.preventDefault();
                setIsOpen(true);
            }
        }

        window.addEventListener('keydown', handleKey);

        return () => window.removeEventListener('keydown', handleKey);
    }, []);

    return (
        <Dialog open={isOpen} onOpenChange={setIsOpen}>
            <DialogTrigger asChild>
                <Button
                    variant="outline"
                    className={cn(
                        'size-9 px-0 text-muted-foreground sm:w-52 sm:justify-start sm:px-3',
                        className,
                    )}
                    aria-keyshortcuts="Control+K Meta+K"
                >
                    <Search aria-hidden="true" />
                    <span className="sr-only sm:not-sr-only">Search</span>
                    <kbd
                        aria-hidden="true"
                        className="ml-auto hidden rounded border bg-muted px-1.5 font-sans text-xs sm:inline"
                    >
                        Ctrl K
                    </kbd>
                </Button>
            </DialogTrigger>
            <DialogContent className="top-4 flex max-h-[calc(100dvh-2rem)] translate-y-0 flex-col gap-0 overflow-hidden p-0 sm:top-[15%] sm:max-h-[70dvh]">
                <DialogTitle className="sr-only">Search</DialogTitle>
                <DialogDescription className="sr-only">
                    Type a name, email, phone number or title. Use the arrow
                    keys to choose a result and Enter to open it.
                </DialogDescription>
                <SearchPanel onOpenResult={() => setIsOpen(false)} />
            </DialogContent>
        </Dialog>
    );
}

/** Mounted while the dialog is open, so each search starts empty. */
function SearchPanel({ onOpenResult }: { onOpenResult: () => void }) {
    const { text, groups, status, search } = useQuickSearch();
    const [activeIndex, setActiveIndex] = useState(0);
    const listId = useId();
    const results = groups.flatMap((group) => group.results);
    const active = results.at(Math.min(activeIndex, results.length - 1));
    const activePosition = active ? results.indexOf(active) : -1;
    const optionId = (position: number) => `${listId}-${position}`;

    function moveTo(position: number) {
        const next = (position + results.length) % results.length;

        setActiveIndex(next);
        document
            .getElementById(optionId(next))
            ?.scrollIntoView({ block: 'nearest' });
    }

    function handleKey(event: KeyboardEvent<HTMLInputElement>) {
        // Enter also confirms a word in, for example, a Japanese keyboard.
        if (event.nativeEvent.isComposing || results.length === 0) {
            return;
        }

        switch (event.key) {
            case 'ArrowDown':
                event.preventDefault();
                moveTo(activePosition + 1);
                break;
            case 'ArrowUp':
                event.preventDefault();
                moveTo(activePosition - 1);
                break;
            case 'Enter':
                event.preventDefault();

                // Results of the text before are not what was asked for.
                if (active && status === 'done') {
                    onOpenResult();
                    router.visit(active.url);
                }

                break;
        }
    }

    return (
        <>
            <div className="flex items-center gap-2 border-b pr-12 pl-4">
                {status === 'searching' ? (
                    <Spinner className="shrink-0 text-muted-foreground" />
                ) : (
                    <Search
                        className="size-4 shrink-0 text-muted-foreground"
                        aria-hidden="true"
                    />
                )}
                <input
                    type="text"
                    role="combobox"
                    className="h-12 w-full min-w-0 bg-transparent text-base outline-none placeholder:text-muted-foreground md:text-sm"
                    aria-label="Search"
                    aria-expanded={results.length > 0}
                    aria-controls={listId}
                    aria-autocomplete="list"
                    aria-activedescendant={
                        active ? optionId(activePosition) : undefined
                    }
                    placeholder="Name, email, phone number or title"
                    autoComplete="off"
                    spellCheck={false}
                    maxLength={MAX_SEARCH_LENGTH}
                    value={text}
                    onChange={(event) => {
                        setActiveIndex(0);
                        search(event.target.value);
                    }}
                    onKeyDown={handleKey}
                />
            </div>

            <div
                id={listId}
                role="listbox"
                aria-label="Search results"
                aria-busy={status === 'searching'}
                hidden={results.length === 0}
                className="min-h-0 overflow-y-auto p-2"
            >
                {groups.map((group) => (
                    <div
                        key={group.key}
                        role="group"
                        aria-labelledby={`${listId}-${group.key}`}
                    >
                        <div
                            id={`${listId}-${group.key}`}
                            className="px-2 py-1.5 text-xs font-medium text-muted-foreground"
                        >
                            {group.label}
                        </div>
                        {group.results.map((result) => {
                            const position = results.indexOf(result);

                            return (
                                <Link
                                    key={result.id}
                                    id={optionId(position)}
                                    role="option"
                                    aria-selected={position === activePosition}
                                    tabIndex={-1}
                                    href={result.url}
                                    className={cn(
                                        'block rounded-sm px-2 py-2 text-sm',
                                        position === activePosition &&
                                            'bg-accent text-accent-foreground',
                                    )}
                                    onMouseMove={() => setActiveIndex(position)}
                                    onClick={(event) => {
                                        // Such clicks open a new tab.
                                        if (!event.ctrlKey && !event.metaKey) {
                                            onOpenResult();
                                        }
                                    }}
                                >
                                    <span className="block truncate font-medium">
                                        {result.title}
                                    </span>
                                    {result.detail && (
                                        <span className="block truncate text-muted-foreground">
                                            {result.detail}
                                        </span>
                                    )}
                                </Link>
                            );
                        })}
                    </div>
                ))}
            </div>

            <p
                role="status"
                className={cn(
                    'px-4 py-6 text-center text-sm text-muted-foreground',
                    results.length > 0 && 'sr-only',
                )}
            >
                {statusText(status, results.length)}
            </p>
        </>
    );
}

function statusText(
    status: ReturnType<typeof useQuickSearch>['status'],
    count: number,
): string {
    switch (status) {
        case 'short':
            return 'Type at least 2 characters.';
        case 'searching':
            return 'Searching…';
        case 'failed':
            return 'The search did not work. Change the text to try again.';
        case 'done':
            return count === 0
                ? 'Nothing found.'
                : `${count} ${count === 1 ? 'result' : 'results'}`;
    }
}
