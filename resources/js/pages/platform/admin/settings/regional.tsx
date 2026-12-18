import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import {
    edit,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/SettingsSectionController';
import { FormField } from '@/components/admin/form-field';
import { LockedFieldNotice } from '@/components/admin/locked-field-notice';
import { SettingsFormFooter } from '@/components/admin/settings-form-footer';
import { SettingsPageHeader } from '@/components/admin/settings-page-header';
import InputError from '@/components/input-error';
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
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { controlProps, errorWithin, fieldError } from '@/lib/form-errors';
import type {
    RegionalOptions,
    RegionalSettingsValues,
    SettingsSectionPageProps,
} from '@/types';

type Props = SettingsSectionPageProps<RegionalSettingsValues> & {
    options: RegionalOptions;
    /** Whether any module has stored an amount (the currency is then locked). */
    moneyValuesStored: boolean;
};

/** ISO weekdays, 1 = Monday ... 7 = Sunday. */
const WEEKDAYS = [
    'Monday',
    'Tuesday',
    'Wednesday',
    'Thursday',
    'Friday',
    'Saturday',
    'Sunday',
];

const TIME_FORMAT_LABELS: Record<string, string> = {
    '12h': '12-hour (2:30 PM)',
    '24h': '24-hour (14:30)',
};

export default function RegionalSettings({
    section,
    values,
    options,
    moneyValuesStored,
}: Props) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const currencyLocked = moneyValuesStored && values.currency !== null;

    const form = useForm({
        locale: values.locale,
        timezone: values.timezone,
        currency: values.currency ?? '',
        date_format: values.date_format,
        time_format: values.time_format,
        week_starts_on: values.week_starts_on,
        business_days: values.business_days,
    });

    const errors = form.errors;

    function toggleBusinessDay(day: number, checked: boolean) {
        const days = checked
            ? [...form.data.business_days, day]
            : form.data.business_days.filter((value) => value !== day);

        form.setData(
            'business_days',
            [...new Set(days)].sort((a, b) => a - b),
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        form.transform((data) => {
            const { currency, ...rest } = data;

            return currencyLocked
                ? rest
                : { ...rest, currency: currency.toUpperCase() };
        });
        form.submit(update(params), { preserveScroll: true });
    }

    return (
        <>
            <SettingsPageHeader section={section} />

            <form onSubmit={submit} className="space-y-6">
                <div className="grid gap-6 sm:grid-cols-2">
                    <FormField
                        id="locale"
                        label="Language and region"
                        error={errors.locale}
                        description="A locale code such as en-GB or fr-CA. Numbers and amounts follow it."
                    >
                        <Input
                            {...controlProps('locale', errors.locale)}
                            list="locale-options"
                            value={form.data.locale}
                            onChange={(event) =>
                                form.setData('locale', event.target.value)
                            }
                            maxLength={35}
                            autoComplete="off"
                            required
                        />
                        <datalist id="locale-options">
                            {options.locales.map((locale) => (
                                <option key={locale} value={locale} />
                            ))}
                        </datalist>
                    </FormField>

                    <FormField
                        id="timezone"
                        label="Time zone"
                        error={errors.timezone}
                        description="For example Europe/London."
                    >
                        <Input
                            {...controlProps('timezone', errors.timezone)}
                            list="timezone-options"
                            value={form.data.timezone}
                            onChange={(event) =>
                                form.setData('timezone', event.target.value)
                            }
                            autoComplete="off"
                            required
                        />
                        <datalist id="timezone-options">
                            {options.timezones.map((timezone) => (
                                <option key={timezone} value={timezone} />
                            ))}
                        </datalist>
                    </FormField>
                </div>

                <FormField
                    id="currency"
                    label="Currency"
                    error={errors.currency}
                    description={
                        currencyLocked ? (
                            <LockedFieldNotice />
                        ) : (
                            'A three-letter code (ISO 4217), for example GBP. It cannot be changed once amounts are recorded.'
                        )
                    }
                    className="sm:max-w-xs"
                >
                    <Input
                        {...controlProps('currency', errors.currency)}
                        list="currency-options"
                        value={form.data.currency}
                        onChange={(event) =>
                            form.setData(
                                'currency',
                                event.target.value.toUpperCase(),
                            )
                        }
                        maxLength={3}
                        autoComplete="off"
                        className="uppercase"
                        readOnly={currencyLocked}
                        aria-readonly={currencyLocked || undefined}
                    />
                    <datalist id="currency-options">
                        {options.currencies.map((currency) => (
                            <option key={currency} value={currency} />
                        ))}
                    </datalist>
                </FormField>

                <div className="grid gap-6 sm:grid-cols-3">
                    <FormField
                        id="date_format"
                        label="Date format"
                        error={errors.date_format}
                    >
                        <Select
                            value={form.data.date_format}
                            onValueChange={(value) =>
                                form.setData('date_format', value)
                            }
                        >
                            <SelectTrigger
                                {...controlProps(
                                    'date_format',
                                    errors.date_format,
                                )}
                                className="w-full"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {options.dateFormats.map((format) => (
                                    <SelectItem key={format} value={format}>
                                        {format}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>

                    <FormField
                        id="time_format"
                        label="Time format"
                        error={errors.time_format}
                    >
                        <Select
                            value={form.data.time_format}
                            onValueChange={(value) =>
                                form.setData('time_format', value)
                            }
                        >
                            <SelectTrigger
                                {...controlProps(
                                    'time_format',
                                    errors.time_format,
                                )}
                                className="w-full"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {options.timeFormats.map((format) => (
                                    <SelectItem key={format} value={format}>
                                        {TIME_FORMAT_LABELS[format] ?? format}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>

                    <FormField
                        id="week_starts_on"
                        label="Week starts on"
                        error={errors.week_starts_on}
                    >
                        <Select
                            value={String(form.data.week_starts_on)}
                            onValueChange={(value) =>
                                form.setData('week_starts_on', Number(value))
                            }
                        >
                            <SelectTrigger
                                {...controlProps(
                                    'week_starts_on',
                                    errors.week_starts_on,
                                )}
                                className="w-full"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {/* Stored as 0 = Sunday ... 6 = Saturday */}
                                {WEEKDAYS.map((name, index) => (
                                    <SelectItem
                                        key={name}
                                        value={String((index + 1) % 7)}
                                    >
                                        {name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>
                </div>

                <fieldset
                    className="space-y-3"
                    aria-describedby="business_days-error"
                >
                    <legend className="text-sm font-medium">
                        Business days
                    </legend>
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        {WEEKDAYS.map((name, index) => {
                            const day = index + 1;

                            return (
                                <div
                                    key={day}
                                    className="flex items-center gap-2"
                                >
                                    <Checkbox
                                        id={`business-day-${day}`}
                                        checked={form.data.business_days.includes(
                                            day,
                                        )}
                                        onCheckedChange={(checked) =>
                                            toggleBusinessDay(
                                                day,
                                                checked === true,
                                            )
                                        }
                                    />
                                    <Label htmlFor={`business-day-${day}`}>
                                        {name}
                                    </Label>
                                </div>
                            );
                        })}
                    </div>
                    <InputError
                        id="business_days-error"
                        message={
                            fieldError(errors, 'business_days') ??
                            errorWithin(errors, 'business_days')
                        }
                    />
                </fieldset>

                <SettingsFormFooter processing={form.processing} />
            </form>
        </>
    );
}
