import { Head, Link, setLayoutProps, useForm } from '@inertiajs/react';
import { CircleX, CopyPlus, FileText, Pencil, Send } from 'lucide-react';
import { useRef, useState } from 'react';
import { show as showContact } from '@/actions/App/Modules/Contacts/Http/Controllers/ContactController';
import { show as showDeal } from '@/actions/App/Modules/Pipelines/Http/Controllers/DealController';
import {
    cancel,
    edit,
    index,
    revise,
    show,
} from '@/actions/App/Modules/Quotes/Http/Controllers/QuoteController';
import { pdf } from '@/actions/App/Modules/Quotes/Http/Controllers/QuoteDeliveryController';
import { FormDialog } from '@/components/admin/form-dialog';
import { ListCell } from '@/components/data-table/list-cell';
import { EmailState } from '@/components/documents/email-state';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Money } from '@/components/money';
import { DocumentLineSummary } from '@/components/documents/document-line-summary';
import { QuoteStateBadge } from '@/components/quotes/quote-state-badge';
import { DocumentTotals } from '@/components/documents/document-totals';
import { SendQuoteDialog } from '@/components/quotes/send-quote-dialog';
import {
    Detail,
    RecordColumn,
    RecordColumns,
    Section,
} from '@/components/record-details';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useQueuedEmail } from '@/hooks/use-queued-email';
import { fieldError } from '@/lib/form-errors';
import type { QuoteDetails, QuoteShowPageProps, QuoteVersion } from '@/types';

const linkClasses = 'font-medium underline-offset-4 hover:underline';

/** A quote with its lines, totals and versions (DES-0009, TASK-0099). */
export default function QuoteShow(props: QuoteShowPageProps) {
    // Another version is another quote: no dialog or error stays open.
    return <QuotePage key={props.quote.id} {...props} />;
}

function QuotePage({ quote, versions, taxLabel, can }: QuoteShowPageProps) {
    const [dialog, setDialog] = useState<'send' | 'cancel' | null>(null);
    const actions = useRef<HTMLDivElement>(null);
    const sendButton = useRef<HTMLButtonElement>(null);
    const cancelButton = useRef<HTMLButtonElement>(null);
    const reviseForm = useForm({});
    const cancelForm = useForm({});
    const { contact, deal } = quote;
    const isDraft = quote.status === 'draft';
    const isUnfinished = ['draft', 'sent', 'expired'].includes(quote.status);

    useQueuedEmail(quote.email?.status === 'queued', ['quote', 'can']);

    // Sending and cancelling can take away the button that opened the dialog.
    const focusButton = (button: HTMLButtonElement | null) =>
        (button ?? actions.current)?.focus();

    setLayoutProps({
        breadcrumbs: [
            { title: 'Quotes', href: index() },
            { title: quote.number, href: show(quote.id) },
        ],
    });

    return (
        <>
            <Head title={`Quote ${quote.number}`} />
            <div className="w-full max-w-[110rem] space-y-6 px-4 py-5 md:px-6">
                <div className="space-y-2">
                    <div className="page-header">
                        <div className="min-w-0 space-y-2">
                            <Heading
                                title={`Quote ${quote.number}`}
                                description={
                                    quote.title ?? `For ${contact.displayName}`
                                }
                            />
                            <QuoteStateBadge state={quote.status} />
                        </div>
                        <div
                            ref={actions}
                            role="group"
                            aria-label="Actions"
                            tabIndex={-1}
                            className="flex flex-wrap gap-2 outline-none"
                        >
                            {(can.send || can.resend) && (
                                <Button
                                    ref={sendButton}
                                    variant={can.send ? 'default' : 'outline'}
                                    size="sm"
                                    onClick={() => setDialog('send')}
                                >
                                    <Send aria-hidden="true" />
                                    {can.send ? 'Send' : 'Send again'}
                                </Button>
                            )}
                            {can.update && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={edit(quote.id)}>
                                        <Pencil aria-hidden="true" />
                                        Edit
                                    </Link>
                                </Button>
                            )}
                            {quote.hasPdf && (
                                <Button variant="outline" size="sm" asChild>
                                    <a
                                        href={pdf.url(quote.id)}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <FileText aria-hidden="true" />
                                        {isDraft ? 'Preview PDF' : 'PDF'}
                                        <span className="sr-only">
                                            {' '}
                                            (opens in a new tab)
                                        </span>
                                    </a>
                                </Button>
                            )}
                            {can.revise && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={reviseForm.processing}
                                    onClick={() =>
                                        reviseForm.submit(revise(quote.id), {
                                            preserveScroll: true,
                                        })
                                    }
                                >
                                    {reviseForm.processing ? (
                                        <Spinner />
                                    ) : (
                                        <CopyPlus aria-hidden="true" />
                                    )}
                                    New version
                                </Button>
                            )}
                            {can.cancel && (
                                <Button
                                    ref={cancelButton}
                                    variant="outline"
                                    size="sm"
                                    onClick={() => {
                                        cancelForm.clearErrors();
                                        setDialog('cancel');
                                    }}
                                >
                                    <CircleX aria-hidden="true" />
                                    Cancel quote
                                </Button>
                            )}
                        </div>
                    </div>
                    <InputError
                        role="alert"
                        message={
                            fieldError(reviseForm.errors, 'quote') ??
                            fieldError(reviseForm.errors, 'deal')
                        }
                    />
                    {isUnfinished && !deal.isOpen && (
                        <p className="text-sm text-muted-foreground">
                            The deal is closed, so this quote cannot be{' '}
                            {isDraft ? 'sent' : 'given a new version'}.
                        </p>
                    )}
                </div>

                <RecordColumns isLeadingNarrow>
                    <RecordColumn>
                        <Section id="quote-details" title="Details">
                            <dl className="grid gap-x-6 gap-y-3 @md:grid-cols-2">
                                <Detail label="Deal">
                                    {deal.canView ? (
                                        <Link
                                            href={showDeal(deal.id)}
                                            className={linkClasses}
                                        >
                                            {deal.title}
                                        </Link>
                                    ) : (
                                        deal.title
                                    )}
                                </Detail>
                                <Detail label="Contact">
                                    {contact.canView ? (
                                        <Link
                                            href={showContact(contact.id)}
                                            className={linkClasses}
                                        >
                                            {contact.displayName}
                                        </Link>
                                    ) : (
                                        contact.displayName
                                    )}
                                </Detail>
                                <Detail label="Owner">
                                    <ListCell
                                        type="text"
                                        value={quote.owner?.name}
                                    />
                                </Detail>
                                <Detail label="Team">
                                    <ListCell
                                        type="text"
                                        value={quote.team?.name}
                                    />
                                </Detail>
                                <Detail label="Created">
                                    <ListCell
                                        type="date"
                                        value={quote.createdAt}
                                    />
                                    {quote.createdBy &&
                                        ` by ${quote.createdBy}`}
                                </Detail>
                                <QuoteDates quote={quote} />
                                {quote.sentAt && (
                                    <Detail label="Email to the customer">
                                        <EmailState email={quote.email} />
                                    </Detail>
                                )}
                            </dl>
                        </Section>
                    </RecordColumn>
                    <RecordColumn>
                        {quote.intro && (
                            <Section id="quote-intro" title="Introduction">
                                <p className="text-sm break-words whitespace-pre-line">
                                    {quote.intro}
                                </p>
                            </Section>
                        )}

                        <Section id="quote-lines" title="Lines">
                            <p className="text-sm text-muted-foreground">
                                {quote.pricesIncludeTax
                                    ? `Prices include ${taxLabel}.`
                                    : `Prices are without ${taxLabel}.`}
                            </p>
                            <DocumentLineSummary
                                lines={quote.lines}
                                currency={quote.currency}
                                taxLabel={taxLabel}
                            />
                            <div className="sm:ml-auto sm:max-w-sm">
                                <DocumentTotals
                                    totals={quote.totals}
                                    currency={quote.currency}
                                    taxLabel={taxLabel}
                                />
                            </div>
                        </Section>

                        {quote.terms && (
                            <Section id="quote-terms" title="Terms">
                                <p className="text-sm break-words whitespace-pre-line">
                                    {quote.terms}
                                </p>
                            </Section>
                        )}

                        {versions.length > 1 && (
                            <Section id="quote-versions" title="Versions">
                                <QuoteVersions
                                    versions={versions}
                                    current={quote.id}
                                />
                            </Section>
                        )}
                    </RecordColumn>
                </RecordColumns>
            </div>

            {dialog === 'send' && (
                <SendQuoteDialog
                    quote={quote}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => focusButton(sendButton.current)}
                />
            )}

            {dialog === 'cancel' && (
                <FormDialog
                    title={`Cancel quote ${quote.number}?`}
                    description={
                        isDraft
                            ? 'You cannot undo this. The quote stays in the list as cancelled.'
                            : 'You cannot undo this. The customer’s link stops working, and they do not get an email about it.'
                    }
                    submitLabel="Cancel quote"
                    closeLabel="Keep quote"
                    isDestructive
                    isProcessing={cancelForm.processing}
                    error={fieldError(cancelForm.errors, 'quote')}
                    onSubmit={() =>
                        cancelForm.submit(cancel(quote.id), {
                            preserveScroll: true,
                            onSuccess: () => setDialog(null),
                        })
                    }
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => focusButton(cancelButton.current)}
                />
            )}
        </>
    );
}

/** The moments of the quote's life that have come. */
function QuoteDates({ quote }: { quote: QuoteDetails }) {
    const dates: [label: string, value: string | null][] = [
        ['Sent', quote.sentAt],
        ['Valid until', quote.validUntil],
        ['Replaced', quote.supersededAt],
        ['Cancelled', quote.cancelledAt],
    ];

    return (
        <>
            {dates.map(
                ([label, value]) =>
                    value && (
                        <Detail key={label} label={label}>
                            <ListCell type="date" value={value} />
                        </Detail>
                    ),
            )}
            {quote.acceptedAt && (
                <Detail label="Accepted">
                    <ListCell type="date" value={quote.acceptedAt} />
                    {quote.acceptedName && ` by ${quote.acceptedName}`}
                </Detail>
            )}
        </>
    );
}

function QuoteVersions({
    versions,
    current,
}: {
    versions: QuoteVersion[];
    current: number;
}) {
    return (
        <ol className="divide-y panel">
            {versions.map((version) => (
                <li
                    key={version.id}
                    className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-3 py-2 text-sm"
                >
                    <div>
                        <Link
                            href={show(version.id)}
                            aria-current={
                                version.id === current ? 'page' : undefined
                            }
                            className={linkClasses}
                        >
                            {version.number}
                        </Link>
                        {version.id === current && ' (this quote)'}
                        <p className="text-muted-foreground">
                            {version.sentAt ? 'Sent ' : 'Created '}
                            <ListCell
                                type="date"
                                value={version.sentAt ?? version.createdAt}
                            />
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <Money
                            amount={version.total}
                            currency={version.currency}
                        />
                        <QuoteStateBadge state={version.status} />
                    </div>
                </li>
            ))}
        </ol>
    );
}
