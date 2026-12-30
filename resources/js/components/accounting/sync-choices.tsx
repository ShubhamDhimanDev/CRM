import { useState } from 'react';
import { SelectField } from '@/components/admin/select-field';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { errorWithin, fieldError } from '@/lib/form-errors';
import type {
    AccountingChoices,
    AccountingSyncValues,
    AccountingTaxRate,
    ListOption,
} from '@/types';

type Chosen = Pick<
    AccountingSyncValues,
    'sales_account' | 'payment_account' | 'payment_accounts' | 'tax_rates'
>;

type Props = {
    /** The name of the product, such as Xero. */
    system: string;
    choices: AccountingChoices;
    methods: ListOption[];
    rates: AccountingTaxRate[];
    values: Chosen;
    onChange: (changed: Partial<Chosen>) => void;
    errors: object;
};

/** Into which accounts and tax rates the money goes. */
export function SyncChoices({
    system,
    choices,
    methods,
    rates,
    values,
    onChange,
    errors,
}: Props) {
    const [splits, setSplits] = useState(
        Object.keys(values.payment_accounts).length > 0,
    );

    if (choices.error !== null) {
        return (
            <Alert variant="destructive">
                <AlertTitle>{`The accounts in ${system} could not be read`}</AlertTitle>
                <AlertDescription>{choices.error}</AlertDescription>
            </Alert>
        );
    }

    /** A choice that is gone there shows as nothing chosen, with the reason. */
    const known = (options: ListOption[], value: string | null | undefined) =>
        options.some((option) => option.value === value) ? value! : null;
    const gone = (options: ListOption[], value: string | null | undefined) =>
        value && known(options, value) === null
            ? `The one chosen before is no longer in ${system}. Choose another.`
            : undefined;

    return (
        <div className="space-y-6">
            <SelectField
                id="sales_account"
                label="Account for sales"
                description="Every line of an invoice goes here."
                placeholder="Choose an account"
                options={choices.salesAccounts}
                value={known(choices.salesAccounts, values.sales_account)}
                onChange={(value) => onChange({ sales_account: value })}
                error={
                    fieldError(errors, 'sales_account') ??
                    gone(choices.salesAccounts, values.sales_account)
                }
            />

            <SelectField
                id="payment_account"
                label="Account for payments"
                description={`Where money arrives. Only bank accounts and accounts that allow payments in ${system} are listed.`}
                placeholder="Choose an account"
                options={choices.paymentAccounts}
                value={known(choices.paymentAccounts, values.payment_account)}
                onChange={(value) => onChange({ payment_account: value })}
                error={
                    fieldError(errors, 'payment_account') ??
                    gone(choices.paymentAccounts, values.payment_account)
                }
            />

            {splits ? (
                <fieldset className="grid gap-4 sm:grid-cols-2">
                    <legend className="mb-3 text-sm font-medium">
                        Accounts by way of paying
                    </legend>
                    {methods.map((method) => (
                        <SelectField
                            key={method.value}
                            id={`payment_accounts.${method.value}`}
                            label={method.label}
                            emptyLabel="Same as above"
                            options={choices.paymentAccounts}
                            value={known(
                                choices.paymentAccounts,
                                values.payment_accounts[method.value],
                            )}
                            onChange={(value) =>
                                onChange({
                                    payment_accounts: withChoice(
                                        values.payment_accounts,
                                        method.value,
                                        value,
                                    ),
                                })
                            }
                            error={
                                errorWithin(
                                    errors,
                                    `payment_accounts.${method.value}`,
                                ) ??
                                gone(
                                    choices.paymentAccounts,
                                    values.payment_accounts[method.value],
                                )
                            }
                        />
                    ))}
                </fieldset>
            ) : (
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => setSplits(true)}
                >
                    Use another account for some ways of paying
                </Button>
            )}

            {rates.length > 0 && (
                <fieldset className="space-y-4">
                    <legend className="mb-1 text-sm font-medium">
                        Tax rates
                    </legend>
                    <p className="text-sm text-muted-foreground">
                        {`An invoice with a rate that has no match here is not sent, so nothing lands in your books with the wrong tax.`}
                    </p>
                    {rates.map((rate) => {
                        const matching = choices.taxRates.filter(
                            ({ percent }) =>
                                Number(percent) === Number(rate.percent),
                        );
                        const value = values.tax_rates[rate.key];

                        return (
                            <SelectField
                                key={rate.key}
                                id={`tax_rates.${rate.key}`}
                                label={`${rate.name} (${Number(rate.percent)}%)`}
                                description={
                                    choices.taxRates.length > 0 &&
                                    matching.length === 0
                                        ? `No rate of ${Number(rate.percent)}% for sales was found in ${system}. Add it there first.`
                                        : undefined
                                }
                                emptyLabel="Not chosen"
                                options={matching}
                                value={known(matching, value)}
                                onChange={(chosen) =>
                                    onChange({
                                        tax_rates: withChoice(
                                            values.tax_rates,
                                            rate.key,
                                            chosen,
                                        ),
                                    })
                                }
                                error={
                                    errorWithin(
                                        errors,
                                        `tax_rates.${rate.key}`,
                                    ) ?? gone(matching, value)
                                }
                            />
                        );
                    })}
                </fieldset>
            )}
        </div>
    );
}

function withChoice(
    choices: Record<string, string>,
    key: string,
    value: string | null,
): Record<string, string> {
    const { [key]: _, ...others } = choices;

    return value === null ? others : { ...others, [key]: value };
}
