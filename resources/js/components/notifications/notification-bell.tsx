import { Link, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { index } from '@/actions/App/Modules/Notifications/Http/Controllers/NotificationController';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/**
 * The link to the notification centre with the unread count, a shared prop
 * that every page visit refreshes.
 */
export function NotificationBell({ className }: { className?: string }) {
    const { notifications } = usePage().props;

    if (!notifications) {
        return null;
    }

    const { unreadCount } = notifications;

    return (
        <Button
            variant="ghost"
            size="icon"
            className={cn('relative', className)}
            asChild
        >
            <Link
                href={index()}
                aria-label={
                    unreadCount > 0
                        ? `Notifications, ${unreadCount} unread`
                        : 'Notifications'
                }
            >
                <Bell aria-hidden="true" />
                {unreadCount > 0 && (
                    <span
                        aria-hidden="true"
                        className="absolute top-0.5 right-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-primary px-1 text-[10px] font-medium text-primary-foreground"
                    >
                        {unreadCount > 99 ? '99+' : unreadCount}
                    </span>
                )}
            </Link>
        </Button>
    );
}
