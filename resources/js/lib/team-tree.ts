import type { TeamSummary } from '@/types';

export type TeamTreeNode<TTeam extends TeamSummary = TeamSummary> = TTeam & {
    /** 1 for a team at the top. */
    depth: number;
    children: TeamTreeNode<TTeam>[];
};

/**
 * The given teams as a tree, in the given order. A team whose parent is not
 * among them (an archived or filtered-out parent) is placed at the top.
 */
export function buildTeamTree<TTeam extends TeamSummary>(
    teams: TTeam[],
): TeamTreeNode<TTeam>[] {
    const ids = new Set(teams.map(({ id }) => id));

    function childrenOf(
        parentId: number | null,
        depth: number,
    ): TeamTreeNode<TTeam>[] {
        return teams
            .filter((team) =>
                parentId === null
                    ? team.parentId === null || !ids.has(team.parentId)
                    : team.parentId === parentId,
            )
            .map((team) => ({
                ...team,
                depth,
                children: childrenOf(team.id, depth + 1),
            }));
    }

    return childrenOf(null, 1);
}

/** The tree as a list, every team followed by its sub-teams. */
export function flattenTeamTree(nodes: TeamTreeNode[]): TeamTreeNode[] {
    return nodes.flatMap((node) => [node, ...flattenTeamTree(node.children)]);
}

/** A team name indented by its depth, for select options. */
export function indentedTeamName({ name, depth }: TeamTreeNode): string {
    return `${'\u2003'.repeat(depth - 1)}${name}`;
}
