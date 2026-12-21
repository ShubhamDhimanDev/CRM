import { useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { archive } from '@/actions/App/Modules/Platform/Http/Controllers/Admin/CustomFieldController';
import { CustomFieldFormDialog } from '@/components/admin/custom-fields/custom-field-form-dialog';
import { FormDialog } from '@/components/admin/form-dialog';
import { MoveButtons } from '@/components/admin/move-buttons';
import { RowActions } from '@/components/admin/row-actions';
import { Badge } from '@/components/ui/badge';
import type {
    CustomFieldRecordType,
    CustomFieldSummary,
    CustomFieldTypeSummary,
} from '@/types';

type Props = {
    field: CustomFieldSummary;
    position: number;
    count: number;
    recordType: CustomFieldRecordType;
    fieldTypes: CustomFieldTypeSummary[];
    groups: string[];
    onMove: (position: number) => void;
    /** Takes the focus when the row disappears. */
    onGone: () => void;
};

/** One active field on the custom fields page, with its actions. */
export function CustomFieldRow({
    field,
    position,
    count,
    recordType,
    fieldTypes,
    groups,
    onMove,
    onGone,
}: Props) {
    const [openDialog, setOpenDialog] = useState<'edit' | 'archive' | null>(
        null,
    );
    const menuButton = useRef<HTMLButtonElement>(null);
    const archiveForm = useForm({});

    function returnFocus() {
        if (menuButton.current?.isConnected) {
            menuButton.current.focus();
        } else {
            onGone();
        }
    }

    const typeLabel =
        fieldTypes.find(({ key }) => key === field.type)?.label ?? field.type;

    return (
        <li className="flex items-start gap-2 rounded-lg border p-3">
            <MoveButtons
                label={field.label}
                position={position}
                count={count}
                onMove={onMove}
            />
            <div className="min-w-0 flex-1 space-y-1">
                <div className="flex flex-wrap items-center gap-2">
                    <span className="font-medium break-words">
                        {field.label}
                    </span>
                    <Badge variant="secondary">{typeLabel}</Badge>
                    {field.isRequired && (
                        <Badge variant="outline">Required</Badge>
                    )}
                    {field.showOnDocuments && (
                        <Badge variant="outline">On documents</Badge>
                    )}
                </div>
                <p className="text-sm break-words text-muted-foreground">
                    <code>{field.key}</code>
                    {field.group && ` · Section: ${field.group}`}
                    {field.options.length > 0 &&
                        ` · ${field.options
                            .filter(({ archived }) => !archived)
                            .map(({ label }) => label)
                            .join(', ')}`}
                </p>
                {field.helpText && (
                    <p className="text-sm break-words text-muted-foreground">
                        {field.helpText}
                    </p>
                )}
            </div>
            <RowActions
                label={`Actions for ${field.label}`}
                triggerRef={menuButton}
                actions={[
                    { label: 'Edit', onSelect: () => setOpenDialog('edit') },
                    {
                        label: 'Archive',
                        onSelect: () => setOpenDialog('archive'),
                        isDestructive: true,
                    },
                ]}
            />

            {openDialog === 'edit' && (
                <CustomFieldFormDialog
                    recordType={recordType}
                    fieldTypes={fieldTypes}
                    field={field}
                    groups={groups}
                    onClose={() => setOpenDialog(null)}
                    onReturnFocus={returnFocus}
                />
            )}
            {openDialog === 'archive' && (
                <FormDialog
                    title={`Archive ${field.label}?`}
                    description="It disappears from forms, lists and filters. What is filled in is kept, and you can restore the field at any time."
                    submitLabel="Archive"
                    isDestructive
                    isProcessing={archiveForm.processing}
                    onSubmit={() =>
                        archiveForm.submit(archive(field.id), {
                            preserveScroll: true,
                            onSuccess: () => {
                                setOpenDialog(null);
                                onGone();
                            },
                        })
                    }
                    onClose={() => setOpenDialog(null)}
                    onReturnFocus={returnFocus}
                />
            )}
        </li>
    );
}
