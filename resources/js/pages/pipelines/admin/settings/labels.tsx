import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import {
    edit,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/SettingsSectionController';
import { FormField } from '@/components/admin/form-field';
import { SettingsFormFooter } from '@/components/admin/settings-form-footer';
import { SettingsPageHeader } from '@/components/admin/settings-page-header';
import { Input } from '@/components/ui/input';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { controlProps } from '@/lib/form-errors';
import type {
    PipelineLabelsSettingsValues,
    SettingsSectionPageProps,
} from '@/types';

/** What deals are called across the app (DES-0007 K3). */
export default function PipelineLabelsSettings({
    section,
    values,
}: SettingsSectionPageProps<PipelineLabelsSettingsValues>) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const form = useForm({
        singular: values.singular,
        plural: values.plural,
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit(update(params), { preserveScroll: true });
    }

    return (
        <>
            <SettingsPageHeader section={section} />

            <form onSubmit={submit} className="space-y-6">
                <FormField
                    id="singular"
                    label="One"
                    error={form.errors.singular}
                    description='For example "Deal", "Job" or "Enquiry".'
                >
                    <Input
                        {...controlProps('singular', form.errors.singular)}
                        value={form.data.singular}
                        onChange={(event) =>
                            form.setData('singular', event.target.value)
                        }
                        maxLength={50}
                        required
                    />
                </FormField>

                <FormField
                    id="plural"
                    label="More than one"
                    error={form.errors.plural}
                    description='For example "Deals", "Jobs" or "Enquiries".'
                >
                    <Input
                        {...controlProps('plural', form.errors.plural)}
                        value={form.data.plural}
                        onChange={(event) =>
                            form.setData('plural', event.target.value)
                        }
                        maxLength={50}
                        required
                    />
                </FormField>

                <SettingsFormFooter processing={form.processing} />
            </form>
        </>
    );
}
