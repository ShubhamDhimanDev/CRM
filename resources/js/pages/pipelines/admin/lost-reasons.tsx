import { Head, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    index,
    reorder,
    unarchive,
} from '@/actions/App/Modules/Pipelines/Http/Controllers/Admin/LostReasonController';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { LostReasonDialog } from '@/components/pipelines/admin/lost-reason-dialog';
import { LostReasonRow } from '@/components/pipelines/admin/lost-reason-row';
import { Button } from '@/components/ui/button';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { fieldError } from '@/lib/form-errors';
import { moveItem } from '@/lib/move-item';
import type { LostReasonsAdminPageProps } from '@/types';

/**
 * The reasons people choose from when a deal is lost (DES-0007
 * "Pipelines"): add, change, reorder, archive and restore them.
 */
export default function LostReasonsAdmin({
    reasons,
}: LostReasonsAdminPageProps) {
    useAdminBreadcrumbs('Lost reasons', index());

    const [isAdding, setIsAdding] = useState(false);
    const addButton = useRef<HTMLButtonElement>(null);
    const orderForm = useForm({ order: [] as number[] });
    const restoreForm = useForm({});
    const active = reasons.filter(({ archived }) => !archived);
    const archived = reasons.filter(({ archived }) => archived);
    const focusAdd = () => addButton.current?.focus();

    function move(from: number, to: number) {
        if (orderForm.processing) {
            return;
        }

        const ids = moveItem(active, from, to).map(({ id }) => id);

        orderForm.transform(() => ({ order: ids }));
        orderForm.submit(reorder(), { preserveScroll: true });
    }

    return (
        <>
            <Head title="Lost reasons" />
            <div className="flex flex-wrap items-start justify-between gap-4">
                <Heading
                    variant="small"
                    title="Lost reasons"
                    description="Whoever marks a deal as lost chooses one of these, in this order."
                />
                <Button
                    ref={addButton}
                    size="sm"
                    onClick={() => setIsAdding(true)}
                >
                    <Plus aria-hidden="true" />
                    Add a reason
                </Button>
            </div>

            {active.length === 0 ? (
                <EmptyState
                    title="There are no reasons to choose from"
                    description="Deals cannot be marked as lost until you add or restore one."
                />
            ) : (
                <ul className="space-y-2" aria-label="Lost reasons">
                    {active.map((reason, position) => (
                        <LostReasonRow
                            key={reason.id}
                            reason={reason}
                            position={position}
                            count={active.length}
                            onMove={(target) => move(position, target)}
                            onArchived={focusAdd}
                        />
                    ))}
                </ul>
            )}

            <InputError
                role="alert"
                message={fieldError(orderForm.errors, 'order')}
            />

            {archived.length > 0 && (
                <section
                    className="space-y-2"
                    aria-labelledby="archived-reasons"
                >
                    <h3 id="archived-reasons" className="text-sm font-medium">
                        Archived reasons
                    </h3>
                    <ul className="space-y-2">
                        {archived.map((reason) => (
                            <li
                                key={reason.id}
                                className="flex items-center justify-between gap-2 rounded-lg border border-dashed p-3 text-sm"
                            >
                                <span className="min-w-0 break-words text-muted-foreground">
                                    {reason.label}
                                </span>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={restoreForm.processing}
                                    onClick={() =>
                                        restoreForm.submit(
                                            unarchive(reason.id),
                                            {
                                                preserveScroll: true,
                                                onSuccess: focusAdd,
                                            },
                                        )
                                    }
                                >
                                    Restore
                                    <span className="sr-only">
                                        {' '}
                                        {reason.label}
                                    </span>
                                </Button>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {isAdding && (
                <LostReasonDialog
                    onClose={() => setIsAdding(false)}
                    onReturnFocus={focusAdd}
                />
            )}
        </>
    );
}
