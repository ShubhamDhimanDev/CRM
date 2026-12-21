---
id: REV-0006
title: QA review - TASK-0017 spatie/laravel-permission and the permission registry
type: review
kind: qa
status: open
verdict: GO WITH FOLLOW-UPS
owner: qa-lead
created: 2026-12-14
updated: 2026-12-21
related: [TASK-0017, PLAN-0001, ADR-0009, DES-0003, REQ-0001]
tags: [m0, platform, permissions, roles, authorization]
---

# REV-0006: QA review - TASK-0017 spatie/laravel-permission and the permission registry

## Scope

[TASK-0017](../tasks/TASK-0017-install-permissions-registry.md), checked
against [ADR-0009](../decisions/ADR-0009-authorization-roles-permissions-visibility.md)
sections 1, 2 and 6 and
[DES-0003](../designs/DES-0003-authorization-visibility-audit.md) (A1, A2,
A3, A9, A10, "Permission registry", "Roles", "Gate order", architecture
tests). The change was uncommitted on `dev` at review time.

- `composer.json`/`composer.lock` (`spatie/laravel-permission` 8.6.1,
  `spatie/laravel-package-tools`), `config/permission.php`
- `app/Models/User.php` (`HasRoles`, `deactivated_at` cast),
  `database/factories/UserFactory.php`, `tests/Pest.php` (`userWithRole()`)
- Platform: `Actions/{SyncPermissions,CreateRole,UpdateRole,DeleteRole,UpdateRolePermissions,UpdateUserRoles,RefreshAuthorization}.php`,
  `Contracts/PermissionRegistry.php`, `Contracts/Concerns/RoleValidationRules.php`,
  `Data/{PermissionDefinition,PermissionSyncResult,RoleData}.php`,
  `Enums/{VisibilityScope,DefaultRole}.php`, `Models/{Role,Permission}.php`,
  `Policies/PermissionGate.php`, `Console/Commands/SyncPermissionsCommand.php`,
  factories, migrations `2026_12_14_051940` and `2026_12_14_051941`,
  `Actions/RecordAudit.php` (morph-violation change), provider
- Tests: `tests/Unit/Modules/Platform/PermissionRegistryTest.php`,
  `tests/Unit/Architecture/PermissionWritesTest.php`,
  `tests/Feature/Modules/Platform/{SyncPermissions,CreateRole,UpdateRole,DeleteRole,UpdateRolePermissions,UpdateUserRoles,PermissionGate,MorphMap}Test.php`,
  `RecordAuditTest.php`

No UI or routes, so no browser walk-through. `.ai/rules` does not exist.
Behaviour was probed with a temporary Pest file (shared with REV-0005),
deleted afterwards; `git status` showed no extra files.

## Checks run

| Check                   | Command                                                                                                 | Result                                                                                                                                                                    |
| ----------------------- | ------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Tests (full suite)      | `php artisan test --compact`                                                                            | Passed: 407 tests, 1150 assertions (architecture tests included)                                                                                                          |
| Static analysis         | `composer types:check`                                                                                  | Passed: 0 errors (Larastan level 7)                                                                                                                                       |
| PHP formatting          | `composer lint:check`                                                                                   | Passed                                                                                                                                                                    |
| CI mirror               | `composer ci:check` (PowerShell)                                                                        | Passed: `vp check` (170 files, no lint warnings in 64 files), `tsc --noEmit`, Pint, Larastan 0 errors, Pest 407 passed                                                    |
| Dependencies            | `composer audit`                                                                                        | No security vulnerability advisories                                                                                                                                      |
| Package migration       | `diff` against `vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub` | Identical                                                                                                                                                                 |
| Migrations (SQLite)     | `migrate:fresh`; `migrate:rollback --step=2`; `migrate`; `migrate:reset`; `migrate`                     | All passed; both new migrations roll back and re-run                                                                                                                      |
| Migrations (MySQL 8)    | -                                                                                                       | **Not run**: no MySQL 8 or Docker here, and CI (`.github/workflows/tests.yml`) has no MySQL job                                                                           |
| Sync twice              | `php artisan crm:permissions:sync` (x2, then again after the reset)                                     | Run 1: 13 permissions, 6 role templates, default grants to 2 roles (`admin`, `accounts`); one `platform.permission.synced` entry. Run 2: nothing created, nothing audited |
| Escalation probes       | Temporary Pest probes                                                                                   | Non-Owner with `platform.user.update` made another user Admin; holder of `platform.role.update` widened their own role (finding 1). Deactivated Owner refused as actor    |
| Worker permission cache | Probe: check, revoke in "another process" (DB change + shared cache forget), scope reset, check         | **Still allowed** after the revoke (finding 2)                                                                                                                            |

`npm run check:fix` and `npm run check` were run after the review files
were written (see the task activity log).

## Review notes

- **Package config:** teams off, `register_permission_check_method` off
  (Platform owns the one `Gate::before`, A1), events off, wildcards off,
  role and permission names not shown in exceptions, models point at
  Platform `Role`/`Permission`, cache on the default store (24 h). Right
  for the design.
- **Registry:** names `<module-key>.<resource>.<ability>` (with `ext-`
  module keys), scope words refused as abilities, duplicates refused,
  scoped/unscoped defaults checked, scoped declarations expand to `.own`,
  `.team`, `.all` (unit tests).
- **Sync (A2):** only adds; default grants only where the permission or the
  role is new; an admin's revoke is not re-granted; orphans reported, never
  deleted; idempotent (verified twice on SQLite).
- **Gate order (A1):** active Owner first, then registered names answered
  from roles with `checkPermissionTo` (a declared but unsynced name returns
  false, not an exception), otherwise `null` so policies decide. An
  undeclared name stored in the DB grants nothing (tested). TASK-0018 adds
  the disabled-module step in front.
- **Role rules:** system roles keep their key and cannot be deleted; only an
  Owner edits a system role, grants or revokes `owner`, or changes the
  Admin column; the Owner column is read-only; nobody changes their own
  roles; roles held by a user cannot be deleted (row locked). Last-Owner
  guard locks the Owner assignments with `lockForUpdate` before counting
  (MySQL locking reads see the latest committed rows, so two concurrent
  removals cannot both pass); deactivated Owners do not count; a
  deactivated Owner cannot act as Owner (tested for the gate, probed for
  `UpdateUserRoles`).
- **Cache invalidation:** `RefreshAuthorization` forgets spatie's cache and
  bumps `platform:authz-version` after commit, so a rollback leaves both
  alone and no request rebuilds the cache from uncommitted rows.
- **Morph map (A9):** enforced and merging; `platform.user`,
  `platform.role`, `platform.permission`; `model_has_roles` stores
  `platform.user` (tested). Fortify is unaffected: sessions, passkeys
  (`user_id` FK) and 2FA use no polymorphic columns, notifications are
  mail-only, and the auth suite passes. `RecordAudit` now reports an
  unaliased subject with its own "no morph alias" message.
- **Architecture tests:** spatie classes only in Platform and `User`;
  spatie write methods only in Platform (scan test, with its own self-test).

## Findings

| #   | Severity | Finding                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      | Location                                                                                                                                   | Owner                                                        | Fix task                           | Status                                                     |
| --- | -------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------ | ---------------------------------- | ---------------------------------------------------------- |
| 1   | Major    | Privilege escalation through delegated admin permissions (design gap; the code matches DES-0003). (a) A non-Owner holding `platform.user.update` can give the Admin role to any other user: probe with a custom `hr` role made an accomplice Admin, who then holds `platform.role.update`. (b) A holder of `platform.role.update` can add any declared permission to a role they hold themselves: probe widened the actor's own role to `platform.commerce_settings.update`. With the default templates only Admin holds these permissions, so nothing escalates until an Admin delegates them. Suggest DES-0003 rules: only an Owner grants or revokes a system role (`admin` too); nobody changes the grants of a role they hold. **Re-checked 2026-12-14 (qa-lead):** fixed per the approved DES-0003 amendment "Delegation limits", rules D1-D5, D7 and D8 (`Policies/AccessRules.php`, `Data/HeldGrants.php`, the five role Actions). Probes (a) and (b), the accomplice chain, scope widening, demoting Admins and Owners, deleting a privileged role and self-changes are all refused, and state and audit stay unchanged. D6 (invitations) is deferred to TASK-0020 and the UI helpers to TASK-0023/0024, as designed. New minor follow-ups are listed under "Re-review 2026-12-14". | `app/Modules/Platform/Actions/UpdateUserRoles.php:58-63`; `app/Modules/Platform/Actions/UpdateRolePermissions.php:49-57`; DES-0003 "Roles" | software-architect, security-analyst, then backend-developer | TASK-0017 (fix); D6 with TASK-0020 | resolved                                                   |
| 2   | Major    | Long-running queue workers keep spatie's in-memory permission map for their whole life. `RefreshAuthorization` forgets the shared cache, but the `PermissionRegistrar` singleton in each worker keeps its loaded collection, and the worker's scope reset does not touch it (probe: still allowed after a revoke elsewhere). Any job that checks permissions (exports, imports, M1+) would use stale grants until the worker restarts. Fix: call `PermissionRegistrar::clearPermissionsCollection()` on `JobProcessing` (like `ApplyBrandConfigToQueuedJob`); add a worker test.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                             | `app/Modules/Platform/Actions/RefreshAuthorization.php:32-38`; new listener                                                                | backend-developer                                            | - (PM to assign)                   | open                                                       |
| 3   | Minor    | Acceptance criterion 1 is half verified: the migrations ran, rolled back and re-ran on SQLite only; MySQL 8 was not run and CI has no MySQL job. The package migration is the unchanged upstream stub and the added columns are plain, so the risk is low, but the criterion needs a MySQL 8 run before the M0 release (or a MySQL job in CI).                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               | `app/Modules/Platform/Database/Migrations/2026_12_14_0519*.php`; `.github/workflows/tests.yml`                                             | database-engineer, devops-engineer                           | - (PM to assign)                   | open                                                       |
| 4   | Minor    | Known, for the architect: sync recreates any missing non-system template (`manager`, `agent`, `field_technician`, `accounts`) with its default grants on every run. A template an Admin deleted comes back on the next upgrade, and because `UpdateRole` lets a non-system template's key change, renaming `agent` to `sales_agent` produces a second, fresh `agent`. Decide whether templates are created only at install (or remembered as seeded).                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        | `app/Modules/Platform/Actions/SyncPermissions.php:77-90`; `UpdateRole.php:46-50`                                                           | software-architect                                           | - (PM to assign)                   | open                                                       |
| 5   | Minor    | The gate answers role permissions for a deactivated non-Owner (only the Owner rule checks `deactivated_at`). DES-0003 relies on sign-in blocking and an `EnsureUserIsActive` middleware (TASK-0020); until then a deactivated Admin with a live session keeps access. TASK-0020 should also cover queued work acting for a deactivated user.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                 | `app/Modules/Platform/Policies/PermissionGate.php:33-34`                                                                                   | backend-developer (TASK-0020)                                | TASK-0020                          | open (sign-in and sessions fixed; queued work not checked) |
| 6   | Minor    | Spatie's model events and `givePermissionTo()` forget the shared cache inside the transaction; `RefreshAuthorization` forgets it again after commit, which covers most cases. A cache rebuild that starts before the commit and writes after the after-commit forget still keeps old grants for up to 24 h (same race as REV-0005 finding 1b). Low likelihood; consider a shorter `permission.cache.expiration_time` or a version-keyed rebuild.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                             | `config/permission.php` (`cache.expiration_time`); `RefreshAuthorization.php`                                                              | backend-developer                                            | - (PM to assign)                   | open                                                       |
| 7   | Minor    | Test gaps: `RefreshAuthorization` is untested (no test that `platform:authz-version` is bumped after commit and left alone on rollback, A10); "makes a new grant effective on the next check" passes without it, because spatie's `givePermissionTo()` already resets the in-process registrar; no test that a deactivated Owner cannot grant `owner` as actor (the probe confirms the behaviour). Global helper functions in test files: same pattern as REV-0005 finding 8.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                | `tests/Feature/Modules/Platform/UpdateRolePermissionsTest.php:108-116`; `UpdateUserRolesTest.php`                                          | tester                                                       | - (PM to assign)                   | open                                                       |

## Test quality

Good. The registry tests are unit tests of pure logic with clear datasets.
Each role Action test asserts the database state and the exact audit diff,
and every refusal asserts that nothing changed. The gate tests cover the
Owner across a registered permission, a denying ability and an undefined
one, a deactivated Owner, an undeclared stored permission and a
non-registered ability left to its own rule. The morph-map test checks the
stored alias. Sync tests cover idempotence, orphans, revoked defaults and
upgrade-added permissions. Gaps are listed in finding 7.

## Acceptance criteria coverage (QA)

| Criterion                                                                                                                                            | Code                                                                                                    | Test                                                                                                                            | Status                                                   |
| ---------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------- |
| Package installed with teams off; migrations run on SQLite and MySQL                                                                                 | `composer.json`, `config/permission.php`, two migrations                                                | Full suite on SQLite; manual migrate/rollback/re-migrate on SQLite                                                              | Partly met: SQLite verified, MySQL 8 not run (finding 3) |
| Module providers declare permissions (name, label, description, group, scoped) in a registry; bad names rejected (unit test)                         | `PermissionRegistry`, `PermissionDefinition`, provider declarations                                     | `PermissionRegistryTest`                                                                                                        | Met                                                      |
| Sync creates missing permissions, never deletes; role Actions create, update, delete non-system roles, set the matrix and assign roles; each audited | `SyncPermissions`, `CreateRole`, `UpdateRole`, `DeleteRole`, `UpdateRolePermissions`, `UpdateUserRoles` | `SyncPermissionsTest`, `CreateRoleTest`, `UpdateRoleTest`, `DeleteRoleTest`, `UpdateRolePermissionsTest`, `UpdateUserRolesTest` | Met (escalation rules need a design decision, finding 1) |
| The Owner passes every check through `Gate::before`; the six default role templates exist after sync (feature tests)                                 | `PermissionGate`, `DefaultRole`, `SyncPermissions`                                                      | `PermissionGateTest`, `SyncPermissionsTest`; manual sync run                                                                    | Met                                                      |

## Verdict

**GO WITH FOLLOW-UPS.** Criteria 2-4 are met and criterion 1 is met on
SQLite; the gate is green (407 tests, Larastan 0 errors,
`composer ci:check` and `composer audit` clean) and the sync is idempotent.
Conditions: finding 3 (MySQL 8 migration run) before the M0 release;
finding 1 decided by `software-architect` and `security-analyst` before
the roles and users admin screens (TASK-0023/0024) let anyone delegate
`platform.user.update` or `platform.role.update`; finding 2 fixed before
the first job that checks permissions. Findings 4-7 are follow-ups for
`project-manager` to place.

## Re-review 2026-12-14: finding 1 (delegation limits)

**Scope.** The fix for finding 1 against the approved
[DES-0003 amendment "Delegation limits"](../designs/DES-0003-authorization-visibility-audit.md#amendment-2026-12-14-delegation-limits)
(approved by the user 2026-12-14 with the recommended answer to all four
decisions):

- New: `app/Modules/Platform/Policies/AccessRules.php`, `Data/HeldGrants.php`
- Changed: `Data/PermissionDefinition.php` (`managesAccess`),
  `Contracts/PermissionRegistry.php` (D7 checks, `accessManagementNames()`),
  `Contracts/Concerns/RoleValidationRules.php` (label distinct, any case),
  `Actions/{UpdateUserRoles,UpdateRolePermissions,CreateRole,UpdateRole,DeleteRole}.php`,
  `Providers/PlatformServiceProvider.php` (four permissions flagged)
- Tests: `AccessRulesTest`, `EscalationPathsTest`, the updated role Action
  tests, `PermissionRegistryTest`, and the helpers in `tests/Pest.php`

D6 (invitations) is deferred to TASK-0020 and the read-only UI helpers to
TASK-0023/0024, as the amendment's knock-on table says. This is a
deferral, not a finding.

**Checks run (shared with [REV-0007](REV-0007-task-0018-module-registry-navigation.md)).**
`php artisan test --compact`: 534 passed, 1533 assertions.
`composer types:check`: 0 errors. `composer lint:check`: passed.
`composer ci:check` (PowerShell): passed. `migrate:fresh`, then
`crm:permissions:sync` twice: 13 permissions, 6 templates and 2 default
grants, then nothing. The MySQL 8 two-session lock probe was **not run**
(no MySQL; the Docker daemon is not running), so it stays with finding 3.

**Attacker probes (temporary Pest files, deleted afterwards):**

| Probe                                                                  | Result                                                                                                              |
| ---------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------- |
| (a) holder of `platform.user.update` makes an accomplice Admin         | 403 "Only an Owner may assign or remove the Admin role." (also in `EscalationPathsTest`)                            |
| (b) holder of `platform.role.update` widens a role they hold           | 403 "You cannot change a role you hold."                                                                            |
| Accomplice chain (Owner's delegate, then the delegate's accomplice)    | Delegate is capped at their own grants, cannot hand out access management or make Admins; accomplice can do nothing |
| Scope widening: `.team` holder assigns a role with `.all`              | 422 `roles` "...Not allowed: All viewer."; a role with `.own` is allowed                                            |
| Admin removes `admin` from another Admin / `owner` from the Owner      | 403 "Only an Owner may manage ..., who holds the Admin/Owner role."                                                 |
| Owner narrows the Admin role, then the Admin assigns a role holding it | 422 `roles` "...Not allowed: Exporter."                                                                             |
| Admin deletes a privileged custom role / the `admin` role              | 403 "Only an Owner may change the Team manager role." / 422 "A system role cannot be deleted."                      |
| Admin relabels a role to "ADMIN"                                       | 422 `label` "Another role already uses this label."                                                                 |
| Admin relabels to "Admin " (trailing space) or "Аdmin" (Cyrillic A)    | **Allowed** (finding R2)                                                                                            |
| Admin manages a role holding an undeclared stored name                 | 403 (D3 compares undeclared names by name, as the amendment says)                                                   |
| Owner who also holds `admin` edits or relabels `admin`                 | Allowed (D4 exemption; no deadlock), also tested                                                                    |
| Owner changes their own roles; Owner edits the Owner column            | 403 "You cannot change your own roles." / 422 Owner column read-only                                                |
| Refusal log                                                            | `warning` "Access change refused." with actor, Action and rule                                                      |
| Action nested in an outer transaction that read first                  | The lock is no longer the first statement (finding R1)                                                              |

**Rules verified in code and tests:**

- D1: `AccessRules::actor()` reads `deactivated_at` fresh. The dataset
  covers all five Actions, for an Admin and an Owner.
- D2: privileged means a system role, `owner`/`admin`, or a role granting a
  `managesAccess` name, read fresh. The checks cover assign and remove,
  managing a privileged user, changing, relabelling or deleting a
  privileged role, and granting or removing the four permissions. The Owner
  skips D2 and D3.
- D3: `HeldGrants::covers()` uses the widest scope held (`own` < `team` <
  `all`). It is checked on the role's current grants and on each granted or
  revoked name. Roles being removed are covered by the check on the
  target's current roles.
- D4: own roles are refused for everyone, before the transaction and again
  in `ensureCanManageUser()`. A held role is refused for non-Owners only.
- D5: the key is refused for every role. The label is checked with
  `lower(label) = lower(?)`.
- D7: the registry rejects a scoped or non-`admin` default `managesAccess`
  declaration. A null actor while signed in throws `LogicException`.
- D8: `lock()` is the first statement of every Action's transaction
  (query-log dataset). The lock is taken before the role row
  (`DeleteRole`) and before the Owner assignments (last-Owner guard), so
  there is one lock order. The actor, grants, roles and target are read
  from the database, and two tests run against a stale spatie cache.
- SQLite: `FOR UPDATE` is not emitted (seen in the query log). With
  `transaction_mode` DEFERRED and `busy_timeout` null, a concurrent writer
  fails with "database is locked" rather than writing on stale reads. This
  is acceptable for development only.
- Every refusal test asserts `accessState()` (roles, grants, assignments,
  audit row count) is unchanged.
- Messages and codes match the amendment table:
  `AuthorizationException` (403) for D1, D2, D3 user and role, D4 and the
  D8 permission re-check; `ValidationException` (422) under `roles`,
  `permissions`, `name` or `label`; `LogicException` for D7.

**New findings from the re-review:**

| #   | Severity | Finding                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      | Location                                                                                                                       | Owner                                                  | Fix task         | Status   |
| --- | -------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------ | ---------------- | -------- |
| R1  | Minor    | D8 holds only when the access Action opens the outermost transaction. `lock()` accepts any transaction level, so when an outer transaction has already read something (probe: `select count(*) from roles` ran before the lock), the lock is not the first statement. On MySQL the REPEATABLE READ snapshot then predates the lock, and the "fresh" reads in `AccessRules` can be stale. No caller nests today; TASK-0020's `AcceptInvitation` and user Actions will. Fix: remember per connection that the lock is held and refuse a nested call that did not take it first, or read grants with locking reads; add a test. | `app/Modules/Platform/Policies/AccessRules.php:53-64`                                                                          | backend-developer (with TASK-0020)                     | - (PM to assign) | resolved |
| R2  | Minor    | Distinct labels compare ASCII case only. "Admin " (trailing space; HTTP `TrimStrings` would trim it, but Actions called directly do not) and "Аdmin" with a Cyrillic A are accepted next to "Admin". SQLite's `lower()` folds only ASCII, while the MySQL collation also folds non-ASCII case and accents, so development and production disagree on non-ASCII labels. The amendment relies on UI badges for lookalikes. Fix: trim and Unicode-normalise labels (NFKC) before the check and storage, and make sure TASK-0023/0024 badge system and privileged roles.                                                         | `app/Modules/Platform/Contracts/Concerns/RoleValidationRules.php:40-57`                                                        | backend-developer; frontend-developer (TASK-0023/0024) | - (PM to assign) | open     |
| R3  | Minor    | Small gaps: the `warning` refusal log (the only trace of a refused change, because the audit row rolls back) is not asserted by any test; the self-change refusal in `UpdateUserRoles` happens before `AccessRules` and is not logged; `PermissionGate`'s docblock note that access Actions use `AccessRules` (amendment "Code changes") is still missing.                                                                                                                                                                                                                                                                   | `tests/Feature/Modules/Platform/AccessRulesTest.php`; `Actions/UpdateUserRoles.php:50-52`; `Policies/PermissionGate.php:10-31` | tester; backend-developer                              | - (PM to assign) | open     |

**Verdict on the fix: GO WITH FOLLOW-UPS.** Finding 1 is resolved for
D1-D5, D7 and D8. Every escalation path in the amendment's "Paths closed"
table that does not depend on D6 was probed or tested and is closed, and
refusals write nothing. R1 must be fixed with TASK-0020, before any access
Action runs nested. R2 and R3 are follow-ups. The condition on the original
verdict, that TASK-0023/0024 must not delegate `platform.user.update` or
`platform.role.update` until finding 1 is fixed, is now met for roles and
user roles. It still applies to invitations until TASK-0020 builds D6.

## Resolution log

- 2026-12-14 - Review written; findings 1-7 open.
- 2026-12-14 - Finding 1 re-verified (qa-lead): resolved for D1-D5, D7 and D8
  (D6 with TASK-0020); new minor findings R1-R3 open. Re-review verdict
  GO WITH FOLLOW-UPS.
- 2026-12-21 - Finding 1 (D6) and R1 closed by TASK-0020; see REV-0014.
