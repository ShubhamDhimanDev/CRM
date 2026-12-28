import { useForm } from '@inertiajs/react';
import {
    refund as refundPayment,
    undoRefund,
} from '@/actions/App/Modules/Payments/Http/Controllers/PaymentController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { Money } from '@/components/money';
import { MoneyField } from '@/components/money-field';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { controlProps, fieldError } from '@/lib/form-errors';
import { editableAmount } from '@/lib/money';

type DialogProps = {
    currency: string;
    onClose: () => void;
    onReturnFocus: () => void;
};

/** What of a payment can be given back now. */
export type RefundChoices = {
    maximum: string;
    /** The way it was paid comes first. */
    methods: { value: string; label: string }[];
};

/** Gives money back online, or notes that it was given back another way. */
export function RefundPaymentDialog({
    payment,
    choices,
    currency,
    today,
    ...dialog
}: DialogProps & {
    payment: { id: number };
    choices: RefundChoices;
    /** The day it is at the business, `YYYY-MM-DD`. */
    today: string;
}) {
    const { maximum, methods } = choices;
    const form = useForm({
        amount: editableAmount(maximum),
        method: methods[0].value,
        date: today,
        reference: '',
    });
    const isOnline = form.data.method === 'online';
    const field = (name: keyof typeof form.data) => ({
        id: `refund-${name}`,
        error: fieldError(form.errors, name),
    });
    const control = (name: keyof typeof form.data) => {
        const { id, error } = field(name);

        return controlProps(id, error);
    };

    return (
        <FormDialog
            {...dialog}
            title="Refund the customer"
            description={
                <>
                    You can give back up to{' '}
                    <Money amount={maximum} currency={currency} /> of this
                    payment.
                </>
            }
            submitLabel={isOnline ? 'Refund now' : 'Record refund'}
            isProcessing={form.processing}
            error={fieldError(form.errors, 'payment')}
            onSubmit={() =>
                form.submit(refundPayment(payment.id), {
                    preserveScroll: true,
                    onSuccess: dialog.onClose,
                })
            }
        >
            <div className="grid items-start gap-4 sm:grid-cols-2">
                <MoneyField
                    {...field('amount')}
                    label="Amount"
                    currency={currency}
                    required
                    value={form.data.amount}
                    onChange={(amount) => form.setData('amount', amount)}
                />
                <FormField {...field('method')} label="How">
                    <Select
                        value={form.data.method}
                        onValueChange={(method) =>
                            form.setData('method', method)
                        }
                    >
                        <SelectTrigger
                            {...control('method')}
                            className="w-full"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {methods.map(({ value, label }) => (
                                <SelectItem key={value} value={value}>
                                    {label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </FormField>
                {!isOnline && (
                    <>
                        <FormField {...field('date')} label="Date it was paid">
                            <Input
                                {...control('date')}
                                type="date"
                                min="2000-01-01"
                                max={today}
                                required
                                value={form.data.date}
                                onChange={(event) =>
                                    form.setData('date', event.target.value)
                                }
                            />
                        </FormField>
                        <FormField
                            {...field('reference')}
                            label="Reference"
                            description="Optional, such as the one on the bank statement."
                        >
                            <Input
                                {...control('reference')}
                                maxLength={255}
                                value={form.data.reference}
                                onChange={(event) =>
                                    form.setData(
                                        'reference',
                                        event.target.value,
                                    )
                                }
                            />
                        </FormField>
                    </>
                )}
            </div>
            <p className="text-sm text-muted-foreground">
                {isOnline
                    ? 'The money goes back to the card or account it came from. You cannot undo this.'
                    : 'The CRM moves no money. Pay the customer first, then record it here.'}
            </p>
        </FormDialog>
    );
}

/** Undoes a refund that was recorded by mistake. */
export function UndoRefundDialog({
    refund,
    currency,
    ...dialog
}: DialogProps & { refund: { id: number; amount: string } }) {
    const form = useForm({ reason: '' });
    const reasonError = fieldError(form.errors, 'reason');

    return (
        <FormDialog
            {...dialog}
            title="Undo this refund?"
            description={
                <>
                    The customer then still has to get{' '}
                    <Money amount={refund.amount} currency={currency} /> back.
                    Only do this for a refund recorded by mistake. It stays in
                    the list.
                </>
            }
            submitLabel="Undo refund"
            closeLabel="Keep refund"
            isDestructive
            isProcessing={form.processing}
            error={fieldError(form.errors, 'refund')}
            onSubmit={() =>
                form.submit(undoRefund(refund.id), {
                    preserveScroll: true,
                    onSuccess: dialog.onClose,
                })
            }
        >
            <FormField
                id="undo-refund-reason"
                label="Reason"
                error={reasonError}
            >
                <Input
                    {...controlProps('undo-refund-reason', reasonError)}
                    maxLength={200}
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
