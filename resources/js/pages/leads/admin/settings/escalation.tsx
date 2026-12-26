import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import {
    edit,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/SettingsSectionController';
import { FormField } from '@/components/admin/form-field';
import { SettingsFormFooter } from '@/components/admin/settings-form-footer';
import { SettingsPageHeader } from '@/components/admin/settings-page-header';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { controlProps } from '@/lib/form-errors';
import type {
    LeadEscalationSettingsValues,
    SettingsSectionPageProps,
} from '@/types';

/** What happens to a new lead nobody contacts (DES-0007, SOW #26). */
export default function LeadEscalationSettings({
    section,
    values,
}: SettingsSectionPageProps<LeadEscalationSettingsValues>) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const form = useForm({
        enabled: values.enabled,
        minutes: String(values.minutes),
        reassign: values.reassign,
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
                            Tell the managers when nobody contacts a new lead
                        </Label>
                    </div>
                    <p
                        id="enabled-description"
                        className="text-sm text-muted-foreground"
                    >
                        A logged call, an email from a user or a new stage
                        counts as contact. The managers of the team are told
                        once per lead; without managers the owners are.
                    </p>
                    <InputError
                        id="enabled-error"
                        message={form.errors.enabled}
                    />
                </div>

                <FormField
                    id="minutes"
                    label="Minutes without contact"
                    error={form.errors.minutes}
                    description="Counted day and night from the moment the lead comes in. A change applies to leads that come in from now on."
                >
                    <Input
                        {...controlProps('minutes', form.errors.minutes)}
                        type="number"
                        inputMode="numeric"
                        min={1}
                        max={10080}
                        value={form.data.minutes}
                        onChange={(event) =>
                            form.setData('minutes', event.target.value)
                        }
                        className="max-w-32"
                        required
                    />
                </FormField>

                <div className="grid gap-2">
                    <div className="flex items-center gap-3">
                        <Switch
                            {...controlProps('reassign', form.errors.reassign)}
                            checked={form.data.reassign}
                            onCheckedChange={(checked) =>
                                form.setData('reassign', checked)
                            }
                        />
                        <Label htmlFor="reassign">
                            Give the lead to somebody else then
                        </Label>
                    </div>
                    <p
                        id="reassign-description"
                        className="text-sm text-muted-foreground"
                    >
                        The assignment rules choose the next person. When they
                        have nobody else, the lead stays where it is.
                    </p>
                    <InputError
                        id="reassign-error"
                        message={form.errors.reassign}
                    />
                </div>

                <SettingsFormFooter processing={form.processing} />
            </form>
        </>
    );
}
