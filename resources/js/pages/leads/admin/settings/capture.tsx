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
        chat_quiet_days: String(values.chat_quiet_days),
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

                <FormField
                    id="chat_quiet_days"
                    label="Days in which a chat message is no new enquiry"
                    error={form.errors.chat_quiet_days}
                    description="Counted from when the customer's last deal was closed or their last chat became a lead, so that a thank you does not become a deal. After that, a WhatsApp message of a customer without an open deal is a new lead. A message from an ad always is one."
                >
                    <Input
                        {...controlProps(
                            'chat_quiet_days',
                            form.errors.chat_quiet_days,
                        )}
                        type="number"
                        inputMode="numeric"
                        min={0}
                        max={365}
                        value={form.data.chat_quiet_days}
                        onChange={(event) =>
                            form.setData('chat_quiet_days', event.target.value)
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
