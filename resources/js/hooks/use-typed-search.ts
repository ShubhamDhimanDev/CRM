import { useHttp } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { RouteDefinition } from '@/wayfinder';

/** Waits for a pause in typing before it asks the server. */
const DELAY = 200;

/** The limits of the server (`FullTextSearch`). */
const MIN_LENGTH = 2;
export const MAX_SEARCH_LENGTH = 100;

export type SearchStatus = 'short' | 'searching' | 'done' | 'failed';

export type UseTypedSearchReturn<TResponse> = {
    text: string;
    /** The last answer, while a newer search runs too. */
    response: TResponse | null;
    /** `short`: too little text; `searching`: no answer for this text yet. */
    status: SearchStatus;
    search: (text: string) => void;
};

const tidy = (text: string) => text.trim().replaceAll(/\s+/g, ' ');

/** Searches on the server while the user types. */
export function useTypedSearch<TResponse>(
    routeFor: (term: string) => RouteDefinition<'get'>,
): UseTypedSearchReturn<TResponse> {
    const [text, setText] = useState('');
    const [response, setResponse] = useState<TResponse | null>(null);
    const [status, setStatus] = useState<SearchStatus>('short');
    const request = useHttp<Record<string, never>, TResponse>({});
    const timer = useRef<number | undefined>(undefined);
    const latestSearch = useRef(0);

    useEffect(() => () => window.clearTimeout(timer.current), []);

    function search(next: string) {
        const searchNumber = ++latestSearch.current;
        const term = tidy(next);

        setText(next);
        window.clearTimeout(timer.current);

        if (term.length < MIN_LENGTH) {
            setResponse(null);
            setStatus('short');

            return;
        }

        const settle = (
            answer: TResponse | null,
            result: 'done' | 'failed',
        ) => {
            // An older, slower answer must not replace a newer one.
            if (latestSearch.current === searchNumber) {
                setResponse(answer);
                setStatus(result);
            }
        };

        setStatus('searching');
        timer.current = window.setTimeout(() => {
            request
                .submit(routeFor(term), {
                    onSuccess: (answer) => settle(answer, 'done'),
                    onError: () => settle(null, 'failed'),
                })
                .catch(() => settle(null, 'failed'));
        }, DELAY);
    }

    return { text, response, status, search };
}
