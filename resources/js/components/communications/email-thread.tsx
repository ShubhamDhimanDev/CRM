import { Link, router } from '@inertiajs/react';
import { useEffect, useEffectEvent, useRef, useState } from 'react';
import { email as draftAnswer } from '@/actions/App/Modules/Ai/Http/Controllers/ReplyDraftController';
import {
    answer,
    show,
} from '@/actions/App/Modules/Communications/Http/Controllers/EmailThreadController';
import { EmailComposer } from '@/components/communications/email-composer';
import { EmailItem } from '@/components/communications/email-item';
import {
    MoveThreadDialog,
    ThreadPrivacyDialog,
} from '@/components/communications/email-thread-dialogs';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useLoaded } from '@/hooks/use-loaded';
import { toField } from '@/lib/emails';
import type { EmailThreadResponse, TimelineRecord } from '@/types';

const PAGE = 20;

/** How long to look again for an email that is being sent. */
const SENDING_CHECKS = 6;
const SENDING_PAUSE = 5000;

type Dialog = 'reply' | 'reply-all' | 'move' | 'private';

/** The emails of an opened conversation, and what the user can do with it. */
export function EmailThread({
    threadId,
    pageRecord,
}: {
    threadId: number;
    /** The record whose page this is, which needs no link to itself. */
    pageRecord: TimelineRecord;
}) {
    const [limit, setLimit] = useState(PAGE);
    const {
        data: thread,
        hasFailed,
        load,
    } = useLoaded<EmailThreadResponse>(show(threadId, { query: { limit } }));
    const [dialog, setDialog] = useState<Dialog | null>(null);
    const opener = useRef<HTMLButtonElement | null>(null);
    const checks = useRef(0);
    const reload = useEffectEvent(load);

    // An answer, a move or a privacy change made on the page.
    useEffect(() => router.on('success', () => reload()), []);

    useEffect(() => {
        const isSending = thread?.emails.some(
            ({ status }) => status === 'queued',
        );

        if (!isSending) {
            checks.current = 0;

            return;
        }

        if (checks.current >= SENDING_CHECKS) {
            return;
        }

        const timer = setTimeout(() => {
            checks.current++;
            reload();
        }, SENDING_PAUSE);

        return () => clearTimeout(timer);
    }, [thread]);

    if (thread === undefined) {
        return hasFailed ? (
            <div
                role="alert"
                className="flex flex-wrap items-center gap-2 p-3 text-sm"
            >
                The conversation could not be loaded.
                <Button variant="outline" size="sm" onClick={load}>
                    Try again
                </Button>
            </div>
        ) : (
            <div role="status" className="space-y-2 p-3">
                <span className="sr-only">Loading the conversation</span>
                <Skeleton className="h-4 w-1/2" />
                <Skeleton className="h-20" />
            </div>
        );
    }

    const lastId = thread.emails.at(-1)?.id;
    const isAboutThisPage =
        thread.about?.type === pageRecord.type &&
        thread.about.id === pageRecord.id;

    function button(name: Dialog, label: string, isMain = false) {
        return (
            <Button
                variant={isMain ? 'default' : 'outline'}
                size="sm"
                onClick={(event) => {
                    opener.current = event.currentTarget;
                    setDialog(name);
                }}
            >
                {label}
            </Button>
        );
    }

    const dialogProps = {
        onClose: () => setDialog(null),
        onReturnFocus: () => opener.current?.focus(),
    };

    return (
        <div className="border-t">
            <div className="space-y-1 p-3 text-sm text-muted-foreground">
                <p>
                    From the mailbox of {thread.mailboxOwner}.
                    {thread.isPrivate && ' Only they can read it.'}
                </p>
                {thread.about && !isAboutThisPage && (
                    <p>
                        About{' '}
                        {thread.about.url ? (
                            <Link
                                href={thread.about.url}
                                className="text-foreground underline underline-offset-4"
                            >
                                {thread.about.title}
                            </Link>
                        ) : (
                            thread.about.title
                        )}
                    </p>
                )}
            </div>
            {thread.hasOlder && (
                <div className="border-t p-3">
                    <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => setLimit(limit + PAGE)}
                    >
                        Show older emails
                    </Button>
                </div>
            )}
            <ol className="divide-y border-t">
                {thread.emails.map((email) => (
                    <EmailItem
                        key={email.id}
                        email={email}
                        startsOpen={email.id === lastId}
                    />
                ))}
            </ol>
            <div className="flex flex-wrap gap-2 border-t p-3">
                {thread.answer && button('reply', 'Reply', true)}
                {thread.answer &&
                    thread.answer.others.length > 0 &&
                    button('reply-all', 'Reply to all')}
                {(thread.moveTargets.length > 0 || thread.about) &&
                    button('move', 'Move')}
                {thread.can.setPrivate &&
                    button(
                        'private',
                        thread.isPrivate ? 'Share' : 'Make private',
                    )}
            </div>

            {(dialog === 'reply' || dialog === 'reply-all') &&
                thread.answer && (
                    <EmailComposer
                        title={
                            dialog === 'reply' ? 'Reply' : 'Reply to everybody'
                        }
                        action={answer(thread.id)}
                        draftRoute={draftAnswer(thread.id)}
                        to={toField(thread.answer.to)}
                        cc={
                            dialog === 'reply-all'
                                ? toField(thread.answer.others)
                                : ''
                        }
                        {...dialogProps}
                    />
                )}
            {dialog === 'move' && (
                <MoveThreadDialog thread={thread} {...dialogProps} />
            )}
            {dialog === 'private' && (
                <ThreadPrivacyDialog thread={thread} {...dialogProps} />
            )}
        </div>
    );
}
