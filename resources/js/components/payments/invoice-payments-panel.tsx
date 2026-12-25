import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import { acknowledgeRefund } from '@/actions/App/Modules/Payments/Http/Controllers/PaymentController';
import { ListCell } from '@/components/data-table/list-cell';
import { Money } from '@/components/money';
import {
    RecordPaymentDialog,
    ReversePaymentDialog,
} from '@/components/payments/payment-dialogs';
import type { PaymentChoices } from '@/components/payments/payment-dialogs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';

/** A refund made at the payment provider. */
type InvoiceRefund = {
    id: number;
    amount: string;
    detectedAt: string;
    /** The money did not reach the customer. */
    failedAt: string | null;
    acknowledgedAt: string | null;
    acknowledgedBy: string | null;
    canAcknowledge: boolean;
};

type InvoicePayment = {
    id: number;
    amount: string;
    method: string;
    status: 'succeeded' | 'failed' | 'reversed';
    statusLabel: string;
    /** The day at the business, `YYYY-MM-DD`. */
    paidOn: string;
    reference: string | null;
    note: string | null;
    recordedBy: string | null;
    reversedAt: string | null;
    reversedBy: string | null;
    reverseReason: string | null;
    canReverse: boolean;
    refunds: InvoiceRefund[];
};

export type InvoicePaymentsPanelProps = PaymentChoices & {
    /** Newest first. */
    payments: InvoicePayment[];
    canRecord: boolean;
};

/** The payments of an invoice on its page (Payments). */
export function InvoicePaymentsPanel({
    payments,
    canRecord,
    ...choices
}: InvoicePaymentsPanelProps) {
    const [dialog, setDialog] = useState<'record' | InvoicePayment | null>(
        null,
    );
    const panel = useRef<HTMLDivElement>(null);
    const opener = useRef<HTMLButtonElement>(null);
    const { currency } = choices;

    function open(next: 'record' | InvoicePayment, button: HTMLButtonElement) {
        opener.current = button;
        setDialog(next);
    }

    const dialogProps = {
        onClose: () => setDialog(null),
        // The button is gone after the last payment and after undoing one.
        onReturnFocus: () =>
            (opener.current?.isConnected
                ? opener.current
                : panel.current
            )?.focus(),
    };

    return (
        <div ref={panel} tabIndex={-1} className="space-y-3 outline-none">
            {payments.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    No payments yet.
                </p>
            ) : (
                <ul
                    className="divide-y rounded-md border"
                    aria-label="Payments"
                >
                    {payments.map((payment) => (
                        <PaymentRow
                            key={payment.id}
                            payment={payment}
                            currency={currency}
                            onReverse={(button) => open(payment, button)}
                        />
                    ))}
                </ul>
            )}
            {canRecord && (
                <Button
                    variant="outline"
                    size="sm"
                    onClick={(event) => open('record', event.currentTarget)}
                >
                    <Plus aria-hidden="true" />
                    Record payment
                </Button>
            )}

            {dialog === 'record' && (
                <RecordPaymentDialog {...dialogProps} choices={choices} />
            )}
            {dialog !== null && dialog !== 'record' && (
                <ReversePaymentDialog
                    {...dialogProps}
                    payment={dialog}
                    currency={currency}
                />
            )}
        </div>
    );
}

function PaymentRow({
    payment,
    currency,
    onReverse,
}: {
    payment: InvoicePayment;
    currency: string;
    onReverse: (button: HTMLButtonElement) => void;
}) {
    const counts = payment.status === 'succeeded';

    return (
        <li className="flex flex-wrap items-start justify-between gap-x-4 gap-y-2 px-3 py-2 text-sm">
            <div className="min-w-0 space-y-1 text-muted-foreground">
                <p>
                    <span
                        className={cn(
                            'font-medium',
                            counts ? 'text-foreground' : 'line-through',
                        )}
                    >
                        <Money amount={payment.amount} currency={currency} />
                    </span>{' '}
                    {payment.method},{' '}
                    <ListCell type="date" value={payment.paidOn} />
                </p>
                {payment.reference && (
                    <p className="break-words">
                        Reference: {payment.reference}
                    </p>
                )}
                {payment.note && (
                    <p className="break-words whitespace-pre-line">
                        {payment.note}
                    </p>
                )}
                {payment.recordedBy && <p>Recorded by {payment.recordedBy}</p>}
                {payment.reversedAt && (
                    <p className="break-words">
                        Undone{' '}
                        <ListCell type="date" value={payment.reversedAt} />
                        {payment.reversedBy && ` by ${payment.reversedBy}`}
                        {payment.reverseReason && `: ${payment.reverseReason}`}
                    </p>
                )}
                {payment.refunds.map((refund) => (
                    <RefundLine
                        key={refund.id}
                        refund={refund}
                        currency={currency}
                    />
                ))}
            </div>
            <div className="flex items-center gap-2">
                {!counts && (
                    <Badge
                        variant={
                            payment.status === 'failed'
                                ? 'destructive'
                                : 'outline'
                        }
                    >
                        {payment.statusLabel}
                    </Badge>
                )}
                {payment.canReverse && (
                    <Button
                        variant="ghost"
                        size="sm"
                        onClick={(event) => onReverse(event.currentTarget)}
                    >
                        Undo
                        <span className="sr-only">
                            {' '}
                            payment of{' '}
                            <Money
                                amount={payment.amount}
                                currency={currency}
                            />
                        </span>
                    </Button>
                )}
            </div>
        </li>
    );
}

/** It changes no balance; somebody confirms having seen it. */
function RefundLine({
    refund,
    currency,
}: {
    refund: InvoiceRefund;
    currency: string;
}) {
    const form = useForm({});
    const line = useRef<HTMLDivElement>(null);

    return (
        <div
            ref={line}
            tabIndex={-1}
            className="flex flex-wrap items-center gap-x-3 gap-y-1 outline-none"
        >
            <p>
                <Money amount={refund.amount} currency={currency} />{' '}
                {refund.failedAt
                    ? 'could not be refunded at the payment provider, '
                    : 'refunded at the payment provider, '}
                <ListCell
                    type="date"
                    value={refund.failedAt ?? refund.detectedAt}
                />
                {refund.acknowledgedAt && (
                    <>
                        . Confirmed
                        {refund.acknowledgedBy &&
                            ` by ${refund.acknowledgedBy}`}{' '}
                        <ListCell type="date" value={refund.acknowledgedAt} />
                    </>
                )}
            </p>
            {refund.canAcknowledge && (
                <Button
                    variant="outline"
                    size="sm"
                    disabled={form.processing}
                    onClick={() =>
                        form.submit(acknowledgeRefund(refund.id), {
                            preserveScroll: true,
                            // The button is gone afterwards.
                            onSuccess: () => line.current?.focus(),
                        })
                    }
                >
                    {form.processing && <Spinner />}
                    Confirm
                    <span className="sr-only">
                        {' '}
                        the refund of{' '}
                        <Money amount={refund.amount} currency={currency} />
                    </span>
                </Button>
            )}
        </div>
    );
}
