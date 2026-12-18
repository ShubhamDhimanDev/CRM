import { useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import {
    edit,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/SettingsSectionController';
import { FormField } from '@/components/admin/form-field';
import { LockedFieldNotice } from '@/components/admin/locked-field-notice';
import { SettingsFormFooter } from '@/components/admin/settings-form-footer';
import { SettingsPageHeader } from '@/components/admin/settings-page-header';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { controlProps, describedBy, fieldError } from '@/lib/form-errors';
import type {
    SettingsSectionPageProps,
    TaxRate,
    TaxSettingsValues,
} from '@/types';

type Props = SettingsSectionPageProps<TaxSettingsValues> & {
    /** Whether any module has stored an amount (the price basis is then locked). */
    moneyValuesStored: boolean;
    roundingOptions: string[];
};

const RATES_MAX = 30;

const ROUNDING_LABELS: Record<string, string> = {
    per_line: 'Round each line',
    per_document: 'Round the document total',
};

export default function TaxSettings({
    section,
    values,
    moneyValuesStored,
    roundingOptions,
}: Props) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    /** Saved rates keep their key and percentage for ever (archive instead). */
    const savedKeys = new Set(values.rates.map((rate) => rate.key));

    const form = useForm({
        prices_include_tax: values.prices_include_tax,
        rounding: values.rounding,
        tax_label: values.tax_label,
        rates: values.rates,
        default_rate_key: values.default_rate_key,
    });

    const errors = form.errors;
    const taxLabel = form.data.tax_label.trim() || 'tax';
    const activeRates = form.data.rates.filter(
        (rate) => !rate.archived && rate.key !== '',
    );

    function setRate(index: number, changes: Partial<TaxRate>) {
        form.setData(
            'rates',
            form.data.rates.map((rate, rateIndex) =>
                rateIndex === index ? { ...rate, ...changes } : rate,
            ),
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        form.transform((data) => {
            const { prices_include_tax, ...rest } = data;

            return moneyValuesStored ? rest : { ...rest, prices_include_tax };
        });
        form.submit(update(params), { preserveScroll: true });
    }

    return (
        <>
            <SettingsPageHeader section={section} />

            <form onSubmit={submit} className="space-y-8">
                <FormField
                    id="tax_label"
                    label="Tax name"
                    error={errors.tax_label}
                    description="The name of the tax on screens and documents, for example VAT, GST or Sales tax."
                    className="sm:max-w-xs"
                >
                    <Input
                        {...controlProps('tax_label', errors.tax_label)}
                        value={form.data.tax_label}
                        onChange={(event) =>
                            form.setData('tax_label', event.target.value)
                        }
                        maxLength={30}
                        required
                    />
                </FormField>

                <div className="grid gap-2">
                    <div className="flex items-center gap-3">
                        <Switch
                            id="prices_include_tax"
                            checked={form.data.prices_include_tax}
                            onCheckedChange={(checked) =>
                                form.setData('prices_include_tax', checked)
                            }
                            disabled={moneyValuesStored}
                            aria-describedby={describedBy('prices_include_tax')}
                            aria-invalid={
                                errors.prices_include_tax ? true : undefined
                            }
                        />
                        <Label htmlFor="prices_include_tax">
                            Prices include {taxLabel}
                        </Label>
                    </div>
                    <div id="prices_include_tax-description">
                        {moneyValuesStored ? (
                            <LockedFieldNotice />
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                Whether entered prices and deal values already
                                contain {taxLabel}. It cannot be changed once
                                amounts are recorded.
                            </p>
                        )}
                    </div>
                    <InputError
                        id="prices_include_tax-error"
                        message={errors.prices_include_tax}
                    />
                </div>

                <FormField
                    id="rounding"
                    label="Rounding"
                    error={errors.rounding}
                    className="sm:max-w-xs"
                >
                    <Select
                        value={form.data.rounding}
                        onValueChange={(value) =>
                            form.setData('rounding', value)
                        }
                    >
                        <SelectTrigger
                            {...controlProps('rounding', errors.rounding)}
                            className="w-full"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {roundingOptions.map((option) => (
                                <SelectItem key={option} value={option}>
                                    {ROUNDING_LABELS[option] ?? option}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </FormField>

                <section
                    className="space-y-4"
                    aria-labelledby="tax-rates"
                    aria-describedby="rates-error"
                >
                    <div id="tax-rates">
                        <Heading
                            variant="small"
                            title="Tax rates"
                            description="A saved rate's key and percentage never change: archive it and add a new rate instead."
                        />
                    </div>

                    {form.data.rates.map((rate, index) => {
                        const isSaved = savedKeys.has(rate.key);
                        const rowLabel = `rate ${index + 1}`;
                        const keyError = fieldError(
                            errors,
                            `rates.${index}.key`,
                        );
                        const nameError = fieldError(
                            errors,
                            `rates.${index}.name`,
                        );
                        const percentError = fieldError(
                            errors,
                            `rates.${index}.percent`,
                        );

                        return (
                            <div
                                key={index}
                                className="grid gap-3 rounded-lg border p-4 sm:grid-cols-[1fr_2fr_1fr_auto] sm:items-start"
                            >
                                <FormField
                                    id={`rate-key-${index}`}
                                    label="Key"
                                    labelContext={rowLabel}
                                    error={keyError}
                                >
                                    <Input
                                        {...controlProps(
                                            `rate-key-${index}`,
                                            keyError,
                                        )}
                                        value={rate.key}
                                        onChange={(event) =>
                                            setRate(index, {
                                                key: event.target.value
                                                    .toLowerCase()
                                                    .replace(
                                                        /[^a-z0-9_]/g,
                                                        '_',
                                                    ),
                                            })
                                        }
                                        readOnly={isSaved}
                                        maxLength={64}
                                        placeholder="standard"
                                        className="font-mono"
                                    />
                                </FormField>
                                <FormField
                                    id={`rate-name-${index}`}
                                    label="Name"
                                    labelContext={rowLabel}
                                    error={nameError}
                                >
                                    <Input
                                        {...controlProps(
                                            `rate-name-${index}`,
                                            nameError,
                                        )}
                                        value={rate.name}
                                        onChange={(event) =>
                                            setRate(index, {
                                                name: event.target.value,
                                            })
                                        }
                                        maxLength={100}
                                    />
                                </FormField>
                                <FormField
                                    id={`rate-percent-${index}`}
                                    label="Percentage"
                                    labelContext={rowLabel}
                                    error={percentError}
                                >
                                    <Input
                                        {...controlProps(
                                            `rate-percent-${index}`,
                                            percentError,
                                        )}
                                        value={rate.percent}
                                        onChange={(event) =>
                                            setRate(index, {
                                                percent: event.target.value,
                                            })
                                        }
                                        readOnly={isSaved}
                                        inputMode="decimal"
                                        placeholder="20"
                                    />
                                </FormField>
                                {isSaved ? (
                                    <div className="flex items-center gap-2 sm:mt-8">
                                        <Checkbox
                                            id={`rate-archived-${index}`}
                                            checked={rate.archived}
                                            onCheckedChange={(checked) =>
                                                setRate(index, {
                                                    archived: checked === true,
                                                })
                                            }
                                        />
                                        <Label
                                            htmlFor={`rate-archived-${index}`}
                                        >
                                            Archived
                                            <span className="sr-only">
                                                {' '}
                                                ({rowLabel})
                                            </span>
                                        </Label>
                                    </div>
                                ) : (
                                    <div className="flex items-center gap-2 sm:mt-6">
                                        <Badge variant="secondary">New</Badge>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            onClick={() =>
                                                form.setData(
                                                    'rates',
                                                    form.data.rates.filter(
                                                        (_, rateIndex) =>
                                                            rateIndex !== index,
                                                    ),
                                                )
                                            }
                                        >
                                            <Trash2 aria-hidden="true" />
                                            <span className="sr-only">
                                                Remove new rate {index + 1}
                                            </span>
                                        </Button>
                                    </div>
                                )}
                            </div>
                        );
                    })}

                    <InputError
                        id="rates-error"
                        message={fieldError(errors, 'rates')}
                    />

                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={form.data.rates.length >= RATES_MAX}
                        onClick={() =>
                            form.setData('rates', [
                                ...form.data.rates,
                                {
                                    key: '',
                                    name: '',
                                    percent: '',
                                    archived: false,
                                },
                            ])
                        }
                    >
                        <Plus aria-hidden="true" />
                        Add rate
                    </Button>
                </section>

                <FormField
                    id="default_rate_key"
                    label="Default rate"
                    error={errors.default_rate_key}
                    description="Used for new lines and for catalogue items without their own rate."
                    className="sm:max-w-xs"
                >
                    <Select
                        value={form.data.default_rate_key}
                        onValueChange={(value) =>
                            form.setData('default_rate_key', value)
                        }
                    >
                        <SelectTrigger
                            {...controlProps(
                                'default_rate_key',
                                errors.default_rate_key,
                            )}
                            className="w-full"
                        >
                            <SelectValue placeholder="Choose a rate" />
                        </SelectTrigger>
                        <SelectContent>
                            {activeRates.map((rate) => (
                                <SelectItem key={rate.key} value={rate.key}>
                                    {rate.name || rate.key} ({rate.percent}%)
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </FormField>

                <SettingsFormFooter processing={form.processing} />
            </form>
        </>
    );
}
