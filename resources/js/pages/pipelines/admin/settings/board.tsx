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
    PipelineBoardSettingsValues,
    SettingsSectionPageProps,
} from '@/types';

/** How long closed deals stay on the board (DES-0007 "Board"). */
export default function PipelineBoardSettings({
    section,
    values,
}: SettingsSectionPageProps<PipelineBoardSettingsValues>) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const form = useForm({
        closed_days_shown: String(values.closed_days_shown),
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
                    id="closed_days_shown"
                    label="Days won and lost deals stay on the board"
                    error={form.errors.closed_days_shown}
                    description="After this many days a closed deal leaves the board. It stays in the deals list."
                >
                    <Input
                        {...controlProps(
                            'closed_days_shown',
                            form.errors.closed_days_shown,
                        )}
                        type="number"
                        inputMode="numeric"
                        min={1}
                        max={365}
                        value={form.data.closed_days_shown}
                        onChange={(event) =>
                            form.setData(
                                'closed_days_shown',
                                event.target.value,
                            )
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
