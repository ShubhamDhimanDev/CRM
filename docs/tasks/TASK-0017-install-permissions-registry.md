---
id: TASK-0017
title: Install spatie/laravel-permission and build the permission registry
type: task
status: done
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [14]
depends_on: [TASK-0013, TASK-0015]
created: 2026-12-10
updated: 2026-12-14
related: [REQ-0001, ADR-0009]
tags: [m0, platform, permissions, roles]
---

# TASK-0017: Install spatie/laravel-permission and build the permission registry

## Description

Install the approved `spatie/laravel-permission` (teams feature off) and build the permission registry, sync step and audited role Actions from the TASK-0003 DES (ADR-0009 sections 1, 2 and 6).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #14. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #64.

## Acceptance criteria

- [ ] The package is installed with the teams feature disabled; its migrations run on SQLite and MySQL. (Installed, teams off; migrate, rollback and re-migrate verified on SQLite only. MySQL 8 not available here, not run.)
- [x] Module providers declare permissions (name, label, description, group, scoped) in a registry; names not matching `<module-key>.<resource>.<ability>[.<scope>]` are rejected (unit test).
- [x] A sync Action creates missing permissions and never deletes existing ones; role Actions create, update and delete non-system roles, set the matrix and assign roles to users; each writes an audit entry.
- [x] The Owner role passes every check through `Gate::before`; the six default role templates exist after sync (feature tests).

## Implementation notes

- Files/areas: `composer.json`, `config/permission.php`, `app/Modules/Platform/`, `tests/Feature/Modules/Platform/`.
- Depends on: [TASK-0013](TASK-0013-scaffold-platform-module-arch-tests.md), [TASK-0015](TASK-0015-audit-log-writer.md).
- Direct per-user permissions are not used (ADR-0009 section 1).
- The disabled-module check is added to `Gate::before` by TASK-0018.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [x] Reviewed (link REV): [REV-0006](../reviews/REV-0006-task-0017-permissions-registry.md)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-11 - main session - unblocked: all dependencies `done` (TASK-0015 done); moved to `todo`.
- 2026-12-14 - backend-developer - started; moved to `in-progress`.
- 2026-12-14 - backend-developer - installed `spatie/laravel-permission` 8.6.1 (`^8.6`, plus `spatie/laravel-package-tools` 1.93.3); published config (teams off, `register_permission_check_method` off, models point at Platform `Role`/`Permission`) and the package migration, moved unchanged into `app/Modules/Platform/Database/Migrations`, plus a Platform migration adding `roles.label`, `description`, `is_system`. `php artisan migrate`, `migrate:rollback --step=2` and `migrate` passed on SQLite; `crm:permissions:sync` twice: first run created 12 permissions and 6 role templates, second run created nothing. Built the registry (`Contracts\PermissionRegistry`, `Data\PermissionDefinition`), `Actions\SyncPermissions` and `crm:permissions:sync`, role Actions (`CreateRole`, `UpdateRole`, `DeleteRole`, `UpdateRolePermissions`, `UpdateUserRoles`, all transactional and audited; `RefreshAuthorization` resets spatie's cache and bumps the authz version after commit), the Owner `Gate::before` rule (`Policies\PermissionGate`), `User` `HasRoles`, and the enforced morph map (`platform.user`, `platform.role`, `platform.permission`, merged). `RecordAudit` turns a morph-map violation into its "no morph alias" `LogicException`; its test now uses an unaliased model. Results: `php artisan test --compact` 345 passed / 1005 assertions (includes TASK-0016's in-flight tests); `vendor/bin/pint --dirty --format agent` passed; `composer types:check` 0 errors; `composer ci:check` passed (vp check, tsc, Pint, PHPStan, Pest); `composer audit` no advisories. MySQL not run (no MySQL 8 or Docker here). Moved to `in-review`.
- 2026-12-14 - qa-lead - reviewed in [REV-0006](../reviews/REV-0006-task-0017-permissions-registry.md): verdict GO WITH FOLLOW-UPS. Gate green: `php artisan test --compact` 407 passed / 1150 assertions, `composer types:check` 0 errors, `composer lint:check` passed, `composer ci:check` passed, `composer audit` clean; on SQLite `migrate:fresh`, rollback, reset and re-migrate passed and `crm:permissions:sync` run twice created 13 permissions and 6 templates, then nothing. Criterion 1 is met on SQLite only; MySQL 8 must be run before the M0 release (finding 3). Major follow-ups: delegated `platform.user.update` can grant the Admin role and `platform.role.update` can widen the actor's own role (finding 1, design decision for `software-architect`/`security-analyst` before TASK-0023/0024); queue workers keep spatie's in-memory permission map after a change (finding 2). Minor findings 4-7 for `project-manager` to place. Status left unchanged by request; ready to move to `done`.
- 2026-12-14 - backend-developer - fixed [REV-0006](../reviews/REV-0006-task-0017-permissions-registry.md) findings 2 and 7 (1 and 3-6 left as follow-ups). #2: new listener `Listeners/RefreshPermissionsForQueuedJob` (`JobProcessing`, discovered, `#[Singleton]`) reads the authorization version before each non-sync job and clears spatie's in-memory permission collection when it changed since the worker last loaded it; test `RefreshPermissionsForQueuedJobTest` runs two `queue:work --once` jobs on the database queue with a revoke from "another process" between them (DB row deleted, shared cache forgotten, version bumped) and failed before the fix (`[true, true]`), passes after (`[true, false]`). #7: `RefreshAuthorizationTest` (cache forgotten and version bumped only after commit, untouched on rollback, bumped on every change); `UpdateRolePermissionsTest` asserts the version bump on a change and none when nothing changes, `UpdateUserRolesTest` asserts the bump; `UpdateUserRolesTest` covers a deactivated Owner acting as Owner (refused). Results: `vendor/bin/pint --dirty --format agent` passed; `composer types:check` 0 errors; TASK-0017 and auth/settings tests 201 passed / 616 assertions; full `php artisan test --compact` 416 tests, 415 passed, 1 failed: `PaymentTermsSettingsTest` dataset "eight bank details at full length" (TASK-0016 in-flight settings code, not touched here). `composer ci:check` passed `vp check`, `tsc`, Pint and PHPStan and stopped at Pest on the same TASK-0016 test (one run also showed a `SettingsReaderTest` failure that did not repeat). Status stays `in-review`.
- 2026-12-14 - main session - moved to `done` on QA verdict GO WITH FOLLOW-UPS (REV-0006) after findings 2 and 7 were fixed. MySQL 8 run (criterion 1) is a release condition for TASK-0040. Finding 1 (delegated-permission escalation, a DES-0003 gap) must be decided by software-architect and security-analyst before TASK-0023/0024.
- 2026-12-14 - backend-developer - fixed [REV-0006](../reviews/REV-0006-task-0017-permissions-registry.md) finding 1 per the approved [DES-0003 amendment "Delegation limits"](../designs/DES-0003-authorization-visibility-audit.md#amendment-2026-12-14-delegation-limits), rules D1-D5, D7, D8 (D6 waits for TASK-0020's invitation Actions). New `Policies/AccessRules.php` (`lock()`, `actor()`, `ensureCanAssign()`, `ensureCanManageUser()`, `ensureCanManageRole()`, `ensureCanGrant()`; fresh database reads, refusals logged at `warning`) and `Data/HeldGrants.php` (`covers()`, `holdsRole()`). `PermissionDefinition` gains `managesAccess`; `PermissionRegistry::assertValid()` rejects a scoped or non-admin-default access-management declaration and `accessManagementNames()` lists them; `PlatformServiceProvider` flags `platform.user.update`, `platform.user.invite`, `platform.role.update`, `platform.team.update`. All five role Actions take the authorization lock as the first statement of their transaction, then check the actor (D7 tripwire, D1, fresh permission re-check); `UpdateUserRoles` and `UpdateRolePermissions` replace their Owner/Admin checks with D2-D4; `UpdateRole` refuses a key change for every role (D5, "The key of a role cannot be changed."); `RoleValidationRules` adds a case-insensitive distinct label rule (`lower(label) = lower(?)`). Messages and status codes as in the amendment's table. `PermissionGate.php` not touched (TASK-0018 in flight; its docblock note is left for later); `DefaultRole::isActiveOwner()` docblock notes that access Actions use `AccessRules`. The read-only UI helpers (`canManageUser()` and the rest) are not built; they belong with TASK-0023/0024. Tests: new `AccessRulesTest` (D1 dataset over the five Actions with a deactivated Admin and Owner; D7 `LogicException` dataset; D8 lock-first dataset via the query log, a stricter check than a spy; two fresh-read tests against a stale spatie cache) and `EscalationPathsTest` (probes a and b, the two-accomplice chain); D2-D5 tests added to `UpdateUserRolesTest`, `UpdateRolePermissionsTest`, `UpdateRoleTest`, `DeleteRoleTest`, `CreateRoleTest`; D7 registry tests in `PermissionRegistryTest`; every refusal asserts roles, grants, assignments and the audit row count are unchanged (`accessState()` helper in `tests/Pest.php`, next to `adminUser()`, `grantPermissions()`, `roleWithPermissions()`, `userWithPermissions()`, `registerAccessTestPermissions()`). Existing tests updated for the new rules (Admin actors now need their real grants; system-role key test now covers every role; the deactivated-Owner test moved to the D1 dataset). Results: `vendor/bin/pint --dirty --format agent` passed; `composer types:check` 0 errors; `php artisan test --compact` 534 passed / 1533 assertions (includes TASK-0018's in-flight tests); `composer ci:check` passed (vp check, tsc, Pint, PHPStan, Pest 534 passed). MySQL 8 two-session lock probe not run (no MySQL here; QA with REV-0006 finding 3). REV-0006 finding 1 row left for QA to re-verify. Status stays `done`.
- 2026-12-14 - qa-lead - re-verified [REV-0006](../reviews/REV-0006-task-0017-permissions-registry.md) finding 1 (section "Re-review 2026-12-14"): resolved for D1-D5, D7 and D8; D6 is deferred to TASK-0020 and the UI helpers to TASK-0023/0024. Re-review verdict GO WITH FOLLOW-UPS. Attacker probes found every path closed: (a), (b), the accomplice chain, scope widening, demoting Admins and Owners, the Admin role narrowed, deleting privileged roles, an Owner who also holds `admin`, and self-changes; refusals left state and audit unchanged, and the messages and codes match the amendment. Checks: 534 tests passed, `composer types:check` 0 errors, `composer lint:check` and `composer ci:check` passed, `crm:permissions:sync` idempotent after `migrate:fresh`. The MySQL 8 two-session lock probe was not run. New minor findings: R1 (the lock is not the first statement when an Action runs nested in a transaction that already read; fix with TASK-0020), R2 (lookalike role labels; SQLite and MySQL fold case differently), R3 (refusal log untested, PermissionGate docblock note missing). Status unchanged.
- 2026-12-14 - main session - REV-0006 finding 1 (delegation limits D1-D5, D7, D8) re-reviewed by qa-lead: GO WITH FOLLOW-UPS (R1-R3 minor). D6 lands with TASK-0020; UI helpers with TASK-0023/0024.

## Outcome

- **Package:** `spatie/laravel-permission` 8.6.1 (`composer.json` `^8.6`). `config/permission.php`: `teams` false, `register_permission_check_method` false (Platform owns the one `Gate::before`, DES-0003 A1), models `App\Modules\Platform\Models\Role` and `Permission`; everything else is the package default.
- **Migrations** (`app/Modules/Platform/Database/Migrations`): `2026_12_14_051940_create_permission_tables.php` (package migration, unchanged), `2026_12_14_051941_add_label_columns_to_roles_table.php`.
- **Registry:** `Contracts/PermissionRegistry.php` (singleton; `register`, `all`, `get`, `names`, `has`, `definitionOf`, `moduleOf`, `isValidName`), `Data/PermissionDefinition.php` (name, label, description, group, scoped, `defaultRoles`, `defaultScopes`), `Enums/VisibilityScope.php`. Platform declares its 12 Phase 1 permissions in `PlatformServiceProvider` (Admin by default).
- **Sync:** `Actions/SyncPermissions.php`, `Data/PermissionSyncResult.php`, `Console/Commands/SyncPermissionsCommand.php` (`php artisan crm:permissions:sync`). Creates missing role templates (`Enums/DefaultRole.php`) and permissions; grants declared defaults only when the permission or the role is new; reports orphans, never deletes (no `--prune`). Audited as `platform.permission.synced`.
- **Role Actions** (each transactional and audited): `CreateRole` (`platform.role.created`), `UpdateRole` (`platform.role.updated`), `DeleteRole` (`platform.role.deleted`), `UpdateRolePermissions` (`platform.role.permissions_changed`), `UpdateUserRoles` (`platform.user.roles_changed`); `Data/RoleData.php`, `Contracts/Concerns/RoleValidationRules.php`; `RefreshAuthorization` (spatie cache reset and `platform:authz-version` bump after commit).
- **Gate:** `Policies/PermissionGate.php` registered as `Gate::before`: active Owner allowed everything, registered names answered from roles, everything else left to policies. TASK-0018 adds the disabled-module step first.
- **Morph map:** `Relation::enforceMorphMap()` (merging) with `platform.user`, `platform.role`, `platform.permission`.
- **Other:** `App\Models\User` uses `HasRoles` and casts `deactivated_at`; `UserFactory::deactivated()`; `RoleFactory` (`system()`, `template()`), `PermissionFactory`; `tests/Pest.php` helper `userWithRole()`.
- **Tests:** `tests/Unit/Modules/Platform/PermissionRegistryTest.php`, `tests/Unit/Architecture/PermissionWritesTest.php`, `tests/Feature/Modules/Platform/{SyncPermissions,CreateRole,UpdateRole,DeleteRole,UpdateRolePermissions,UpdateUserRoles,PermissionGate,MorphMap}Test.php`; `RecordAuditTest.php` updated for the enforced morph map.
- **Not done:** MySQL 8 migration run; `--prune` for orphans (major releases only, ADR-0008).
