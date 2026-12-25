import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import {
    edit,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/SettingsSectionController';
import { SettingsFormFooter } from '@/components/admin/settings-form-footer';
import { SettingsPageHeader } from '@/components/admin/settings-page-header';
import InputError from '@/components/input-error';
import { MoneyField } from '@/components/money-field';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { controlProps } from '@/lib/form-errors';
import type {
    OnlinePaymentSettingsValues,
    SettingsSectionPageProps,
} from '@/types';

/** Part payments online (DES-0011 V11). */
export default function OnlinePaymentSettings({
    section,
    values,
}: SettingsSectionPageProps<OnlinePaymentSettingsValues>) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const form = useForm({
        allow_partial: values.allow_partial,
        minimum_partial_amount: values.minimum_partial_amount ?? '',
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
                            {...controlProps(
                                'allow_partial',
                                form.errors.allow_partial,
                            )}
                            checked={form.data.allow_partial}
                            onCheckedChange={(checked) =>
                                form.setData('allow_partial', checked)
                            }
                        />
                        <Label htmlFor="allow_partial">
                            Customers may pay a part of an invoice
                        </Label>
                    </div>
                    <p
                        id="allow_partial-description"
                        className="text-sm text-muted-foreground"
                    >
                        When this is off, a customer who pays online pays
                        everything that is still due.
                    </p>
                    <InputError
                        id="allow_partial-error"
                        message={form.errors.allow_partial}
                    />
                </div>

                {form.data.allow_partial && (
                    <MoneyField
                        id="minimum_partial_amount"
                        label="Smallest part"
                        description="Leave empty for the smallest amount the payment provider accepts. When less than this is due, the customer pays the rest."
                        value={form.data.minimum_partial_amount}
                        onChange={(value) =>
                            form.setData('minimum_partial_amount', value)
                        }
                        error={form.errors.minimum_partial_amount}
                    />
                )}

                <SettingsFormFooter processing={form.processing} />
            </form>
        </>
    );
}
