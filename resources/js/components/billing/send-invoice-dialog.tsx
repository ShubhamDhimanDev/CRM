import { useForm } from '@inertiajs/react';
import { send } from '@/actions/App/Modules/Billing/Http/Controllers/InvoiceDocumentController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { Textarea } from '@/components/ui/textarea';
import { controlProps, fieldError } from '@/lib/form-errors';
import type { InvoiceDetails } from '@/types';

/** The same as `SendInvoice::NOTE_MAX`. */
const MESSAGE_MAX = 2000;

type Props = {
    invoice: InvoiceDetails;
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Emails an issued invoice, for the first time or once more. */
export function SendInvoiceDialog({ invoice, onClose, onReturnFocus }: Props) {
    const form = useForm({ message: '' });
    const { displayName, email } = invoice.contact;
    const isFirst = invoice.sentAt === null;
    const messageError = fieldError(form.errors, 'message');

    return (
        <FormDialog
            title={
                isFirst
                    ? `Send invoice ${invoice.number}`
                    : `Send ${invoice.number} again`
            }
            description="The customer gets an email with the PDF and a link to the invoice."
            submitLabel={isFirst ? 'Send invoice' : 'Send again'}
            isProcessing={form.processing}
            error={fieldError(form.errors, 'invoice')}
            onSubmit={() =>
                form.submit(send(invoice.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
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
                    id="invoice-message"
                    label="Message"
                    description="Optional; it comes above the standard text of the email."
                    error={messageError}
                >
                    <Textarea
                        {...controlProps('invoice-message', messageError)}
                        maxLength={MESSAGE_MAX}
                        value={form.data.message}
                        onChange={(event) =>
                            form.setData('message', event.target.value)
                        }
                    />
                </FormField>
            ) : (
                <p className="rounded-md border border-dashed p-3 text-sm">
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
