import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import {
    edit,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/SettingsSectionController';
import { NamedKeyList } from '@/components/admin/named-key-list';
import { SettingsFormFooter } from '@/components/admin/settings-form-footer';
import { SettingsPageHeader } from '@/components/admin/settings-page-header';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { namedKeyEntries, namedKeyRows } from '@/lib/named-keys';
import type {
    SettingsSectionPageProps,
    TaskTypesSettingsValues,
} from '@/types';

/** The kinds of task (DES-0007 `activities.task_types`). */
export default function TaskTypesSettings({
    section,
    values,
}: SettingsSectionPageProps<TaskTypesSettingsValues>) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const form = useForm({ types: namedKeyRows(values.types) });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.transform(({ types }) => ({
            types: namedKeyEntries(types, 'type'),
        }));
        form.submit(update(params), {
            preserveScroll: true,
            // Shows the new types with the keys they got.
            preserveState: 'errors',
        });
    }

    return (
        <>
            <SettingsPageHeader section={section} />

            <form onSubmit={submit} className="space-y-6">
                <p className="text-sm text-muted-foreground">
                    Completing a task that counts as contact is a first contact
                    with a new lead. Tasks keep a type that is removed here.
                </p>
                <NamedKeyList
                    field="types"
                    noun="task type"
                    rows={form.data.types}
                    errors={form.errors}
                    max={30}
                    labelMax={50}
                    onChange={(types) => form.setData('types', types)}
                    newRow={(id) => ({
                        id,
                        key: null,
                        label: '',
                        counts_as_contact: false,
                    })}
                >
                    {(row, change) => (
                        <div className="flex items-center gap-2">
                            <Switch
                                id={`contact-${row.id}`}
                                checked={row.counts_as_contact}
                                onCheckedChange={(counts) =>
                                    change({ counts_as_contact: counts })
                                }
                            />
                            <Label htmlFor={`contact-${row.id}`}>
                                Counts as contact
                                <span className="sr-only"> ({row.label})</span>
                            </Label>
                        </div>
                    )}
                </NamedKeyList>

                <SettingsFormFooter processing={form.processing} />
            </form>
        </>
    );
}
