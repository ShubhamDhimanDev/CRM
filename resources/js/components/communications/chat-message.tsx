import { Download, Megaphone } from 'lucide-react';
import { file as fileRoute } from '@/actions/App/Modules/Communications/Http/Controllers/ChatController';
import { fileSize } from '@/lib/emails';
import { cn } from '@/lib/utils';
import type { ChatMessageDetails } from '@/types';

const statusLabels: Record<
    NonNullable<ChatMessageDetails['status']>,
    string
> = {
    queued: 'Being sent',
    sent: 'Sent',
    delivered: 'Delivered',
    read: 'Read',
    failed: 'Not sent',
};

const time = new Intl.DateTimeFormat(undefined, { timeStyle: 'short' });

/** One message, on the side of whoever wrote it. */
export function ChatMessage({
    chatId,
    message,
    customer,
}: {
    chatId: number;
    message: ChatMessageDetails;
    customer: string;
}) {
    const { isInbound, status } = message;

    if (message.kind === 'notice') {
        return (
            <li className="px-6 text-center text-xs text-muted-foreground">
                {message.text ?? message.kindLabel}
            </li>
        );
    }

    return (
        <li
            className={cn(
                'flex flex-col gap-1',
                isInbound ? 'items-start' : 'items-end',
            )}
        >
            <span className="sr-only">
                {isInbound ? customer : (message.sender ?? 'You')}:
            </span>
            <div
                className={cn(
                    'max-w-[85%] space-y-2 rounded-2xl px-4 py-2 text-sm sm:max-w-[70%]',
                    isInbound
                        ? 'rounded-bl-sm bg-well'
                        : 'rounded-br-sm bg-sidebar-primary text-sidebar-primary-foreground',
                )}
            >
                {message.ad && (
                    <p className="flex items-start gap-2 text-xs text-muted-foreground">
                        <Megaphone
                            className="mt-0.5 size-3.5 shrink-0"
                            aria-hidden="true"
                        />
                        <span className="break-words">
                            Came from your ad
                            {message.ad.headline && `: ${message.ad.headline}`}
                        </span>
                    </p>
                )}
                {message.file && <ChatFile chatId={chatId} message={message} />}
                {message.text !== null ? (
                    <p className="break-words whitespace-pre-wrap">
                        {message.text}
                    </p>
                ) : (
                    message.file === null && (
                        <p className="italic">{message.kindLabel}</p>
                    )
                )}
            </div>
            <p className="px-1 text-xs text-muted-foreground">
                {!isInbound && message.sender && `${message.sender}, `}
                <time dateTime={message.occurredAt}>
                    {time.format(new Date(message.occurredAt))}
                </time>
                {status && status !== 'failed' && `, ${statusLabels[status]}`}
            </p>
            {status === 'failed' && (
                <p className="max-w-[85%] px-1 text-right text-xs text-red-700 dark:text-red-400">
                    {statusLabels.failed}. {message.error}
                </p>
            )}
        </li>
    );
}

function ChatFile({
    chatId,
    message,
}: {
    chatId: number;
    message: ChatMessageDetails;
}) {
    const { file, kindLabel } = message;

    if (file === null) {
        return null;
    }

    if (!file.isStored) {
        return (
            <p className="italic">
                {kindLabel}.{' '}
                {file.problem ?? 'It is being fetched from WhatsApp.'}
            </p>
        );
    }

    const params = { chat: chatId, message: message.id };

    if (file.isPicture) {
        return (
            <a href={fileRoute.url(params)} target="_blank" rel="noreferrer">
                <img
                    src={fileRoute.url(params)}
                    alt={message.text ? '' : 'Sent by the customer'}
                    loading="lazy"
                    className="max-h-72 rounded-lg"
                />
                <span className="sr-only">Open the photo</span>
            </a>
        );
    }

    return (
        <a
            href={fileRoute.url(params)}
            className="flex items-center gap-2 underline underline-offset-4"
        >
            <Download className="size-4 shrink-0" aria-hidden="true" />
            <span className="break-all">
                {file.name ?? kindLabel}
                {file.size !== null && ` (${fileSize(file.size)})`}
            </span>
        </a>
    );
}
