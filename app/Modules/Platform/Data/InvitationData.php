<?php

namespace App\Modules\Platform\Data;

/**
 * Who to invite and with which access, for `Actions\InviteUser` (DES-0003
 * "Users and invitations"). The roles and teams are assigned when the
 * invitation is accepted; the primary team is one of the teams.
 */
final readonly class InvitationData
{
    /**
     * @param  string  $email  The address the link is sent to; stored lower-cased and not editable on acceptance
     * @param  string|null  $name  Pre-filled on the acceptance page
     * @param  list<string>  $roleNames  Role keys the new user gets
     * @param  list<int>  $teamIds  Teams the new user joins
     * @param  int|null  $primaryTeamId  One of `$teamIds`; null only when `$teamIds` is empty
     */
    public function __construct(
        public string $email,
        public ?string $name = null,
        public array $roleNames = [],
        public array $teamIds = [],
        public ?int $primaryTeamId = null,
    ) {}

    /**
     * Builds the data from a validated invite request.
     *
     * @param  array{email: string, name?: string|null, roles?: list<string>|null, teams?: list<int|string>|null, primary_team_id?: int|string|null}  $validated
     */
    public static function fromValidated(array $validated): self
    {
        $primaryTeamId = $validated['primary_team_id'] ?? null;

        return new self(
            email: $validated['email'],
            name: $validated['name'] ?? null,
            roleNames: $validated['roles'] ?? [],
            teamIds: array_map(intval(...), $validated['teams'] ?? []),
            primaryTeamId: $primaryTeamId === null ? null : (int) $primaryTeamId,
        );
    }
}
