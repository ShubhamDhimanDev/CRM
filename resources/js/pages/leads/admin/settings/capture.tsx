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
import { Input } from '@/components/ui/input';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { controlProps } from '@/lib/form-errors';
import type {
    LeadCaptureSettingsValues,
    ListOption,
    SettingsSectionPageProps,
} from '@/types';

type Props = SettingsSectionPageProps<LeadCaptureSettingsValues> & {
    manualSources: ListOption[];
};

/** Repeat leads and leads entered by hand (DES-0007 K9, `leads.capture`). */
export default function LeadCaptureSettings({
    section,
    values,
    manualSources,
}: Props) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const form = useForm({
        dedupe_window_hours: String(values.dedupe_window_hours),
        manual_source_id:
            values.manual_source_id === null
                ? null
                : String(values.manual_source_id),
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
                    id="dedupe_window_hours"
                    label="Hours in which a new lead joins the open deal"
                    error={form.errors.dedupe_window_hours}
                    description="When the same contact writes again within this time, the lead is added to their open deal. With 0 every lead becomes a deal of its own. At most 720 hours (30 days)."
                >
                    <Input
                        {...controlProps(
                            'dedupe_window_hours',
                            form.errors.dedupe_window_hours,
                        )}
                        type="number"
                        inputMode="numeric"
                        min={0}
                        max={720}
                        value={form.data.dedupe_window_hours}
                        onChange={(event) =>
                            form.setData(
                                'dedupe_window_hours',
                                event.target.value,
                            )
                        }
                        className="max-w-32"
                        required
                    />
                </FormField>

                <SelectField
                    id="manual_source_id"
                    label="Source of leads entered by hand"
                    description="Shown on the deal and used by the assignment rules."
                    options={manualSources}
                    value={form.data.manual_source_id}
                    onChange={(source) =>
                        form.setData('manual_source_id', source)
                    }
                    emptyLabel="The standard source"
                    error={form.errors.manual_source_id}
                />

                <SettingsFormFooter processing={form.processing} />
            </form>
        </>
    );
}
