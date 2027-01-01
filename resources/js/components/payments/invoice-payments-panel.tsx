import { useForm } from '@inertiajs/react';
import { CreditCard, Plus, TriangleAlert } from 'lucide-react';
import { useRef, useState } from 'react';
import { acknowledgeRefund } from '@/actions/App/Modules/Payments/Http/Controllers/PaymentController';
import { ListCell } from '@/components/data-table/list-cell';
import { Money } from '@/components/money';
import {
    RecordPaymentDialog,
    ReversePaymentDialog,
} from '@/components/payments/payment-dialogs';
import type { PaymentChoices } from '@/components/payments/payment-dialogs';
import {
    ReaderPaymentStatus,
    TakeCardPaymentDialog,
} from '@/components/payments/reader-payment';
import type {
    ReaderChoices,
    ReaderPayment,
} from '@/components/payments/reader-payment';
import {
    RefundPaymentDialog,
    UndoRefundDialog,
} from '@/components/payments/refund-dialogs';
import type { RefundChoices } from '@/components/payments/refund-dialogs';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';

/** Money given back, here or at the payment provider. */
type InvoiceRefund = {
    id: number;
    amount: string;
    /** Such as "Bank transfer"; null for a refund at the payment provider. */
    method: string | null;
    reference: string | null;
    /** The day at the business, `YYYY-MM-DD`. */
    refundedOn: string;
    /** Null when it was made at the payment provider itself. */
    requestedBy: string | null;
    /** The payment provider has not answered yet. */
    isPending: boolean;
    failureReason: string | null;
    /** Recorded by hand, so it can be undone. */
    canUndo: boolean;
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
    /** Null when there is nothing to give back, or the user may not. */
    refund: RefundChoices | null;
    refunds: InvoiceRefund[];
};

export type InvoicePaymentsPanelProps = PaymentChoices & {
    /** Newest first. */
    payments: InvoicePayment[];
    canRecord: boolean;
    /** Null when no card can be taken now. */
    cardReaders: ReaderChoices | null;
    /** Null when no reader is asking for a card. */
    readerPayment: ReaderPayment | null;
};

type PanelDialog =
    | { name: 'record' }
    | { name: 'card'; choices: ReaderChoices }
    | { name: 'reverse'; payment: InvoicePayment }
    | { name: 'refund'; payment: InvoicePayment; choices: RefundChoices }
    | { name: 'undo-refund'; refund: InvoiceRefund };

type OpenDialog = (dialog: PanelDialog, button: HTMLButtonElement) => void;

/** The payments of an invoice on its page (Payments). */
export function InvoicePaymentsPanel({
    payments,
    canRecord,
    cardReaders,
    readerPayment,
    ...choices
}: InvoicePaymentsPanelProps) {
    const [dialog, setDialog] = useState<PanelDialog | null>(null);
    /** Why the last try on a card reader did not work. */
    const [cardFailure, setCardFailure] = useState<string | null>(null);
    const panel = useRef<HTMLDivElement>(null);
    const opener = useRef<HTMLButtonElement>(null);
    const { currency } = choices;

    function open(next: PanelDialog, button: HTMLButtonElement) {
        opener.current = button;
        setDialog(next);
    }

    const dialogProps = {
        currency,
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
                <ul className="divide-y panel" aria-label="Payments">
                    {payments.map((payment) => (
                        <PaymentRow
                            key={payment.id}
                            payment={payment}
                            currency={currency}
                            onOpen={open}
                        />
                    ))}
                </ul>
            )}
            {readerPayment && (
                <ReaderPaymentStatus
                    key={readerPayment.id}
                    payment={readerPayment}
                    currency={currency}
                    onEnd={setCardFailure}
                />
            )}
            {cardFailure && !readerPayment && canRecord && (
                <Alert variant="destructive">
                    <TriangleAlert aria-hidden="true" />
                    <AlertDescription>{cardFailure}</AlertDescription>
                </Alert>
            )}
            {canRecord && (
                <div className="flex flex-wrap gap-2">
                    {cardReaders && !readerPayment && (
                        <Button
                            size="sm"
                            onClick={(event) => {
                                setCardFailure(null);
                                open(
                                    { name: 'card', choices: cardReaders },
                                    event.currentTarget,
                                );
                            }}
                        >
                            <CreditCard aria-hidden="true" />
                            Take card payment
                        </Button>
                    )}
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={(event) =>
                            open({ name: 'record' }, event.currentTarget)
                        }
                    >
                        <Plus aria-hidden="true" />
                        Record payment
                    </Button>
                </div>
            )}

            {dialog?.name === 'record' && (
                <RecordPaymentDialog {...dialogProps} choices={choices} />
            )}
            {dialog?.name === 'card' && (
                <TakeCardPaymentDialog
                    {...dialogProps}
                    invoiceId={choices.invoiceId}
                    receiptAddress={choices.receiptAddress}
                    choices={dialog.choices}
                />
            )}
            {dialog?.name === 'reverse' && (
                <ReversePaymentDialog
                    {...dialogProps}
                    payment={dialog.payment}
                />
            )}
            {dialog?.name === 'refund' && (
                <RefundPaymentDialog
                    {...dialogProps}
                    payment={dialog.payment}
                    choices={dialog.choices}
                    today={choices.today}
                />
            )}
            {dialog?.name === 'undo-refund' && (
                <UndoRefundDialog {...dialogProps} refund={dialog.refund} />
            )}
        </div>
    );
}

function PaymentRow({
    payment,
    currency,
    onOpen,
}: {
    payment: InvoicePayment;
    currency: string;
    onOpen: OpenDialog;
}) {
    const counts = payment.status === 'succeeded';
    const { refund } = payment;
    const name = (
        <span className="sr-only">
            {' '}
            payment of <Money amount={payment.amount} currency={currency} />
        </span>
    );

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
                        onOpen={onOpen}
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
                {refund && (
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={(event) =>
                            onOpen(
                                { name: 'refund', payment, choices: refund },
                                event.currentTarget,
                            )
                        }
                    >
                        Refund
                        {name}
                    </Button>
                )}
                {payment.canReverse && (
                    <Button
                        variant="ghost"
                        size="sm"
                        onClick={(event) =>
                            onOpen(
                                { name: 'reverse', payment },
                                event.currentTarget,
                            )
                        }
                    >
                        Undo
                        {name}
                    </Button>
                )}
            </div>
        </li>
    );
}

function refundText({ method, failedAt, isPending }: InvoiceRefund): string {
    if (method !== null) {
        return `refunded (${method}), `;
    }

    if (failedAt) {
        return 'could not be refunded at the payment provider, ';
    }

    return isPending
        ? 'refund not confirmed yet by the payment provider, '
        : 'refunded at the payment provider, ';
}

/** One made at the payment provider itself has to be confirmed as seen. */
function RefundLine({
    refund,
    currency,
    onOpen,
}: {
    refund: InvoiceRefund;
    currency: string;
    onOpen: OpenDialog;
}) {
    const isUndone = refund.method !== null && refund.failedAt !== null;
    const form = useForm({});
    const line = useRef<HTMLDivElement>(null);

    return (
        <div
            ref={line}
            tabIndex={-1}
            className="flex flex-wrap items-center gap-x-3 gap-y-1 outline-none"
        >
            <p className="min-w-0 break-words">
                <span className={cn(isUndone && 'line-through')}>
                    <Money amount={refund.amount} currency={currency} />{' '}
                    {refundText(refund)}
                    <ListCell type="date" value={refund.refundedOn} />
                </span>
                {refund.requestedBy && ` by ${refund.requestedBy}`}
                {refund.reference && `. Reference: ${refund.reference}`}
                {isUndone && '. Undone'}
                {refund.failureReason && `: ${refund.failureReason}`}
                {!refund.requestedBy && refund.acknowledgedAt && (
                    <>
                        . Confirmed
                        {refund.acknowledgedBy &&
                            ` by ${refund.acknowledgedBy}`}{' '}
                        <ListCell type="date" value={refund.acknowledgedAt} />
                    </>
                )}
            </p>
            {refund.canUndo && (
                <Button
                    variant="ghost"
                    size="sm"
                    onClick={(event) =>
                        onOpen(
                            { name: 'undo-refund', refund },
                            event.currentTarget,
                        )
                    }
                >
                    Undo
                    <span className="sr-only">
                        {' '}
                        the refund of{' '}
                        <Money amount={refund.amount} currency={currency} />
                    </span>
                </Button>
            )}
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
