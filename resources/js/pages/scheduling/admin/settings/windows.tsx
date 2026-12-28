import { useForm } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import {
    edit,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/SettingsSectionController';
import { FormField } from '@/components/admin/form-field';
import { SettingsFormFooter } from '@/components/admin/settings-form-footer';
import { SettingsPageHeader } from '@/components/admin/settings-page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { controlProps, errorWithin } from '@/lib/form-errors';
import { formatDay } from '@/lib/list-filters';
import type { BookingWindowsValues, SettingsSectionPageProps } from '@/types';

const numbers = [
    {
        key: 'length_minutes',
        label: 'Length of a window, in minutes',
        description:
            'Customers are told this window, not an exact time. Changing it does not change jobs that are booked already.',
        min: 15,
        max: 720,
    },
    {
        key: 'capacity_per_technician',
        label: 'Jobs per technician in one window',
        description: null,
        min: 1,
        max: 20,
    },
    {
        key: 'max_windows_per_booking',
        label: 'Windows one job can take',
        description: 'For longer jobs, as several windows in a row.',
        min: 1,
        max: 24,
    },
    {
        key: 'lead_time_minutes',
        label: 'Notice before a job, in minutes',
        description: 'A window that starts sooner cannot be booked any more.',
        min: 0,
        max: 43200,
    },
] as const;

/** The booking windows and closed days (DES-0010 B2, B4, TASK-0130). */
export default function BookingWindowsSettings({
    section,
    values,
}: SettingsSectionPageProps<BookingWindowsValues>) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const [newDay, setNewDay] = useState('');
    const form = useForm({
        length_minutes: String(values.length_minutes),
        capacity_per_technician: String(values.capacity_per_technician),
        max_windows_per_booking: String(values.max_windows_per_booking),
        lead_time_minutes: String(values.lead_time_minutes),
        closed_dates: values.closed_dates,
    });
    const closedDates = form.data.closed_dates;
    const datesError = errorWithin(form.errors, 'closed_dates');

    function addDay() {
        if (newDay !== '' && !closedDates.includes(newDay)) {
            form.setData('closed_dates', [...closedDates, newDay].sort());
        }

        setNewDay('');
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit(update(params), { preserveScroll: true });
    }

    return (
        <>
            <SettingsPageHeader section={section} />

            <form onSubmit={submit} className="space-y-6">
                {numbers.map(({ key, label, description, min, max }) => (
                    <FormField
                        key={key}
                        id={key}
                        label={label}
                        description={description}
                        error={form.errors[key]}
                    >
                        <Input
                            {...controlProps(key, form.errors[key])}
                            type="number"
                            inputMode="numeric"
                            min={min}
                            max={max}
                            value={form.data[key]}
                            onChange={(event) =>
                                form.setData(key, event.target.value)
                            }
                            className="max-w-32"
                            required
                        />
                    </FormField>
                ))}

                <FormField
                    id="closed_date"
                    label="Closed days"
                    description="Public holidays and other days without jobs. Jobs that are booked already on them stay."
                    error={datesError}
                >
                    <div className="flex flex-wrap items-center gap-2">
                        <Input
                            {...controlProps('closed_date', datesError)}
                            type="date"
                            value={newDay}
                            onChange={(event) => setNewDay(event.target.value)}
                            onKeyDown={(event) => {
                                // Adds the day instead of saving the form.
                                if (event.key === 'Enter') {
                                    event.preventDefault();
                                    addDay();
                                }
                            }}
                            className="w-44"
                        />
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={newDay === ''}
                            onClick={addDay}
                        >
                            Add day
                        </Button>
                    </div>
                    {closedDates.length > 0 && (
                        <ul
                            className="flex flex-wrap gap-2"
                            aria-label="Closed days"
                        >
                            {closedDates.map((day) => (
                                <li
                                    key={day}
                                    className="flex items-center gap-1 rounded-full border border-input py-0.5 pr-0.5 pl-3.5 text-sm"
                                >
                                    {formatDay(day)}
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="size-6"
                                        aria-label={`Remove ${formatDay(day)}`}
                                        onClick={() => {
                                            form.setData(
                                                'closed_dates',
                                                closedDates.filter(
                                                    (closed) => closed !== day,
                                                ),
                                            );
                                            document
                                                .getElementById('closed_date')
                                                ?.focus();
                                        }}
                                    >
                                        <X aria-hidden="true" />
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </FormField>

                <SettingsFormFooter processing={form.processing} />
            </form>
        </>
    );
}
