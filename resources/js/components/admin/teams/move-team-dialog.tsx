import { useForm } from '@inertiajs/react';
import { move } from '@/actions/App/Modules/Platform/Http/Controllers/Admin/TeamController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { controlProps, fieldError } from '@/lib/form-errors';
import { flattenTeamTree, indentedTeamName } from '@/lib/team-tree';
import type { TeamTreeNode } from '@/lib/team-tree';

const TOP_LEVEL = 'top';

type Props = {
    team: TeamTreeNode;
    /** The whole tree of active teams. */
    tree: TeamTreeNode[];
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Moves a team, with its sub-teams, under another team or to the top. */
export function MoveTeamDialog({ team, tree, onClose, onReturnFocus }: Props) {
    const form = useForm({ parent_id: team.parentId });
    const ownIds = flattenTeamTree([team]).map(({ id }) => id);
    const parents = flattenTeamTree(tree).filter(
        ({ id }) => !ownIds.includes(id),
    );
    const error =
        form.errors.parent_id ??
        fieldError(form.errors, 'name') ??
        fieldError(form.errors, 'team');

    return (
        <FormDialog
            title={`Move ${team.name}`}
            description="Its sub-teams move with it. Members of the teams above it can see its records when their role allows it."
            submitLabel="Move"
            isProcessing={form.processing}
            onSubmit={() =>
                form.submit(move(team.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <FormField id="team-parent" label="Under" error={error}>
                <Select
                    value={
                        form.data.parent_id === null
                            ? TOP_LEVEL
                            : String(form.data.parent_id)
                    }
                    onValueChange={(value) =>
                        form.setData(
                            'parent_id',
                            value === TOP_LEVEL ? null : Number(value),
                        )
                    }
                >
                    <SelectTrigger
                        {...controlProps('team-parent', error)}
                        className="w-full"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value={TOP_LEVEL}>
                            Nothing (top level)
                        </SelectItem>
                        {parents.map((parent) => (
                            <SelectItem
                                key={parent.id}
                                value={String(parent.id)}
                            >
                                {indentedTeamName(parent)}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </FormField>
        </FormDialog>
    );
}
