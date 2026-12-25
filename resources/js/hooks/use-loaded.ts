import { useHttp } from '@inertiajs/react';
import { useEffect, useEffectEvent, useState } from 'react';
import type { RouteDefinition } from '@/wayfinder';

export type UseLoadedReturn<TData> = {
    /** Undefined until the first answer; kept while it loads again. */
    data: TData | undefined;
    hasFailed: boolean;
    load: () => void;
};

/**
 * JSON that a component loads for itself after it appears, for data its
 * page does not have.
 */
export function useLoaded<TData>(
    route: RouteDefinition<'get'>,
): UseLoadedReturn<TData> {
    const [data, setData] = useState<TData>();
    const [hasFailed, setHasFailed] = useState(false);
    const request = useHttp<Record<string, never>, TData>({});

    function load() {
        setHasFailed(false);
        request
            .submit(route)
            .then(setData)
            .catch(() => setHasFailed(true));
    }

    const loadFirst = useEffectEvent(load);

    useEffect(() => {
        loadFirst();
    }, [route.url]);

    return { data, hasFailed, load };
}
