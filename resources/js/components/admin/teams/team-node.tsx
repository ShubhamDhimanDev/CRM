import { Link, useForm } from '@inertiajs/react';
import { useId, useRef, useState } from 'react';
import { destroy } from '@/actions/App/Modules/Platform/Http/Controllers/Admin/TeamController';
import { index as usersIndex } from '@/actions/App/Modules/Platform/Http/Controllers/Admin/UserController';
import { FormDialog } from '@/components/admin/form-dialog';
import { RowActions } from '@/components/admin/row-actions';
import type { RowAction } from '@/components/admin/row-actions';
import { MoveTeamDialog } from '@/components/admin/teams/move-team-dialog';
import { TeamFormDialog } from '@/components/admin/teams/team-form-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { fieldError } from '@/lib/form-errors';
import type { TeamTreeNode } from '@/lib/team-tree';
import type { TeamWithMembers } from '@/types';

type Props = {
    team: TeamTreeNode<TeamWithMembers>;
    tree: TeamTreeNode<TeamWithMembers>[];
    types: string[];
    maxDepth: number;
    can: { update: boolean; viewUsers: boolean };
    movableTeamIds: number[];
    /** Moves the focus to the page once the row is gone or moved. */
    onGone: () => void;
};

/** One team of the tree with its members and actions, then its sub-teams. */
export function TeamNode({
    team,
    tree,
    types,
    maxDepth,
    can,
    movableTeamIds,
    onGone,
}: Props) {
    const [dialog, setDialog] = useState<
        'add' | 'edit' | 'move' | 'archive' | null
    >(null);
    const [isShowingMembers, setIsShowingMembers] = useState(false);
    const membersId = useId();
    const menuButton = useRef<HTMLButtonElement>(null);
    const archiveForm = useForm({});

    const dialogProps = {
        onClose: () => setDialog(null),
        onReturnFocus: () =>
            menuButton.current ? menuButton.current.focus() : onGone(),
    };

    const actions: RowAction[] = [];

    if (can.update && team.depth < maxDepth) {
        actions.push({
            label: 'Add a team under it',
            onSelect: () => setDialog('add'),
        });
    }

    if (can.update) {
        actions.push({ label: 'Edit', onSelect: () => setDialog('edit') });

        if (movableTeamIds.includes(team.id)) {
            actions.push({
                label: 'Move',
                onSelect: () => setDialog('move'),
            });
        }

        actions.push({
            label: 'Archive',
            onSelect: () => {
                archiveForm.clearErrors();
                setDialog('archive');
            },
            isDestructive: true,
        });
    }

    const people =
        team.memberCount === 1 ? '1 person' : `${team.memberCount} people`;

    return (
        <li>
            <div className="rounded-lg border px-4 py-2">
                <div className="flex items-center justify-between gap-3">
                    <div className="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
                        <span className="font-medium break-words">
                            {team.name}
                        </span>
                        <Badge variant="outline">{team.type}</Badge>
                        {team.members.length > 0 ? (
                            <Button
                                variant="link"
                                className="h-auto p-0 text-muted-foreground underline hover:text-foreground"
                                aria-expanded={isShowingMembers}
                                aria-controls={membersId}
                                onClick={() =>
                                    setIsShowingMembers(!isShowingMembers)
                                }
                            >
                                {people}
                                <span className="sr-only"> in {team.name}</span>
                            </Button>
                        ) : (
                            <span className="text-sm text-muted-foreground">
                                {people}
                            </span>
                        )}
                    </div>
                    <RowActions
                        label={`Actions for ${team.name}`}
                        actions={actions}
                        triggerRef={menuButton}
                    />
                </div>
                <div
                    id={membersId}
                    hidden={!isShowingMembers}
                    className="mt-2 space-y-2 border-t pt-2 pb-1 text-sm"
                >
                    <ul className="space-y-1">
                        {team.members.map((member) => (
                            <li key={member.id} className="break-words">
                                {member.name}
                                {member.isManager && ' (manager)'}
                            </li>
                        ))}
                    </ul>
                    {can.viewUsers && (
                        <Link
                            href={usersIndex({
                                query: { team: team.id, status: 'active' },
                            })}
                            className="inline-block text-muted-foreground underline underline-offset-4 hover:text-foreground"
                        >
                            Open in Users
                            <span className="sr-only">: {team.name}</span>
                        </Link>
                    )}
                </div>
            </div>

            {team.children.length > 0 && (
                <ul
                    className="mt-2 ml-3 space-y-2 border-l pl-3 sm:ml-4 sm:pl-4"
                    aria-label={`Teams under ${team.name}`}
                >
                    {team.children.map((child) => (
                        <TeamNode
                            key={child.id}
                            team={child}
                            tree={tree}
                            types={types}
                            maxDepth={maxDepth}
                            can={can}
                            movableTeamIds={movableTeamIds}
                            onGone={onGone}
                        />
                    ))}
                </ul>
            )}

            {dialog === 'add' && (
                <TeamFormDialog parent={team} types={types} {...dialogProps} />
            )}
            {dialog === 'edit' && (
                <TeamFormDialog team={team} types={types} {...dialogProps} />
            )}
            {dialog === 'move' && (
                <MoveTeamDialog team={team} tree={tree} {...dialogProps} />
            )}
            {dialog === 'archive' && (
                <FormDialog
                    title={`Archive ${team.name}?`}
                    description="It takes no new members or sub-teams. Its members stay and keep seeing its records. An archived team cannot be brought back."
                    submitLabel="Archive"
                    isDestructive
                    isProcessing={archiveForm.processing}
                    error={fieldError(archiveForm.errors, 'team')}
                    onSubmit={() =>
                        archiveForm.submit(destroy(team.id), {
                            preserveScroll: true,
                            onSuccess: () => setDialog(null),
                        })
                    }
                    {...dialogProps}
                />
            )}
        </li>
    );
}
