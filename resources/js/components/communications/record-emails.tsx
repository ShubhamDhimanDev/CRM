import { Link, router } from '@inertiajs/react';
import { ChevronDown, Lock, Mail } from 'lucide-react';
import { useEffect, useEffectEvent, useRef, useState } from 'react';
import { show as mailboxSettings } from '@/actions/App/Modules/Communications/Http/Controllers/MailboxController';
import {
    index,
    store,
} from '@/actions/App/Modules/Communications/Http/Controllers/RecordEmailController';
import { EmailComposer } from '@/components/communications/email-composer';
import { EmailThread } from '@/components/communications/email-thread';
import { ListCell } from '@/components/data-table/list-cell';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Skeleton } from '@/components/ui/skeleton';
import { useLoaded } from '@/hooks/use-loaded';
import type {
    EmailThreadSummary,
    RecordEmailsResponse,
    TimelineRecord,
} from '@/types';

const PAGE = 10;

/**
 * The email conversations of a deal or contact, from the mailboxes of the
 * users who connected theirs, with a button to write one. It loads them
 * itself; give it the record's id as its `key`. Nothing is shown while no
 * mailbox can be connected and there are no emails.
 */
export function RecordEmails({ record }: { record: TimelineRecord }) {
    const [limit, setLimit] = useState(PAGE);
    const { data, hasFailed, load } = useLoaded<RecordEmailsResponse>(
        index({ target: record.type, id: record.id }, { query: { limit } }),
    );
    const [isWriting, setIsWriting] = useState(false);
    const writeButton = useRef<HTMLButtonElement>(null);
    const reload = useEffectEvent(load);

    // An email, a move or a privacy change made on the page.
    useEffect(() => router.on('success', () => reload()), []);

    if (data && data.threads.length === 0 && data.composer === null) {
        return null;
    }

    const composer = data?.composer;

    return (
        <section aria-labelledby="record-emails" className="space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 id="record-emails" className="text-base font-medium">
                    Emails
                </h2>
                {composer?.from && (
                    <Button
                        ref={writeButton}
                        variant="outline"
                        size="sm"
                        onClick={() => setIsWriting(true)}
                    >
                        <Mail aria-hidden="true" />
                        Write email
                    </Button>
                )}
            </div>

            {hasFailed && (
                <div
                    role="alert"
                    className="flex flex-wrap items-center gap-2 text-sm"
                >
                    The emails could not be loaded.
                    <Button variant="outline" size="sm" onClick={load}>
                        Try again
                    </Button>
                </div>
            )}

            {data === undefined && !hasFailed && (
                <div role="status" className="space-y-2">
                    <span className="sr-only">Loading the emails</span>
                    <Skeleton className="h-14" />
                </div>
            )}

            {composer && composer.from === null && (
                <p className="text-sm text-muted-foreground">
                    <Link
                        href={mailboxSettings()}
                        className="text-foreground underline underline-offset-4"
                    >
                        Connect your mailbox
                    </Link>{' '}
                    to write emails here and see the answers.
                </p>
            )}

            {data && data.threads.length > 0 && (
                <ul className="divide-y rounded-lg border">
                    {data.threads.map((thread) => (
                        <ThreadRow
                            key={thread.id}
                            thread={thread}
                            record={record}
                        />
                    ))}
                </ul>
            )}

            {data && data.threads.length === 0 && (
                <p className="text-sm text-muted-foreground">
                    There are no emails yet.
                </p>
            )}

            {data?.hasMore && (
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => setLimit(limit + PAGE)}
                >
                    Show older conversations
                </Button>
            )}

            {isWriting && composer?.from && (
                <EmailComposer
                    title="Write an email"
                    from={composer.from}
                    action={store({ target: record.type, id: record.id })}
                    to={composer.to ?? ''}
                    hasSubject
                    templates={{ record, options: composer.templates }}
                    onClose={() => setIsWriting(false)}
                    onReturnFocus={() => writeButton.current?.focus()}
                />
            )}
        </section>
    );
}

function ThreadRow({
    thread,
    record,
}: {
    thread: EmailThreadSummary;
    record: TimelineRecord;
}) {
    const [isOpen, setIsOpen] = useState(false);

    return (
        <li>
            <Collapsible open={isOpen} onOpenChange={setIsOpen}>
                <CollapsibleTrigger className="flex w-full items-start gap-2 rounded-lg p-3 text-left text-sm outline-none hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring">
                    <span className="min-w-0 flex-1 space-y-1">
                        <span className="flex flex-wrap items-center gap-2">
                            {thread.isPrivate && (
                                <Lock
                                    className="size-4 text-muted-foreground"
                                    aria-label="Private"
                                />
                            )}
                            <span className="font-medium break-words">
                                {thread.subject ?? 'No subject'}
                            </span>
                            {thread.hasFailed && (
                                <Badge variant="destructive">Not sent</Badge>
                            )}
                        </span>
                        <span className="block text-muted-foreground">
                            {[
                                thread.contacts.join(', '),
                                thread.emailCount === 1
                                    ? '1 email'
                                    : `${thread.emailCount} emails`,
                            ]
                                .filter(Boolean)
                                .join(' · ')}
                            {' · '}
                            <ListCell type="date" value={thread.lastEmailAt} />
                        </span>
                    </span>
                    <ChevronDown
                        className={`mt-1 size-4 shrink-0 transition-transform ${isOpen ? 'rotate-180' : ''}`}
                        aria-hidden="true"
                    />
                </CollapsibleTrigger>
                <CollapsibleContent>
                    <EmailThread threadId={thread.id} pageRecord={record} />
                </CollapsibleContent>
            </Collapsible>
        </li>
    );
}
