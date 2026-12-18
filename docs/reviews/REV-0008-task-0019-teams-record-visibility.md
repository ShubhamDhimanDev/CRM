---
id: REV-0008
title: QA review - TASK-0019 Teams tree and own/team/all record visibility
type: review
kind: qa
status: open
verdict: GO WITH FOLLOW-UPS
owner: qa-lead
created: 2026-12-15
updated: 2026-12-15
related: [TASK-0019, PLAN-0001, ADR-0004, ADR-0009, DES-0003, REQ-0001]
tags: [m0, platform, teams, visibility, authorization]
---

# REV-0008: QA review - TASK-0019 Teams tree and own/team/all record visibility

## Scope

[TASK-0019](../tasks/TASK-0019-teams-record-visibility.md), checked against
[ADR-0009](../decisions/ADR-0009-authorization-roles-permissions-visibility.md)
sections 3 and 4 and [DES-0003](../designs/DES-0003-authorization-visibility-audit.md)
(A4, A5, A6, A10, "Record visibility", "Teams and users", and the approved
amendment 2026-12-14 "Delegation limits", in particular D1, D2, D4, D7 and
D8). The change was uncommitted on `dev` (last commit `e463472`) at review
time, built in parallel with five other tasks.

- Platform: `Models/Team.php`, `Database/Factories/TeamFactory.php`,
  `Actions/{CreateTeam,UpdateTeam,MoveTeam,ArchiveTeam,UpdateUserTeams}.php`,
  `Contracts/{HasVisibility,RecordVisibility}.php`,
  `Contracts/Concerns/{AppliesVisibility,TeamValidationRules}.php`,
  `Data/{TeamData,UserTeamsData}.php`, `Events/TeamMembershipChanged.php`,
  `Queries/{TeamTree,RecordVisibilityResolver}.php`,
  `Providers/PlatformServiceProvider.php` (morph alias, scoped bindings)
- Tests: `tests/Feature/Modules/Platform/{CreateTeam,UpdateTeam,MoveTeam,ArchiveTeam,UpdateUserTeams,RecordVisibility,AppliesVisibility,TeamTree,AccessRules}Test.php`,
  `tests/Unit/Modules/Platform/TeamTreeTest.php`,
  `Fixtures/Visibility/VisibleRecord.php`, and the `tests/Pest.php` helpers
  `accessState()`, `assertOwnScopeHidesOtherUsersRecords()`,
  `assertTeamScopeHidesOtherTeamsRecords()`, `assertVisibleRecords()`

No routes or pages (the teams admin UI is a later task), so no browser
walk-through. `.ai/rules` does not exist. Behaviour was probed with a
temporary Pest file in `tests/Feature/Modules/Platform/`, deleted afterwards.
The local development database was not touched (all probes ran on the
in-memory test database).

## Checks run

| Check                        | Command                                                                                           | Result                                                                                                                                                                                        |
| ---------------------------- | ------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Tests (full suite)           | `php artisan test --compact`                                                                      | Passed: 972 tests, 3003 assertions                                                                                                                                                            |
| Tests (this task)            | `vendor/bin/pest` on the 9 feature files above and `tests/Unit/Modules/Platform/TeamTreeTest.php` | Passed: 143 tests, 362 assertions                                                                                                                                                             |
| Static analysis              | `composer types:check`                                                                            | Passed: 0 errors (Larastan level 7)                                                                                                                                                           |
| PHP formatting               | `composer lint:check`                                                                             | Passed                                                                                                                                                                                        |
| CI mirror                    | `composer ci:check` (PowerShell)                                                                  | Passed: `vp check` (197 files formatted, no lint warnings in 88 files), `tsc --noEmit`, Pint, PHPStan 0 errors, Pest 972 passed (3003 assertions); run before these review files were written |
| Stale-cache race             | Probe: a reader computes a user's visible ids, the user is removed from all teams, then it caches | A later request still saw the removed team: `visibleTeamIds()` returned `[1]` after `UpdateUserTeams` had emptied the memberships (finding 1)                                                 |
| Empty matches in `visibleTo` | Probe: `team` scope on a model with no owner columns and no team column                           | `where 1 = 0`, 0 rows (correct)                                                                                                                                                               |
| Archived team membership     | Probe: `team` user who is a member of an archived team                                            | Records of the archived team stay visible (correct, DES-0003)                                                                                                                                 |

## Findings

| #   | Severity | Finding                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                              | Location                                                                                                                | Owner                                       | Fix task | Status |
| --- | -------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------- | ------------------------------------------- | -------- | ------ |
| 1   | Major    | **A membership change can leave stale visible team ids in the cache for up to a day.** `membershipsChanged()` only forgets `platform:teams:visible:{version}:{userId}` after commit. A request that read `team_user` before the commit and writes its `remember()` result after the forget puts the old ids back, under the current tree version, until the 24-hour TTL or the next tree change. Reproduced (probe above): a user removed from every team still reached the old team. A user removed from a branch could keep seeing its records, against REQ-0001 #64 "changes on the next request". Latent today (no model uses `AppliesVisibility` yet). Fix: version the key per user (rotate a `platform:teams:member-version:{userId}` token after commit and read it before the database read, as the tree version already does), or rotate the tree version on membership changes too. Add a test that interleaves a reader with the change, like the probe. | `app/Modules/Platform/Queries/TeamTree.php:92-98` (and `:63-74`)                                                        | backend-developer                           | -        | open   |
| 2   | Minor    | **Two permissions claim user memberships.** `UpdateUserTeams` requires `platform.team.update` ("Create, move and archive teams and change memberships"), while `platform.user.update` is labelled "Change users' roles and teams" and DES-0003 lists it as "(roles, teams, deactivate)". A holder of only `platform.user.update` is refused (tested). Both are access-management permissions (D2), so this is no escalation, but the admin UI (TASK-0023/0024) and TASK-0020's user Actions need one answer. Decide which permission governs memberships, then fix the other label and DES-0003, so TASK-0020 does not build a second membership path.                                                                                                                                                                                                                                                                                                               | `app/Modules/Platform/Actions/UpdateUserTeams.php:53`, `app/Modules/Platform/Providers/PlatformServiceProvider.php:342` | software-architect (then backend-developer) | -        | open   |

No other defects found. Checked and correct:

- **Scopes:** own (any owner column), team (own or a team in `visibleTeamIds`,
  descendants included, parents and siblings excluded), all, none
  (`1 = 0`); the widest scope across roles wins (dataset over one and two
  roles); the active Owner gets `All`; a deactivated user, Owner included,
  gets nothing; a switched-off module gives nothing, Owner included, the
  same way as the gate (`has()` and `isEnabled()`). `visibleTo` is a local
  scope, keeps its constraint inside a nested `where` when combined with
  `orWhere`, and handles empty owner columns, a null team column and an
  empty team list.
- **Archived teams:** their memberships and descendants stay visible
  (A6); no new members, sub-teams or primary team; existing archived
  memberships and primary team are kept on save.
- **Tree:** cycles refused (itself and descendants); depth checked with
  depth-of-parent plus height-of-subtree against `MAX_DEPTH` 5 on fresh
  parents; `depthOf()`/`heightOf()` stop on a corrupt cyclic tree; sibling
  names unique among active siblings in any letter case, serialised by the
  authorization lock taken first in every team Action.
- **Tree cache:** the tree version is a random token rotated after commit,
  read before the database read and memoised per request, so a reader racing
  a tree change only writes under the old version (no stale tree).
  `forgetScopedInstances()` is used in tests to model a new request.
- **D2/D4:** a non-Owner cannot change their own teams or primary team
  (join, leave, primary only), nor the teams of an Owner, an Admin or a
  holder of a role granting `platform.team.update`, nor of a user beyond
  their grants (D3); the Owner can change their own and others'. Every
  refusal asserts `accessState()` (roles, grants, assignments, teams,
  memberships, primary teams, audit row count) is unchanged. D1, D7 and D8
  are covered for all five team Actions in the shared `AccessRulesTest`
  dataset.
- **Audit:** `platform.team.created`, `.updated` (changed fields only),
  `.moved`, `.archived`, `platform.user.teams_changed` (changed keys only);
  no-op saves record nothing; `TeamMembershipChanged` is dispatched after
  commit with ids only.

## Acceptance criteria coverage (QA)

| Criterion                                                                                                    | Code                                                                                               | Test                                                                                                                        | Status                       |
| ------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------- | ---------------------------- |
| Audited Actions create, update, move and delete (archive) teams and manage memberships with one primary team | `Actions/{CreateTeam,UpdateTeam,MoveTeam,ArchiveTeam,UpdateUserTeams}.php`                         | `CreateTeamTest`, `UpdateTeamTest`, `MoveTeamTest`, `ArchiveTeamTest`, `UpdateUserTeamsTest`, `AccessRulesTest` (team rows) | Met                          |
| `RecordVisibility` decides own/team/all; team includes descendants; widest scope wins                        | `Contracts/RecordVisibility.php`, `Queries/RecordVisibilityResolver.php`                           | `RecordVisibilityTest`, `tests/Unit/Modules/Platform/TeamTreeTest.php`                                                      | Met                          |
| A trait and contract give models `visibleTo($user, '<module>.<resource>.view')` as a local scope             | `Contracts/HasVisibility.php`, `Contracts/Concerns/AppliesVisibility.php`                          | `AppliesVisibilityTest`                                                                                                     | Met                          |
| Visible team ids cached per user and invalidated when membership or the tree changes                         | `Queries/TeamTree.php`                                                                             | `tests/Feature/Modules/Platform/TeamTreeTest.php`                                                                           | Met, with a race (finding 1) |
| Reusable Pest helpers for own and team scope                                                                 | `tests/Pest.php` (`assertOwnScopeHidesOtherUsersRecords`, `assertTeamScopeHidesOtherTeamsRecords`) | `AppliesVisibilityTest` ("hides another user's records from an own user", "hides another team's records from a team user")  | Met                          |

## Verdict

**GO WITH FOLLOW-UPS.** All five criteria have code and tests; the full
suite, PHPStan and Pint pass. The D2/D4 refusals leave nothing changed.
Finding 1 is a real visibility race, but no model uses `visibleTo` yet, so
it has no effect today. Condition: finding 1 is fixed, with a test, before
the first M1 task that puts `AppliesVisibility` on a model (Contacts, Leads
or Pipelines). Finding 2 needs a decision before TASK-0020 and the users
admin UI.

## Resolution log

- 2026-12-15 - Review opened; findings 1-2 open.
