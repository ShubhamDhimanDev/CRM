import { router, useForm, useHttp } from '@inertiajs/react';
import { useEffect, useEffectEvent } from 'react';
import { toast } from 'sonner';
import {
    cancel,
    check,
    store,
} from '@/actions/App/Modules/Payments/Http/Controllers/ReaderPaymentController';
import { FormDialog } from '@/components/admin/form-dialog';
import { SelectField } from '@/components/admin/select-field';
import InputError from '@/components/input-error';
import { Money } from '@/components/money';
import { MoneyField } from '@/components/money-field';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { fieldError } from '@/lib/form-errors';
import { editableAmount } from '@/lib/money';
import type { CardReader } from '@/types';

/** How long the page waits before it asks again what the reader says. */
const CHECK_MS = 2_500;

export type ReaderChoices = {
    readers: CardReader[];
    minimum: string;
    /** What is still due, as far as a card can pay it. */
    maximum: string;
};

/** A payment a card reader is asking for now. */
export type ReaderPayment = { id: number; amount: string; reader: string };

type CheckResult = {
    isWaiting: boolean;
    isPaid: boolean;
    /** Why the card was not charged. */
    failure: string | null;
};

/** Sends an amount to a card reader (DES-0040). */
export function TakeCardPaymentDialog({
    invoiceId,
    currency,
    receiptAddress,
    choices,
    ...dialog
}: {
    invoiceId: number;
    currency: string;
    receiptAddress: string | null;
    choices: ReaderChoices;
    onClose: () => void;
    onReturnFocus: () => void;
}) {
    const { readers, maximum } = choices;
    const form = useForm({
        amount: editableAmount(maximum),
        reader: readers[0].id,
    });

    return (
        <FormDialog
            {...dialog}
            title="Take a card payment"
            description={
                <>
                    Still due: <Money amount={maximum} currency={currency} />.
                    The card reader shows the amount and asks for the card.
                </>
            }
            submitLabel="Send to card reader"
            isProcessing={form.processing}
            error={fieldError(form.errors, 'payment')}
            onSubmit={() =>
                form.submit(store(invoiceId), {
                    preserveScroll: true,
                    onSuccess: dialog.onClose,
                })
            }
        >
            <div className="grid items-start gap-4 sm:grid-cols-2">
                <MoneyField
                    id="card-amount"
                    label="Amount"
                    currency={currency}
                    required
                    value={form.data.amount}
                    onChange={(amount) => form.setData('amount', amount)}
                    error={fieldError(form.errors, 'amount')}
                />
                <SelectField
                    id="card-reader"
                    label="Card reader"
                    options={readers.map(({ id, name }) => ({
                        value: id,
                        label: name,
                    }))}
                    value={form.data.reader}
                    onChange={(reader) => form.setData('reader', reader ?? '')}
                    error={fieldError(form.errors, 'reader')}
                />
            </div>
            <p className="text-sm break-words text-muted-foreground">
                {receiptAddress === null
                    ? 'This contact has no email address, so no receipt goes out.'
                    : `A receipt goes to ${receiptAddress} once the card is charged.`}
            </p>
        </FormDialog>
    );
}

/** Waits for the customer's card, and asks what became of it until it is over. */
export function ReaderPaymentStatus({
    payment,
    currency,
    onEnd,
}: {
    payment: ReaderPayment;
    currency: string;
    /** Gets the reason when the card was not charged. */
    onEnd: (failure: string | null) => void;
}) {
    const form = useForm({});
    const request = useHttp<Record<string, never>, CheckResult>({});

    /** Whether to ask again. */
    const ask = useEffectEvent(async (): Promise<boolean> => {
        try {
            const result = await request.submit(check(payment.id));

            if (result.isWaiting) {
                return true;
            }

            if (result.isPaid) {
                toast.success('Card payment received.');
            }

            onEnd(result.failure);
            router.reload();

            return false;
        } catch {
            return true;
        }
    });

    useEffect(() => {
        let isOver = false;
        let timer: number;

        function wait() {
            timer = window.setTimeout(async () => {
                const isWaiting = await ask();

                if (isWaiting && !isOver) {
                    wait();
                }
            }, CHECK_MS);
        }

        wait();

        return () => {
            isOver = true;
            window.clearTimeout(timer);
        };
    }, []);

    return (
        <div className="space-y-2 panel px-3 py-3 text-sm">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p role="status" className="flex min-w-0 items-center gap-2">
                    <Spinner aria-hidden="true" />
                    <span className="min-w-0 break-words">
                        Waiting for the card on {payment.reader}:{' '}
                        <span className="font-medium">
                            <Money
                                amount={payment.amount}
                                currency={currency}
                            />
                        </span>
                    </span>
                </p>
                <Button
                    variant="outline"
                    size="sm"
                    disabled={form.processing}
                    onClick={() =>
                        form.submit(cancel(payment.id), {
                            preserveScroll: true,
                        })
                    }
                >
                    {form.processing && <Spinner />}
                    Cancel card payment
                </Button>
            </div>
            <InputError
                role="alert"
                message={fieldError(form.errors, 'payment')}
            />
        </div>
    );
}
