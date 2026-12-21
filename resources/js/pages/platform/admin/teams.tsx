import { Head } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { index } from '@/actions/App/Modules/Platform/Http/Controllers/Admin/TeamController';
import { TeamFormDialog } from '@/components/admin/teams/team-form-dialog';
import { TeamNode } from '@/components/admin/teams/team-node';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { buildTeamTree } from '@/lib/team-tree';
import type { TeamsPageProps } from '@/types';

export default function Teams({
    teams,
    movableTeamIds,
    maxDepth,
    can,
}: TeamsPageProps) {
    useAdminBreadcrumbs('Teams', index());

    const [isAdding, setIsAdding] = useState(false);
    const addButton = useRef<HTMLButtonElement>(null);
    const tree = buildTeamTree(teams.filter(({ isArchived }) => !isArchived));
    const archived = teams.filter(({ isArchived }) => isArchived);
    const types = [...new Set(teams.map(({ type }) => type))].sort();

    return (
        <>
            <Head title="Teams" />
            <div className="flex flex-wrap items-start justify-between gap-4">
                <Heading
                    variant="small"
                    title="Teams"
                    description="Branches, regions or crews. People can see the records of their teams and the teams under them when their role allows it."
                />
                {can.update && (
                    <Button
                        ref={addButton}
                        size="sm"
                        onClick={() => setIsAdding(true)}
                    >
                        Add a team
                    </Button>
                )}
            </div>

            {can.update &&
                teams.some(
                    ({ id, isArchived }) =>
                        !isArchived && !movableTeamIds.includes(id),
                ) && (
                    <p className="text-sm text-muted-foreground">
                        You can only move your own teams and the teams under
                        them.
                    </p>
                )}

            {tree.length > 0 ? (
                <ul className="space-y-2" aria-label="Teams">
                    {tree.map((team) => (
                        <TeamNode
                            key={team.id}
                            team={team}
                            tree={tree}
                            types={types}
                            maxDepth={maxDepth}
                            can={can}
                            movableTeamIds={movableTeamIds}
                            onGone={() => addButton.current?.focus()}
                        />
                    ))}
                </ul>
            ) : (
                <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                    There are no teams yet.
                </p>
            )}

            {archived.length > 0 && (
                <section className="space-y-2" aria-labelledby="archived-teams">
                    <h3 id="archived-teams" className="text-sm font-medium">
                        Archived teams
                    </h3>
                    <p className="text-sm break-words text-muted-foreground">
                        {archived.map(({ name }) => name).join(', ')}
                    </p>
                </section>
            )}

            {isAdding && (
                <TeamFormDialog
                    types={types}
                    onClose={() => setIsAdding(false)}
                    onReturnFocus={() => addButton.current?.focus()}
                />
            )}
        </>
    );
}
