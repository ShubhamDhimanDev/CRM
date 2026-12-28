import { Head, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    index,
    reorder,
} from '@/actions/App/Modules/Scheduling/Http/Controllers/Admin/TechnicianController';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { TechnicianDialog } from '@/components/scheduling/admin/technician-dialog';
import { TechnicianRow } from '@/components/scheduling/admin/technician-row';
import { Button } from '@/components/ui/button';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { errorWithin } from '@/lib/form-errors';
import { moveItem } from '@/lib/move-item';
import type { TechniciansPageProps } from '@/types';

/** Who can be booked, and when they are away (DES-0010 B1, TASK-0130). */
export default function TechniciansAdmin({
    technicians,
    users,
    vehicles,
}: TechniciansPageProps) {
    useAdminBreadcrumbs('Technicians', index());

    const [isAdding, setIsAdding] = useState(false);
    const addButton = useRef<HTMLButtonElement>(null);
    const orderForm = useForm({ order: [] as number[] });

    function move(from: number, to: number) {
        if (orderForm.processing) {
            return;
        }

        const ids = moveItem(technicians, from, to).map(({ id }) => id);

        orderForm.transform(() => ({ order: ids }));
        orderForm.submit(reorder(), { preserveScroll: true });
    }

    return (
        <>
            <Head title="Technicians" />
            <div className="page-header">
                <Heading
                    variant="small"
                    title="Technicians"
                    description="The users jobs can be booked for, in the order of the calendar."
                />
                <Button
                    ref={addButton}
                    size="sm"
                    onClick={() => setIsAdding(true)}
                >
                    <Plus aria-hidden="true" />
                    Add a technician
                </Button>
            </div>

            {technicians.length === 0 ? (
                <EmptyState
                    title="There are no technicians yet"
                    description="Jobs can be booked as soon as you add one."
                />
            ) : (
                <ol className="space-y-2" aria-label="Technicians">
                    {technicians.map((technician, position) => (
                        <TechnicianRow
                            key={technician.id}
                            technician={technician}
                            vehicles={vehicles}
                            position={position}
                            count={technicians.length}
                            onMove={(target) => move(position, target)}
                        />
                    ))}
                </ol>
            )}

            <InputError
                role="alert"
                message={
                    errorWithin(orderForm.errors, 'order') ??
                    errorWithin(orderForm.errors, 'technicians')
                }
            />

            {isAdding && (
                <TechnicianDialog
                    technician={null}
                    users={users}
                    vehicles={vehicles}
                    onClose={() => setIsAdding(false)}
                    onReturnFocus={() => addButton.current?.focus()}
                />
            )}
        </>
    );
}
