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
import { OptionChecklist } from '@/components/option-checklist';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { controlProps, describedBy, errorWithin } from '@/lib/form-errors';
import type {
    ReportSummarySettingsValues,
    SettingsSectionPageProps,
} from '@/types';

type Props = SettingsSectionPageProps<ReportSummarySettingsValues> & {
    /** The people who may open the reports. */
    users: { id: number; name: string; email: string; isOwner: boolean }[];
};

const frequencies = [
    { value: 'weekly', label: 'Every week' },
    { value: 'monthly', label: 'Every month' },
];

const weekdays = [
    'Monday',
    'Tuesday',
    'Wednesday',
    'Thursday',
    'Friday',
    'Saturday',
    'Sunday',
].map((label, index) => ({ value: String(index + 1), label }));

/** The email with the figures of the last week or month (#63). */
export default function ReportSummarySettings({
    section,
    values,
    users,
}: Props) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const form = useForm({
        ...values,
        // Somebody who may no longer see the reports is not on the list.
        recipients: values.recipients.filter((id) =>
            users.some((user) => user.id === id),
        ),
    });
    const owners = users.filter(({ isOwner }) => isOwner);
    const recipientsError = errorWithin(form.errors, 'recipients');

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
                        <Label htmlFor="enabled">Email the report</Label>
                    </div>
                    <p
                        id="enabled-description"
                        className="text-sm text-muted-foreground"
                    >
                        New leads, won and lost deals and the best sources, next
                        to the period before. Everybody gets the figures of the
                        deals they can see, and can switch the email off for
                        themselves.
                    </p>
                    <InputError
                        id="enabled-error"
                        message={form.errors.enabled}
                    />
                </div>

                <div className="grid gap-6 sm:grid-cols-3">
                    <SelectField
                        id="frequency"
                        label="How often"
                        options={frequencies}
                        value={form.data.frequency}
                        onChange={(value) =>
                            form.setData(
                                'frequency',
                                value === 'monthly' ? 'monthly' : 'weekly',
                            )
                        }
                        description={
                            form.data.frequency === 'monthly'
                                ? 'On the first day, about the month before.'
                                : 'About the seven days before.'
                        }
                        error={form.errors.frequency}
                    />
                    {form.data.frequency === 'weekly' && (
                        <SelectField
                            id="weekday"
                            label="Day"
                            options={weekdays}
                            value={String(form.data.weekday)}
                            onChange={(value) =>
                                form.setData('weekday', Number(value ?? 1))
                            }
                            error={form.errors.weekday}
                        />
                    )}
                    <FormField
                        id="send_at"
                        label="Time"
                        error={form.errors.send_at}
                        description="In the timezone of the business."
                    >
                        <Input
                            {...controlProps('send_at', form.errors.send_at)}
                            type="time"
                            value={form.data.send_at}
                            onChange={(event) =>
                                form.setData('send_at', event.target.value)
                            }
                            required
                        />
                    </FormField>
                </div>

                <div className="grid gap-2">
                    <p className="text-sm font-medium">Who gets it</p>
                    <OptionChecklist
                        label="Who gets the report"
                        options={users.map(({ id, name, email }) => ({
                            value: String(id),
                            label: `${name} (${email})`,
                        }))}
                        value={form.data.recipients.map(String)}
                        onChange={(chosen) =>
                            form.setData('recipients', chosen.map(Number))
                        }
                        max={50}
                        error={recipientsError}
                        describedBy={describedBy('recipients')}
                    />
                    <p
                        id="recipients-description"
                        className="text-sm text-muted-foreground"
                    >
                        {form.data.recipients.length === 0
                            ? `Nobody is chosen, so it goes to the owners: ${owners.map(({ name, email }) => `${name} (${email})`).join(', ') || 'there are none'}.`
                            : 'Only the people chosen here.'}
                    </p>
                    <InputError
                        id="recipients-error"
                        message={recipientsError}
                    />
                </div>

                <SettingsFormFooter processing={form.processing} />
            </form>
        </>
    );
}
