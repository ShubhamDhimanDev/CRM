import { Head, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    index,
    reorder,
    unarchive,
} from '@/actions/App/Modules/Leads/Http/Controllers/Admin/AssignmentRuleController';
import { ArchivedRow } from '@/components/admin/archived-row';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { AssignmentDefaultsForm } from '@/components/leads/admin/assignment-defaults-form';
import { AssignmentRuleDialog } from '@/components/leads/admin/assignment-rule-dialog';
import { AssignmentRuleRow } from '@/components/leads/admin/assignment-rule-row';
import { Button } from '@/components/ui/button';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { errorWithin } from '@/lib/form-errors';
import { moveItem } from '@/lib/move-item';
import type { AssignmentRulesPageProps } from '@/types';

/**
 * The rules that give new leads an owner (DES-0007 "Assignment", #17): tried
 * in this order, the first that matches decides, else the default below.
 */
export default function AssignmentRulesAdmin({
    rules,
    defaults,
    choices,
}: AssignmentRulesPageProps) {
    useAdminBreadcrumbs('Assignment rules', index());

    const [isAdding, setIsAdding] = useState(false);
    const addButton = useRef<HTMLButtonElement>(null);
    const orderForm = useForm({ order: [] as number[] });
    const current = rules.filter(({ isArchived }) => !isArchived);
    const archived = rules.filter(({ isArchived }) => isArchived);
    const focusAdd = () => addButton.current?.focus();

    function move(from: number, to: number) {
        if (orderForm.processing) {
            return;
        }

        const ids = moveItem(current, from, to).map(({ id }) => id);

        orderForm.transform(() => ({ order: ids }));
        orderForm.submit(reorder(), { preserveScroll: true });
    }

    return (
        <>
            <Head title="Assignment rules" />
            <div className="flex flex-wrap items-start justify-between gap-4">
                <Heading
                    variant="small"
                    title="Assignment rules"
                    description="They give new leads an owner. The first rule that matches decides."
                />
                <Button
                    ref={addButton}
                    size="sm"
                    onClick={() => setIsAdding(true)}
                >
                    <Plus aria-hidden="true" />
                    Add a rule
                </Button>
            </div>

            {current.length === 0 ? (
                <EmptyState
                    title="There are no rules yet"
                    description="Without any, every new lead goes to the default below."
                />
            ) : (
                <ol className="space-y-2" aria-label="Assignment rules">
                    {current.map((rule, position) => (
                        <AssignmentRuleRow
                            key={rule.id}
                            rule={rule}
                            choices={choices}
                            position={position}
                            count={current.length}
                            onMove={(target) => move(position, target)}
                            onArchived={focusAdd}
                        />
                    ))}
                </ol>
            )}

            <InputError
                role="alert"
                message={errorWithin(orderForm.errors, 'order')}
            />

            <section className="space-y-4">
                <Heading
                    variant="small"
                    title="When no rule matches"
                    description="Without an owner or a team, the lead stays unassigned."
                />
                <AssignmentDefaultsForm defaults={defaults} choices={choices} />
            </section>

            {archived.length > 0 && (
                <section className="space-y-2" aria-labelledby="archived-rules">
                    <h3 id="archived-rules" className="text-sm font-medium">
                        Archived rules
                    </h3>
                    <ul className="space-y-2">
                        {archived.map((rule) => (
                            <ArchivedRow
                                key={rule.id}
                                label={rule.name}
                                action={unarchive(rule.id)}
                                onRestored={focusAdd}
                            />
                        ))}
                    </ul>
                </section>
            )}

            {isAdding && (
                <AssignmentRuleDialog
                    choices={choices}
                    onClose={() => setIsAdding(false)}
                    onReturnFocus={focusAdd}
                />
            )}
        </>
    );
}
