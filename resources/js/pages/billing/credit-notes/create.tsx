import { Head, Link, setLayoutProps, useForm } from '@inertiajs/react';
import { useRef } from 'react';
import type { FormEvent } from 'react';
import {
    create,
    store,
} from '@/actions/App/Modules/Billing/Http/Controllers/CreditNoteController';
import {
    index as invoices,
    show as showInvoice,
} from '@/actions/App/Modules/Billing/Http/Controllers/InvoiceController';
import { FormField } from '@/components/admin/form-field';
import { TotalRow } from '@/components/documents/document-totals';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Money } from '@/components/money';
import { MoneyField } from '@/components/money-field';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useCreditNoteCalculation } from '@/hooks/use-credit-note-calculation';
import type { CreditAmounts } from '@/hooks/use-credit-note-calculation';
import { useFocusInvalid } from '@/hooks/use-focus-invalid';
import { controlProps, fieldError } from '@/lib/form-errors';
import { editableAmount, shortDecimal } from '@/lib/money';
import { cn } from '@/lib/utils';
import type { CreditNoteCreatePageProps, CreditNotePreview } from '@/types';

/** The same as `IssueCreditNote::REASON_MAX`. */
const REASON_MAX = 500;

/** Credits an issued invoice in whole or in part (DES-0023). */
export default function CreditNoteCreate(props: CreditNoteCreatePageProps) {
    // Another invoice starts afresh.
    return <CreditNoteForm key={props.invoice.id} {...props} />;
}

function CreditNoteForm({ invoice, taxLabel }: CreditNoteCreatePageProps) {
    const { currency, lines } = invoice;
    const creditable = lines.filter(({ left }) => Number(left) > 0);
    const form = useForm<{ reason: string; amounts: CreditAmounts }>({
        reason: '',
        amounts: {},
    });
    const { preview, status, errors, recalculate } = useCreditNoteCalculation(
        invoice.id,
    );
    const formElement = useRef<HTMLFormElement>(null);
    const reasonError = fieldError(form.errors, 'reason');

    useFocusInvalid(formElement, form.processing);

    setLayoutProps({
        breadcrumbs: [
            { title: 'Invoices', href: invoices() },
            { title: invoice.number, href: showInvoice(invoice.id) },
            { title: 'Credit note', href: create(invoice.id) },
        ],
    });

    function changeAmounts(amounts: CreditAmounts) {
        form.setData('amounts', amounts);
        form.clearErrors();
        recalculate(amounts);
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit(store(invoice.id), { preserveScroll: true });
    }

    return (
        <>
            <Head title={`Credit invoice ${invoice.number}`} />
            <form
                ref={formElement}
                onSubmit={submit}
                autoComplete="off"
                className="w-full max-w-5xl space-y-6 px-4 py-5 md:px-6"
            >
                <Heading
                    title={`Credit invoice ${invoice.number}`}
                    description={`For ${invoice.customerName}. A credit note takes something off what the customer owes; it gives no money back by itself.`}
                />

                <section
                    aria-labelledby="credit-lines"
                    className="space-y-4 panel p-5 md:p-6"
                >
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 id="credit-lines" className="text-xl font-medium">
                            What to credit
                        </h2>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                changeAmounts(
                                    Object.fromEntries(
                                        creditable.map(({ id, left }) => [
                                            id,
                                            editableAmount(left),
                                        ]),
                                    ),
                                )
                            }
                        >
                            Credit everything
                        </Button>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        Enter amounts with {taxLabel}. Leave a line empty to
                        credit nothing on it.
                    </p>

                    <ul className="divide-y panel">
                        {lines.map((line, position) => {
                            const path = `amounts.${line.id}`;
                            const tax = preview?.lines.find(
                                ({ id }) => id === line.id,
                            )?.tax;

                            return (
                                <li
                                    key={line.id}
                                    className="grid items-start gap-x-6 gap-y-3 p-3 text-sm sm:grid-cols-[minmax(0,1fr)_14rem]"
                                >
                                    <div className="min-w-0 space-y-1">
                                        <p className="font-medium break-words whitespace-pre-line">
                                            {line.description}
                                        </p>
                                        <p className="text-muted-foreground">
                                            Charged{' '}
                                            <Money
                                                amount={line.total}
                                                currency={currency}
                                            />
                                            {` · ${line.taxName} (${shortDecimal(line.taxPercent)}%)`}
                                            {line.sku && ` · ${line.sku}`}
                                        </p>
                                    </div>
                                    {Number(line.left) > 0 ? (
                                        <MoneyField
                                            id={path}
                                            label="Credit"
                                            labelContext={`line ${position + 1}`}
                                            currency={currency}
                                            description={
                                                <>
                                                    Up to{' '}
                                                    <Money
                                                        amount={line.left}
                                                        currency={currency}
                                                    />
                                                    {tax && (
                                                        <>
                                                            , {line.taxName} in
                                                            it{' '}
                                                            <Money
                                                                amount={tax}
                                                                currency={
                                                                    currency
                                                                }
                                                            />
                                                        </>
                                                    )}
                                                </>
                                            }
                                            error={
                                                fieldError(form.errors, path) ??
                                                fieldError(errors, path)
                                            }
                                            value={
                                                form.data.amounts[line.id] ?? ''
                                            }
                                            onChange={(amount) =>
                                                changeAmounts({
                                                    ...form.data.amounts,
                                                    [line.id]: amount,
                                                })
                                            }
                                        />
                                    ) : (
                                        <p className="text-muted-foreground">
                                            {Number(line.total) === 0
                                                ? 'Nothing was charged.'
                                                : 'Already credited in full.'}
                                        </p>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                    <InputError
                        role="alert"
                        message={fieldError(form.errors, 'amounts')}
                    />
                </section>

                <div className="grid items-start gap-6 lg:grid-cols-2">
                    <div className="panel p-5 md:p-6">
                        <FormField
                            id="reason"
                            label="Reason"
                            description="Prints on the credit note, so the customer reads it. For example: one item was returned."
                            error={reasonError}
                        >
                            <Textarea
                                {...controlProps('reason', reasonError)}
                                maxLength={REASON_MAX}
                                required
                                value={form.data.reason}
                                onChange={(event) =>
                                    form.setData('reason', event.target.value)
                                }
                            />
                        </FormField>
                    </div>
                    <CreditTotals
                        preview={preview}
                        balanceDue={invoice.balanceDue}
                        currency={currency}
                        taxLabel={taxLabel}
                        isUpdating={status === 'updating'}
                        hasFailed={status === 'failed'}
                    />
                </div>

                <div className="space-y-3">
                    <InputError
                        role="alert"
                        message={fieldError(form.errors, 'invoice')}
                    />
                    <p className="text-sm text-muted-foreground">
                        Once issued, a credit note cannot be changed, only
                        voided. The customer gets no email until you send it.
                    </p>
                    <div className="flex flex-wrap gap-3">
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            Issue credit note
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={showInvoice(invoice.id)}>Cancel</Link>
                        </Button>
                    </div>
                </div>
            </form>
        </>
    );
}

function CreditTotals({
    preview,
    balanceDue,
    currency,
    taxLabel,
    isUpdating,
    hasFailed,
}: {
    preview: CreditNotePreview | null;
    balanceDue: string;
    currency: string;
    taxLabel: string;
    isUpdating: boolean;
    hasFailed: boolean;
}) {
    const amount = (value: string) => (
        <Money amount={value} currency={currency} />
    );
    const balance = preview?.balanceAfter ?? balanceDue;
    const isOwedBack = Number(balance) < 0;

    return (
        <div
            aria-busy={isUpdating}
            className={cn(
                'panel p-5 text-sm md:p-6',
                isUpdating && 'opacity-60',
            )}
        >
            {hasFailed ? (
                <p role="alert" className="text-destructive">
                    The totals could not be worked out. Check your connection
                    and change an amount to try again.
                </p>
            ) : (
                <dl className="space-y-2">
                    <TotalRow label={`Without ${taxLabel}`}>
                        {amount(preview?.netTotal ?? '0')}
                    </TotalRow>
                    <TotalRow label={taxLabel}>
                        {amount(preview?.taxTotal ?? '0')}
                    </TotalRow>
                    <TotalRow label="Credit note total" isStrong>
                        {amount(preview?.total ?? '0')}
                    </TotalRow>
                    <TotalRow
                        label={
                            isOwedBack
                                ? 'The customer then gets back'
                                : 'The customer then still owes'
                        }
                    >
                        {amount(balance.replace('-', ''))}
                    </TotalRow>
                </dl>
            )}
        </div>
    );
}
