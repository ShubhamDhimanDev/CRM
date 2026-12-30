import { useRef } from 'react';
import { LoadMore } from '@/components/load-more';
import { AddNoteForm } from '@/components/timeline/add-note-form';
import { TimelineItem } from '@/components/timeline/timeline-item';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useTimeline } from '@/hooks/use-timeline';
import type { TimelineRecord } from '@/types';

/**
 * What happened to a deal or contact, newest first, with the forms to add a
 * note or log a call. It loads the entries itself, so a page of any module
 * can show it; give it the record's id as its `key`.
 */
export function RecordTimeline({ record }: { record: TimelineRecord }) {
    const { timeline, isLoading, failed, loadLatest, loadOlder } =
        useTimeline(record);
    const list = useRef<HTMLDivElement>(null);

    return (
        <section aria-labelledby="record-timeline" className="space-y-4">
            <h2 id="record-timeline" className="text-xl font-medium">
                Timeline
            </h2>

            {timeline && (
                <AddNoteForm
                    record={record}
                    callOptions={timeline.callOptions}
                    clickToCall={timeline.clickToCall}
                />
            )}

            {failed === 'latest' && (
                <div
                    role="alert"
                    className="flex flex-wrap items-center gap-2 text-sm"
                >
                    {timeline
                        ? 'The timeline could not be brought up to date.'
                        : 'The timeline could not be loaded.'}
                    <Button variant="outline" size="sm" onClick={loadLatest}>
                        Try again
                    </Button>
                </div>
            )}

            {timeline === undefined ? (
                failed === null && <TimelineSkeleton />
            ) : (
                <div
                    ref={list}
                    tabIndex={-1}
                    className="rounded-lg outline-none"
                >
                    {timeline.data.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Nothing has happened yet.
                        </p>
                    ) : (
                        <ol className="space-y-4">
                            {timeline.data.map((entry) => (
                                <TimelineItem
                                    key={entry.id}
                                    entry={entry}
                                    onDeleted={() => list.current?.focus()}
                                />
                            ))}
                        </ol>
                    )}
                    {timeline.next_cursor !== null && (
                        <LoadMore
                            cursor={timeline.next_cursor}
                            isLoading={isLoading}
                            hasFailed={failed === 'older'}
                            label="Show older entries"
                            failedMessage="Older entries could not be loaded."
                            onLoad={loadOlder}
                        />
                    )}
                </div>
            )}
        </section>
    );
}

function TimelineSkeleton() {
    return (
        <div role="status" className="space-y-4">
            <span className="sr-only">Loading the timeline</span>
            {[1, 2, 3].map((row) => (
                <div key={row} className="flex gap-3">
                    <Skeleton className="size-9 shrink-0 rounded-full" />
                    <div className="flex-1 space-y-2">
                        <Skeleton className="h-4 w-2/3" />
                        <Skeleton className="h-4 w-1/3" />
                    </div>
                </div>
            ))}
        </div>
    );
}
