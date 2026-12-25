import { useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import {
    archive,
    setActive,
} from '@/actions/App/Modules/Leads/Http/Controllers/Admin/AssignmentRuleController';
import { ConfirmActionDialog } from '@/components/admin/confirm-action-dialog';
import { MoveButtons } from '@/components/admin/move-buttons';
import { RowActions } from '@/components/admin/row-actions';
import InputError from '@/components/input-error';
import { AssignmentRuleDialog } from '@/components/leads/admin/assignment-rule-dialog';
import { Switch } from '@/components/ui/switch';
import {
    describeAssignmentConditions,
    optionNames,
} from '@/lib/assignment-options';
import type { AssignmentChoices, AssignmentRuleSummary } from '@/types';

type Props = {
    rule: AssignmentRuleSummary;
    choices: AssignmentChoices;
    position: number;
    count: number;
    onMove: (position: number) => void;
    /** Archiving takes this row away, and the focus with it. */
    onArchived: () => void;
};

/** One assignment rule with its place in the order, switch and changes. */
export function AssignmentRuleRow({
    rule,
    choices,
    position,
    count,
    onMove,
    onArchived,
}: Props) {
    const [dialog, setDialog] = useState<'edit' | 'archive' | null>(null);
    const menuButton = useRef<HTMLButtonElement>(null);
    const form = useForm({});
    const errorId = `rule-${rule.id}-error`;
    const error = Object.values<string | undefined>(form.errors)[0];
    const users = optionNames(choices.people, rule.users, 'deactivated');
    const team = rule.teamId && optionNames(choices.teams, [rule.teamId])[0];
    const hasActiveUser = choices.people.some(
        ({ value, isGone }) => !isGone && rule.users.includes(value),
    );

    function toggle(isActive: boolean) {
        form.transform(() => ({ active: isActive }));
        form.submit(setActive(rule.id), { preserveScroll: true });
    }

    return (
        <li className="flex flex-wrap items-center gap-2 rounded-lg border p-3">
            <div className="min-w-0 flex-1 basis-60">
                <p className="font-medium break-words">
                    {position + 1}. {rule.name}
                </p>
                <p className="text-sm break-words text-muted-foreground">
                    {describeAssignmentConditions(
                        rule.conditions,
                        choices,
                    ).join(' · ')}
                </p>
                <p className="text-sm break-words text-muted-foreground">
                    {rule.users.length > 1 ? 'In turn to' : 'Goes to'}{' '}
                    {users.join(', ') || 'nobody'}
                    {team && ` · Team: ${team}`}
                </p>
                {!hasActiveUser && (
                    <p className="text-sm font-medium">
                        No active user, so this rule is passed over.
                    </p>
                )}
                <InputError id={errorId} role="alert" message={error} />
            </div>
            <Switch
                checked={rule.isActive}
                onCheckedChange={toggle}
                disabled={form.processing}
                aria-label={`Use ${rule.name}`}
                aria-describedby={errorId}
            />
            {count > 1 && (
                <MoveButtons
                    label={rule.name}
                    position={position}
                    count={count}
                    onMove={onMove}
                />
            )}
            <RowActions
                label={`Actions for ${rule.name}`}
                actions={[
                    { label: 'Edit', onSelect: () => setDialog('edit') },
                    {
                        label: 'Archive',
                        isDestructive: true,
                        onSelect: () => setDialog('archive'),
                    },
                ]}
                triggerRef={menuButton}
            />

            {dialog === 'edit' && (
                <AssignmentRuleDialog
                    rule={rule}
                    choices={choices}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => menuButton.current?.focus()}
                />
            )}

            {dialog === 'archive' && (
                <ConfirmActionDialog
                    title={`Archive ${rule.name}?`}
                    description="It no longer gives anybody leads. Deals keep their owner. You can restore it later."
                    submitLabel="Archive rule"
                    action={archive(rule.id)}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() =>
                        menuButton.current
                            ? menuButton.current.focus()
                            : onArchived()
                    }
                />
            )}
        </li>
    );
}
