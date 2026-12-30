import type { CursorPaginated } from './access';

/**
 * Props of the notification centre and the preferences page (DES-0008,
 * TASK-0034). Built on the server by the Notifications module.
 */

export type StaffNotification = {
    id: string;
    typeKey: string | null;
    title: string;
    body: string | null;
    /** The page it is about: a path or URL of this install. */
    url: string | null;
    /** ISO 8601; null while unread. */
    readAt: string | null;
    createdAt: string | null;
};

export type NotificationsPageProps = {
    notifications: CursorPaginated<StaffNotification>;
    unreadCount: number;
};

/** The channels a user switches per type; in-app is always on. */
export type PreferenceChannel = 'mail' | 'push' | 'sms';

export type ChannelChoice = {
    channel: PreferenceChannel;
    enabled: boolean;
    configurable: boolean;
    mandatory: boolean;
    /** False while this install cannot deliver through the channel. */
    available: boolean;
};

export type NotificationTypeChoices = {
    key: string;
    label: string;
    description: string;
    inApp: boolean;
    channels: ChannelChoice[];
};

/** A browser or installed app that receives the user's push notifications. */
export type PushDevice = {
    id: number;
    /** SHA-256 of the address the browser is reached at. */
    endpointHash: string;
    label: string;
    /** ISO 8601. */
    addedAt: string | null;
    /** ISO 8601; null until the first alert. */
    lastUsedAt: string | null;
};

export type NotificationPreferenceGroup = {
    module: string;
    label: string;
    types: NotificationTypeChoices[];
};
