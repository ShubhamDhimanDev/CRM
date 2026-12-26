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
import type { SettingsSectionPageProps, TechnicianDigestValues } from '@/types';

/** The list of jobs technicians get on the day before (DES-0010, SOW #31). */
export default function JobListSettings({
    section,
    values,
}: SettingsSectionPageProps<TechnicianDigestValues>) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const form = useForm({ enabled: values.enabled, send_at: values.send_at });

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
                            Send technicians their jobs on the day before
                        </Label>
                    </div>
                    <p
                        id="enabled-description"
                        className="text-sm text-muted-foreground"
                    >
                        Only technicians with jobs on the next day get the list.
                        It needs the automation rule “Send technicians their
                        jobs”.
                    </p>
                    <InputError
                        id="enabled-error"
                        message={form.errors.enabled}
                    />
                </div>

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
                        className="max-w-32"
                        required
                    />
                </FormField>

                <SettingsFormFooter processing={form.processing} />
            </form>
        </>
    );
}
