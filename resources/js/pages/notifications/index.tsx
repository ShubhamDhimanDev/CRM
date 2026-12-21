import { Head, Link, useForm } from '@inertiajs/react';
import {
    index,
    markAllRead,
} from '@/actions/App/Modules/Notifications/Http/Controllers/NotificationController';
import { CursorPagination } from '@/components/cursor-pagination';
import Heading from '@/components/heading';
import { NotificationRow } from '@/components/notifications/notification-row';
import { Button } from '@/components/ui/button';
import { edit as editPreferences } from '@/routes/notifications/preferences';
import type { NotificationsPageProps } from '@/types';

export default function Notifications({
    notifications,
    unreadCount,
}: NotificationsPageProps) {
    const markAllForm = useForm({});

    return (
        <>
            <Head title="Notifications" />
            <div className="mx-auto w-full max-w-3xl space-y-6 px-4 py-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Notifications"
                        description={
                            unreadCount > 0
                                ? `${unreadCount} unread`
                                : 'You have read everything.'
                        }
                    />
                    <div className="flex flex-wrap gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            disabled={
                                unreadCount === 0 || markAllForm.processing
                            }
                            onClick={() =>
                                markAllForm.submit(markAllRead(), {
                                    preserveScroll: true,
                                })
                            }
                        >
                            Mark all as read
                        </Button>
                        <Button variant="outline" size="sm" asChild>
                            <Link href={editPreferences()}>Preferences</Link>
                        </Button>
                    </div>
                </div>

                {notifications.data.length > 0 ? (
                    <ul className="space-y-2" aria-label="Notifications">
                        {notifications.data.map((notification) => (
                            <NotificationRow
                                key={notification.id}
                                notification={notification}
                            />
                        ))}
                    </ul>
                ) : (
                    <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                        There are no notifications.
                    </p>
                )}

                <CursorPagination
                    page={notifications}
                    label="Pages of notifications"
                />
            </div>
        </>
    );
}

Notifications.layout = {
    breadcrumbs: [{ title: 'Notifications', href: index() }],
};
