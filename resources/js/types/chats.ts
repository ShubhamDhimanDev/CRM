import type { ListOption } from './lists';

export type ChatSummary = {
    id: number;
    /** The messaging app, such as "WhatsApp". */
    app: string;
    contact: string;
    excerpt: string;
    /** Whether the last message is one of the business. */
    isAnswered: boolean;
    unreadCount: number;
    isDone: boolean;
    lastMessageAt: string;
};

export type ChatMessageDetails = {
    id: number;
    isInbound: boolean;
    kind: string;
    kindLabel: string;
    text: string | null;
    file: {
        name: string | null;
        size: number | null;
        isPicture: boolean;
        /** False until the CRM has its own copy. */
        isStored: boolean;
        problem: string | null;
    } | null;
    /** The ad the customer opened the chat from. */
    ad: { headline: string | null } | null;
    /** Null for a message of the customer. */
    status: 'queued' | 'sent' | 'delivered' | 'read' | 'failed' | null;
    error: string | null;
    sender: string | null;
    occurredAt: string;
};

export type ChatDetails = {
    id: number;
    app: string;
    contact: { name: string; phone: string | null; url: string };
    profileName: string | null;
    /** The deal it is filed under, when the user may see it. */
    about: { title: string; url: string | null } | null;
    isDone: boolean;
    unreadCount: number;
    /** Whether the number or page it was written to is still connected. */
    isConnected: boolean;
    /** The longest text the app takes; null while it is not connected. */
    textMax: number | null;
    /** Whether the app has approved texts for later than 24 hours. */
    hasTemplates: boolean;
    /** Until when any text may be sent; null when only a template may. */
    windowEndsAt: string | null;
    messages: ChatMessageDetails[];
    hasOlder: boolean;
};

export type ChatTemplateOption = {
    name: string;
    language: string;
    body: string;
    valueCount: number;
};

export type ChatTemplatesResponse = {
    templates: ChatTemplateOption[];
    problem: string | null;
};

export type ChatsPageProps = {
    list: { chats: ChatSummary[]; hasMore: boolean; unreadCount: number };
    filter: string;
    filters: ListOption[];
    search: string;
    /** Null on the list itself. */
    chat: ChatDetails | null;
    isConnected: boolean;
    /** Null for users who cannot connect services. */
    connectUrl: string | null;
};
