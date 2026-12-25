import { useForm } from '@inertiajs/react';
import {
    reverse,
    store,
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
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { controlProps, fieldError } from '@/lib/form-errors';
import { editableAmount } from '@/lib/money';

type DialogProps = {
    onClose: () => void;
    onReturnFocus: () => void;
};

export type PaymentChoices = {
    invoiceId: number;
    currency: string;
    balanceDue: string;
    /** The day it is at the business, `YYYY-MM-DD`. */
    today: string;
    /** The ways to pay a person can enter. */
    methods: { value: string; label: string }[];
    /** Null when the contact has no email address. */
    receiptAddress: string | null;
};

/** Enters money that came by bank transfer, cash or another way. */
export function RecordPaymentDialog({
    choices,
    ...dialog
}: DialogProps & { choices: PaymentChoices }) {
    const { balanceDue, currency, methods, receiptAddress, today } = choices;
    const form = useForm({
        amount: editableAmount(balanceDue),
        method: methods[0].value,
        date: today,
        reference: '',
        note: '',
        send_receipt: receiptAddress !== null,
    });
    const field = (name: keyof typeof form.data) => ({
        id: `payment-${name}`,
        error: fieldError(form.errors, name),
    });
    const control = (name: keyof typeof form.data) => {
        const { id, error } = field(name);

        return controlProps(id, error);
    };

    return (
        <FormDialog
            {...dialog}
            title="Record a payment"
            description={
                <>
                    Still due: <Money amount={balanceDue} currency={currency} />
                </>
            }
            submitLabel="Record payment"
            isProcessing={form.processing}
            error={fieldError(form.errors, 'invoice')}
            onSubmit={() =>
                form.submit(store(choices.invoiceId), {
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
                <FormField {...field('date')} label="Date it came in">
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
                <FormField {...field('method')} label="Paid by">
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
                            form.setData('reference', event.target.value)
                        }
                    />
                </FormField>
            </div>
            <FormField
                {...field('note')}
                label="Note"
                description="Optional; only staff see it."
            >
                <Textarea
                    {...control('note')}
                    maxLength={1000}
                    value={form.data.note}
                    onChange={(event) =>
                        form.setData('note', event.target.value)
                    }
                />
            </FormField>
            <FormField
                {...field('send_receipt')}
                label="Email a receipt to the customer"
                description={
                    receiptAddress === null ? (
                        'This contact has no email address, so no receipt goes out.'
                    ) : (
                        <span className="break-all">To {receiptAddress}</span>
                    )
                }
            >
                <Switch
                    {...control('send_receipt')}
                    checked={form.data.send_receipt}
                    disabled={receiptAddress === null}
                    onCheckedChange={(isOn) =>
                        form.setData('send_receipt', isOn)
                    }
                />
            </FormField>
        </FormDialog>
    );
}

/** Undoes a payment that was entered by mistake. */
export function ReversePaymentDialog({
    payment,
    currency,
    ...dialog
}: DialogProps & {
    payment: { id: number; amount: string };
    currency: string;
}) {
    const form = useForm({ reason: '' });
    const reasonError = fieldError(form.errors, 'reason');

    return (
        <FormDialog
            {...dialog}
            title="Undo this payment?"
            description={
                <>
                    <Money amount={payment.amount} currency={currency} /> counts
                    as not paid again. Only do this for a payment entered by
                    mistake. It stays in the list as reversed, and the customer
                    does not get an email about it.
                </>
            }
            submitLabel="Undo payment"
            closeLabel="Keep payment"
            isDestructive
            isProcessing={form.processing}
            error={fieldError(form.errors, 'payment')}
            onSubmit={() =>
                form.submit(reverse(payment.id), {
                    preserveScroll: true,
                    onSuccess: dialog.onClose,
                })
            }
        >
            <FormField id="reverse-reason" label="Reason" error={reasonError}>
                <Input
                    {...controlProps('reverse-reason', reasonError)}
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
