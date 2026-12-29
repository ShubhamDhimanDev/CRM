import { Head, Link, setLayoutProps } from '@inertiajs/react';
import {
    Ban,
    FileText,
    Pencil,
    ReceiptText,
    Send,
    Stamp,
    Trash2,
} from 'lucide-react';
import { useRef, useState } from 'react';
import { create as createCreditNote } from '@/actions/App/Modules/Billing/Http/Controllers/CreditNoteController';
import {
    edit,
    index,
    show,
} from '@/actions/App/Modules/Billing/Http/Controllers/InvoiceController';
import { pdf } from '@/actions/App/Modules/Billing/Http/Controllers/InvoiceDocumentController';
import { show as showCompany } from '@/actions/App/Modules/Contacts/Http/Controllers/CompanyController';
import { show as showContact } from '@/actions/App/Modules/Contacts/Http/Controllers/ContactController';
import { show as showDeal } from '@/actions/App/Modules/Pipelines/Http/Controllers/DealController';
import { show as showQuote } from '@/actions/App/Modules/Quotes/Http/Controllers/QuoteController';
import { InvoiceCreditNotes } from '@/components/billing/invoice-credit-notes';
import {
    DiscardInvoiceDialog,
    IssueInvoiceDialog,
    VoidInvoiceDialog,
} from '@/components/billing/invoice-dialogs';
import { InvoiceStateBadge } from '@/components/billing/invoice-state-badge';
import { SendInvoiceDialog } from '@/components/billing/send-invoice-dialog';
import { ListCell } from '@/components/data-table/list-cell';
import { DocumentLineSummary } from '@/components/documents/document-line-summary';
import {
    DocumentTotals,
    TotalRow,
} from '@/components/documents/document-totals';
import { EmailState } from '@/components/documents/email-state';
import Heading from '@/components/heading';
import { Money } from '@/components/money';
import {
    Detail,
    RecordColumn,
    RecordColumns,
    Section,
} from '@/components/record-details';
import { RecordPanels } from '@/components/record-panels/record-panels';
import { TimelineItem } from '@/components/timeline/timeline-item';
import { Button } from '@/components/ui/button';
import { useQueuedEmail } from '@/hooks/use-queued-email';
import type { InvoiceDetails, InvoiceShowPageProps } from '@/types';

type DialogName = 'issue' | 'send' | 'discard' | 'void';

const dialogs = {
    issue: IssueInvoiceDialog,
    send: SendInvoiceDialog,
    discard: DiscardInvoiceDialog,
    void: VoidInvoiceDialog,
};

/** An invoice with its lines, payments and history (DES-0011, TASK-0110). */
export default function InvoiceShow(props: InvoiceShowPageProps) {
    // No dialog stays open for another invoice.
    return <InvoicePage key={props.invoice.id} {...props} />;
}

function InvoicePage({
    invoice,
    panels,
    history,
    taxLabel,
    can,
}: InvoiceShowPageProps) {
    const [dialog, setDialog] = useState<DialogName | null>(null);
    const actions = useRef<HTMLDivElement>(null);
    const opener = useRef<HTMLButtonElement>(null);
    const isDraft = invoice.status === 'draft';
    const title =
        invoice.number === null ? 'Invoice draft' : `Invoice ${invoice.number}`;
    const Dialog = dialog && dialogs[dialog];

    const emails = [
        invoice.email,
        ...invoice.creditNotes.map(({ email }) => email),
    ];

    useQueuedEmail(
        emails.some((email) => email?.status === 'queued'),
        ['invoice', 'history', 'can'],
    );

    setLayoutProps({
        breadcrumbs: [
            { title: 'Invoices', href: index() },
            { title: invoice.number ?? 'Draft', href: show(invoice.id) },
        ],
    });

    const opens = (name: DialogName) => ({
        size: 'sm' as const,
        onClick: (event: React.MouseEvent<HTMLButtonElement>) => {
            opener.current = event.currentTarget;
            setDialog(name);
        },
    });

    // The action can take away the button that opened its dialog.
    const returnFocus = () =>
        (opener.current?.isConnected
            ? opener.current
            : actions.current
        )?.focus();

    return (
        <>
            <Head title={title} />
            <div className="w-full max-w-[110rem] space-y-6 px-4 py-5 md:px-6">
                <div className="space-y-4">
                    <div className="page-header">
                        <div className="min-w-0 space-y-2">
                            <Heading
                                title={title}
                                description={`For ${invoice.contact.displayName}`}
                            />
                            <InvoiceStateBadge
                                state={invoice.status}
                                label={invoice.statusLabel}
                                needsReview={invoice.needsReview}
                            />
                        </div>
                        <div
                            ref={actions}
                            role="group"
                            aria-label="Actions"
                            tabIndex={-1}
                            className="flex flex-wrap gap-2 outline-none"
                        >
                            {can.issue && (
                                <Button {...opens('issue')}>
                                    <Stamp aria-hidden="true" />
                                    Issue
                                </Button>
                            )}
                            {can.send && (
                                <Button
                                    {...opens('send')}
                                    variant={
                                        invoice.sentAt ? 'outline' : 'default'
                                    }
                                >
                                    <Send aria-hidden="true" />
                                    {invoice.sentAt ? 'Send again' : 'Send'}
                                </Button>
                            )}
                            {can.update && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={edit(invoice.id)}>
                                        <Pencil aria-hidden="true" />
                                        Edit
                                    </Link>
                                </Button>
                            )}
                            {invoice.hasPdf && (
                                <Button variant="outline" size="sm" asChild>
                                    <a
                                        href={pdf.url(invoice.id)}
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
                            {can.update && (
                                <Button {...opens('discard')} variant="outline">
                                    <Trash2 aria-hidden="true" />
                                    Discard
                                </Button>
                            )}
                            {can.credit && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={createCreditNote(invoice.id)}>
                                        <ReceiptText aria-hidden="true" />
                                        Credit
                                    </Link>
                                </Button>
                            )}
                            {can.void && (
                                <Button {...opens('void')} variant="outline">
                                    <Ban aria-hidden="true" />
                                    Void
                                </Button>
                            )}
                        </div>
                    </div>
                    <InvoiceNotice invoice={invoice} taxLabel={taxLabel} />
                </div>

                <RecordColumns isLeadingNarrow>
                    <RecordColumn>
                        <InvoiceFacts invoice={invoice} />
                    </RecordColumn>
                    <RecordColumn>
                        <Section id="invoice-lines" title="Lines">
                            <p className="text-sm text-muted-foreground">
                                {invoice.pricesIncludeTax
                                    ? `Prices include ${taxLabel}.`
                                    : `Prices are without ${taxLabel}.`}
                            </p>
                            <DocumentLineSummary
                                lines={invoice.lines}
                                currency={invoice.currency}
                                taxLabel={taxLabel}
                            />
                            <div className="sm:ml-auto sm:max-w-sm">
                                <DocumentTotals
                                    totals={invoice.totals}
                                    currency={invoice.currency}
                                    taxLabel={taxLabel}
                                >
                                    {invoice.number !== null && (
                                        <>
                                            {Number(invoice.creditedTotal) !==
                                                0 && (
                                                <TotalRow label="Credited">
                                                    <Money
                                                        amount={`-${invoice.creditedTotal}`}
                                                        currency={
                                                            invoice.currency
                                                        }
                                                    />
                                                </TotalRow>
                                            )}
                                            <TotalRow label="Paid">
                                                <Money
                                                    amount={invoice.amountPaid}
                                                    currency={invoice.currency}
                                                />
                                            </TotalRow>
                                            {Number(invoice.refundedTotal) !==
                                                0 && (
                                                <TotalRow label="Refunded">
                                                    <Money
                                                        amount={
                                                            invoice.refundedTotal
                                                        }
                                                        currency={
                                                            invoice.currency
                                                        }
                                                    />
                                                </TotalRow>
                                            )}
                                            <TotalRow
                                                label="Balance due"
                                                isStrong
                                            >
                                                <Money
                                                    amount={invoice.balanceDue}
                                                    currency={invoice.currency}
                                                />
                                            </TotalRow>
                                        </>
                                    )}
                                </DocumentTotals>
                            </div>
                        </Section>

                        {invoice.notes && (
                            <Section id="invoice-notes" title="Notes">
                                <p className="text-sm break-words whitespace-pre-line">
                                    {invoice.notes}
                                </p>
                            </Section>
                        )}

                        {invoice.creditNotes.length > 0 && (
                            <InvoiceCreditNotes
                                invoice={invoice}
                                taxLabel={taxLabel}
                            />
                        )}

                        <RecordPanels panels={panels} />

                        {history.length > 0 && (
                            <Section id="invoice-history" title="History">
                                <ol className="space-y-4">
                                    {history.map((entry) => (
                                        <TimelineItem
                                            key={entry.id}
                                            entry={entry}
                                            onDeleted={() =>
                                                actions.current?.focus()
                                            }
                                        />
                                    ))}
                                </ol>
                            </Section>
                        )}
                    </RecordColumn>
                </RecordColumns>
            </div>

            {Dialog && (
                <Dialog
                    invoice={invoice}
                    onClose={() => setDialog(null)}
                    onReturnFocus={returnFocus}
                />
            )}
        </>
    );
}

/** What someone has to do about the invoice, if anything. */
function InvoiceNotice({
    invoice,
    taxLabel,
}: {
    invoice: InvoiceDetails;
    taxLabel: string;
}) {
    if (invoice.needsReview) {
        return (
            <p className="panel p-3 text-sm">
                <span className="font-medium">
                    The CRM made this draft and could not be sure that it is
                    right.
                </span>{' '}
                Check the lines and the total before you issue it.
            </p>
        );
    }

    if (Number(invoice.balanceDue) < 0) {
        return (
            <p className="panel border border-destructive/50 p-3 text-sm">
                <span className="font-medium">
                    The customer has to get{' '}
                    <Money
                        amount={invoice.balanceDue.replace('-', '')}
                        currency={invoice.currency}
                    />{' '}
                    back.
                </span>{' '}
                Refund it under Payments.
            </p>
        );
    }

    if (Number(invoice.uncreditedRefunds) !== 0) {
        return (
            <p className="panel border border-destructive/50 p-3 text-sm">
                <span className="font-medium">
                    <Money
                        amount={invoice.uncreditedRefunds}
                        currency={invoice.currency}
                    />{' '}
                    was refunded without a credit note.
                </span>{' '}
                Credit the invoice, so that it and the {taxLabel} you report are
                right.
            </p>
        );
    }

    return null;
}

const linkClasses = 'font-medium underline-offset-4 hover:underline';

function InvoiceFacts({ invoice }: { invoice: InvoiceDetails }) {
    const { company, contact, deal, quote } = invoice;

    return (
        <Section id="invoice-details" title="Details">
            <dl className="grid gap-x-6 gap-y-3 @md:grid-cols-2">
                <Detail label="Deal">
                    {deal.canView ? (
                        <Link href={showDeal(deal.id)} className={linkClasses}>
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
                {company && (
                    <Detail label="Company">
                        {company.canView ? (
                            <Link
                                href={showCompany(company.id)}
                                className={linkClasses}
                            >
                                {company.name}
                            </Link>
                        ) : (
                            company.name
                        )}
                    </Detail>
                )}
                {quote && (
                    <Detail label="Quote">
                        {quote.canView ? (
                            <Link
                                href={showQuote(quote.id)}
                                className={linkClasses}
                            >
                                {quote.number}
                            </Link>
                        ) : (
                            quote.number
                        )}
                    </Detail>
                )}
                <Detail label="Owner">
                    <ListCell type="text" value={invoice.owner} />
                </Detail>
                <Detail label="Team">
                    <ListCell type="text" value={invoice.team} />
                </Detail>
                <Detail label="Created">
                    <ListCell type="date" value={invoice.createdAt} />
                    {invoice.isAutomatic
                        ? ' by the CRM'
                        : invoice.createdBy && ` by ${invoice.createdBy}`}
                </Detail>
                {invoice.issueDate && (
                    <Detail label="Invoice date">
                        <ListCell type="date" value={invoice.issueDate} />
                        {invoice.issuedBy && `, issued by ${invoice.issuedBy}`}
                    </Detail>
                )}
                {invoice.dueDate && (
                    <Detail label="Due date">
                        <ListCell type="date" value={invoice.dueDate} />
                    </Detail>
                )}
                {invoice.sentAt && (
                    <Detail label="Sent">
                        <ListCell type="date" value={invoice.sentAt} />
                    </Detail>
                )}
                {invoice.email && (
                    <Detail label="Email to the customer">
                        <EmailState email={invoice.email} />
                    </Detail>
                )}
                {invoice.viewedAt && (
                    <Detail label="Opened by the customer">
                        <ListCell type="date" value={invoice.viewedAt} />
                    </Detail>
                )}
                {invoice.paidAt && (
                    <Detail label="Paid in full">
                        <ListCell type="date" value={invoice.paidAt} />
                    </Detail>
                )}
                {invoice.voidedAt && (
                    <Detail label="Voided">
                        <ListCell type="date" value={invoice.voidedAt} />
                        {invoice.voidedBy && ` by ${invoice.voidedBy}`}
                        {invoice.voidReason && (
                            <p className="text-muted-foreground">
                                {invoice.voidReason}
                            </p>
                        )}
                    </Detail>
                )}
            </dl>
        </Section>
    );
}
