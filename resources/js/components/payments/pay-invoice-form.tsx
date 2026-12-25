import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { store } from '@/actions/App/Modules/Payments/Http/Controllers/OnlinePaymentController';
import InputError from '@/components/input-error';
import { MoneyField } from '@/components/money-field';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { fieldError } from '@/lib/form-errors';
import type { OnlinePaymentOption } from '@/types';

type Props = {
    token: string;
    /** One way to pay; every way has its own limits. */
    option: OnlinePaymentOption;
    currency: string;
    /** There are more ways, so the button names this one. */
    isOneOfSeveral: boolean;
};

/**
 * Takes the customer to the provider's own page to pay all that is due or,
 * when allowed, a part of it.
 */
export function PayInvoiceForm({
    token,
    option,
    currency,
    isOneOfSeveral,
}: Props) {
    const form = useForm({ gateway: option.gateway, amount: option.maximum });
    const amountId = `pay-amount-${option.gateway}`;
    const amountError = fieldError(form.errors, 'amount');
    const paymentError =
        fieldError(form.errors, 'payment') ??
        fieldError(form.errors, 'gateway');

    function handleSubmit(event: FormEvent) {
        event.preventDefault();

        form.submit(store(token), {
            preserveScroll: true,
            onError: (errors) => {
                if (errors.amount) {
                    document.getElementById(amountId)?.focus();
                }
            },
        });
    }

    return (
        <form noValidate onSubmit={handleSubmit} className="space-y-4">
            {option.allowsPart ? (
                <div className="max-w-xs">
                    <MoneyField
                        id={amountId}
                        label="Amount to pay"
                        currency={currency}
                        required
                        value={form.data.amount}
                        error={amountError}
                        description={`You can also pay a part: from ${option.minimumText} to ${option.maximumText}.`}
                        onChange={(amount) => form.setData('amount', amount)}
                    />
                </div>
            ) : (
                <InputError role="alert" message={amountError} />
            )}

            <InputError role="alert" message={paymentError} />

            <div className="space-y-2">
                <Button
                    type="submit"
                    className="w-full sm:w-auto"
                    disabled={form.processing}
                >
                    {form.processing && <Spinner />}
                    {option.allowsPart
                        ? 'Pay online'
                        : `Pay ${option.maximumText}`}
                    {isOneOfSeveral && ` with ${option.label}`}
                </Button>
                <p className="text-sm text-muted-foreground">
                    You pay on a secure page of {option.label}. We never see
                    your card details.
                </p>
            </div>
        </form>
    );
}
