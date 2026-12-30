import { Link } from '@inertiajs/react';
import { show } from '@/actions/App/Modules/Communications/Http/Controllers/ChatController';
import { ListCell } from '@/components/data-table/list-cell';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

type Props = {
    chats: {
        id: number;
        app: string;
        unreadCount: number;
        isDone: boolean;
        lastMessageAt: string;
    }[];
};

/** The chats with a customer, on the page of the contact or deal. */
export function ChatsPanel({ chats }: Props) {
    return (
        <ul className="divide-y text-sm">
            {chats.map(({ id, app, unreadCount, isDone, lastMessageAt }) => (
                <li
                    key={id}
                    className="flex flex-wrap items-center justify-between gap-3 py-3"
                >
                    <div className="space-y-1">
                        <p className="flex flex-wrap items-center gap-2 font-medium">
                            {app}
                            {unreadCount > 0 && (
                                <Badge>{unreadCount} unread</Badge>
                            )}
                            {isDone && <Badge variant="outline">Done</Badge>}
                        </p>
                        <p className="text-muted-foreground">
                            Last message{' '}
                            <ListCell type="date" value={lastMessageAt} />
                        </p>
                    </div>
                    <Button variant="outline" size="sm" asChild>
                        <Link href={show(id)}>Open the chat</Link>
                    </Button>
                </li>
            ))}
        </ul>
    );
}
