import { Head } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    index,
    unarchive,
} from '@/actions/App/Modules/Leads/Http/Controllers/Admin/ServiceAreaController';
import { ArchivedRow } from '@/components/admin/archived-row';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import { ServiceAreaDialog } from '@/components/leads/admin/service-area-dialog';
import { ServiceAreaRow } from '@/components/leads/admin/service-area-row';
import { Button } from '@/components/ui/button';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import type { ServiceAreasPageProps } from '@/types';

/**
 * The areas the business serves (DES-0007 "Leads", #6). A lead outside all
 * of them is flagged.
 */
export default function ServiceAreasAdmin({ areas }: ServiceAreasPageProps) {
    useAdminBreadcrumbs('Service areas', index());

    const [isAdding, setIsAdding] = useState(false);
    const addButton = useRef<HTMLButtonElement>(null);
    const active = areas.filter(({ isArchived }) => !isArchived);
    const archived = areas.filter(({ isArchived }) => isArchived);
    const focusAdd = () => addButton.current?.focus();

    return (
        <>
            <Head title="Service areas" />
            <div className="flex flex-wrap items-start justify-between gap-4">
                <Heading
                    variant="small"
                    title="Service areas"
                    description="Where the business works. A lead from outside every area is marked as out of area."
                />
                <Button
                    ref={addButton}
                    size="sm"
                    onClick={() => setIsAdding(true)}
                >
                    <Plus aria-hidden="true" />
                    Add an area
                </Button>
            </div>

            {active.length === 0 ? (
                <EmptyState
                    title="There are no service areas"
                    description="Without any, no lead is marked as out of area."
                />
            ) : (
                <ul className="space-y-2" aria-label="Service areas">
                    {active.map((area) => (
                        <ServiceAreaRow
                            key={area.id}
                            area={area}
                            onArchived={focusAdd}
                        />
                    ))}
                </ul>
            )}

            {archived.length > 0 && (
                <section className="space-y-2" aria-labelledby="archived-areas">
                    <h3 id="archived-areas" className="text-sm font-medium">
                        Archived areas
                    </h3>
                    <ul className="space-y-2">
                        {archived.map((area) => (
                            <ArchivedRow
                                key={area.id}
                                label={area.name}
                                action={unarchive(area.id)}
                                onRestored={focusAdd}
                            />
                        ))}
                    </ul>
                </section>
            )}

            {isAdding && (
                <ServiceAreaDialog
                    onClose={() => setIsAdding(false)}
                    onReturnFocus={focusAdd}
                />
            )}
        </>
    );
}
