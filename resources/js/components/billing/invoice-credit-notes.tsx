import { useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import {
    pdf,
    send,
    voidMethod,
} from '@/actions/App/Modules/Billing/Http/Controllers/CreditNoteDocumentController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { ListCell } from '@/components/data-table/list-cell';
import { EmailState } from '@/components/documents/email-state';
import { Money } from '@/components/money';
import { Section } from '@/components/record-details';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { controlProps, fieldError } from '@/lib/form-errors';
import { cn } from '@/lib/utils';
import type { InvoiceCreditNote, InvoiceDetails } from '@/types';

/** The same as `SendCreditNote::NOTE_MAX`. */
const MESSAGE_MAX = 2000;

type OpenDialog = { name: 'send' | 'void'; creditNote: InvoiceCreditNote };

type DialogProps = {
    creditNote: InvoiceCreditNote;
    invoice: InvoiceDetails;
    onClose: () => void;
    onReturnFocus: () => void;
};

/** The credit notes on the page of their invoice (DES-0023). */
export function InvoiceCreditNotes({
    invoice,
    taxLabel,
}: {
    invoice: InvoiceDetails;
    taxLabel: string;
}) {
    const [dialog, setDialog] = useState<OpenDialog | null>(null);
    const opener = useRef<HTMLButtonElement>(null);
    const list = useRef<HTMLUListElement>(null);
    const Dialog =
        dialog?.name === 'send' ? SendCreditNoteDialog : VoidCreditNoteDialog;

    function open(next: OpenDialog, button: HTMLButtonElement) {
        opener.current = button;
        setDialog(next);
    }

    return (
        <Section id="credit-notes" title="Credit notes">
            <ul
                ref={list}
                tabIndex={-1}
                className="divide-y panel outline-none"
            >
                {invoice.creditNotes.map((creditNote) => (
                    <CreditNoteRow
                        key={creditNote.id}
                        creditNote={creditNote}
                        currency={invoice.currency}
                        taxLabel={taxLabel}
                        onOpen={open}
                    />
                ))}
            </ul>

            {dialog && (
                <Dialog
                    creditNote={dialog.creditNote}
                    invoice={invoice}
                    onClose={() => setDialog(null)}
                    // The button is gone after voiding.
                    onReturnFocus={() =>
                        (opener.current?.isConnected
                            ? opener.current
                            : list.current
                        )?.focus()
                    }
                />
            )}
        </Section>
    );
}

function CreditNoteRow({
    creditNote,
    currency,
    taxLabel,
    onOpen,
}: {
    creditNote: InvoiceCreditNote;
    currency: string;
    taxLabel: string;
    onOpen: (dialog: OpenDialog, button: HTMLButtonElement) => void;
}) {
    const { can, email, isVoid, number } = creditNote;
    const name = <span className="sr-only"> credit note {number}</span>;

    return (
        <li className="flex flex-wrap items-start justify-between gap-x-4 gap-y-2 px-3 py-2 text-sm">
            <div className="min-w-0 space-y-1 text-muted-foreground">
                <p>
                    <span
                        className={cn(
                            'font-medium',
                            isVoid ? 'line-through' : 'text-foreground',
                        )}
                    >
                        {number}:{' '}
                        <Money amount={creditNote.total} currency={currency} />
                    </span>
                    , {taxLabel} in it{' '}
                    <Money amount={creditNote.taxTotal} currency={currency} />
                </p>
                <p>
                    <ListCell type="date" value={creditNote.issueDate} />
                    {creditNote.issuedBy &&
                        `, issued by ${creditNote.issuedBy}`}
                </p>
                <p className="break-words whitespace-pre-line">
                    {creditNote.reason}
                </p>
                {email && (
                    <div>
                        <EmailState email={email} />
                    </div>
                )}
                {creditNote.voidedAt && (
                    <p className="break-words">
                        Voided{' '}
                        <ListCell type="date" value={creditNote.voidedAt} />
                        {creditNote.voidedBy && ` by ${creditNote.voidedBy}`}
                        {creditNote.voidReason && `: ${creditNote.voidReason}`}
                    </p>
                )}
            </div>
            <div className="flex flex-wrap items-center gap-2">
                {isVoid && <Badge variant="outline">Void</Badge>}
                {can.send && (
                    <Button
                        variant={email === null ? 'outline' : 'ghost'}
                        size="sm"
                        onClick={(event) =>
                            onOpen(
                                { name: 'send', creditNote },
                                event.currentTarget,
                            )
                        }
                    >
                        {email === null ? 'Send' : 'Send again'}
                        {name}
                    </Button>
                )}
                <Button variant="ghost" size="sm" asChild>
                    <a
                        href={pdf.url(creditNote.id)}
                        target="_blank"
                        rel="noreferrer"
                    >
                        PDF
                        <span className="sr-only">
                            {' '}
                            of credit note {number} (opens in a new tab)
                        </span>
                    </a>
                </Button>
                {can.void && (
                    <Button
                        variant="ghost"
                        size="sm"
                        onClick={(event) =>
                            onOpen(
                                { name: 'void', creditNote },
                                event.currentTarget,
                            )
                        }
                    >
                        Void
                        {name}
                    </Button>
                )}
            </div>
        </li>
    );
}

function SendCreditNoteDialog({ creditNote, invoice, ...dialog }: DialogProps) {
    const form = useForm({ message: '' });
    const { displayName, email } = invoice.contact;
    const messageError = fieldError(form.errors, 'message');

    return (
        <FormDialog
            {...dialog}
            title={`Send credit note ${creditNote.number}`}
            description="The customer gets an email with the PDF and a link to the invoice."
            submitLabel="Send credit note"
            isProcessing={form.processing}
            error={fieldError(form.errors, 'credit_note')}
            onSubmit={() =>
                form.submit(send(creditNote.id), {
                    preserveScroll: true,
                    onSuccess: dialog.onClose,
                })
            }
        >
            <dl className="text-sm">
                <dt className="text-muted-foreground">To</dt>
                <dd className="break-words">
                    {displayName}
                    {email && (
                        <span className="break-all"> &lt;{email}&gt;</span>
                    )}
                </dd>
            </dl>
            {email ? (
                <FormField
                    id="credit-note-message"
                    label="Message"
                    description="Optional; it comes above the standard text of the email."
                    error={messageError}
                >
                    <Textarea
                        {...controlProps('credit-note-message', messageError)}
                        maxLength={MESSAGE_MAX}
                        value={form.data.message}
                        onChange={(event) =>
                            form.setData('message', event.target.value)
                        }
                    />
                </FormField>
            ) : (
                <p className="panel-empty p-3 text-sm">
                    <span className="font-medium">
                        This contact has no email address, so no email goes out.
                    </span>{' '}
                    Add an address to the contact first, or give the customer
                    the PDF yourself.
                </p>
            )}
        </FormDialog>
    );
}

function VoidCreditNoteDialog({ creditNote, invoice, ...dialog }: DialogProps) {
    const form = useForm({ reason: '' });
    const reasonError = fieldError(form.errors, 'reason');

    return (
        <FormDialog
            {...dialog}
            title={`Void credit note ${creditNote.number}?`}
            description={
                <>
                    You cannot undo this. The customer owes{' '}
                    <Money
                        amount={creditNote.total}
                        currency={invoice.currency}
                    />{' '}
                    more again and gets no email about it. The credit note keeps
                    its number and stays in the list.
                </>
            }
            submitLabel="Void credit note"
            closeLabel="Keep credit note"
            isDestructive
            isProcessing={form.processing}
            error={fieldError(form.errors, 'credit_note')}
            onSubmit={() =>
                form.submit(voidMethod(creditNote.id), {
                    preserveScroll: true,
                    onSuccess: dialog.onClose,
                })
            }
        >
            <FormField
                id="void-credit-note-reason"
                label="Reason"
                description="Only staff see it."
                error={reasonError}
            >
                <Input
                    {...controlProps('void-credit-note-reason', reasonError)}
                    maxLength={255}
                    required
                    value={form.data.reason}
                    onChange={(event) =>
                        form.setData('reason', event.target.value)
                    }
                />
            </FormField>
        </FormDialog>
    );
}
