import { useHttp } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { suggestions } from '@/routes/platform/tags';
import type { TagSuggestion } from '@/types';

/** Waits for a pause in typing before it asks the server. */
const DELAY = 200;

export type UseTagSuggestionsReturn = {
    /** Up to 20 tags that start with the last searched text. */
    tags: TagSuggestion[];
    search: (text: string) => void;
};

/**
 * Finds existing tags while the user types. When the server cannot be
 * reached the last suggestions stay; typing a tag keeps working.
 */
export function useTagSuggestions(): UseTagSuggestionsReturn {
    const [tags, setTags] = useState<TagSuggestion[]>([]);
    const request = useHttp<Record<string, never>, { tags: TagSuggestion[] }>(
        {},
    );
    const timer = useRef<number | undefined>(undefined);
    const latestSearch = useRef(0);

    useEffect(() => () => window.clearTimeout(timer.current), []);

    function search(text: string) {
        const searchNumber = ++latestSearch.current;

        window.clearTimeout(timer.current);
        timer.current = window.setTimeout(() => {
            request
                .submit(suggestions({ query: { search: text } }))
                .then((response) => {
                    // An older, slower answer must not replace a newer one.
                    if (latestSearch.current === searchNumber) {
                        setTags(response.tags);
                    }
                })
                .catch(() => undefined);
        }, DELAY);
    }

    return { tags, search };
}
