import { Head } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import { index } from '@/actions/App/Modules/Scheduling/Http/Controllers/Admin/VehicleController';
import { RowActions } from '@/components/admin/row-actions';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import { VehicleDialog } from '@/components/scheduling/admin/vehicle-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import type { VehiclesPageProps, VehicleSummary } from '@/types';

/** The vehicles jobs are done with (DES-0022, TASK-0221). */
export default function VehiclesAdmin({ vehicles }: VehiclesPageProps) {
    useAdminBreadcrumbs('Vehicles', index());

    const [editing, setEditing] = useState<{
        vehicle: VehicleSummary | null;
    } | null>(null);
    const addButton = useRef<HTMLButtonElement>(null);

    return (
        <>
            <Head title="Vehicles" />
            <div className="page-header">
                <Heading
                    variant="small"
                    title="Vehicles"
                    description="What jobs are done with. Choose the usual vehicle of a technician on the Technicians page."
                />
                <Button
                    ref={addButton}
                    size="sm"
                    onClick={() => setEditing({ vehicle: null })}
                >
                    <Plus aria-hidden="true" />
                    Add a vehicle
                </Button>
            </div>

            {vehicles.length === 0 ? (
                <EmptyState
                    title="There are no vehicles yet"
                    description="Jobs can be booked without one."
                />
            ) : (
                <ul className="space-y-2" aria-label="Vehicles">
                    {vehicles.map((vehicle) => (
                        <li
                            key={vehicle.id}
                            className="flex flex-wrap items-center gap-2 panel p-3"
                        >
                            <div className="min-w-0 flex-1 basis-48">
                                <p className="font-medium break-words">
                                    {vehicle.name}
                                    {vehicle.registration && (
                                        <span className="font-normal text-muted-foreground">
                                            {' '}
                                            {vehicle.registration}
                                        </span>
                                    )}
                                </p>
                                {vehicle.isActive && (
                                    <p className="text-sm break-words text-muted-foreground">
                                        {vehicle.technicians.length > 0
                                            ? `Usually with ${vehicle.technicians.join(', ')}`
                                            : 'Nobody usually has it'}
                                    </p>
                                )}
                            </div>
                            {!vehicle.isActive && (
                                <Badge variant="outline">Not in use</Badge>
                            )}
                            <RowActions
                                label={`Actions for ${vehicle.name}`}
                                actions={[
                                    {
                                        label: 'Edit',
                                        onSelect: () => setEditing({ vehicle }),
                                    },
                                ]}
                            />
                        </li>
                    ))}
                </ul>
            )}

            {editing && (
                <VehicleDialog
                    vehicle={editing.vehicle}
                    onClose={() => setEditing(null)}
                    onReturnFocus={() => addButton.current?.focus()}
                />
            )}
        </>
    );
}
