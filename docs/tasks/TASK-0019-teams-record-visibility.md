---
id: TASK-0019
title: Implement the teams tree and own/team/all record visibility
type: task
status: done
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [16]
depends_on: [TASK-0014, TASK-0015, TASK-0017]
created: 2026-12-10
updated: 2026-12-17
related: [REQ-0001, ADR-0004, ADR-0009]
tags: [m0, platform, teams, visibility]
---

# TASK-0019: Implement the teams tree and own/team/all record visibility

## Description

Implement teams, branches and regions as Platform data and the shared visibility service (ADR-0009 sections 3 and 4) that every module's policies and list queries will use.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #16. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #64.

## Acceptance criteria

- [x] Audited Actions create, update, move and delete teams (tree via `parent_id`) and manage memberships with one primary team per user.
- [x] `RecordVisibility` decides own/team/all for a user, a permission prefix and a record; team scope includes descendant teams; the widest scope across roles wins (unit and feature tests).
- [x] A Platform trait and contract give models `visibleTo($user, '<module>.<resource>.view')` as a local scope (never a global scope).
- [x] Visible team IDs are cached per user and invalidated when membership or the tree changes (test).
- [x] Reusable Pest helpers assert that an `own` user cannot see another user's record and a `team` user cannot see another team's record.

## Implementation notes

- Files/areas: `app/Modules/Platform/`, `tests/Feature/Modules/Platform/`, `tests/Pest.php` helpers only if needed.
- Depends on: [TASK-0014](TASK-0014-platform-foundation-migrations.md), [TASK-0015](TASK-0015-audit-log-writer.md), [TASK-0017](TASK-0017-install-permissions-registry.md).
- Teams are not tenancy: no global scopes, no team ID in cache keys or job context (ADR-0004).

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [x] Reviewed ([REV-0008](../reviews/REV-0008-task-0019-teams-record-visibility.md))

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-14 - main session - unblocked: all dependencies `done` (TASK-0016 and TASK-0017 done); moved to `todo`.
- 2026-12-15 - backend-developer - started; status `in-progress`.
- 2026-12-15 - backend-developer - implemented the `Team` model and factory, the audited access Actions `CreateTeam`, `UpdateTeam`, `MoveTeam`, `ArchiveTeam` and `UpdateUserTeams` (D1, D2, D3, D4, D8 through `AccessRules`), the `HasVisibility` contract, the `AppliesVisibility` trait, the `RecordVisibility` contract with `Queries\RecordVisibilityResolver`, `Queries\TeamTree` (cached tree and visible team ids) and the visibility Pest helpers. "Delete" is archiving (DES-0003 A6). Team Actions added to the shared access-Action dataset in `AccessRulesTest`; `accessState()` now also covers teams, memberships and primary teams. Results: my tests and `tests/Unit/Architecture` 168 passed, `tests/Unit/Modules/Platform/TeamTreeTest.php` 11 passed; Pint on my files passed; `composer types:check` has no errors in my files (4 remaining errors are in other developers' files: `StoreBrandImage`, `StoreBrandImageRequest`, `HasCustomFields`); `npm run types:check` passed; full `php artisan test --compact` 827 passed, 11 failed and 1 errored, all in other developers' in-flight areas (Automation and Notifications modules in the module lists, `automation.run.view` in `SyncPermissionsTest`, custom field tests); `composer ci:check` stopped at `npm run check` on another developer's task file (`TASK-0037`). Narrow `trait.unused` ignore added to `phpstan.neon` for `AppliesVisibility` until the first scoped model uses it (same approach as TASK-0015). Status `in-review`.
- 2026-12-15 - qa-lead - reviewed in [REV-0008](../reviews/REV-0008-task-0019-teams-record-visibility.md): verdict GO WITH FOLLOW-UPS. Full suite 972 passed, task tests 143 passed, `composer types:check` 0 errors, `composer lint:check` and `composer ci:check` passed. Open: finding 1 (Major, stale visible team ids after a membership change race, reproduced; fix with a test before the first M1 model uses `AppliesVisibility`), finding 2 (Minor, `platform.team.update` vs `platform.user.update` for memberships; architect decision before TASK-0020). Status left for the main session to move per the parallel-review brief.
- 2026-12-17 - backend-developer - fixed REV-0008 finding 1 (stale team visibility after a membership change): `Queries/TeamTree.php` now keys each user's cached visible ids by a per-user member version (`platform:teams:member-version:{userId}`) as well as the tree version, reads both versions before the database, and replaces the member version after commit instead of forgetting the entry, so a reader that loaded old memberships writes under versions nothing reads again. This also changes the design's visible-id cache key to `platform:teams:visible:{treeVersion}:{memberVersion}:{userId}`. New test in `tests/Feature/Modules/Platform/TeamTreeTest.php` interleaves a reader with `UpdateUserTeams` (the change commits between the reader's `team_user` read and its cache write); it fails with the old forget-only invalidation and passes with the fix. Finding 2 left for the architect. Results: Pint on my two files fixed; `composer types:check` passed (0 errors); `php artisan test --compact` 1000 passed, 1 failed (`BrandImageUploadTest`, another developer's in-flight brand files); `npm run types:check` passed; `npm run check` (first step of `composer ci:check`) failed on three other developers' admin settings pages (`business.tsx`, `payment-terms.tsx`, `regional.tsx`). Status stays `in-review`.
- 2026-12-17 - backend-developer - applied the DES-0003 amendment 2026-12-17 "Who changes a user's teams" (REV-0008 finding 2; user approval relayed by the main session): `UpdateUserTeams` now requires `platform.user.update` instead of `platform.team.update` (D1-D4, D7, D8 unchanged); the `platform.team.update` description is now "Create, rename, move and archive teams." in `PlatformServiceProvider`. `UpdateUserTeamsTest`: a holder of only `platform.team.update` is refused (403, state and audit unchanged); a holder of `platform.user.update` within D3 is allowed. The `AccessRulesTest` row needed no change (its actors, an Admin and an Owner, hold `platform.user.update`). Results: Pint on my two files fixed; affected tests 73 passed; `composer types:check` passed (0 errors); `npm run types:check` passed; `php artisan test --compact` 1003 passed; `composer ci:check` stopped at `npm run check` on another developer's task file (`TASK-0033`). Status stays `in-review`.
- 2026-12-17 - main session - moved to `done` on QA verdict GO WITH FOLLOW-UPS (REV-0008) after the review's major findings were fixed; main session reran the gate: 1003 tests pass, `composer ci:check` passes. Remaining findings are follow-ups listed in REV-0008.

## Outcome

Handed to review 2026-12-15.

**Files (new):** `app/Modules/Platform/Models/Team.php`, `Database/Factories/TeamFactory.php`, `Actions/CreateTeam.php`, `Actions/UpdateTeam.php`, `Actions/MoveTeam.php`, `Actions/ArchiveTeam.php`, `Actions/UpdateUserTeams.php`, `Contracts/HasVisibility.php`, `Contracts/RecordVisibility.php`, `Contracts/Concerns/AppliesVisibility.php`, `Contracts/Concerns/TeamValidationRules.php`, `Data/TeamData.php`, `Data/UserTeamsData.php`, `Events/TeamMembershipChanged.php`, `Queries/TeamTree.php`, `Queries/RecordVisibilityResolver.php` (all under `app/Modules/Platform/`).

**Files (changed):** `app/Modules/Platform/Providers/PlatformServiceProvider.php` (morph alias `platform.team`; scoped `TeamTree` and `RecordVisibility`), `app/Models/User.php` (`primary_team_id` docblock and integer cast), `tests/Pest.php` (`accessState()` covers teams; visibility helpers), `tests/Feature/Modules/Platform/AccessRulesTest.php` (team Actions in the dataset), `phpstan.neon` (narrow `trait.unused` ignore).

**Audit events:** `platform.team.created`, `platform.team.updated`, `platform.team.moved`, `platform.team.archived`, `platform.user.teams_changed`.

**Routes:** none (admin UI is a later task).

**Tests:** `tests/Feature/Modules/Platform/CreateTeamTest.php`, `UpdateTeamTest.php`, `MoveTeamTest.php`, `ArchiveTeamTest.php`, `UpdateUserTeamsTest.php`, `RecordVisibilityTest.php`, `AppliesVisibilityTest.php`, `TeamTreeTest.php`, `Fixtures/Visibility/VisibleRecord.php`; `tests/Unit/Modules/Platform/TeamTreeTest.php`.

**Pest helpers for other modules:** `assertOwnScopeHidesOtherUsersRecords($permission, $makeRecord)` and `assertTeamScopeHidesOtherTeamsRecords($permission, $makeRecord)`, where `$makeRecord(User $owner, Team $team)` creates a scoped record.
