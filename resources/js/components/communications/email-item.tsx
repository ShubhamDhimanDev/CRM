import { ChevronDown, Paperclip } from 'lucide-react';
import { useState } from 'react';
import {
    attachment,
    show,
} from '@/actions/App/Modules/Communications/Http/Controllers/EmailContentController';
import { ListCell } from '@/components/data-table/list-cell';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { fileSize, nameOf } from '@/lib/emails';
import type { EmailAddress, EmailDetails } from '@/types';

type View = 'text' | 'formatted' | 'pictures';

/** One email of a conversation; the text of older ones opens on demand. */
export function EmailItem({
    email,
    startsOpen,
}: {
    email: EmailDetails;
    startsOpen: boolean;
}) {
    const [isOpen, setIsOpen] = useState(startsOpen);
    const sender = email.from ? nameOf(email.from) : 'Unknown sender';

    return (
        <li className="p-3 text-sm">
            <Collapsible open={isOpen} onOpenChange={setIsOpen}>
                <CollapsibleTrigger className="flex w-full items-start gap-2 rounded-sm text-left outline-none focus-visible:ring-2 focus-visible:ring-ring">
                    <span className="min-w-0 flex-1 space-y-1">
                        <span className="flex flex-wrap items-center gap-2">
                            <span className="font-medium break-words">
                                {email.direction === 'inbound'
                                    ? `From ${sender}`
                                    : `Sent by ${sender}`}
                            </span>
                            {email.isAutomatic && (
                                <Badge variant="outline">Automatic</Badge>
                            )}
                            {email.status === 'queued' && (
                                <Badge variant="secondary">Being sent</Badge>
                            )}
                            {email.status === 'failed' && (
                                <Badge variant="destructive">Not sent</Badge>
                            )}
                            {email.attachments.length > 0 && (
                                <Paperclip
                                    className="size-4 text-muted-foreground"
                                    aria-label="Has files"
                                />
                            )}
                        </span>
                        <span className="block text-muted-foreground">
                            <ListCell type="date" value={email.occurredAt} />
                        </span>
                    </span>
                    <ChevronDown
                        className={`mt-1 size-4 shrink-0 transition-transform ${isOpen ? 'rotate-180' : ''}`}
                        aria-hidden="true"
                    />
                </CollapsibleTrigger>
                <CollapsibleContent className="space-y-3 pt-3">
                    <dl className="space-y-1 text-muted-foreground">
                        <Recipients label="To" addresses={email.to} />
                        <Recipients label="Copy" addresses={email.cc} />
                        <Recipients label="Hidden copy" addresses={email.bcc} />
                    </dl>
                    {email.error && (
                        <p className="text-red-700 dark:text-red-400">
                            {email.error}
                        </p>
                    )}
                    <EmailBody email={email} sender={sender} />
                    {email.attachments.length > 0 && (
                        <EmailFiles email={email} />
                    )}
                </CollapsibleContent>
            </Collapsible>
        </li>
    );
}

function Recipients({
    label,
    addresses,
}: {
    label: string;
    addresses: EmailAddress[];
}) {
    return (
        addresses.length > 0 && (
            <div className="flex gap-1">
                <dt>{label}:</dt>
                <dd className="min-w-0 break-words">
                    {addresses.map(nameOf).join(', ')}
                </dd>
            </div>
        )
    );
}

/**
 * The plain text first. The formatted version is a stranger's page, so it
 * is shown in a frame that may run and load nothing; pictures only once the
 * user asks, because loading them tells the sender it was opened.
 */
function EmailBody({ email, sender }: { email: EmailDetails; sender: string }) {
    const hasText = (email.text ?? '').trim() !== '';
    const [view, setView] = useState<View>(
        hasText || !email.hasHtml ? 'text' : 'formatted',
    );

    return (
        <div className="space-y-2">
            {view === 'text' ? (
                <p className="max-h-[32rem] overflow-y-auto break-words whitespace-pre-wrap">
                    {hasText ? email.text : 'This email has no text.'}
                </p>
            ) : (
                <iframe
                    key={view}
                    title={`Email from ${sender}`}
                    src={show.url(email.id, {
                        query: { images: view === 'pictures' ? 1 : undefined },
                    })}
                    sandbox="allow-popups allow-popups-to-escape-sandbox"
                    referrerPolicy="no-referrer"
                    className="h-96 w-full resize-y rounded-md border bg-white"
                />
            )}
            {email.isCut && (
                <p className="text-muted-foreground">
                    The email is longer. Open it in the mailbox to read the
                    rest.
                </p>
            )}
            {email.hasHtml && (
                <div className="flex flex-wrap items-center gap-2">
                    {hasText && (
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                setView(view === 'text' ? 'formatted' : 'text')
                            }
                        >
                            {view === 'text'
                                ? 'Show formatted'
                                : 'Show plain text'}
                        </Button>
                    )}
                    {view === 'formatted' && (
                        <>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => setView('pictures')}
                            >
                                Show pictures
                            </Button>
                            <span className="text-muted-foreground">
                                The sender may then see that it was opened.
                            </span>
                        </>
                    )}
                </div>
            )}
        </div>
    );
}

function EmailFiles({ email }: { email: EmailDetails }) {
    return (
        <ul className="flex flex-wrap gap-2" aria-label="Files">
            {email.attachments.map((file) => (
                <li key={file.id} className="max-w-full">
                    {file.isAvailable ? (
                        <Button
                            variant="outline"
                            size="sm"
                            className="max-w-full"
                            asChild
                        >
                            {/* A download, not a page of the CRM. */}
                            <a
                                href={attachment.url({
                                    email: email.id,
                                    attachment: file.id,
                                })}
                            >
                                <Paperclip aria-hidden="true" />
                                <span className="truncate">{file.name}</span>
                                <span className="text-muted-foreground">
                                    {fileSize(file.size)}
                                </span>
                            </a>
                        </Button>
                    ) : (
                        <span className="text-muted-foreground">
                            {file.name} (only in the mailbox, which is not
                            connected)
                        </span>
                    )}
                </li>
            ))}
        </ul>
    );
}
