import { router } from '@inertiajs/react';
import { useState } from 'react';
import { index } from '@/actions/App/Modules/Platform/Http/Controllers/Admin/UserController';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    buildTeamTree,
    flattenTeamTree,
    indentedTeamName,
} from '@/lib/team-tree';
import type { TeamSummary, UserFilters as Filters } from '@/types';

const ANY = 'any';

type Props = {
    filters: Filters;
    teams: TeamSummary[];
};

/** Search and filters of the users list, kept in the page address. */
export function UserFilters({ filters, teams }: Props) {
    const [search, setSearch] = useState(filters.search);
    const options = flattenTeamTree(buildTeamTree(teams));

    function apply(changes: Partial<Filters>) {
        const next = { ...filters, search: search.trim(), ...changes };

        router.visit(
            index({
                query: {
                    ...(next.search ? { search: next.search } : {}),
                    ...(next.status ? { status: next.status } : {}),
                    ...(next.team ? { team: next.team } : {}),
                },
            }),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    return (
        <form
            role="search"
            className="grid gap-2"
            onSubmit={(event) => {
                event.preventDefault();
                apply({});
            }}
        >
            <div className="flex gap-2">
                <Input
                    type="search"
                    aria-label="Search by name or email"
                    placeholder="Search by name or email"
                    value={search}
                    maxLength={100}
                    onChange={(event) => setSearch(event.target.value)}
                />
                <Button type="submit" variant="secondary">
                    Search
                </Button>
            </div>
            <div className="grid gap-2 sm:grid-cols-2">
                <Select
                    value={filters.status ?? ANY}
                    onValueChange={(value) =>
                        apply({
                            status:
                                value === 'active' || value === 'deactivated'
                                    ? value
                                    : null,
                        })
                    }
                >
                    <SelectTrigger className="w-full" aria-label="Status">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value={ANY}>Everyone</SelectItem>
                        <SelectItem value="active">Active</SelectItem>
                        <SelectItem value="deactivated">Deactivated</SelectItem>
                    </SelectContent>
                </Select>
                {options.length > 0 && (
                    <Select
                        value={filters.team ? String(filters.team) : ANY}
                        onValueChange={(value) =>
                            apply({
                                team: value === ANY ? null : Number(value),
                            })
                        }
                    >
                        <SelectTrigger className="w-full" aria-label="Team">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ANY}>All teams</SelectItem>
                            {options.map((team) => (
                                <SelectItem
                                    key={team.id}
                                    value={String(team.id)}
                                >
                                    {indentedTeamName(team)}
                                    {team.isArchived && ' (archived)'}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                )}
            </div>
        </form>
    );
}
