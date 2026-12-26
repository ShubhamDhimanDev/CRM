import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import {
    edit,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/SettingsSectionController';
import { SettingsFormFooter } from '@/components/admin/settings-form-footer';
import { SettingsPageHeader } from '@/components/admin/settings-page-header';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { errorWithin, fieldError } from '@/lib/form-errors';
import type { BusinessHoursValues, SettingsSectionPageProps } from '@/types';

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

/** When jobs can be booked (DES-0010, TASK-0130). */
export default function BusinessHoursSettings({
    section,
    values,
}: SettingsSectionPageProps<BusinessHoursValues>) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const form = useForm({ days: values.days });

    function change(
        index: number,
        changes: Partial<BusinessHoursValues['days'][number]>,
    ) {
        form.setData(
            'days',
            form.data.days.map((day, position) =>
                position === index ? { ...day, ...changes } : day,
            ),
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit(update(params), { preserveScroll: true });
    }

    return (
        <>
            <SettingsPageHeader section={section} />

            <form onSubmit={submit} className="space-y-6">
                <p className="text-sm text-muted-foreground">
                    In the timezone of the business. Jobs that are booked
                    already keep their time.
                </p>
                <ul className="divide-y rounded-lg border">
                    {form.data.days.map((day, index) => {
                        const name = WEEKDAYS[day.weekday - 1];
                        const id = `day-${day.weekday}`;
                        const error = errorWithin(form.errors, `days.${index}`);

                        return (
                            <li key={day.weekday} className="space-y-2 p-3">
                                <div className="flex flex-wrap items-center gap-3">
                                    <div className="flex w-36 items-center gap-3">
                                        <Switch
                                            id={id}
                                            checked={day.is_open}
                                            onCheckedChange={(isOpen) =>
                                                change(index, {
                                                    is_open: isOpen,
                                                })
                                            }
                                        />
                                        <Label htmlFor={id}>{name}</Label>
                                    </div>
                                    {day.is_open ? (
                                        <div className="flex items-center gap-2">
                                            {(['open', 'close'] as const).map(
                                                (key) => (
                                                    <Input
                                                        key={key}
                                                        type="time"
                                                        aria-label={`${name}, ${key === 'open' ? 'from' : 'until'}`}
                                                        aria-describedby={`${id}-error`}
                                                        aria-invalid={
                                                            fieldError(
                                                                form.errors,
                                                                `days.${index}.${key}`,
                                                            )
                                                                ? true
                                                                : undefined
                                                        }
                                                        value={day[key]}
                                                        onChange={(event) =>
                                                            change(index, {
                                                                [key]: event
                                                                    .target
                                                                    .value,
                                                            })
                                                        }
                                                        className="w-32"
                                                        required
                                                    />
                                                ),
                                            )}
                                        </div>
                                    ) : (
                                        <span className="text-sm text-muted-foreground">
                                            Closed
                                        </span>
                                    )}
                                </div>
                                <InputError
                                    id={`${id}-error`}
                                    message={error}
                                />
                            </li>
                        );
                    })}
                </ul>

                <SettingsFormFooter processing={form.processing} />
            </form>
        </>
    );
}
