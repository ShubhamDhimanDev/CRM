---
id: REV-0014
title: QA review - TASK-0020 Invitation-only user administration
type: review
kind: qa
status: resolved
verdict: GO WITH FOLLOW-UPS
owner: qa-lead
created: 2026-12-18
updated: 2026-12-21
related:
    [TASK-0020, TASK-0024, TASK-0025, PLAN-0001, REQ-0001, DES-0003, ADR-0009]
tags: [m0, platform, users, invitations, auth, security]
---

# REV-0014: QA review - TASK-0020 Invitation-only user administration

## Scope

[TASK-0020](../tasks/TASK-0020-invitation-only-user-admin.md), checked
against [DES-0003](../designs/DES-0003-authorization-visibility-audit.md)
(A6, A7, "Users and invitations", D1-D8) and finding R1 of
[REV-0006](REV-0006-task-0017-permissions-registry.md). The change was
uncommitted on `dev` (last commit `f5a93b0`), in one tree with four other
tasks. [TASK-0027](../tasks/TASK-0027-crm-install-upgrade-pack-loader.md) is
reviewed in [REV-0015](REV-0015-task-0027-install-upgrade-packs.md).

- `app/Modules/Platform/Actions/{InviteUser,ResendInvitation,RevokeInvitation,AcceptInvitation,DeactivateUser,ReactivateUser,UpdateUserRoles}.php`
- `Policies/{AccessRules,InvitationRules}.php`, `Models/Invitation.php`,
  `Notifications/InvitationNotification.php`,
  `Http/Middleware/EnsureUserIsActive.php`, the invitation and user
  controllers and requests, `routes/web.php`
- `app/Providers/FortifyServiceProvider.php`, `config/fortify.php`,
  `ProfileController`, and the login, welcome and profile pages

Probes were a temporary Pest folder, deleted afterwards.

## Checks run

| Check               | Command                                                                                                       | Result                                                                                                                                                    |
| ------------------- | ------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Targeted tests      | `php artisan test --compact` on `tests/Feature/Auth`, `tests/Feature/Settings` and both tasks' Platform tests | Passed: 244 tests, 958 assertions                                                                                                                         |
| Full gate           | `composer ci:check`                                                                                           | Not run by this review. The main session reported 1392 tests passing and all linters clean                                                                |
| Login throttle      | Probe: 7 logins each for a deactivated user (right password) and an unknown email                             | Both answer 429 from the sixth request                                                                                                                    |
| Login timing        | Probe: wrong password for a known and an unknown email                                                        | 219/209 ms and 218/212 ms: Fortify's `Timebox` also wraps the custom callback                                                                             |
| Remember-me cookie  | Probe: deactivated user with a valid cookie                                                                   | Redirected to login, signed out, token rotated                                                                                                            |
| 2FA race            | Probe: deactivated between the password and the challenge                                                     | The challenge signs in, but the next request signs out before any page is served                                                                          |
| Password reset      | Probe: deactivated user with a valid reset token                                                              | The user stays signed out                                                                                                                                 |
| Token in audit log  | Probe: invite, accept, search every audit row                                                                 | No token, token hash or password                                                                                                                          |
| Nested lock (R1)    | Probe: access Action inside a transaction that read first                                                     | Refused (`LogicException`)                                                                                                                                |
| Dangling references | Search for the deleted files, classes and routes in `app`, `resources/js`, `routes`, `tests`, `config`        | None                                                                                                                                                      |
| Not checked         | -                                                                                                             | MySQL 8 locking, real mail, a real passkey device, the acceptance page in a browser (it is [TASK-0025](../tasks/TASK-0025-invitation-acceptance-page.md)) |

## Review notes

- **Escalation:** invite, resend and revoke apply D1-D3 on fresh data inside
  the lock. Acceptance re-checks the inviter's state, permission and grants
  against the roles' current grants, plus archived teams. Every refusal
  writes nothing (tested by comparing full state).
- **Tokens:** 40 random characters, stored as SHA-256, single use, 7 days.
  Resend replaces the hash. The queue payload is encrypted (tested). The
  token is in the URL path, so it appears in web server access logs. That
  follows from the route DES-0003 chose.
- **Double acceptance:** the authorization lock is the first statement and
  the invitation row is locked after it, so a second request reads
  `accepted_at`. The unique `users.email` index is a second guard. This was
  read in code, not run on MySQL.
- **Last Owner:** `UpdateUserRoles` and `DeactivateUser` share
  `hasAnotherActiveOwner()`, which uses locking reads after the lock.
- **Deactivated sign-in message:** shown only after a correct password, so it
  does not reveal accounts.

## Findings

| #   | Severity | Finding                                                                                                                                                                                                                                                                                                                                                                                                                           | Location                                                                             | Owner             | Fix task         | Status   |
| --- | -------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------ | ----------------- | ---------------- | -------- |
| 1   | Minor    | Deactivation leaves the remember-me token and the `sessions` rows in place. A device that makes no request while the user is deactivated is signed in again after reactivation. Probe: the old remember cookie opened `/dashboard` (200) after deactivate and reactivate. This matters when an account is deactivated because a device was lost. Fix: rotate `remember_token` and delete the user's sessions in `DeactivateUser`. | `app/Modules/Platform/Actions/DeactivateUser.php:65`                                 | backend-developer | - (PM to assign) | resolved |
| 2   | Minor    | The R1 guard checks that the lock was taken in the outermost transaction, not that it was the first statement, which is what its comments and exception say. Probe: a transaction that read `roles`, then called `lock()` itself, then `InviteUser`, was accepted. No code does this today. Fix: correct the wording, or also check that nothing ran before the lock.                                                             | `app/Modules/Platform/Policies/AccessRules.php:92`                                   | backend-developer | - (PM to assign) | resolved |
| 3   | Minor    | The invitation email is sent after the Action's own transaction, not after the outermost commit. Probe: an outer transaction that took the lock, invited and then rolled back left no invitation but sent the email, so the link is dead. No caller nests today. Fix: send in `DB::afterCommit()` in both Actions.                                                                                                                | `app/Modules/Platform/Actions/InviteUser.php:105`; `Actions/ResendInvitation.php:94` | backend-developer | - (PM to assign) | resolved |
| 4   | Minor    | Test gaps: the remember-me cookie of a deactivated user, deactivation between the password and the 2FA challenge, and password reset while deactivated. All behave correctly in the probes, but no test protects them.                                                                                                                                                                                                            | `tests/Feature/Auth/DeactivatedUserTest.php`                                         | tester            | - (PM to assign) | resolved |

## Questions for the architect or user

- **Teams are not limited by delegation.** A non-Owner holding
  `platform.user.invite` and a `team`-scoped permission can invite someone
  with the same role into a team the inviter is not in. The new user would
  then see that team's records, which the inviter cannot. A probe confirmed
  the invitation is created. The code follows DES-0003, which limits roles but
  not teams, and only an Owner can grant `platform.user.invite`. DES-0003 also
  says a group never exceeds its members' grants, which this breaks. Accept it
  in the design, or limit invited teams to those the inviter can see?
- **Invitations without roles** are allowed, and DES-0003 is silent. The new
  user can sign in but holds no permission. This is harmless, but the form in
  [TASK-0024](../tasks/TASK-0024-users-teams-admin-ui.md) should at least warn.

## Test quality

Good. The D6 re-check has a dataset of six changes made after the invitation
was sent, each compared against the full state. The lock-first rule is tested
for all three invitation Actions. Endpoint tests cover guests, missing
permissions, and refusals shown under the field. The two account-deletion
tests were replaced because DES-0003 A6 removes the feature.

## Acceptance criteria coverage (QA)

| Criterion                                                                                                   | Code                                                                     | Test                                                                                                               | Status                                                        |
| ----------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------- |
| Registration removed; `GET /register` is 404                                                                | `config/fortify.php`                                                     | `RegistrationTest`                                                                                                 | Met                                                           |
| Owner or Admin invites with roles and teams; the link expires; expired, revoked and used links are rejected | `InviteUser`, `ResendInvitation`, `RevokeInvitation`, `AcceptInvitation` | `InviteUserTest`, `ResendInvitationTest`, `RevokeInvitationTest`, `AcceptInvitationTest`, `UserAdminEndpointsTest` | Met. The link is a stored random token, not a signed URL (A7) |
| Acceptance creates a verified user with the invited roles and teams; everything is audited                  | `AcceptInvitation`, `UpdateUserRoles`, `UpdateUserTeams`                 | `AcceptInvitationTest`, `DeactivateUserTest`                                                                       | Met                                                           |
| Deactivated users cannot log in; the last active Owner is protected                                         | `FortifyServiceProvider`, `EnsureUserIsActive`, `AccessRules`            | `DeactivatedUserTest`, `DeactivateUserTest`                                                                        | Met (concurrency read in code, not run on MySQL)              |

## Verdict

**GO WITH FOLLOW-UPS.** Every criterion is met, no escalation through roles
was found, and REV-0006 R1 is fixed for nested Actions. Nothing must be fixed
before the commit.

- Finding 1 should be fixed before the first client install.
- Findings 2-4 are for `project-manager` to place.
- The emailed link does not work in a browser until TASK-0025 ships the page,
  so no install can onboard users before then.

The task status was left `in-review`; the main session updates the task and
the board together.

## Resolution log

- 2026-12-18 - Review written; findings 1-4 open.
- 2026-12-21 - backend-developer: findings 1-4 fixed with tests. Finding 2 by
  correcting the wording: the guard enforces that the outermost transaction
  took the lock, not that nothing ran before it. Main session: checked the fixes and reran the gate, 1508 tests pass.
