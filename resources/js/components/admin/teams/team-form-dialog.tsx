import { useForm } from '@inertiajs/react';
import {
    store,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/TeamController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { Input } from '@/components/ui/input';
import { controlProps, fieldError } from '@/lib/form-errors';
import type { TeamSummary } from '@/types';

type Props = {
    /** The team to change; leave out to create one. */
    team?: TeamSummary;
    /** Where a new team goes; leave out for the top level. */
    parent?: TeamSummary;
    /** Type labels already in use, offered as suggestions. */
    types: string[];
    onClose: () => void;
    onReturnFocus: () => void;
};

function titleFor(team?: TeamSummary, parent?: TeamSummary): string {
    if (team) {
        return `Edit ${team.name}`;
    }

    return parent ? `Add a team under ${parent.name}` : 'Add a team';
}

/** Creates a team, or changes its name and type label. */
export function TeamFormDialog({
    team,
    parent,
    types,
    onClose,
    onReturnFocus,
}: Props) {
    const form = useForm({
        name: team?.name ?? '',
        type: team?.type ?? '',
        parent_id: parent?.id ?? null,
    });

    return (
        <FormDialog
            title={titleFor(team, parent)}
            description="The type is your own word for this level, such as region, branch or crew."
            submitLabel={team ? 'Save' : 'Add team'}
            isProcessing={form.processing}
            error={form.errors.parent_id ?? fieldError(form.errors, 'team')}
            onSubmit={() =>
                form.submit(team ? update(team.id) : store(), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <FormField id="team-name" label="Name" error={form.errors.name}>
                <Input
                    {...controlProps('team-name', form.errors.name)}
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    maxLength={100}
                    required
                />
            </FormField>
            <FormField id="team-type" label="Type" error={form.errors.type}>
                <Input
                    {...controlProps('team-type', form.errors.type)}
                    value={form.data.type}
                    onChange={(event) =>
                        form.setData('type', event.target.value)
                    }
                    list="team-types"
                    maxLength={50}
                    required
                />
                <datalist id="team-types">
                    {types.map((type) => (
                        <option key={type} value={type} />
                    ))}
                </datalist>
            </FormField>
        </FormDialog>
    );
}
