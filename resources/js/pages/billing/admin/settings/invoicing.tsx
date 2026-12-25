import { useForm } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import type { FormEvent } from 'react';
import {
    edit,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/SettingsSectionController';
import { SelectField } from '@/components/admin/select-field';
import { SettingsFormFooter } from '@/components/admin/settings-form-footer';
import { SettingsPageHeader } from '@/components/admin/settings-page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import type {
    InvoicingSettingsValues,
    ListOption,
    SettingsSectionPageProps,
} from '@/types';

type Props = SettingsSectionPageProps<InvoicingSettingsValues> & {
    triggers: ListOption[];
    autoModes: ListOption[];
};

/** What each choice means for the people who work with invoices. */
const MODE_HELP: Record<string, string> = {
    draft: 'Someone checks the draft, then issues and sends it.',
    issue: 'The invoice gets its number and can no longer be changed. Someone still has to send it.',
    issue_and_send:
        'The invoice gets its number and goes to the customer by email.',
};

/** Automatic invoices (DES-0011 V1, V2). */
export default function InvoicingSettings({
    section,
    values,
    triggers,
    autoModes,
}: Props) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const form = useForm({
        trigger: values.trigger,
        auto_mode: values.auto_mode,
    });

    const makesInvoices = form.data.trigger !== 'manual';

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit(update(params), { preserveScroll: true });
    }

    return (
        <>
            <SettingsPageHeader section={section} />

            <form onSubmit={submit} className="space-y-6">
                <SelectField
                    id="trigger"
                    label="Create an invoice"
                    description="You can always write an invoice by hand as well."
                    options={triggers}
                    value={form.data.trigger}
                    onChange={(value) =>
                        value !== null && form.setData('trigger', value)
                    }
                    error={form.errors.trigger}
                />

                {makesInvoices && (
                    <SelectField
                        id="auto_mode"
                        label="What happens to it then"
                        description={MODE_HELP[form.data.auto_mode]}
                        options={autoModes}
                        value={form.data.auto_mode}
                        onChange={(value) =>
                            value !== null && form.setData('auto_mode', value)
                        }
                        error={form.errors.auto_mode}
                    />
                )}

                <div role="status">
                    {makesInvoices &&
                        form.data.auto_mode === 'issue_and_send' && (
                            <Alert>
                                <TriangleAlert aria-hidden="true" />
                                <AlertTitle>
                                    Invoices leave without a check
                                </AlertTitle>
                                <AlertDescription>
                                    As soon as a deal is won, the customer gets
                                    the invoice by email. Nobody looks at it
                                    first, and a wrong invoice can only be
                                    voided, not changed.
                                </AlertDescription>
                            </Alert>
                        )}
                </div>

                {makesInvoices && form.data.auto_mode !== 'draft' && (
                    <p className="text-sm text-muted-foreground">
                        An invoice stays a draft when the deal has no accepted
                        quote, or when the value of the deal differs from that
                        quote. Accounts are asked to check it.
                    </p>
                )}

                <SettingsFormFooter processing={form.processing} />
            </form>
        </>
    );
}
