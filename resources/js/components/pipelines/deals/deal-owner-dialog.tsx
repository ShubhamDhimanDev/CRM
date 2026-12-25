import { router, useForm } from '@inertiajs/react';
import { useEffect } from 'react';
import { changeOwner } from '@/actions/App/Modules/Pipelines/Http/Controllers/DealController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { controlProps } from '@/lib/form-errors';
import type { DealAssignment, DealDetails } from '@/types';

const NOBODY = 'nobody';
const OWNERS_TEAM = 'owner';

type Props = {
    deal: DealDetails;
    /** Loaded by this dialog. */
    assignment: DealAssignment | null | undefined;
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Gives a deal to another owner and team, or to nobody. */
export function DealOwnerDialog({
    deal,
    assignment,
    onClose,
    onReturnFocus,
}: Props) {
    const form = useForm({
        owner_id: deal.owner?.id ?? null,
        team_id: deal.team?.id ?? null,
    });

    useEffect(() => {
        router.reload({ only: ['assignment'] });
    }, []);

    return (
        <FormDialog
            title={`Change the owner of ${deal.title}`}
            description="Who may see the deal can change with its owner and team."
            submitLabel="Change owner"
            isProcessing={form.processing || !assignment}
            onSubmit={() =>
                form.submit(changeOwner(deal.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            {assignment ? (
                <div className="grid gap-4 sm:grid-cols-2">
                    <FormField
                        id="deal-owner"
                        label="Owner"
                        error={form.errors.owner_id}
                    >
                        <Select
                            value={
                                form.data.owner_id === null
                                    ? NOBODY
                                    : String(form.data.owner_id)
                            }
                            onValueChange={(value) =>
                                form.setData({
                                    owner_id:
                                        value === NOBODY ? null : Number(value),
                                    // The team follows the new owner.
                                    team_id: null,
                                })
                            }
                        >
                            <SelectTrigger
                                {...controlProps(
                                    'deal-owner',
                                    form.errors.owner_id,
                                )}
                                className="w-full"
                            >
                                <SelectValue placeholder="Choose" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={NOBODY}>No owner</SelectItem>
                                {assignment.owners.map(({ id, name }) => (
                                    <SelectItem key={id} value={String(id)}>
                                        {name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>
                    <FormField
                        id="deal-team"
                        label="Team"
                        error={form.errors.team_id}
                    >
                        <Select
                            value={
                                form.data.team_id === null
                                    ? OWNERS_TEAM
                                    : String(form.data.team_id)
                            }
                            onValueChange={(value) =>
                                form.setData(
                                    'team_id',
                                    value === OWNERS_TEAM
                                        ? null
                                        : Number(value),
                                )
                            }
                        >
                            <SelectTrigger
                                {...controlProps(
                                    'deal-team',
                                    form.errors.team_id,
                                )}
                                className="w-full"
                            >
                                <SelectValue placeholder="Choose" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={OWNERS_TEAM}>
                                    {form.data.owner_id === null
                                        ? 'No team'
                                        : 'The owner’s main team'}
                                </SelectItem>
                                {assignment.teams.map(({ id, name }) => (
                                    <SelectItem key={id} value={String(id)}>
                                        {name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>
                </div>
            ) : (
                <div role="status" className="grid gap-4 sm:grid-cols-2">
                    <span className="sr-only">Loading owners and teams</span>
                    <Skeleton className="h-9" />
                    <Skeleton className="h-9" />
                </div>
            )}
        </FormDialog>
    );
}
