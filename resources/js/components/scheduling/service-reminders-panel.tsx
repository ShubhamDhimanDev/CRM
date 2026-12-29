import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import { store } from '@/actions/App/Modules/Scheduling/Http/Controllers/ServiceReminderController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { SelectField } from '@/components/admin/select-field';
import { ServiceReminderList } from '@/components/scheduling/service-reminder-list';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { controlProps } from '@/lib/form-errors';
import type { CompanyAssetLabels, ListOption, ServiceReminder } from '@/types';

export type ServiceRemindersPanelProps = {
    /** Null on the page of a company. */
    contactId: number | null;
    /** The first due first. */
    reminders: ServiceReminder[];
    assetLabels: CompanyAssetLabels;
    /** What the company of the contact owns. */
    choices: ListOption[];
    canAdd: boolean;
};

/** The next services of a contact or a company (DES-0028). */
export function ServiceRemindersPanel(props: ServiceRemindersPanelProps) {
    const { contactId, reminders, canAdd } = props;
    const [isAdding, setIsAdding] = useState(false);
    const addButton = useRef<HTMLButtonElement>(null);

    return (
        <div className="space-y-3">
            {reminders.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    No service is planned.
                </p>
            ) : (
                <ServiceReminderList
                    reminders={reminders}
                    showsContact={contactId === null}
                />
            )}
            {canAdd && (
                <Button
                    ref={addButton}
                    variant="outline"
                    size="sm"
                    onClick={() => setIsAdding(true)}
                >
                    <Plus aria-hidden="true" />
                    Add reminder
                </Button>
            )}
            {isAdding && contactId !== null && (
                <AddDialog
                    {...props}
                    contactId={contactId}
                    onClose={() => setIsAdding(false)}
                    onReturnFocus={() => addButton.current?.focus()}
                />
            )}
        </div>
    );
}

function AddDialog({
    contactId,
    assetLabels,
    choices,
    onClose,
    onReturnFocus,
}: Omit<ServiceRemindersPanelProps, 'contactId'> & {
    contactId: number;
    onClose: () => void;
    onReturnFocus: () => void;
}) {
    const form = useForm<{
        company_asset_id: string | null;
        vehicle: string;
        due_on: string;
    }>({
        company_asset_id: choices[0]?.value ?? null,
        vehicle: '',
        due_on: '',
    });

    return (
        <FormDialog
            title="Add a service reminder"
            description="The customer gets an email before that date, unless a job is booked."
            submitLabel="Add"
            isProcessing={form.processing}
            onSubmit={() =>
                form.submit(store(contactId), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            {choices.length > 0 && (
                <SelectField
                    id="service-asset"
                    label={assetLabels.singular}
                    options={choices}
                    value={form.data.company_asset_id}
                    onChange={(id) => form.setData('company_asset_id', id)}
                    emptyLabel="Another one"
                    error={form.errors.company_asset_id}
                />
            )}
            {form.data.company_asset_id === null && (
                <FormField
                    id="service-vehicle"
                    label={assetLabels.identifier}
                    description="The customer sees this in the email. You can add the make and model."
                    error={form.errors.vehicle}
                >
                    <Input
                        {...controlProps(
                            'service-vehicle',
                            form.errors.vehicle,
                        )}
                        value={form.data.vehicle}
                        maxLength={150}
                        onChange={(event) =>
                            form.setData('vehicle', event.target.value)
                        }
                        required
                    />
                </FormField>
            )}
            <FormField
                id="service-due-on"
                label="Due on"
                error={form.errors.due_on}
            >
                <Input
                    {...controlProps('service-due-on', form.errors.due_on)}
                    type="date"
                    value={form.data.due_on}
                    onChange={(event) =>
                        form.setData('due_on', event.target.value)
                    }
                    className="max-w-44"
                    required
                />
            </FormField>
        </FormDialog>
    );
}
