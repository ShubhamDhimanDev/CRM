import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import {
    edit,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/SettingsSectionController';
import { FormField } from '@/components/admin/form-field';
import { SelectField } from '@/components/admin/select-field';
import { SettingsFormFooter } from '@/components/admin/settings-form-footer';
import { SettingsPageHeader } from '@/components/admin/settings-page-header';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { controlProps } from '@/lib/form-errors';
import type {
    ListOption,
    ServiceRemindersValues,
    SettingsSectionPageProps,
} from '@/types';

type Props = SettingsSectionPageProps<ServiceRemindersValues> & {
    /** The text fields of deals. */
    fields: ListOption[];
};

const numbers = [
    {
        key: 'months',
        label: 'Months until the next service',
        description:
            'Counted from the day of the job. It changes what is planned from now on.',
        min: 1,
    },
    {
        key: 'email_days_before',
        label: 'Days before it is due that the customer gets an email',
        description: 'Nobody gets one while a job is booked.',
        min: 0,
    },
    {
        key: 'call_days_after',
        label: 'Days after it was due that a colleague is asked to call',
        description:
            'The owner of the contact gets a task when still no job is booked.',
        min: 0,
    },
] as const;

/** When customers are reminded of their next service (DES-0028). */
export default function ServiceRemindersSettings({
    section,
    values,
    fields,
}: Props) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const form = useForm({
        enabled: values.enabled,
        months: String(values.months),
        vehicle_field: values.vehicle_field,
        email_days_before: String(values.email_days_before),
        call_days_after: String(values.call_days_after),
        send_at: values.send_at,
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit(update(params), { preserveScroll: true });
    }

    return (
        <>
            <SettingsPageHeader section={section} />

            <form onSubmit={submit} className="space-y-6">
                <div className="grid gap-2">
                    <div className="flex items-center gap-3">
                        <Switch
                            {...controlProps('enabled', form.errors.enabled)}
                            checked={form.data.enabled}
                            onCheckedChange={(checked) =>
                                form.setData('enabled', checked)
                            }
                        />
                        <Label htmlFor="enabled">
                            Plan the next service when a job is done
                        </Label>
                    </div>
                    <p
                        id="enabled-description"
                        className="text-sm text-muted-foreground"
                    >
                        Reminders that are planned already stay. Switch the
                        emails and the tasks themselves on or off under
                        Automation rules.
                    </p>
                    <InputError
                        id="enabled-error"
                        message={form.errors.enabled}
                    />
                </div>

                {numbers.map(({ key, label, description, min }) => (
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
                            max={60}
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
                    id="send_at"
                    label="Time"
                    error={form.errors.send_at}
                    description="When emails and tasks go out, in the timezone of the business."
                >
                    <Input
                        {...controlProps('send_at', form.errors.send_at)}
                        type="time"
                        value={form.data.send_at}
                        onChange={(event) =>
                            form.setData('send_at', event.target.value)
                        }
                        className="max-w-32"
                        required
                    />
                </FormField>

                <SelectField
                    id="vehicle_field"
                    label="What tells the vehicles of a private customer apart"
                    description="A field of the deal, such as the registration. Without it a customer has one reminder at a time. Companies use the vehicles on their own page."
                    options={fields}
                    value={form.data.vehicle_field}
                    onChange={(field) => form.setData('vehicle_field', field)}
                    emptyLabel="No field"
                    error={form.errors.vehicle_field}
                />

                <SettingsFormFooter processing={form.processing} />
            </form>
        </>
    );
}
