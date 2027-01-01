import { Head, Link, usePoll } from '@inertiajs/react';
import { index } from '@/actions/App/Modules/Communications/Http/Controllers/ChatController';
import { ChatConversation } from '@/components/communications/chat-conversation';
import { ChatList } from '@/components/communications/chat-list';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { ChatsPageProps } from '@/types';

/** How often new messages are asked for, in milliseconds. */
const REFRESH = 10_000;

/** The chats in messaging apps with customers (DES-0036, DES-0042). */
export default function Chats({
    chat,
    isConnected,
    connectUrl,
    ...list
}: ChatsPageProps) {
    usePoll(REFRESH, { only: ['list', 'chat'] });

    const hasChats =
        chat !== null ||
        list.list.chats.length > 0 ||
        list.search !== '' ||
        list.filter !== 'open';

    return (
        <>
            <Head title={chat ? `Chat with ${chat.contact.name}` : 'Chats'} />
            <div className="flex w-full flex-1 flex-col gap-5 px-4 py-5 md:px-6">
                <div className={cn('page-header', chat && 'max-lg:hidden')}>
                    <Heading
                        variant="small"
                        title="Chats"
                        description="What customers write to you in WhatsApp and Messenger. Somebody new becomes a lead."
                    />
                </div>
                {!isConnected && !hasChats ? (
                    <EmptyState
                        title="No messaging app is connected yet"
                        description={
                            connectUrl
                                ? 'Connect your WhatsApp Business number or your Facebook page. Messages of customers then arrive here and become leads.'
                                : 'An administrator can connect the WhatsApp Business number or the Facebook page of the business. Messages of customers then arrive here.'
                        }
                    >
                        {connectUrl && (
                            <Button asChild>
                                <Link href={connectUrl}>
                                    Go to the connections
                                </Link>
                            </Button>
                        )}
                    </EmptyState>
                ) : (
                    <div className="grid min-h-0 gap-5 lg:h-[calc(100svh-13rem)] lg:min-h-[32rem] lg:grid-cols-[20rem_1fr]">
                        <ChatList
                            {...list}
                            currentId={chat?.id ?? null}
                            className={cn(chat && 'max-lg:hidden')}
                        />
                        {chat ? (
                            <ChatConversation
                                chat={chat}
                                className="max-lg:h-[calc(100svh-8rem)]"
                            />
                        ) : (
                            <div className="hidden place-content-center panel-empty p-10 text-center text-sm text-muted-foreground lg:grid">
                                Choose a chat to read it.
                            </div>
                        )}
                    </div>
                )}
            </div>
        </>
    );
}

Chats.layout = {
    breadcrumbs: [{ title: 'Chats', href: index() }],
};
