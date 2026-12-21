---
id: TASK-0020
title: Build invitation-only user administration
type: task
status: done
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [18]
depends_on: [TASK-0017, TASK-0019]
created: 2026-12-10
updated: 2026-12-21
related: [REQ-0001, ADR-0009]
tags: [m0, platform, users, invitations, auth]
---

# TASK-0020: Build invitation-only user administration

## Description

Switch off public self-registration and build user administration by invitation (REQ-0001 A3): invite, resend, revoke, deactivate, assign roles and teams, and protect the last Owner.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #18. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #64, A3.

## Acceptance criteria

- [x] `Features::registration()` is removed from `config/fortify.php`; `GET /register` returns 404; `tests/Feature/Auth/RegistrationTest.php` is updated to assert this.
- [x] An Owner or Admin invites a person by email with roles and teams; the invitation is a signed, expiring link; expired, revoked or used links are rejected (tests).
- [x] Accepting an invitation creates the user with a verified email and the invited roles and teams; invites, acceptances, deactivations and role changes are audited.
- [x] Deactivated users cannot log in; the last active Owner cannot be removed, deactivated or demoted (tests).

## Implementation notes

- Files/areas: `config/fortify.php`, `app/Modules/Platform/`, `tests/Feature/Auth/`, `tests/Feature/Modules/Platform/`.
- Depends on: [TASK-0017](TASK-0017-install-permissions-registry.md), [TASK-0019](TASK-0019-teams-record-visibility.md).
- The acceptance page UI is TASK-0025; the admin UI is TASK-0024.
- Read the `fortify-development` skill before changing Fortify features.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [x] Reviewed ([REV-0014](../reviews/REV-0014-task-0020-invitation-only-users.md))

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-17 - main session - unblocked: all dependencies `done`; moved to `todo`.
- 2026-12-18 - backend-developer - started (status `in-progress`); read DES-0003 (users and invitations, delegation limits D1-D8), ADR-0009 and REV-0006 R1.
- 2026-12-18 - backend-developer - fixed REV-0006 R1: `AccessRules` refuses a user's access Action nested in a transaction that did not open with the authorization lock (`LogicException`); nested Actions reuse the outer lock; tests in `AccessRulesTest`.
- 2026-12-18 - backend-developer - built invitations, deactivation, sign-in blocking and the admin endpoints; removed self-registration and self-service account deletion. A first run had 1188 of 1189 passing: `SecurityTest` failed at the second `public/build` was rebuilt by parallel work ("Unable to locate font CSS file"). The re-run of `tests/Feature/Auth tests/Feature/Settings tests/Feature/Modules/Platform tests/Unit` passed: 1190 tests, 3686 assertions. Pint passed on this task's paths. `composer types:check`: 5 errors, none in this task's files (parallel tasks). `npx tsc --noEmit` and `vp check` on the three changed pages: clean. Not run on MySQL. Status `in-review`.
- 2026-12-21 - backend-developer - fixed REV-0014 findings 1-4. (1) `DeactivateUser` replaces the remember-me token and deletes the user's `sessions` rows (`database` session driver only). (2) `AccessRules` wording corrected: it enforces that the outermost transaction took the lock, not that nothing ran before it. (3) `InviteUser` and `ResendInvitation` send the email in `DB::afterCommit()`. (4) Tests added for the remember-me cookie, the 2FA challenge and the password reset of a deactivated user. The tests for 1-3 failed before the fix; those for 4 passed at once, as the behaviour was already right. `tests/Feature/Auth tests/Feature/Settings tests/Feature/Modules/Platform`: a first run had 18 failures in install, upgrade, pack and brand image tests while parallel work was editing files; the re-run passed, 1111 tests, 3506 assertions. Pint passed on this task's paths. `composer types:check`: 1 error, not in this task's files (`ScheduledAction.php:101`). Not run on MySQL.
- 2026-12-21 - main session - moved to `done` on QA verdict GO WITH FOLLOW-UPS (REV-0014) after the findings were fixed; main session reran the gate: 1508 tests pass, static analysis, style and type checks clean.

## Outcome

**Built**

- Actions: `InviteUser`, `ResendInvitation`, `RevokeInvitation`, `AcceptInvitation`, `DeactivateUser`, `ReactivateUser`. Data checks shared by the invitation Actions are in `Policies/InvitationRules`; the last-Owner guard moved from `UpdateUserRoles` to `AccessRules`.
- `Models/Invitation` (morph alias `platform.invitation`) with a factory, and the queued, encrypted `InvitationNotification`. No new migration; the table is from TASK-0014.
- Sign-in of deactivated users is refused for password, two-factor and passkey (`FortifyServiceProvider`); `EnsureUserIsActive` in the `web` group ends open sessions.
- Removed: `Features::registration()`, `CreateNewUser`, the register page and links; `profile.destroy`, `ProfileDeleteRequest` and the delete-account component (DES-0003 A6: users are never deleted).

**Routes**

| Method and URI                                         | Name                           | Access                    |
| ------------------------------------------------------ | ------------------------------ | ------------------------- |
| POST `/admin/platform/invitations`                     | `platform.invitations.store`   | `platform.user.invite`    |
| POST `/admin/platform/invitations/{invitation}/resend` | `platform.invitations.resend`  | `platform.user.invite`    |
| DELETE `/admin/platform/invitations/{invitation}`      | `platform.invitations.destroy` | `platform.user.invite`    |
| PUT `/admin/platform/users/{user}/roles`               | `platform.users.roles.update`  | `platform.user.update`    |
| PUT `/admin/platform/users/{user}/teams`               | `platform.users.teams.update`  | `platform.user.update`    |
| POST `/admin/platform/users/{user}/deactivate`         | `platform.users.deactivate`    | `platform.user.update`    |
| POST `/admin/platform/users/{user}/reactivate`         | `platform.users.reactivate`    | `platform.user.update`    |
| GET `/invitations/{token}`                             | `platform.invitations.show`    | guest, 10 a minute per IP |
| POST `/invitations/{token}`                            | `platform.invitations.accept`  | guest, 10 a minute per IP |

**For TASK-0025.** `GET /invitations/{token}` renders `auth/accept-invitation`, which does not exist yet, so the emailed link fails in the browser until then. Props: `token: string`, `invitation: { email, name: string | null, expiresAt: ISO string } | null`, `message: string | null`, `passwordRules: string`. The form posts `name`, `password` and `password_confirmation`; link errors come back under `token`.

**Audit events:** `platform.invitation.sent`, `.resent`, `.revoked`, `.accepted`; `platform.user.deactivated`, `.reactivated`; role and team changes as before.

**Tests:** `InviteUserTest`, `ResendInvitationTest`, `RevokeInvitationTest`, `AcceptInvitationTest`, `InvitationAccessRulesTest`, `InvitationNotificationTest`, `DeactivateUserTest`, `Admin/UserAdminEndpointsTest`, `Auth/DeactivatedUserTest` (new); `AccessRulesTest`, `RegistrationTest`, `ProfileUpdateTest` (changed; the two account-deletion tests are replaced by one that proves it is gone).

**Notes for review**

- "Signed link" in the acceptance criteria is built as DES-0003 A7 decides: a random token stored as a hash, not a signed URL.
- The controller, not `AcceptInvitation`, signs the new user in.
- Open: an invitation without roles is allowed (DES-0003 is silent).
