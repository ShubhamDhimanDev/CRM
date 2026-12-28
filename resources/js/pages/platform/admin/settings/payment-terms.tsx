import { useForm } from '@inertiajs/react';
import { Plus, ShieldCheck, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import {
    edit,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/SettingsSectionController';
import { ConfirmPasswordDialog } from '@/components/admin/confirm-password-dialog';
import { FormField } from '@/components/admin/form-field';
import { SettingsFormFooter } from '@/components/admin/settings-form-footer';
import { SettingsPageHeader } from '@/components/admin/settings-page-header';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { usePasswordConfirmation } from '@/hooks/use-password-confirmation';
import { controlProps, fieldError } from '@/lib/form-errors';
import type {
    BankDetail,
    PaymentTermsSettingsValues,
    SettingsSectionPageProps,
} from '@/types';

type Props = SettingsSectionPageProps<PaymentTermsSettingsValues>;

const BANK_DETAILS_MAX = 8;

export default function PaymentTermsSettings({ section, values }: Props) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const form = useForm({
        due_days: String(values.due_days),
        document_title: values.document_title,
        credit_note_title: values.credit_note_title,
        terms_text: values.terms_text ?? '',
        invoice_footer: values.invoice_footer ?? '',
        bank_details: values.bank_details,
    });

    const errors = form.errors;
    const { withConfirmedPassword, checking, dialog } = usePasswordConfirmation(
        section.confirmsPassword,
    );

    function setBankDetail(index: number, changes: Partial<BankDetail>) {
        form.setData(
            'bank_details',
            form.data.bank_details.map((detail, detailIndex) =>
                detailIndex === index ? { ...detail, ...changes } : detail,
            ),
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        void withConfirmedPassword(() =>
            form.submit(update(params), { preserveScroll: true }),
        );
    }

    return (
        <>
            <SettingsPageHeader section={section} />

            <form onSubmit={submit} className="space-y-8">
                <div className="grid gap-6 sm:grid-cols-2">
                    <FormField
                        id="due_days"
                        label="Payment due after (days)"
                        error={errors.due_days}
                        description="0 means due on receipt."
                    >
                        <Input
                            {...controlProps('due_days', errors.due_days)}
                            type="number"
                            min={0}
                            max={365}
                            step={1}
                            value={form.data.due_days}
                            onChange={(event) =>
                                form.setData('due_days', event.target.value)
                            }
                            required
                        />
                    </FormField>

                    <FormField
                        id="document_title"
                        label="Invoice title"
                        error={errors.document_title}
                        description="For example Invoice or Tax invoice."
                    >
                        <Input
                            {...controlProps(
                                'document_title',
                                errors.document_title,
                            )}
                            value={form.data.document_title}
                            onChange={(event) =>
                                form.setData(
                                    'document_title',
                                    event.target.value,
                                )
                            }
                            maxLength={100}
                            required
                        />
                    </FormField>

                    <FormField
                        id="credit_note_title"
                        label="Credit note title"
                        error={errors.credit_note_title}
                        description="In Australia use Adjustment note when you charge GST."
                    >
                        <Input
                            {...controlProps(
                                'credit_note_title',
                                errors.credit_note_title,
                            )}
                            value={form.data.credit_note_title}
                            onChange={(event) =>
                                form.setData(
                                    'credit_note_title',
                                    event.target.value,
                                )
                            }
                            maxLength={100}
                            required
                        />
                    </FormField>
                </div>

                <FormField
                    id="terms_text"
                    label="Payment terms"
                    error={errors.terms_text}
                    description="Printed on invoices next to the bank details."
                >
                    <Textarea
                        {...controlProps('terms_text', errors.terms_text)}
                        value={form.data.terms_text}
                        onChange={(event) =>
                            form.setData('terms_text', event.target.value)
                        }
                        maxLength={2000}
                        rows={4}
                    />
                </FormField>

                <FormField
                    id="invoice_footer"
                    label="Invoice footer"
                    error={errors.invoice_footer}
                >
                    <Textarea
                        {...controlProps(
                            'invoice_footer',
                            errors.invoice_footer,
                        )}
                        value={form.data.invoice_footer}
                        onChange={(event) =>
                            form.setData('invoice_footer', event.target.value)
                        }
                        maxLength={1000}
                        rows={3}
                    />
                </FormField>

                <section
                    className="space-y-4"
                    aria-labelledby="bank-details"
                    aria-describedby="bank_details-error"
                >
                    <div id="bank-details">
                        <Heading
                            variant="small"
                            title="Bank details"
                            description="Printed on invoices, one line per entry, in this order."
                        />
                    </div>

                    <Alert>
                        <ShieldCheck aria-hidden="true" />
                        <AlertTitle>Changes are checked</AlertTitle>
                        <AlertDescription>
                            Every owner gets an email when the bank details
                            change, and the change is kept in the audit log.
                        </AlertDescription>
                    </Alert>

                    {form.data.bank_details.map((detail, index) => {
                        const rowLabel = `bank detail ${index + 1}`;
                        const labelError = fieldError(
                            errors,
                            `bank_details.${index}.label`,
                        );
                        const valueError = fieldError(
                            errors,
                            `bank_details.${index}.value`,
                        );

                        return (
                            <div
                                key={index}
                                className="grid gap-3 panel p-4 sm:grid-cols-[1fr_2fr_auto] sm:items-start"
                            >
                                <FormField
                                    id={`bank-label-${index}`}
                                    label="Label"
                                    labelContext={rowLabel}
                                    error={labelError}
                                >
                                    <Input
                                        {...controlProps(
                                            `bank-label-${index}`,
                                            labelError,
                                        )}
                                        value={detail.label}
                                        onChange={(event) =>
                                            setBankDetail(index, {
                                                label: event.target.value,
                                            })
                                        }
                                        maxLength={50}
                                        placeholder="Account number"
                                    />
                                </FormField>
                                <FormField
                                    id={`bank-value-${index}`}
                                    label="Value"
                                    labelContext={rowLabel}
                                    error={valueError}
                                >
                                    <Input
                                        {...controlProps(
                                            `bank-value-${index}`,
                                            valueError,
                                        )}
                                        value={detail.value}
                                        onChange={(event) =>
                                            setBankDetail(index, {
                                                value: event.target.value,
                                            })
                                        }
                                        maxLength={100}
                                        autoComplete="off"
                                    />
                                </FormField>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="sm:mt-6"
                                    onClick={() =>
                                        form.setData(
                                            'bank_details',
                                            form.data.bank_details.filter(
                                                (_, detailIndex) =>
                                                    detailIndex !== index,
                                            ),
                                        )
                                    }
                                >
                                    <Trash2 aria-hidden="true" />
                                    <span className="sr-only">
                                        Remove bank detail {index + 1}
                                    </span>
                                </Button>
                            </div>
                        );
                    })}

                    <InputError
                        id="bank_details-error"
                        message={fieldError(errors, 'bank_details')}
                    />

                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={
                            form.data.bank_details.length >= BANK_DETAILS_MAX
                        }
                        onClick={() =>
                            form.setData('bank_details', [
                                ...form.data.bank_details,
                                { label: '', value: '' },
                            ])
                        }
                    >
                        <Plus aria-hidden="true" />
                        Add bank detail
                    </Button>
                </section>

                <SettingsFormFooter processing={form.processing || checking} />
            </form>

            <ConfirmPasswordDialog {...dialog} />
        </>
    );
}
