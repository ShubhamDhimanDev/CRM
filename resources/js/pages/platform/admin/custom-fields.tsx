import { Head, Link, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import {
    index,
    reorder,
    restore,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/CustomFieldController';
import { CustomFieldFormDialog } from '@/components/admin/custom-fields/custom-field-form-dialog';
import { CustomFieldRow } from '@/components/admin/custom-fields/custom-field-row';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { fieldError } from '@/lib/form-errors';
import { moveItem } from '@/lib/move-item';
import type { CustomFieldSummary, CustomFieldsPageProps } from '@/types';

/** An archived field, which can only be restored. */
function ArchivedField({
    field,
    onRestored,
}: {
    field: CustomFieldSummary;
    onRestored: () => void;
}) {
    const form = useForm({});

    return (
        <li className="flex items-center justify-between gap-2 rounded-lg border border-dashed p-3 text-sm">
            <span className="min-w-0 break-words text-muted-foreground">
                {field.label} (<code>{field.key}</code>)
            </span>
            <Button
                variant="outline"
                size="sm"
                disabled={form.processing}
                onClick={() =>
                    form.submit(restore(field.id), {
                        preserveScroll: true,
                        onSuccess: onRestored,
                    })
                }
            >
                Restore<span className="sr-only"> {field.label}</span>
            </Button>
        </li>
    );
}

export default function CustomFields({
    recordTypes,
    activeType,
    fields,
    fieldTypes,
}: CustomFieldsPageProps) {
    useAdminBreadcrumbs('Custom fields', index());

    const [isAdding, setIsAdding] = useState(false);
    const addButton = useRef<HTMLButtonElement>(null);
    const orderForm = useForm({});

    const recordType = recordTypes.find(({ alias }) => alias === activeType);
    const active = fields.filter(({ isArchived }) => !isArchived);
    const archived = fields.filter(({ isArchived }) => isArchived);
    const groups = [
        ...new Set(fields.flatMap(({ group }) => (group ? [group] : []))),
    ];

    function move(from: number, to: number) {
        if (!recordType || orderForm.processing) {
            return;
        }

        const ids = moveItem(active, from, to).map(({ id }) => id);

        orderForm.transform(() => ({ fields: ids }));
        orderForm.submit(reorder(recordType.alias), { preserveScroll: true });
    }

    return (
        <>
            <Head title="Custom fields" />
            <div className="flex flex-wrap items-start justify-between gap-4">
                <Heading
                    variant="small"
                    title="Custom fields"
                    description="Your own fields next to the standard ones, on forms and record pages and in lists and filters."
                />
                {recordType && (
                    <Button
                        ref={addButton}
                        size="sm"
                        onClick={() => setIsAdding(true)}
                    >
                        Add a field
                    </Button>
                )}
            </div>

            {recordTypes.length > 1 && (
                <nav aria-label="Record types" className="flex flex-wrap gap-2">
                    {recordTypes.map(({ alias, pluralLabel }) => (
                        <Button
                            key={alias}
                            variant={
                                alias === activeType ? 'secondary' : 'ghost'
                            }
                            size="sm"
                            asChild
                        >
                            <Link
                                href={index(alias)}
                                aria-current={
                                    alias === activeType ? 'page' : undefined
                                }
                            >
                                {pluralLabel}
                            </Link>
                        </Button>
                    ))}
                </nav>
            )}

            {!recordType && (
                <EmptyState
                    title="Nothing takes custom fields yet"
                    description="Contacts, deals and catalogue items appear here when those parts of the CRM are installed."
                />
            )}

            {recordType && active.length === 0 && (
                <EmptyState
                    title={`${recordType.pluralLabel} have no custom fields yet`}
                />
            )}

            {recordType && active.length > 0 && (
                <ul
                    className="space-y-2"
                    aria-label={`Custom fields of ${recordType.pluralLabel.toLowerCase()}`}
                >
                    {active.map((field, position) => (
                        <CustomFieldRow
                            key={field.id}
                            field={field}
                            position={position}
                            count={active.length}
                            recordType={recordType}
                            fieldTypes={fieldTypes}
                            groups={groups}
                            onMove={(target) => move(position, target)}
                            onGone={() => addButton.current?.focus()}
                        />
                    ))}
                </ul>
            )}

            <InputError
                role="alert"
                message={fieldError(orderForm.errors, 'fields')}
            />

            {archived.length > 0 && (
                <section
                    className="space-y-2"
                    aria-labelledby="archived-fields"
                >
                    <h3 id="archived-fields" className="text-sm font-medium">
                        Archived fields
                    </h3>
                    <ul className="space-y-2">
                        {archived.map((field) => (
                            <ArchivedField
                                key={field.id}
                                field={field}
                                onRestored={() => addButton.current?.focus()}
                            />
                        ))}
                    </ul>
                </section>
            )}

            {isAdding && recordType && (
                <CustomFieldFormDialog
                    recordType={recordType}
                    fieldTypes={fieldTypes}
                    groups={groups}
                    onClose={() => setIsAdding(false)}
                    onReturnFocus={() => addButton.current?.focus()}
                />
            )}
        </>
    );
}
