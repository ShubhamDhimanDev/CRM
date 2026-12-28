import { useForm } from '@inertiajs/react';
import {
    store,
    update,
} from '@/actions/App/Modules/Scheduling/Http/Controllers/Admin/VehicleController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { controlProps } from '@/lib/form-errors';
import type { VehicleSummary } from '@/types';

type Props = {
    /** Null to add one. */
    vehicle: VehicleSummary | null;
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Adds or changes a vehicle, or takes it out of use. */
export function VehicleDialog({ vehicle, onClose, onReturnFocus }: Props) {
    const form = useForm({
        name: vehicle?.name ?? '',
        registration: vehicle?.registration ?? '',
        is_active: vehicle?.isActive ?? true,
    });

    return (
        <FormDialog
            title={vehicle ? vehicle.name : 'Add a vehicle'}
            description="Jobs are done with the usual vehicle of the technician, unless you choose another one for a job."
            submitLabel={vehicle ? 'Save' : 'Add'}
            isProcessing={form.processing}
            onSubmit={() =>
                form.submit(vehicle ? update(vehicle.id) : store(), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <FormField id="name" label="Name" error={form.errors.name}>
                <Input
                    {...controlProps('name', form.errors.name)}
                    value={form.data.name}
                    maxLength={100}
                    required
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                />
            </FormField>
            <FormField
                id="registration"
                label="Registration (optional)"
                error={form.errors.registration}
            >
                <Input
                    {...controlProps('registration', form.errors.registration)}
                    value={form.data.registration}
                    maxLength={20}
                    onChange={(event) =>
                        form.setData('registration', event.target.value)
                    }
                />
            </FormField>
            {vehicle && (
                <div className="space-y-2">
                    <div className="flex items-center gap-3">
                        <Switch
                            id="is_active"
                            checked={form.data.is_active}
                            onCheckedChange={(isActive) =>
                                form.setData('is_active', isActive)
                            }
                        />
                        <Label htmlFor="is_active">In use</Label>
                    </div>
                    {vehicle.isActive && !form.data.is_active && (
                        <p
                            role="status"
                            className="text-sm text-muted-foreground"
                        >
                            It is taken from its technicians and from the jobs
                            that are still to be done.
                        </p>
                    )}
                </div>
            )}
        </FormDialog>
    );
}
