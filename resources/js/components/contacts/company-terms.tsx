import { useForm } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import { useRef, useState } from 'react';
import { updateTerms } from '@/actions/App/Modules/Contacts/Http/Controllers/CompanyController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { ListCell } from '@/components/data-table/list-cell';
import { Money } from '@/components/money';
import { MoneyField } from '@/components/money-field';
import { Detail, Section } from '@/components/record-details';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { controlProps } from '@/lib/form-errors';
import { dueText } from '@/lib/payment-terms';
import type { CompanyDetails } from '@/types';

/** When a company pays, how much it may owe and whether it is on hold. */
export function CompanyTerms({
    company,
    canChange,
}: {
    company: CompanyDetails;
    canChange: boolean;
}) {
    const [isEditing, setIsEditing] = useState(false);
    const editButton = useRef<HTMLButtonElement>(null);
    const { terms } = company;

    return (
        <Section id="company-terms" title="Payment terms">
            <dl className="grid gap-x-6 gap-y-3 @md:grid-cols-2">
                <Detail label="Invoices are due">
                    {dueText(terms.paymentDueDays ?? terms.defaultDueDays)}
                    {terms.paymentDueDays === null && ' (as for everybody)'}
                </Detail>
                <Detail label="Credit limit">
                    {terms.creditLimit === null ? (
                        'No limit'
                    ) : (
                        <Money amount={terms.creditLimit} />
                    )}
                </Detail>
                <Detail label="On hold">
                    <ListCell type="boolean" value={terms.isOnHold} />
                </Detail>
            </dl>
            {canChange && (
                <Button
                    ref={editButton}
                    variant="outline"
                    size="sm"
                    onClick={() => setIsEditing(true)}
                >
                    <Pencil aria-hidden="true" />
                    Change terms
                </Button>
            )}
            {isEditing && (
                <TermsDialog
                    company={company}
                    onClose={() => setIsEditing(false)}
                    onReturnFocus={() => editButton.current?.focus()}
                />
            )}
        </Section>
    );
}

function TermsDialog({
    company,
    onClose,
    onReturnFocus,
}: {
    company: CompanyDetails;
    onClose: () => void;
    onReturnFocus: () => void;
}) {
    const { terms } = company;
    const form = useForm({
        payment_due_days: terms.paymentDueDays?.toString() ?? '',
        credit_limit: terms.creditLimit ? plainAmount(terms.creditLimit) : '',
        is_on_hold: terms.isOnHold,
        hold_reason: terms.holdReason ?? '',
    });

    return (
        <FormDialog
            title={`Payment terms of ${company.name}`}
            description="They apply to invoices issued from now on. The credit limit and the hold warn your colleagues; they stop nothing."
            submitLabel="Save"
            isProcessing={form.processing}
            onSubmit={() =>
                form.submit(updateTerms(company.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <FormField
                id="payment_due_days"
                label="Days until an invoice is due"
                error={form.errors.payment_due_days}
                description={`0 means on receipt. Leave empty for your usual terms: ${dueText(terms.defaultDueDays).toLowerCase()}.`}
            >
                <Input
                    {...controlProps(
                        'payment_due_days',
                        form.errors.payment_due_days,
                    )}
                    type="number"
                    min={0}
                    step={1}
                    value={form.data.payment_due_days}
                    onChange={(event) =>
                        form.setData('payment_due_days', event.target.value)
                    }
                />
            </FormField>
            <MoneyField
                id="credit_limit"
                label="Credit limit"
                value={form.data.credit_limit}
                error={form.errors.credit_limit}
                description="The most it should owe you at once. Leave empty for no limit."
                onChange={(value) => form.setData('credit_limit', value)}
            />
            <div className="flex items-center gap-3">
                <Switch
                    id="is_on_hold"
                    checked={form.data.is_on_hold}
                    onCheckedChange={(isOnHold) =>
                        form.setData('is_on_hold', isOnHold)
                    }
                />
                <Label htmlFor="is_on_hold">On hold</Label>
            </div>
            {form.data.is_on_hold && (
                <FormField
                    id="hold_reason"
                    label="Why it is on hold"
                    error={form.errors.hold_reason}
                    description="Colleagues see it on the company and its deals. Customers never do."
                >
                    <Input
                        {...controlProps(
                            'hold_reason',
                            form.errors.hold_reason,
                        )}
                        value={form.data.hold_reason}
                        maxLength={255}
                        onChange={(event) =>
                            form.setData('hold_reason', event.target.value)
                        }
                    />
                </FormField>
            )}
        </FormDialog>
    );
}

/** "5000.0000" as somebody would type it: "5000.00". */
function plainAmount(amount: string): string {
    return amount.replace(/(\.\d{2}\d*?)0+$/, '$1');
}
