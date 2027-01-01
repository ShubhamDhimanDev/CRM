import { Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { Fragment, useEffect, useRef } from 'react';
import {
    index,
    markRead,
    setDone,
} from '@/actions/App/Modules/Communications/Http/Controllers/ChatController';
import { ChatComposer } from '@/components/communications/chat-composer';
import { ChatMessage } from '@/components/communications/chat-message';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { ChatDetails } from '@/types';

/** More messages it asks for at a time, as on the server. */
const PAGE = 50;

const day = new Intl.DateTimeFormat(undefined, { dateStyle: 'full' });

/** An open chat: its messages, and answering. */
export function ChatConversation({
    chat,
    className,
}: {
    chat: ChatDetails;
    className?: string;
}) {
    const messages = useRef<HTMLDivElement>(null);
    const isAtEnd = useRef(true);
    const done = useForm({ is_done: !chat.isDone });
    const lastId = chat.messages.at(-1)?.id;

    // The last message is in view, also when a new one comes in.
    useEffect(() => {
        isAtEnd.current = true;
        messages.current?.scrollTo({ top: messages.current.scrollHeight });
    }, [chat.id, lastId]);

    function noteEnd() {
        const box = messages.current;

        if (box) {
            isAtEnd.current =
                box.scrollHeight - box.scrollTop - box.clientHeight < 40;
        }
    }

    // A photo makes the chat longer once it is loaded.
    function keepEnd() {
        if (isAtEnd.current) {
            messages.current?.scrollTo({ top: messages.current.scrollHeight });
        }
    }

    // Read once somebody has the chat on the screen.
    useEffect(() => {
        if (chat.unreadCount === 0 || lastId === undefined) {
            return;
        }

        function read() {
            if (document.visibilityState === 'visible') {
                router.put(
                    markRead(chat.id),
                    { last_message_id: lastId ?? 0 },
                    {
                        async: true,
                        showProgress: false,
                        preserveScroll: true,
                        preserveState: true,
                        only: ['list', 'chat'],
                    },
                );
            }
        }

        read();
        document.addEventListener('visibilitychange', read);

        return () => document.removeEventListener('visibilitychange', read);
    }, [chat.id, chat.unreadCount, lastId]);

    return (
        <section
            aria-label={`Chat with ${chat.contact.name}`}
            className={cn('flex min-h-0 flex-col panel', className)}
        >
            <header className="flex flex-wrap items-center justify-between gap-3 border-b p-4">
                <div className="flex min-w-0 items-center gap-2">
                    <Button
                        variant="ghost"
                        size="icon"
                        className="lg:hidden"
                        asChild
                    >
                        <Link href={index()} aria-label="All chats">
                            <ArrowLeft aria-hidden="true" />
                        </Link>
                    </Button>
                    <div className="min-w-0 space-y-0.5">
                        <h2 className="flex flex-wrap items-center gap-2 text-lg font-medium">
                            <Link
                                href={chat.contact.url}
                                className="break-words underline-offset-4 hover:underline"
                            >
                                {chat.contact.name}
                            </Link>
                            {chat.isDone && (
                                <Badge variant="outline">Done</Badge>
                            )}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {[
                                chat.app,
                                chat.contact.phone ?? 'no phone number',
                            ].join(', ')}
                            {chat.about?.url && (
                                <>
                                    , about{' '}
                                    <Link
                                        href={chat.about.url}
                                        className="text-foreground underline underline-offset-4"
                                    >
                                        {chat.about.title}
                                    </Link>
                                </>
                            )}
                        </p>
                    </div>
                </div>
                <Button
                    variant="outline"
                    size="sm"
                    disabled={done.processing}
                    onClick={() => {
                        done.transform(() => ({ is_done: !chat.isDone }));
                        done.submit(setDone(chat.id), {
                            preserveScroll: true,
                            preserveState: true,
                        });
                    }}
                >
                    {chat.isDone ? 'Open again' : 'Mark as done'}
                </Button>
            </header>

            <div
                ref={messages}
                onScroll={noteEnd}
                onLoadCapture={keepEnd}
                tabIndex={0}
                role="log"
                aria-label="Messages"
                className="min-h-0 flex-1 overflow-y-auto p-4 outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset"
            >
                {chat.hasOlder && (
                    <div className="pb-4 text-center">
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() =>
                                router.reload({
                                    only: ['chat'],
                                    data: {
                                        messages: chat.messages.length + PAGE,
                                    },
                                })
                            }
                        >
                            Show older messages
                        </Button>
                    </div>
                )}
                <ol className="space-y-4">
                    {chat.messages.map((message, position) => {
                        const date = day.format(new Date(message.occurredAt));
                        const before = chat.messages[position - 1];
                        const isNewDay =
                            before === undefined ||
                            day.format(new Date(before.occurredAt)) !== date;

                        return (
                            <Fragment key={message.id}>
                                {isNewDay && (
                                    <li className="text-center text-xs text-muted-foreground">
                                        {date}
                                    </li>
                                )}
                                <ChatMessage
                                    chatId={chat.id}
                                    message={message}
                                    customer={chat.contact.name}
                                />
                            </Fragment>
                        );
                    })}
                </ol>
            </div>

            <footer className="border-t p-4">
                <ChatComposer key={chat.id} chat={chat} />
            </footer>
        </section>
    );
}
