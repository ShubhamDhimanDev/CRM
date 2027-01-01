import { Link, router } from '@inertiajs/react';
import { show } from '@/actions/App/Modules/Communications/Http/Controllers/ChatController';
import { ListSearch } from '@/components/data-table/list-search';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { timeSince } from '@/lib/time-since';
import { cn } from '@/lib/utils';
import type { ChatsPageProps } from '@/types';

/** More chats the list asks for at a time, as on the server. */
const PAGE = 30;

type Props = Pick<ChatsPageProps, 'list' | 'filter' | 'filters' | 'search'> & {
    /** The chat that is open. */
    currentId: number | null;
    className?: string;
};

/** The chats to choose from, with a filter and a search for the customer. */
export function ChatList({
    list,
    filter,
    filters,
    search,
    currentId,
    className,
}: Props) {
    const query = {
        ...(filter === 'open' ? {} : { filter }),
        ...(search === '' ? {} : { search }),
    };

    function change(next: Record<string, string>) {
        router.reload({
            only: ['list', 'filter', 'search'],
            data: { filter, search, limit: undefined, ...next },
            replace: true,
        });
    }

    return (
        <section
            aria-label="Chats"
            className={cn('flex min-h-0 flex-col gap-3', className)}
        >
            <ListSearch
                value={search}
                label="Search customers"
                maxLength={100}
                onSearch={(term) => change({ search: term })}
            />
            <div className="flex gap-1" role="group" aria-label="Show">
                {filters.map(({ value, label }) => (
                    <Button
                        key={value}
                        size="sm"
                        variant={value === filter ? 'default' : 'ghost'}
                        aria-pressed={value === filter}
                        onClick={() => change({ filter: value })}
                    >
                        {label}
                        {value === 'unread' && list.unreadCount > 0 && (
                            <span className="tabular-nums">
                                {list.unreadCount}
                            </span>
                        )}
                    </Button>
                ))}
            </div>
            {list.chats.length === 0 ? (
                <p className="panel-empty p-6 text-center text-sm text-muted-foreground">
                    {search === ''
                        ? 'No chats here.'
                        : 'No customer with a chat was found.'}
                </p>
            ) : (
                <ul className="min-h-0 flex-1 divide-y overflow-y-auto panel">
                    {list.chats.map((chat) => (
                        <li key={chat.id}>
                            <Link
                                href={show(chat.id, { query })}
                                preserveScroll
                                preserveState
                                aria-current={
                                    chat.id === currentId ? 'page' : undefined
                                }
                                className={cn(
                                    'block space-y-1 px-4 py-3 text-sm outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset',
                                    chat.id === currentId && 'bg-accent',
                                )}
                            >
                                <span className="flex items-baseline justify-between gap-3">
                                    <span
                                        className={cn(
                                            'truncate',
                                            chat.unreadCount > 0
                                                ? 'font-semibold'
                                                : 'font-medium',
                                        )}
                                    >
                                        {chat.contact}
                                    </span>
                                    <span className="shrink-0 text-xs text-muted-foreground">
                                        {chat.app},{' '}
                                        <time dateTime={chat.lastMessageAt}>
                                            {timeSince(chat.lastMessageAt)}
                                        </time>
                                    </span>
                                </span>
                                <span className="flex items-center justify-between gap-3">
                                    <span className="truncate text-muted-foreground">
                                        {chat.isAnswered && 'You: '}
                                        {chat.excerpt}
                                    </span>
                                    {chat.unreadCount > 0 && (
                                        <Badge>
                                            {chat.unreadCount}
                                            <span className="sr-only">
                                                {' '}
                                                unread
                                            </span>
                                        </Badge>
                                    )}
                                </span>
                            </Link>
                        </li>
                    ))}
                    {list.hasMore && (
                        <li className="p-3 text-center">
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() =>
                                    change({
                                        limit: String(list.chats.length + PAGE),
                                    })
                                }
                            >
                                Show more
                            </Button>
                        </li>
                    )}
                </ul>
            )}
        </section>
    );
}
