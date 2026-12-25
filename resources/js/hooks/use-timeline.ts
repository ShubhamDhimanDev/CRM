import { router, useHttp } from '@inertiajs/react';
import { useEffect, useEffectEvent, useRef, useState } from 'react';
import { index } from '@/actions/App/Modules/Activities/Http/Controllers/TimelineController';
import type { TimelinePage, TimelineRecord } from '@/types';

type LoadKind = 'latest' | 'older';

export type UseTimelineReturn = {
    /** Everything loaded so far; undefined until the first answer. */
    timeline: TimelinePage | undefined;
    isLoading: boolean;
    /** The load that failed last, until it is tried again. */
    failed: LoadKind | null;
    loadLatest: () => void;
    loadOlder: () => void;
};

/**
 * A record's timeline. It loads again after each change made on the page,
 * because most of them add an entry, and keeps as many entries as the user
 * had scrolled to. Give the component the record's id as its `key`.
 */
export function useTimeline(record: TimelineRecord): UseTimelineReturn {
    const [timeline, setTimeline] = useState<TimelinePage>();
    const [loading, setLoading] = useState<LoadKind | null>(null);
    const [failed, setFailed] = useState<LoadKind | null>(null);
    const latestLoad = useRef(0);
    const request = useHttp<Record<string, never>, TimelinePage>({});

    async function load(kind: LoadKind) {
        const id = ++latestLoad.current;
        const known = timeline?.data ?? [];
        const wanted = kind === 'older' ? known.length + 1 : known.length;
        let entries = kind === 'older' ? known : [];
        let cursor = kind === 'older' ? (timeline?.next_cursor ?? null) : null;

        setLoading(kind);
        setFailed(null);

        try {
            let page: TimelinePage;

            do {
                page = await request.submit(
                    index(
                        { target: record.type, id: record.id },
                        { query: { cursor: cursor ?? undefined } },
                    ),
                );
                entries = [...entries, ...page.data];
                cursor = page.next_cursor;
            } while (cursor !== null && entries.length < wanted);

            // A newer load knows more than this one.
            if (latestLoad.current === id) {
                setTimeline({ ...page, data: entries });
                setLoading(null);
            }
        } catch {
            if (latestLoad.current === id) {
                setFailed(kind);
                setLoading(null);
            }
        }
    }

    const loadLatest = useEffectEvent(() => void load('latest'));

    useEffect(() => {
        loadLatest();

        return router.on('success', () => loadLatest());
    }, []);

    return {
        timeline,
        isLoading: loading !== null,
        failed,
        loadLatest: () => void load('latest'),
        loadOlder: () => {
            if (loading === null && timeline?.next_cursor) {
                void load('older');
            }
        },
    };
}
