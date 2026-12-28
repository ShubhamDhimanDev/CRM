import { useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import {
    edit,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/SettingsSectionController';
import { FormField } from '@/components/admin/form-field';
import { MoveButtons } from '@/components/admin/move-buttons';
import { SettingsFormFooter } from '@/components/admin/settings-form-footer';
import { SettingsPageHeader } from '@/components/admin/settings-page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { controlProps, errorWithin } from '@/lib/form-errors';
import { moveItem } from '@/lib/move-item';
import type { JobSheetValues, SettingsSectionPageProps } from '@/types';

const MAX_ITEMS = 30;

const asks = [
    { key: 'asks_checklist', label: 'The whole checklist ticked' },
    { key: 'asks_photo', label: 'At least one photo' },
    { key: 'asks_signature', label: 'The signature of the customer' },
] as const;

/** What technicians record on every job (DES-0022, SOW #60). */
export default function JobSheetSettings({
    section,
    values,
}: SettingsSectionPageProps<JobSheetValues>) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const [newItem, setNewItem] = useState('');
    const newItemInput = useRef<HTMLInputElement>(null);
    const form = useForm<JobSheetValues>({
        checklist: values.checklist,
        signature_statement: values.signature_statement,
        asks_checklist: values.asks_checklist,
        asks_photo: values.asks_photo,
        asks_signature: values.asks_signature,
    });
    const items = form.data.checklist;
    const itemsError = errorWithin(form.errors, 'checklist');

    function addItem() {
        const label = newItem.trim();

        if (label !== '' && !items.includes(label)) {
            form.setData('checklist', [...items, label]);
        }

        setNewItem('');
        newItemInput.current?.focus();
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit(update(params), { preserveScroll: true });
    }

    return (
        <>
            <SettingsPageHeader section={section} />

            <form onSubmit={submit} className="space-y-6">
                <FormField
                    id="new_item"
                    label="Checklist"
                    description="Shown on every job that is not done yet, in this order."
                    error={itemsError}
                >
                    {items.length > 0 && (
                        <ol
                            className="divide-y panel text-sm"
                            aria-label="Checklist"
                        >
                            {items.map((item, position) => (
                                <li
                                    key={item}
                                    className="flex items-center gap-2 px-3 py-1.5"
                                >
                                    <span className="min-w-0 flex-1 break-words">
                                        {item}
                                    </span>
                                    <MoveButtons
                                        label={item}
                                        position={position}
                                        count={items.length}
                                        onMove={(target) =>
                                            form.setData(
                                                'checklist',
                                                moveItem(
                                                    items,
                                                    position,
                                                    target,
                                                ),
                                            )
                                        }
                                    />
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="size-8"
                                        aria-label={`Remove ${item}`}
                                        onClick={() => {
                                            form.setData(
                                                'checklist',
                                                items.filter(
                                                    (kept) => kept !== item,
                                                ),
                                            );
                                            newItemInput.current?.focus();
                                        }}
                                    >
                                        <Trash2 aria-hidden="true" />
                                    </Button>
                                </li>
                            ))}
                        </ol>
                    )}
                    {items.length < MAX_ITEMS && (
                        <div className="flex gap-2">
                            <Input
                                {...controlProps('new_item', itemsError)}
                                ref={newItemInput}
                                value={newItem}
                                onChange={(event) =>
                                    setNewItem(event.target.value)
                                }
                                onKeyDown={(event) => {
                                    // Adds the item instead of saving the form.
                                    if (event.key === 'Enter') {
                                        event.preventDefault();
                                        addItem();
                                    }
                                }}
                                maxLength={200}
                                placeholder="For example: Work tested"
                            />
                            <Button
                                type="button"
                                variant="outline"
                                disabled={newItem.trim() === ''}
                                onClick={addItem}
                            >
                                Add
                            </Button>
                        </div>
                    )}
                </FormField>

                <fieldset className="grid gap-3">
                    <legend className="mb-1 text-sm font-medium">
                        Ask for this before a job is done
                    </legend>
                    <p className="text-sm text-muted-foreground">
                        When something is missing, the technician has to write
                        in the note why.
                    </p>
                    {asks.map(({ key, label }) => (
                        <div key={key} className="flex items-center gap-3">
                            <Switch
                                id={key}
                                checked={form.data[key]}
                                onCheckedChange={(checked) =>
                                    form.setData(key, checked)
                                }
                            />
                            <Label htmlFor={key}>{label}</Label>
                        </div>
                    ))}
                </fieldset>

                <FormField
                    id="signature_statement"
                    label="What the customer signs"
                    description="Shown above the signature and kept with it."
                    error={form.errors.signature_statement}
                >
                    <Textarea
                        {...controlProps(
                            'signature_statement',
                            form.errors.signature_statement,
                        )}
                        value={form.data.signature_statement}
                        onChange={(event) =>
                            form.setData(
                                'signature_statement',
                                event.target.value,
                            )
                        }
                        maxLength={500}
                        rows={2}
                        required
                    />
                </FormField>

                <SettingsFormFooter processing={form.processing} />
            </form>
        </>
    );
}
