import { Head, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    index,
    reorder,
} from '@/actions/App/Modules/Leads/Http/Controllers/Admin/ChannelRuleController';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { ChannelRuleDialog } from '@/components/leads/admin/channel-rule-dialog';
import { ChannelRuleRow } from '@/components/leads/admin/channel-rule-row';
import { Button } from '@/components/ui/button';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { errorWithin } from '@/lib/form-errors';
import { moveItem } from '@/lib/move-item';
import type { ChannelRulesPageProps } from '@/types';

/**
 * The rules that work out the marketing channel of a lead (DES-0007 K10):
 * tried in this order, the first that matches decides.
 */
export default function ChannelRulesAdmin({
    rules,
    ...choices
}: ChannelRulesPageProps) {
    useAdminBreadcrumbs('Channel rules', index());

    const [isAdding, setIsAdding] = useState(false);
    const addButton = useRef<HTMLButtonElement>(null);
    const orderForm = useForm({ order: [] as number[] });

    function move(from: number, to: number) {
        if (orderForm.processing) {
            return;
        }

        const ids = moveItem(rules, from, to).map(({ id }) => id);

        orderForm.transform(() => ({ order: ids }));
        orderForm.submit(reorder(), { preserveScroll: true });
    }

    return (
        <>
            <Head title="Channel rules" />
            <div className="flex flex-wrap items-start justify-between gap-4">
                <Heading
                    variant="small"
                    title="Channel rules"
                    description="They work out which channel a new lead came through. The first rule that matches decides."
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

            {rules.length === 0 ? (
                <EmptyState
                    title="There are no rules yet"
                    description="Without any, new leads get the channel Other unless their source sets one."
                />
            ) : (
                <ol className="space-y-2" aria-label="Channel rules">
                    {rules.map((rule, position) => (
                        <ChannelRuleRow
                            key={rule.id}
                            {...choices}
                            rule={rule}
                            position={position}
                            count={rules.length}
                            onMove={(target) => move(position, target)}
                        />
                    ))}
                </ol>
            )}

            <InputError
                role="alert"
                message={errorWithin(orderForm.errors, 'order')}
            />

            {isAdding && (
                <ChannelRuleDialog
                    {...choices}
                    onClose={() => setIsAdding(false)}
                    onReturnFocus={() => addButton.current?.focus()}
                />
            )}
        </>
    );
}
