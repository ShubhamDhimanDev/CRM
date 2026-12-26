import type { ListOption } from './lists';

export type EmailAddress = { address: string; name: string | null };

export type MailboxPageProps = {
    /** Null while the user's mailbox is not connected. */
    mailbox: {
        address: string;
        provider: string;
        /** False while the service is switched off or its sign-in is lost. */
        isWorking: boolean;
        connectedAt: string;
        syncedAt: string | null;
    } | null;
    /** The mailbox connected before, when none is now. */
    lastAddress: string | null;
    providers: { key: string; label: string; connectUrl: string }[];
};

export type EmailThreadSummary = {
    id: number;
    subject: string | null;
    isPrivate: boolean;
    lastEmailAt: string;
    emailCount: number;
    hasFailed: boolean;
    mailboxOwner: string;
    contacts: string[];
};

export type EmailComposerOptions = {
    /** Null while the user's mailbox is not connected. */
    from: string | null;
    /** The contact's address. */
    to: string | null;
    templates: ListOption[];
};

export type RecordEmailsResponse = {
    threads: EmailThreadSummary[];
    hasMore: boolean;
    /** Null when the user cannot write emails here. */
    composer: EmailComposerOptions | null;
};

export type EmailFile = {
    id: string;
    name: string;
    size: number;
    isAvailable: boolean;
};

export type EmailDetails = {
    id: number;
    direction: 'inbound' | 'outbound';
    from: EmailAddress | null;
    to: EmailAddress[];
    cc: EmailAddress[];
    bcc: EmailAddress[];
    text: string | null;
    hasHtml: boolean;
    /** The text was too long to keep whole. */
    isCut: boolean;
    isAutomatic: boolean;
    /** Null once it is sent, and for received emails. */
    status: 'queued' | 'failed' | null;
    error: string | null;
    occurredAt: string;
    attachments: EmailFile[];
};

export type EmailMoveTarget = { type: string; id: number; title: string };

export type EmailThreadResponse = {
    id: number;
    subject: string | null;
    isPrivate: boolean;
    mailboxOwner: string;
    about: (EmailMoveTarget & { url: string | null }) | null;
    /** The oldest first. */
    emails: EmailDetails[];
    hasOlder: boolean;
    /** Whom an answer goes to; null when the user cannot answer. */
    answer: { to: EmailAddress[]; others: EmailAddress[] } | null;
    moveTargets: EmailMoveTarget[];
    can: { setPrivate: boolean };
};
