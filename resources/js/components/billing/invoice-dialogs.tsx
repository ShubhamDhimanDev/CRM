import { useForm } from '@inertiajs/react';
import { destroy } from '@/actions/App/Modules/Billing/Http/Controllers/InvoiceController';
import {
    issue,
    voidMethod,
} from '@/actions/App/Modules/Billing/Http/Controllers/InvoiceDocumentController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { Money } from '@/components/money';
import { Input } from '@/components/ui/input';
import { controlProps, fieldError } from '@/lib/form-errors';
import type { InvoiceDetails } from '@/types';

type Props = {
    invoice: InvoiceDetails;
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Turns the draft into a numbered invoice, after saying what that means. */
export function IssueInvoiceDialog({ invoice, ...dialog }: Props) {
    const form = useForm({});

    return (
        <FormDialog
            {...dialog}
            title="Issue this invoice?"
            description="It gets its number and today’s date. After that nobody can change it: a mistake can only be put right with a credit note, or by voiding it and writing a new invoice."
            submitLabel="Issue invoice"
            isProcessing={form.processing}
            error={
                fieldError(form.errors, 'invoice') ??
                fieldError(form.errors, 'lines')
            }
            onSubmit={() =>
                form.submit(issue(invoice.id), {
                    preserveScroll: true,
                    onSuccess: dialog.onClose,
                })
            }
        >
            <p className="text-sm">
                {invoice.contact.displayName} owes{' '}
                <span className="font-medium">
                    <Money
                        amount={invoice.totals.total}
                        currency={invoice.currency}
                    />
                </span>
                . The customer gets no email until the invoice is sent.
            </p>
        </FormDialog>
    );
}

export function DiscardInvoiceDialog({ invoice, ...dialog }: Props) {
    const form = useForm({});

    return (
        <FormDialog
            {...dialog}
            title="Discard this draft?"
            description={
                invoice.isAutomatic
                    ? 'You cannot undo this. The CRM makes no new invoice for this deal by itself; you can still write one by hand.'
                    : 'You cannot undo this.'
            }
            submitLabel="Discard draft"
            closeLabel="Keep draft"
            isDestructive
            isProcessing={form.processing}
            error={fieldError(form.errors, 'invoice')}
            onSubmit={() => form.submit(destroy(invoice.id))}
        />
    );
}

export function VoidInvoiceDialog({ invoice, ...dialog }: Props) {
    const form = useForm({ reason: '' });
    const reasonError = fieldError(form.errors, 'reason');

    return (
        <FormDialog
            {...dialog}
            title={`Void invoice ${invoice.number}?`}
            description="You cannot undo this. The invoice keeps its number and stays in the list, the customer’s link stops working, and they do not get an email about it."
            submitLabel="Void invoice"
            closeLabel="Keep invoice"
            isDestructive
            isProcessing={form.processing}
            error={fieldError(form.errors, 'invoice')}
            onSubmit={() =>
                form.submit(voidMethod(invoice.id), {
                    preserveScroll: true,
                    onSuccess: dialog.onClose,
                })
            }
        >
            <FormField
                id="void-reason"
                label="Reason"
                description="Only staff see it."
                error={reasonError}
            >
                <Input
                    {...controlProps('void-reason', reasonError)}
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
