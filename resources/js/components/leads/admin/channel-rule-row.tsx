import { useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { update } from '@/actions/App/Modules/Leads/Http/Controllers/Admin/ChannelRuleController';
import { MoveButtons } from '@/components/admin/move-buttons';
import { RowActions } from '@/components/admin/row-actions';
import InputError from '@/components/input-error';
import { ChannelRuleDialog } from '@/components/leads/admin/channel-rule-dialog';
import { Badge } from '@/components/ui/badge';
import { Switch } from '@/components/ui/switch';
import { describeConditions } from '@/lib/channel-conditions';
import type { ChannelRulesPageProps, ChannelRuleSummary } from '@/types';

type Props = Omit<ChannelRulesPageProps, 'rules'> & {
    rule: ChannelRuleSummary;
    position: number;
    count: number;
    onMove: (position: number) => void;
};

/** One channel rule with its place in the order, switch and changes. */
export function ChannelRuleRow({
    rule,
    position,
    count,
    onMove,
    ...choices
}: Props) {
    const [isEditing, setIsEditing] = useState(false);
    const menuButton = useRef<HTMLButtonElement>(null);
    const form = useForm({});
    const errorId = `rule-${rule.id}-error`;
    const error = Object.values<string | undefined>(form.errors)[0];

    function toggle(isActive: boolean) {
        const { utm_medium, utm_source, referrer_domains, ...others } =
            rule.conditions;

        form.transform(() => ({
            name: rule.name,
            channel: rule.channel,
            is_active: isActive,
            conditions: {
                ...others,
                utm_medium: utm_medium?.join(','),
                utm_source: utm_source?.join(','),
                referrer_domains: referrer_domains?.join(','),
            },
        }));
        form.submit(update(rule.id), { preserveScroll: true });
    }

    return (
        <li className="flex flex-wrap items-center gap-2 rounded-lg border p-3">
            <div className="min-w-0 flex-1 basis-60">
                <p className="flex flex-wrap items-center gap-2 font-medium break-words">
                    {position + 1}. {rule.name}
                    <Badge variant="outline">{rule.channelLabel}</Badge>
                </p>
                <p className="text-sm break-words text-muted-foreground">
                    {describeConditions(
                        rule.conditions,
                        choices.sourceTypes,
                    ).join(' · ')}
                </p>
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
                    { label: 'Edit', onSelect: () => setIsEditing(true) },
                ]}
                triggerRef={menuButton}
            />

            {isEditing && (
                <ChannelRuleDialog
                    {...choices}
                    rule={rule}
                    onClose={() => setIsEditing(false)}
                    onReturnFocus={() => menuButton.current?.focus()}
                />
            )}
        </li>
    );
}
