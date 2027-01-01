import { Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, List, Map } from 'lucide-react';
import type { Ref } from 'react';
import {
    index,
    map,
} from '@/actions/App/Modules/Scheduling/Http/Controllers/DispatchController';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { DispatchBoard } from '@/types';

const visitOptions = {
    only: ['board'],
    preserveState: true,
    preserveScroll: true,
    replace: true,
};

/** The day of the dispatch board, and the way to another day or view. */
export function DispatchHeader({
    board,
    view,
    hasMap,
    connectMapUrl = null,
    headingRef,
}: {
    board: DispatchBoard;
    view: 'list' | 'map';
    hasMap: boolean;
    connectMapUrl?: string | null;
    headingRef: Ref<HTMLDivElement>;
}) {
    const page = view === 'map' ? map : index;
    const at = (date: string) => page({ query: { date } });

    return (
        <div className="page-header justify-between">
            <div
                ref={headingRef}
                tabIndex={-1}
                aria-live="polite"
                className="outline-none"
            >
                <Heading title="Dispatch" description={board.label} />
            </div>
            <div className="flex flex-wrap items-center gap-2">
                {connectMapUrl !== null && (
                    <Button variant="ghost" size="sm" asChild>
                        <Link href={connectMapUrl}>
                            <Map aria-hidden="true" />
                            Connect a map
                        </Link>
                    </Button>
                )}
                {hasMap && view === 'list' && (
                    <Button variant="outline" size="sm" asChild>
                        {/* Loaded in full, or the browser blocks the map. */}
                        <a href={map.url({ query: { date: board.date } })}>
                            <Map aria-hidden="true" />
                            Map
                        </a>
                    </Button>
                )}
                {view === 'map' && (
                    <Button variant="outline" size="sm" asChild>
                        <Link href={index({ query: { date: board.date } })}>
                            <List aria-hidden="true" />
                            List
                        </Link>
                    </Button>
                )}
                <Button variant="outline" size="sm" asChild>
                    <Link
                        href={at(board.previous)}
                        {...visitOptions}
                        aria-label="Previous day"
                    >
                        <ChevronLeft aria-hidden="true" />
                    </Link>
                </Button>
                <Button variant="outline" size="sm" asChild>
                    <Link href={at(board.today)} {...visitOptions}>
                        Today
                    </Link>
                </Button>
                <Button variant="outline" size="sm" asChild>
                    <Link
                        href={at(board.next)}
                        {...visitOptions}
                        aria-label="Next day"
                    >
                        <ChevronRight aria-hidden="true" />
                    </Link>
                </Button>
                <Input
                    key={board.date}
                    type="date"
                    aria-label="Go to a day"
                    defaultValue={board.date}
                    className="h-9 w-40"
                    // While typing, the browser reports half a date too.
                    onBlur={(event) => {
                        const { value } = event.target;

                        if (value && value !== board.date) {
                            router.visit(at(value), visitOptions);
                        }
                    }}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter') {
                            event.currentTarget.blur();
                        }
                    }}
                />
            </div>
        </div>
    );
}
