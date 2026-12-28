import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { pdf } from '@/actions/App/Modules/Billing/Http/Controllers/PublicInvoiceController';
import {
    CustomerContact,
    CustomerDocumentHeader,
    CustomerDocumentLines,
    CustomerNotice,
    CustomerText,
    LabelledTexts,
} from '@/components/documents/customer-document';
import { TotalRow } from '@/components/documents/document-totals';
import { PayInvoiceForm } from '@/components/payments/pay-invoice-form';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { usePaymentConfirmation } from '@/hooks/use-payment-confirmation';
import type {
    CustomerInvoice,
    CustomerPayments,
    PublicInvoicePageProps,
} from '@/types';

const REFRESHED_PROPS = ['invoice', 'payments'];

/**
 * Where the invoice stands, in the words a customer needs. What just
 * happened with a payment comes first.
 */
function stateNotice(
    invoice: CustomerInvoice,
    payments: CustomerPayments | null,
): { title: string; text: string } | null {
    const checkout = payments?.checkout;

    if (checkout?.state === 'failed') {
        return {
            title: `Your payment of ${checkout.amount} did not go through`,
            text: 'Nothing was paid. You can try again or pay another way.',
        };
    }

    if (payments?.processing) {
        return {
            title: `Your payment of ${payments.processing} is being processed`,
            text: 'Your bank can take a few days. You do not have to do anything. Please do not pay this amount again.',
        };
    }

    if (invoice.refundDue) {
        return {
            title: `You get ${invoice.refundDue} back`,
            text: 'We will refund it to you. You do not have to do anything.',
        };
    }

    if (invoice.isCredited) {
        return {
            title: 'This invoice is credited in full',
            text: 'You do not have to pay it.',
        };
    }

    if (payments?.isRefunded) {
        return {
            title: 'Your payment was refunded',
            text: 'Please contact us if you have a question about it.',
        };
    }

    if (invoice.isPaid) {
        return {
            title: 'This invoice is paid',
            text: 'Thank you. You do not have to do anything.',
        };
    }

    if (checkout?.state === 'received') {
        return {
            title: 'Thank you, we received your payment',
            text: `${invoice.balanceDue} is still due.`,
        };
    }

    return invoice.isOverdue
        ? {
              title: 'This invoice is overdue',
              text: `It was due on ${invoice.dueDate}.`,
          }
        : null;
}

/** While the customer waits for the provider to confirm the payment. */
function ConfirmingNotice({
    amount,
    isSlow,
}: {
    amount: string;
    isSlow: boolean;
}) {
    const [isChecking, setIsChecking] = useState(false);

    if (!isSlow) {
        return (
            <CustomerNotice
                title={`We are confirming your payment of ${amount}`}
                icon={<Spinner aria-hidden />}
            >
                This usually takes a few seconds. Please do not pay again.
            </CustomerNotice>
        );
    }

    return (
        <CustomerNotice title="This takes longer than usual">
            <p>
                Your payment of {amount} is not confirmed yet. Please do not pay
                again. This page shows the payment as soon as it is confirmed.
            </p>
            <Button
                variant="outline"
                size="sm"
                className="mt-3"
                disabled={isChecking}
                onClick={() =>
                    router.reload({
                        only: REFRESHED_PROPS,
                        onStart: () => setIsChecking(true),
                        onFinish: () => setIsChecking(false),
                    })
                }
            >
                {isChecking && <Spinner />}
                Check again
            </Button>
        </CustomerNotice>
    );
}

/** What a customer sees behind the link in the email with the invoice. */
export default function PublicInvoiceShow({
    token,
    invoice,
    payments,
    contact,
    isStaff,
}: PublicInvoicePageProps) {
    const checkout = payments?.checkout ?? null;
    const isConfirming = checkout?.state === 'confirming';
    const isSlow = usePaymentConfirmation(isConfirming, REFRESHED_PROPS);
    const notice = stateNotice(invoice, payments);
    const options = isConfirming ? [] : (payments?.options ?? []);
    const isSettled = invoice.isPaid || invoice.isCredited;
    const hasBankDetails =
        invoice.bankDetails.length > 0 && !isSettled && !payments?.isRefunded;

    return (
        <>
            <Head title={`Invoice ${invoice.number}`} />

            <div className="space-y-8">
                <div role="status" className="empty:hidden">
                    {isConfirming ? (
                        <ConfirmingNotice
                            amount={checkout.amount}
                            isSlow={isSlow}
                        />
                    ) : (
                        notice && (
                            <CustomerNotice title={notice.title}>
                                {notice.text}
                            </CustomerNotice>
                        )
                    )}
                </div>

                <CustomerDocumentHeader
                    heading={`Invoice ${invoice.number}`}
                    title={invoice.title}
                    customerName={invoice.customerName}
                    pdfUrl={pdf.url(token)}
                />

                {!isSettled && (
                    <section
                        aria-labelledby="amount-due"
                        className="space-y-4 panel p-4 sm:p-6"
                    >
                        <div className="space-y-1">
                            <h2
                                id="amount-due"
                                className="text-sm text-muted-foreground"
                            >
                                Amount due
                            </h2>
                            <p className="text-3xl font-semibold tracking-tight break-words tabular-nums">
                                {invoice.balanceDue}
                            </p>
                            {invoice.dueDate && (
                                <p className="text-sm text-muted-foreground">
                                    {invoice.isOverdue
                                        ? 'Was due on '
                                        : 'Due on '}
                                    {invoice.dueDate}
                                </p>
                            )}
                        </div>

                        {options.length > 0 &&
                            (isStaff ? (
                                <CustomerNotice title="This is what the customer sees">
                                    The customer can pay online here. You
                                    cannot, because you are signed in as staff.
                                </CustomerNotice>
                            ) : (
                                options.map((option) => (
                                    <PayInvoiceForm
                                        // Starts again with the new amount after a payment.
                                        key={`${option.gateway}:${option.maximum}`}
                                        token={token}
                                        option={option}
                                        currency={invoice.currency}
                                        isOneOfSeveral={options.length > 1}
                                    />
                                ))
                            ))}

                        {hasBankDetails && (
                            <div className="space-y-3 border-t pt-4">
                                <h3 className="font-medium">
                                    Pay by bank transfer
                                </h3>
                                <LabelledTexts
                                    items={[
                                        ...invoice.bankDetails,
                                        {
                                            label: 'Reference',
                                            value: invoice.number,
                                        },
                                    ]}
                                />
                            </div>
                        )}
                    </section>
                )}

                <LabelledTexts items={[...invoice.dates, ...invoice.details]} />

                <CustomerDocumentLines document={invoice}>
                    {invoice.credited && (
                        <TotalRow label="Credited">{invoice.credited}</TotalRow>
                    )}
                    {invoice.amountPaid && (
                        <TotalRow label="Paid">{invoice.amountPaid}</TotalRow>
                    )}
                    {invoice.refunded && (
                        <TotalRow label="Refunded to you">
                            {invoice.refunded}
                        </TotalRow>
                    )}
                    {(invoice.credited || invoice.amountPaid) && (
                        <TotalRow label="Balance due" isStrong>
                            {invoice.balanceDue}
                        </TotalRow>
                    )}
                    {invoice.refundDue && (
                        <TotalRow label="To be refunded to you">
                            {invoice.refundDue}
                        </TotalRow>
                    )}
                </CustomerDocumentLines>

                {invoice.creditNotes.length > 0 && (
                    <section
                        aria-labelledby="invoice-credit-notes"
                        className="space-y-3"
                    >
                        <h2 id="invoice-credit-notes" className="font-medium">
                            Credits
                        </h2>
                        <ul className="divide-y panel text-sm">
                            {invoice.creditNotes.map((creditNote) => (
                                <PaymentRow
                                    key={creditNote.number}
                                    text={
                                        <>
                                            {creditNote.date},{' '}
                                            <a
                                                href={creditNote.pdfUrl}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="font-medium underline underline-offset-4"
                                            >
                                                {creditNote.title}{' '}
                                                {creditNote.number} (PDF)
                                                <span className="sr-only">
                                                    , opens in a new tab
                                                </span>
                                            </a>
                                        </>
                                    }
                                    amount={creditNote.total}
                                />
                            ))}
                        </ul>
                    </section>
                )}

                {payments && payments.received.length > 0 && (
                    <section
                        aria-labelledby="invoice-payments"
                        className="space-y-3"
                    >
                        <h2 id="invoice-payments" className="font-medium">
                            Payments
                        </h2>
                        <ul className="divide-y panel text-sm">
                            {payments.received.map((payment, index) => (
                                <PaymentRow
                                    key={`payment-${index}`}
                                    text={`${payment.date}, ${payment.method}`}
                                    amount={payment.amount}
                                />
                            ))}
                            {payments.refunds.map((refund, index) => (
                                <PaymentRow
                                    key={`refund-${index}`}
                                    text={`${refund.date}, refunded to you`}
                                    amount={refund.amount}
                                />
                            ))}
                        </ul>
                    </section>
                )}

                {invoice.notes && (
                    <CustomerText
                        id="invoice-notes"
                        title="Notes"
                        text={invoice.notes}
                    />
                )}
                {invoice.terms && (
                    <CustomerText
                        id="invoice-terms"
                        title="Payment terms"
                        text={invoice.terms}
                    />
                )}
                {invoice.invoiceFooter && (
                    <p className="text-sm break-words whitespace-pre-line text-muted-foreground">
                        {invoice.invoiceFooter}
                    </p>
                )}

                <CustomerContact contact={contact} />
            </div>
        </>
    );
}

function PaymentRow({ text, amount }: { text: ReactNode; amount: string }) {
    return (
        <li className="flex flex-wrap justify-between gap-x-6 gap-y-1 p-3">
            <span className="min-w-0 break-words">{text}</span>
            <span className="ml-auto font-medium tabular-nums">{amount}</span>
        </li>
    );
}
