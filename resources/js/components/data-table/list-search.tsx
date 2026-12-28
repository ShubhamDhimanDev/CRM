import { Search } from 'lucide-react';
import { useEffect, useEffectEvent, useState } from 'react';
import { Input } from '@/components/ui/input';

/** Waits for a pause in typing before the list is asked for again. */
const DELAY = 300;

const tidy = (text: string) => text.trim().replace(/\s+/g, ' ');

type Props = {
    /** What the list is searched for now. */
    value: string;
    /** Such as "Search contacts". */
    label: string;
    maxLength: number;
    onSearch: (term: string) => void;
};

/** The search box of a list. */
export function ListSearch({ value, label, maxLength, onSearch }: Props) {
    const [text, setText] = useState(value);
    const [lastValue, setLastValue] = useState(value);

    // The search also changes from outside: a saved view or "clear".
    if (value !== lastValue) {
        setLastValue(value);

        if (value !== tidy(text)) {
            setText(value);
        }
    }

    const searchNow = useEffectEvent(() => {
        if (tidy(text) !== value) {
            onSearch(tidy(text));
        }
    });

    useEffect(() => {
        const timer = window.setTimeout(() => searchNow(), DELAY);

        return () => window.clearTimeout(timer);
    }, [text]);

    return (
        <div className="relative w-full sm:w-64">
            <Search
                className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                aria-hidden="true"
            />
            <Input
                type="search"
                className="h-9 pl-10"
                aria-label={label}
                placeholder={label}
                maxLength={maxLength}
                value={text}
                onChange={(event) => setText(event.target.value)}
            />
        </div>
    );
}
