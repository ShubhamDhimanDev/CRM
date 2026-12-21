import { Link, router, useForm, useHttp } from '@inertiajs/react';
import type { MouseEvent } from 'react';
import { markRead } from '@/actions/App/Modules/Notifications/Http/Controllers/NotificationController';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { StaffNotification } from '@/types';

/**
 * The path of a link into this install. Links are stored with the address
 * the server knows itself by, which can differ from the one in the browser.
 */
function pathOf(url: string): string {
    const { pathname, search, hash } = new URL(url, 'http://localhost');

    return `${pathname}${search}${hash}`;
}

/** One notification; opening it also marks it read. */
export function NotificationRow({
    notification,
}: {
    notification: StaffNotification;
}) {
    const isUnread = notification.readAt === null;
    const markReadForm = useForm({});
    const markReadRequest = useHttp({});
    const path = notification.url ? pathOf(notification.url) : null;

    /** Marks it read first, so the count on the opened page is right. */
    function open(event: MouseEvent, href: string) {
        const opensElsewhere =
            event.metaKey || event.ctrlKey || event.shiftKey || event.altKey;

        if (!isUnread || opensElsewhere) {
            return;
        }

        event.preventDefault();
        markReadRequest
            .submit(markRead(notification.id))
            .catch(() => undefined)
            .finally(() => router.visit(href));
    }

    return (
        <li
            className={cn(
                'flex items-start justify-between gap-3 rounded-lg border p-4',
                isUnread && 'border-primary/40 bg-muted/50',
            )}
        >
            <div className="min-w-0 space-y-1 text-sm">
                <h3
                    className={cn(
                        'text-base break-words',
                        isUnread && 'font-medium',
                    )}
                >
                    {isUnread && <span className="sr-only">Unread: </span>}
                    {path ? (
                        <Link
                            href={path}
                            className="underline-offset-4 hover:underline"
                            onClick={(event: MouseEvent) => open(event, path)}
                        >
                            {notification.title}
                        </Link>
                    ) : (
                        notification.title
                    )}
                </h3>
                {notification.body && (
                    <p className="break-words whitespace-pre-line">
                        {notification.body}
                    </p>
                )}
                {notification.createdAt && (
                    <p className="text-muted-foreground">
                        <time dateTime={notification.createdAt}>
                            {new Intl.DateTimeFormat(undefined, {
                                dateStyle: 'medium',
                                timeStyle: 'short',
                            }).format(new Date(notification.createdAt))}
                        </time>
                    </p>
                )}
            </div>

            {isUnread && (
                <Button
                    variant="ghost"
                    size="sm"
                    className="shrink-0"
                    aria-label={`Mark "${notification.title}" as read`}
                    disabled={markReadForm.processing}
                    onClick={() =>
                        markReadForm.submit(markRead(notification.id), {
                            preserveScroll: true,
                        })
                    }
                >
                    Mark as read
                </Button>
            )}
        </li>
    );
}
