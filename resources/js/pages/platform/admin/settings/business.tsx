import { useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import {
    edit,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/SettingsSectionController';
import { FormField } from '@/components/admin/form-field';
import { SettingsFormFooter } from '@/components/admin/settings-form-footer';
import { SettingsPageHeader } from '@/components/admin/settings-page-header';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { controlProps, fieldError } from '@/lib/form-errors';
import type {
    BusinessIdentifier,
    BusinessSettingsValues,
    SettingsSectionPageProps,
} from '@/types';

const ADDRESS_LINES = 3;
const IDENTIFIERS_MAX = 10;

type Props = SettingsSectionPageProps<BusinessSettingsValues>;

export default function BusinessSettings({ section, values }: Props) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const form = useForm({
        legal_name: values.legal_name ?? '',
        trading_name: values.trading_name ?? '',
        address: {
            lines: Array.from(
                { length: ADDRESS_LINES },
                (_, index) => values.address.lines[index] ?? '',
            ),
            locality: values.address.locality ?? '',
            region: values.address.region ?? '',
            postcode: values.address.postcode ?? '',
            country: values.address.country ?? '',
        },
        phone: values.phone ?? '',
        email: values.email ?? '',
        website: values.website ?? '',
        identifiers: values.identifiers,
    });

    const errors = form.errors;

    function setAddress(
        field: keyof Omit<BusinessSettingsValues['address'], 'lines'>,
        value: string,
    ) {
        form.setData('address', { ...form.data.address, [field]: value });
    }

    function setAddressLine(index: number, value: string) {
        form.setData('address', {
            ...form.data.address,
            lines: form.data.address.lines.map((line, lineIndex) =>
                lineIndex === index ? value : line,
            ),
        });
    }

    function setIdentifier(
        index: number,
        changes: Partial<BusinessIdentifier>,
    ) {
        form.setData(
            'identifiers',
            form.data.identifiers.map((identifier, identifierIndex) =>
                identifierIndex === index
                    ? { ...identifier, ...changes }
                    : identifier,
            ),
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            address: {
                ...data.address,
                lines: data.address.lines.filter((line) => line.trim() !== ''),
                country: data.address.country.toUpperCase(),
            },
        }));
        form.submit(update(params), { preserveScroll: true });
    }

    const textField = (
        id: 'legal_name' | 'trading_name' | 'phone' | 'email' | 'website',
        label: string,
        props: { type?: string; autoComplete?: string; maxLength: number },
    ) => (
        <FormField id={id} label={label} error={errors[id]}>
            <Input
                {...controlProps(id, errors[id])}
                value={form.data[id]}
                onChange={(event) => form.setData(id, event.target.value)}
                {...props}
            />
        </FormField>
    );

    return (
        <>
            <SettingsPageHeader section={section} />

            <form onSubmit={submit} className="space-y-8">
                <div className="grid gap-6 sm:grid-cols-2">
                    {textField('legal_name', 'Legal name', {
                        maxLength: 255,
                        autoComplete: 'organization',
                    })}
                    {textField('trading_name', 'Trading name', {
                        maxLength: 255,
                    })}
                </div>

                <fieldset
                    className="space-y-4"
                    aria-describedby="address-lines-error"
                >
                    <legend className="mb-2 text-base font-medium">
                        Address
                    </legend>
                    {form.data.address.lines.map((line, index) => (
                        <FormField
                            key={index}
                            id={`address-line-${index}`}
                            label={`Address line ${index + 1}`}
                            error={fieldError(errors, `address.lines.${index}`)}
                        >
                            <Input
                                {...controlProps(
                                    `address-line-${index}`,
                                    fieldError(
                                        errors,
                                        `address.lines.${index}`,
                                    ),
                                )}
                                value={line}
                                onChange={(event) =>
                                    setAddressLine(index, event.target.value)
                                }
                                maxLength={255}
                                autoComplete={`address-line${index + 1}`}
                            />
                        </FormField>
                    ))}
                    <InputError
                        id="address-lines-error"
                        message={fieldError(errors, 'address.lines')}
                    />
                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField
                            id="address-locality"
                            label="City or town"
                            error={fieldError(errors, 'address.locality')}
                        >
                            <Input
                                {...controlProps(
                                    'address-locality',
                                    fieldError(errors, 'address.locality'),
                                )}
                                value={form.data.address.locality}
                                onChange={(event) =>
                                    setAddress('locality', event.target.value)
                                }
                                maxLength={100}
                                autoComplete="address-level2"
                            />
                        </FormField>
                        <FormField
                            id="address-region"
                            label="State, county or region"
                            error={fieldError(errors, 'address.region')}
                        >
                            <Input
                                {...controlProps(
                                    'address-region',
                                    fieldError(errors, 'address.region'),
                                )}
                                value={form.data.address.region}
                                onChange={(event) =>
                                    setAddress('region', event.target.value)
                                }
                                maxLength={100}
                                autoComplete="address-level1"
                            />
                        </FormField>
                        <FormField
                            id="address-postcode"
                            label="Postcode"
                            error={fieldError(errors, 'address.postcode')}
                        >
                            <Input
                                {...controlProps(
                                    'address-postcode',
                                    fieldError(errors, 'address.postcode'),
                                )}
                                value={form.data.address.postcode}
                                onChange={(event) =>
                                    setAddress('postcode', event.target.value)
                                }
                                maxLength={20}
                                autoComplete="postal-code"
                            />
                        </FormField>
                        <FormField
                            id="address-country"
                            label="Country code"
                            error={fieldError(errors, 'address.country')}
                            description="Two letters (ISO 3166), for example GB or AU."
                        >
                            <Input
                                {...controlProps(
                                    'address-country',
                                    fieldError(errors, 'address.country'),
                                )}
                                value={form.data.address.country}
                                onChange={(event) =>
                                    setAddress(
                                        'country',
                                        event.target.value.toUpperCase(),
                                    )
                                }
                                maxLength={2}
                                autoComplete="country"
                                className="uppercase"
                            />
                        </FormField>
                    </div>
                </fieldset>

                <div className="grid gap-6 sm:grid-cols-2">
                    {textField('phone', 'Phone', {
                        type: 'tel',
                        maxLength: 50,
                        autoComplete: 'tel',
                    })}
                    {textField('email', 'Email', {
                        type: 'email',
                        maxLength: 254,
                        autoComplete: 'email',
                    })}
                    {textField('website', 'Website', {
                        type: 'url',
                        maxLength: 255,
                        autoComplete: 'url',
                    })}
                </div>

                <section
                    className="space-y-4"
                    aria-labelledby="identifiers"
                    aria-describedby="identifiers-error"
                >
                    <div id="identifiers">
                        <Heading
                            variant="small"
                            title="Business identifiers"
                            description="Registration or tax numbers, with the label to print next to each one."
                        />
                    </div>

                    {form.data.identifiers.map((identifier, index) => {
                        const rowLabel = `identifier ${index + 1}`;
                        const labelError = fieldError(
                            errors,
                            `identifiers.${index}.label`,
                        );
                        const valueError = fieldError(
                            errors,
                            `identifiers.${index}.value`,
                        );

                        return (
                            <div
                                key={index}
                                className="grid gap-3 rounded-lg border p-4 sm:grid-cols-[1fr_1fr_auto] sm:items-start"
                            >
                                <FormField
                                    id={`identifier-label-${index}`}
                                    label="Label"
                                    labelContext={rowLabel}
                                    error={labelError}
                                >
                                    <Input
                                        {...controlProps(
                                            `identifier-label-${index}`,
                                            labelError,
                                        )}
                                        value={identifier.label}
                                        onChange={(event) =>
                                            setIdentifier(index, {
                                                label: event.target.value,
                                            })
                                        }
                                        maxLength={50}
                                    />
                                </FormField>
                                <FormField
                                    id={`identifier-value-${index}`}
                                    label="Value"
                                    labelContext={rowLabel}
                                    error={valueError}
                                >
                                    <Input
                                        {...controlProps(
                                            `identifier-value-${index}`,
                                            valueError,
                                        )}
                                        value={identifier.value}
                                        onChange={(event) =>
                                            setIdentifier(index, {
                                                value: event.target.value,
                                            })
                                        }
                                        maxLength={100}
                                    />
                                </FormField>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="sm:mt-6"
                                    onClick={() =>
                                        form.setData(
                                            'identifiers',
                                            form.data.identifiers.filter(
                                                (_, itemIndex) =>
                                                    itemIndex !== index,
                                            ),
                                        )
                                    }
                                >
                                    <Trash2 aria-hidden="true" />
                                    <span className="sr-only">
                                        Remove identifier {index + 1}
                                    </span>
                                </Button>
                                <div className="flex items-center gap-2 sm:col-span-3">
                                    <Checkbox
                                        id={`identifier-documents-${index}`}
                                        checked={identifier.show_on_documents}
                                        onCheckedChange={(checked) =>
                                            setIdentifier(index, {
                                                show_on_documents:
                                                    checked === true,
                                            })
                                        }
                                    />
                                    <Label
                                        htmlFor={`identifier-documents-${index}`}
                                    >
                                        Print on quotes and invoices
                                        <span className="sr-only">
                                            {' '}
                                            ({rowLabel})
                                        </span>
                                    </Label>
                                </div>
                            </div>
                        );
                    })}

                    <InputError
                        id="identifiers-error"
                        message={fieldError(errors, 'identifiers')}
                    />

                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={
                            form.data.identifiers.length >= IDENTIFIERS_MAX
                        }
                        onClick={() =>
                            form.setData('identifiers', [
                                ...form.data.identifiers,
                                {
                                    label: '',
                                    value: '',
                                    show_on_documents: true,
                                },
                            ])
                        }
                    >
                        <Plus aria-hidden="true" />
                        Add identifier
                    </Button>
                </section>

                <SettingsFormFooter processing={form.processing} />
            </form>
        </>
    );
}
