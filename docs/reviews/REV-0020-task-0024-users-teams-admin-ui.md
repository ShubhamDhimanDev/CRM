---
id: REV-0020
title: QA review - TASK-0024 Users and teams admin UI
type: review
kind: qa
status: resolved
verdict: GO WITH FOLLOW-UPS
owner: qa-lead
created: 2026-12-21
updated: 2026-12-21
related:
    [
        TASK-0024,
        TASK-0019,
        TASK-0020,
        REV-0014,
        PLAN-0001,
        REQ-0001,
        DES-0003,
        ADR-0009,
    ]
tags: [m0, admin, users, teams, invitations, ui, authorization]
---

# REV-0020: QA review - TASK-0024 Users and teams admin UI

## Scope

[TASK-0024](../tasks/TASK-0024-users-teams-admin-ui.md), uncommitted on `dev`
on top of `6c2aaf8`, checked against
[DES-0003](../designs/DES-0003-authorization-visibility-audit.md) (D1-D8 and
D9 in the amendment of 2026-12-21).

- Server: `AccessRules`, `TeamTree`, `TeamList`, `UserDirectory`, the user and
  team controllers and their Form Requests, the three invitation Actions,
  routes and menu items
- Frontend: the users and teams pages, `components/admin/{users,teams}`, the
  shared dialog, row menu and pagination, `lib/team-tree.ts`
- Tests: the page, endpoint and invitation tests changed with this task

The REV-0019 fixes in the same working tree were not reviewed again.

## Checks run

The probes were temporary Pest files on the in-memory SQLite database, removed
afterwards.

| Check                               | Command                                                                               | Result                                                                                                                                                                                                               |
| ----------------------------------- | ------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Tests                               | `php artisan test --compact --parallel --processes=4`                                 | Passed: 1547 tests, 5366 assertions                                                                                                                                                                                  |
| Larastan                            | `vendor/bin/phpstan analyse --no-progress --memory-limit=2G`                          | Passed: 0 errors                                                                                                                                                                                                     |
| Pint                                | `vendor/bin/pint --test`                                                              | Passed                                                                                                                                                                                                               |
| Frontend check                      | `npm run check`                                                                       | Passed: format, no lint warnings or errors                                                                                                                                                                           |
| Types                               | `npm run types:check`                                                                 | Passed                                                                                                                                                                                                               |
| Offered changes against the Actions | Probe: 570 comparisons, 5 actors, 14 target users, 10 invitations, 4 teams, all roles | User, role, team and revoke flags always agree with the Actions. Resend is too generous in three cases (finding 4)                                                                                                   |
| Query count                         | Probe: 1 against 21 users, roles, teams and invitations                               | 15 queries both times                                                                                                                                                                                                |
| Query-string input                  | Probe: arrays, negative, huge and text ids, bad pages, broken UTF-8                   | Two inputs break the page (finding 1); the rest is handled                                                                                                                                                           |
| Last row of the last page           | Probe: deactivate a user, revoke an invitation                                        | Empty page (finding 2)                                                                                                                                                                                               |
| Stale page                          | Probe: Inertia requests in production mode                                            | 403 with the rule's sentence, plain 404 (see Notes)                                                                                                                                                                  |
| Team tree                           | Probe: depth, moving with a sub-team, archived parent, archived membership            | As designed                                                                                                                                                                                                          |
| Not checked                         | -                                                                                     | No browser session: layout, dark mode, real focus movement, keyboard and screen reader were judged from code only. MySQL 8, real email and two requests at the same moment were not run. `npm run build` was not run |

## Findings

No Blocker or Major findings.

| #   | Severity | Finding                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  | Location                                                                                                                                                                    | Owner                                 | Fix task         | Status   |
| --- | -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------- | ---------------- | -------- |
| 1   | Minor    | **Two search values break the users page.** `?search[]=x` gives a 500 (`Array to string conversion`). `?search=%FF` (broken UTF-8) gives a 200 without page data, so the browser shows a blank page. Both need a hand-made or damaged link. Fix: read the value with `string('search', '', strict: true)` and drop it when `mb_check_encoding()` fails; add both to the filter test.                                                                                                                                                                                                                                                                                                                                     | `app/Modules/Platform/Http/Controllers/Admin/UserController.php:42`                                                                                                         | backend-developer                     | - (PM to assign) | resolved |
| 2   | Minor    | **Emptying the last page hides the rest of the list.** With 26 open invitations, revoking the only one on page 2 returns to page 2, which is now empty: the whole "Open invitations" section disappears, although 25 are still open. With 26 active users and the Active filter, deactivating the only one on page 2 shows "25 people" above "Nobody matches this search.". The page links are hidden too, because one page is left. Fix: when the current page is past the last one, show the last page (or redirect to it), for both lists; add a test.                                                                                                                                                                | `app/Modules/Platform/Queries/UserDirectory.php:54`, `:93`; `resources/js/pages/platform/admin/users.tsx:53`, `:89`; `resources/js/components/admin/list-pagination.tsx:14` | backend-developer                     | - (PM to assign) | resolved |
| 3   | Minor    | **An invitation without a role can still be resent.** The approved rule is that every invitation needs a role. `InviteUser` checks it, `ResendInvitation` does not, and the page offers "Send again". The probe resent one as an Owner, an Admin and a custom role; each resend gives another 7 days. Only invitations sent before this rule are affected. DES-0003 says such an invitation can still be accepted and does not mention resending. Fix: refuse in `ResendInvitation` with "Choose at least one role.", set `canResend` to false, and state it in D9's section, or record there that resending is allowed.                                                                                                 | `app/Modules/Platform/Actions/ResendInvitation.php:66`; `app/Modules/Platform/Queries/UserDirectory.php:131`                                                                | software-architect, backend-developer | - (PM to assign) | resolved |
| 4   | Minor    | **"Send again" is offered where the server always refuses.** This happens, for Owners too, when an invited role was deleted, an invited team was archived, or the email now has an account. Access stays safe: the server refuses and the reason shows on the row. But the menu item can never work, and only revoking helps. The role case comes from `?? true`, which is right for revoking and wrong for resending. Fix: for `canResend`, treat an unknown role and an archived team as not allowed. The email case may stay with the error.                                                                                                                                                                          | `app/Modules/Platform/Queries/UserDirectory.php:131`, `:146`                                                                                                                | backend-developer                     | - (PM to assign) | resolved |
| 5   | Minor    | **Field errors in the dialogs are easy to miss.** After a failed submit, nothing moves the focus to the wrong field, and the errors of email, name, type and parent have no live region, so a screen reader hears nothing. The invite dialog scrolls, with the email at the top and the button at the bottom, so on a phone "A user with this email already exists." can be out of view and the button seems to do nothing. This is the gap REV-0019 finding 4 closed on the invitation page. Judged from code, not seen in a browser. Fix: in `FormDialog`, focus the first `[aria-invalid="true"]` control after an error. The role and team groups do not set `aria-invalid`, but they already announce their errors. | `resources/js/components/admin/form-dialog.tsx:63`; `resources/js/components/admin/form-field.tsx:47`                                                                       | frontend-developer                    | - (PM to assign) | resolved |
| 6   | Minor    | **The teams page does not list members.** DES-0003 says `platform.team.view` shows "the tree and each team's members", and the role matrix describes it as "See the team tree and team members.". The page shows only a number, and the link to the members needs `platform.user.view`. Someone with only the team permission never sees who is in a team. Fix: list the members' names, or change the design and the permission description to match.                                                                                                                                                                                                                                                                   | `resources/js/components/admin/teams/team-node.tsx:73`; `app/Modules/Platform/Providers/PlatformServiceProvider.php:408`                                                    | software-architect                    | - (PM to assign) | resolved |
| 7   | Minor    | **The member count and its link disagree.** The teams page counts active members, but the link lists deactivated ones too. A team with one active and one deactivated member shows "1 person" and opens a list headed "2 people". Fix: add `status: 'active'` to the link.                                                                                                                                                                                                                                                                                                                                                                                                                                               | `resources/js/components/admin/teams/team-node.tsx:73`; `app/Modules/Platform/Queries/TeamList.php:21`                                                                      | frontend-developer                    | - (PM to assign) | resolved |
| 8   | Minor    | **Test gaps.** No test covers findings 1-4 or a second page of invitations. The query-count test adds only users with one shared role, so an N+1 in the invitations, roles or teams would pass; the probe found none today. The flags are compared with fixed values, not with what the Actions do, so the two can drift apart unnoticed. Fix: extend the query-count test, and add one test that runs the Actions for a few actors and targets and compares the result with the flags.                                                                                                                                                                                                                                  | `tests/Feature/Modules/Platform/Admin/UsersPageTest.php:177`, `:210`                                                                                                        | tester                                | - (PM to assign) | resolved |

## Areas checked and clean

- **`ensureCanManageUser` refactor:** same checks, same order (D4, Owner, all
  D2 roles, then D3), same messages, same log entries.
- **Offered changes:** users with several roles, no roles, custom roles,
  permissions no longer in code, and deactivated Owners, Admins and viewers all
  match. Whoever may change a user's roles can see every role that user holds,
  so a save never drops a hidden role.
- **D9:** resend checks the person resending, accept checks the inviter again,
  both inside the lock on fresh data. An inviter who left the team, or whose
  team moved away, is refused. A non-Owner in no team can invite only without a
  team. Archived teams are refused.
- **Exposure:** with only `platform.user.view`, no invitations and no roles to
  assign are sent. With only `platform.team.view`, no person is sent. A user
  viewer does get the names, types and sizes of all teams, which the list and
  its filter need.
- **Errors:** every error key an Action can return has a place in its dialog
  or row, including `roles` and `user` for the last Owner.
- **MySQL 8, by reading only:** the `lower() like ... escape '!'` search, the
  `case` ordering and the subqueries are standard SQL.

## Notes

- **D9 can be stepped around by moving a team.** Someone with
  `platform.team.update` (the default Admin has it) can move another team under
  their own and then invite into it; the probe did so. DES-0003 already accepts
  that this permission widens what its holder sees, so this is not a finding.
  "What D9 does not cover" names only `UpdateUserTeams`; add this case, because
  it belongs to the same open decision.
- **Stale page:** a 403 is a bare "403 Forbidden" page with the rule's
  sentence, which Inertia shows over the open dialog. DES-0003 accepts the 403
  page and leaves a toast as an option. A 404 is nearly impossible, because
  users, teams and invitations are never deleted.
- An archived sub-team still counts towards the 5 levels. A team whose only
  sub-team is archived cannot move under a fourth-level team, and the page does
  not show why. The rule comes from TASK-0019.
- On SQLite, names with accents match only in the same letter case. MySQL does
  not have this limit, so only local development is affected.

## Test quality

Good. The page tests check exact props, the delegation cases are a readable
dataset with the shown reason, and refused invitations compare the full state
before and after. Each team route has a 403, an invalid-input and a success
case. The gaps are in finding 8. The project has no browser or component tests,
so dialogs and focus rest on the main session's manual run.

## Acceptance criteria coverage (QA)

| Criterion                                                                                                       | Code                                                   | Test                                                                                | Status                                                     |
| --------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------ | ----------------------------------------------------------------------------------- | ---------------------------------------------------------- |
| Invite with roles and teams, resend, revoke, deactivate, reactivate                                             | `users.tsx`, `UserController`, `InvitationController`  | `UsersPageTest`, `UserAdminEndpointsTest`, `InviteUserTest`, `ResendInvitationTest` | Met (findings 2-4)                                         |
| Create, rename, move and delete (archive) teams in a tree with a type label; manage members with a primary team | `teams.tsx`, `TeamController`, `user-teams-dialog.tsx` | `TeamControllerTest`, `UserAdminEndpointsTest`                                      | Met; members are managed on the users page (findings 6, 7) |
| Last-Owner errors are shown clearly                                                                             | `user-roles-dialog.tsx`, `user-row.tsx`                | `DeactivateUserTest`, `UpdateUserRolesTest` for the errors and their messages       | Met by code; the display was not seen                      |
| Server errors show per field; `npm run check` and `npm run types:check` pass                                    | `form-field.tsx`, `form-dialog.tsx`                    | `TeamControllerTest`, `UserAdminEndpointsTest`; both commands rerun                 | Met (finding 5)                                            |

The two approved rules: "at least one role" holds for new invitations but not
for resending an old one (finding 3); "only into their own teams", sub-teams
included, holds.

## Verdict

**GO WITH FOLLOW-UPS.** The server rules hold, nothing found lets anyone gain
access, and the full gate passes.

- Fix findings 1-4 soon; they are small and in the same two files, plus
  `ResendInvitation`.
- Findings 5-8 are for `project-manager` to place. Finding 6 needs a decision
  first.

The task status was left `in-review`; the main session updates the task and
the board together.

## Resolution log

- 2026-12-21 - Review written; findings 1-8 open.
- 2026-12-21 - main session: findings 1-8 fixed. 1: a search that is not
  readable text is ignored. 2: a page past the end shows the last page, for
  users and invitations. 3: `ResendInvitation` refuses an invitation without a
  role, and DES-0003 D9 says so. 4: "Send again" is hidden for a missing role,
  a deleted role or an archived team; the email case stays with its message.
  5: `FormDialog` moves the focus to the first refused field, or to the first
  checkbox of a refused group. 6: the teams page names each team's active
  members, as DES-0003 already said, so the design is unchanged. 7: the link
  opens active members only. 8: tests added for 1-4, the flags are compared
  with the real endpoints, and the query count now covers roles, teams and
  invitations. The move-a-team note is in DES-0003. Findings 2, 5 and 6 were
  seen working in the browser; no screen reader was used. Review resolved.
