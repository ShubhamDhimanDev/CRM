---
id: REV-0007
title: QA review - TASK-0018 Module registry, module enablement and server-built navigation
type: review
kind: qa
status: open
verdict: GO WITH FOLLOW-UPS
owner: qa-lead
created: 2026-12-14
updated: 2026-12-22
related:
    [TASK-0018, PLAN-0001, ADR-0009, DES-0001, DES-0002, DES-0003, REQ-0001]
tags: [m0, platform, modules, navigation, authorization]
---

# REV-0007: QA review - TASK-0018 Module registry, module enablement and server-built navigation

## Scope

[TASK-0018](../tasks/TASK-0018-module-registry-navigation.md), checked
against [ADR-0009](../decisions/ADR-0009-authorization-roles-permissions-visibility.md)
section 5, [DES-0001](../designs/DES-0001-module-map-phase-1.md) D6-D8
(dependency kinds), [DES-0002](../designs/DES-0002-platform-settings-admin-registries.md)
("Registries", S10, S11, "Branding delivery to the frontend" shared props,
"Modules page") and [DES-0003](../designs/DES-0003-authorization-visibility-audit.md)
(A1, A10, "Gate order"). The change was uncommitted on `dev` (last commit
`b5747be`) at review time, together with the REV-0006 finding 1 fix
(re-reviewed in [REV-0006](REV-0006-task-0017-permissions-registry.md)).

- Platform: `Contracts/{ModuleRegistry,NavigationRegistry}.php`,
  `Data/{NavigationItem,NavigationTree}.php`, `Data/Settings/ModuleSettings.php`,
  `Enums/NavigationArea.php`, `Actions/SetModuleEnabled.php`,
  `Events/{ModuleEnabled,ModuleDisabled}.php`, `Queries/PermissionNames.php`,
  `Http/Middleware/EnsureModuleEnabled.php`, `Policies/PermissionGate.php`
  (step 1), `Actions/UpdateSettings.php` (closure values),
  `Providers/PlatformServiceProvider.php`
- `app/Http/Middleware/HandleInertiaRequests.php`
- Tests: `tests/Feature/Modules/Platform/{ModuleRegistry,SetModuleEnabled,EnsureModuleEnabled,NavigationRegistry,SharedNavigationAndPermissions,PermissionGate}Test.php`,
  fixtures in `tests/Feature/Modules/Platform/Fixtures/`, `tests/Pest.php`
  (`registerFixtureModules()`)

No page or frontend change (TypeScript types and the sidebar come with
TASK-0021/0022), so no browser walk-through. `.ai/rules` does not exist.
Behaviour was probed with temporary Pest files in `tests/Feature/`, deleted
afterwards; `git status` showed no leftover files.

## Checks run

| Check                    | Command                                                                    | Result                                                                                                                                                                      |
| ------------------------ | -------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Tests (full suite)       | `php artisan test --compact`                                               | Passed: 534 tests, 1533 assertions                                                                                                                                          |
| Static analysis          | `composer types:check`                                                     | Passed: 0 errors (Larastan level 7)                                                                                                                                         |
| PHP formatting           | `composer lint:check`                                                      | Passed                                                                                                                                                                      |
| CI mirror                | `composer ci:check` (PowerShell)                                           | Passed: `vp check` (172 files formatted, no lint warnings in 64 files), `tsc --noEmit`, Pint, PHPStan 0 errors, Pest 534 passed                                             |
| Fresh install, sync x2   | `php artisan migrate:fresh`; `php artisan crm:permissions:sync` (twice)    | Run 1: 13 permissions, 6 role templates, default grants to 2 roles. Run 2: 0, 0, 0. One audit row in total                                                                  |
| Gate bypass probes       | Temporary Pest probes, Ledger fixture disabled                             | Registered permission and model/class arguments denied, Owner included. Allowed: undeclared `ledger.*` names, guest checks, `[User, LedgerEntry]` arguments (findings 1, 2) |
| Race on module switching | Probe: memoised reader says Invoicing off; row changed to on "elsewhere"   | `SetModuleEnabled('ledger', false)` refused with "Switch off Invoicing first" (decided on the locked row, not the memo)                                                     |
| Hard-dependency state    | Probe: stored `ledger => false`, Invoicing never switched (default on)     | `enabled()` = platform, invoicing, directory: Invoicing on while its hard dependency is off (finding 3)                                                                     |
| Other writers            | Probe: `UpdateSettings` on `ModuleSettings` directly                       | Guard applied, but the authorization version stayed 0 and no event was sent (finding 4)                                                                                     |
| Middleware order         | Probe: `can:` before `module:` vs `module:` before `can:`, module disabled | 403 vs 404 (finding 5)                                                                                                                                                      |
| Shared props             | Probe: Agent on `/dashboard`                                               | `navigation` holds only Dashboard and Settings, `auth.permissions` is `[]`, `modules` lists every enabled key                                                               |
| MySQL 8                  | -                                                                          | **Not run**: no MySQL here and the Docker daemon is not running (see REV-0006 finding 3)                                                                                    |

`npm run check:fix` and `npm run check` were run after the review files
were written (see the task activity log).

## Review notes

- **Ability to module mapping (gate step 1):** a registered permission maps
  by its module key only when that key is a registered module; otherwise
  the first argument (object or existing class name) maps by the longest
  registered root namespace, ending in `\`, so `App\Modules\Quotes\` does
  not catch `App\Modules\QuotesExtra\`. The namespace is the definition
  class's namespace; `ModuleDefinitionsTest` already fixes definitions at
  `App\Modules\<Name>\<Name>Module`. Client extensions
  (`Extensions\<Client>\<Client>Module`) map the same way, but no arch test
  checks that yet. Unregistered keys fail open at the gate; at
  `module:<key>` they fail closed (404).
- **Step order:** the disabled-module check runs before the Owner rule,
  and the Platform provider is first in `bootstrap/providers.php` (arch
  test), so its `Gate::before` runs first for signed-in users.
- **404 middleware:** `abort_unless(isEnabled)`, misspelt keys 404, the
  Owner gets 404 (tested). Route-model binding (`web` group) runs first.
  This is harmless, but see finding 5 for `can:`.
- **Core and hard dependencies:** `refusalFor()` holds the rules, used by
  both `SetModuleEnabled` and `ModuleSettings::guardChanges()`, so every
  writer of `platform.modules` gets them. Guarded and event edges never
  block (DES-0001 D6). A no-op switch writes nothing.
- **Two admins at once:** `UpdateSettings` now passes the closure the values
  of the row locked with `lockForUpdate` (`attempts: 3`). On MySQL the second
  switch waits and then decides on the committed state. A first-ever row
  falls back to the unique `group` index, with a deadlock and a retry. On
  SQLite (DEFERRED, `busy_timeout` null) a second writer fails with "database
  is locked" instead of writing stale data. The probe confirmed that the
  decision ignores the memoised reader. The closure may run up to three
  times, and `SetModuleEnabled` resets `$changed` on each run.
- **`UpdateSettings` API:** `array|Closure` is additive. The only
  non-test caller of the closure form is `SetModuleEnabled`, and array
  callers behave exactly as before (the TASK-0016 suites pass).
- **Authorization version and workers:** a real switch calls
  `RefreshAuthorization` after commit (bumps the version, forgets spatie's
  cache). Workers read module states through the scoped settings reader,
  which `QueueServiceProvider` resets before every job, and the cache is
  forgotten after commit. A worker therefore sees a switch at its next job.
  `RefreshPermissionsForQueuedJob` also clears spatie's map.
- **Shared props:** guests get only `auth.user = null` (tested). `navigation`
  and `modules` are lazy closures. Navigation filters on the module being
  enabled and on `$user->can()`, and `hasAdmin` is only a flag.
  `auth.permissions` is a once prop under `auth.permissions.<userId>.<version>`,
  so the key changes on sign-in as another user and on every role, grant or
  module change. It lists only declared names of enabled modules, which
  matches the gate: undeclared stored names and a deactivated Owner's names
  are left out.
- **`modules` prop:** every signed-in user receives the install-wide
  enabled keys. DES-0002 designs it this way, and the keys name product
  features, not records. A user who lacks the permissions can learn which
  modules exist from 404 vs 403 anyway. Accepted; not a finding.

## Findings

| #   | Severity | Finding                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     | Location                                                                                                       | Owner                                      | Fix task         | Status |
| --- | -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- | ------------------------------------------ | ---------------- | ------ |
| 1   | Minor    | Gate step 1 can miss abilities of a disabled module. Probes, with Ledger disabled, all for the Owner: `can('ledger.entry.export')` (a `Gate::define` that is not declared in the registry) is true; an undeclared `ledger.entry.void` is true; `can('testing.assign-entry', [$user, new LedgerEntry])` is true, because only the first argument is mapped. A permission whose module key is declared but never registered in the `ModuleRegistry` also fails open. Routes still 404, so this is defence in depth. Fix: when the ability's first dotted part is a registered module key, map it by that part; deny if any object or class argument belongs to a disabled module; add a test that every module folder's definition and every declared permission's module key are registered. | `app/Modules/Platform/Policies/PermissionGate.php:66-81` (line 74 takes only the first argument)               | backend-developer                          | - (PM to assign) | fixed  |
| 2   | Minor    | Guest checks skip the disabled-module step. The `Gate::before` closure type-hints a non-nullable `User`, so Laravel does not call it for guests. Probe: `Gate::forUser(null)->allows(...)` on a guest-capable ability with a `LedgerEntry` stays true while Ledger is disabled. This matters for the public customer pages (quote acceptance, pay invoice, form capture) if they use `?User` policies. Fix: accept `?User`, run step 1 for guests and return null after it; add a guest test. Needed before the first public page (M1+).                                                                                                                                                                                                                                                    | `app/Modules/Platform/Providers/PlatformServiceProvider.php:118`; `PermissionGate.php:42`                      | backend-developer                          | - (PM to assign) | fixed  |
| 3   | Minor    | The effective state ignores hard dependencies. A module is "enabled" while a hard dependency is off whenever the state did not come through the guarded writers: an upgrade that adds a default-on module, or a new H edge to a module an admin switched off, or rows written before the guard. Probe: stored `ledger => false` gives `enabled()` = platform, invoicing, directory. Invoicing's code would then call a module that is switched off. Fix: `isEnabledIn()` returns false while any hard dependency is not enabled (the graph is acyclic), or `crm:upgrade` reconciles and reports. Decision for the architect.                                                                                                                                                                | `app/Modules/Platform/Contracts/ModuleRegistry.php:143-152`                                                    | software-architect, then backend-developer | - (PM to assign) | open   |
| 4   | Minor    | Only `SetModuleEnabled` bumps the authorization version and sends `ModuleEnabled`/`ModuleDisabled`. Other writers of `platform.modules` (packs, `crm:install`, or a generic settings page if the group is ever registered as a section) pass the guard, but nothing else happens. Probe: version 0 before and after. Clients then keep stale `auth.permissions` and listeners miss the switch. Fix: run the bump and the events from a `SettingsUpdated` listener for `platform.modules` (which carries only the changed keys, so the listener compares states), or keep the group out of the section registry and send packs through the Action.                                                                                                                                           | `app/Modules/Platform/Actions/SetModuleEnabled.php:80-84`; `Data/Settings/ModuleSettings.php:60`               | backend-developer                          | - (PM to assign) | open   |
| 5   | Minor    | The `module:<key>` middleware is not in the middleware priority list, so its order is up to each route. Probe: with `can:` listed before `module:`, a disabled module answers 403, not the 404 that ADR-0009 requires. Fix: put `EnsureModuleEnabled` in the priority list ahead of `Authorize`. Alternatively, an arch or route test can check that every module route group lists `module:` first.                                                                                                                                                                                                                                                                                                                                                                                        | `app/Modules/Platform/Providers/PlatformServiceProvider.php:143`; `Http/Middleware/EnsureModuleEnabled.php:30` | backend-developer                          | - (PM to assign) | fixed  |
| 6   | Minor    | Test gaps: (a) no direct `UpdateSettings` test that a closure receives the values of the locked row rather than the memoised reader (the probe shows it does, and it is the guarantee behind the race claim); (b) the once-key change is tested only after a module switch; one shared-props test after a role change would tie A10 together; (c) `PermissionGateTest` has no case for findings 1 and 2 (they will come with the fixes).                                                                                                                                                                                                                                                                                                                                                    | `tests/Feature/Modules/Platform/UpdateSettingsTest.php`; `SharedNavigationAndPermissionsTest.php`              | tester                                     | - (PM to assign) | open   |

## Test quality

Good. The tests use small fixture modules (Ledger, Invoicing hard on
Ledger, Insights guarded and event, Directory core), so every dependency
kind and the core rule are exercised without real modules. The tests
assert stored states, the audit diff, the version bump and the events.
Refusals assert the exact message and check that nothing was stored. The
gate dataset covers a registered permission, a model and a class name, all
for the Owner. The shared-props tests use real Inertia visits with the
`X-Inertia-Except-Once-Props` header and check the `onceProps` keys, the
filtered navigation, the Owner's list without disabled modules, and that
guests get nothing. Global helper functions in test files are the existing
convention (REV-0005 finding 8). Gaps: finding 6.

## Acceptance criteria coverage (QA)

| Criterion                                                                                                                                                         | Code                                                                                                               | Test                                                                   | Status                                                          |
| ----------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------ | ---------------------------------------------------------------------- | --------------------------------------------------------------- |
| Modules register key, label, dependencies, core flag and navigation items; enablement is a Platform setting changed only through an audited Action                | `ModuleDefinition`, `ModuleRegistry`, `NavigationRegistry`, `NavigationItem`, `ModuleSettings`, `SetModuleEnabled` | `ModuleRegistryTest`, `NavigationRegistryTest`, `SetModuleEnabledTest` | Met (other writers skip the version bump and events: finding 4) |
| A disabled module's routes 404 through `module:<key>`; `Gate::before` denies its permissions and policy abilities before the Owner rule (tests include the Owner) | `EnsureModuleEnabled`, `PermissionGate` step 1                                                                     | `EnsureModuleEnabledTest`, `PermissionGateTest`                        | Met (hardening: findings 1, 2, 5)                               |
| Core modules cannot be disabled; a module others depend on cannot be disabled while they are enabled                                                              | `ModuleRegistry::refusalFor()`, `SetModuleEnabled`, `ModuleSettings::guardChanges()`                               | `SetModuleEnabledTest`                                                 | Met (effective state on upgrades: finding 3)                    |
| Navigation is filtered by enabled modules and permissions and shared with Inertia; the user's permission names are a once prop                                    | `NavigationRegistry::forUser()`, `PermissionNames`, `HandleInertiaRequests`                                        | `SharedNavigationAndPermissionsTest`                                   | Met                                                             |

## Verdict

**GO WITH FOLLOW-UPS.** All four criteria are met and the gate is green
(534 tests, Larastan 0 errors, `composer ci:check` clean). A fresh install
syncs idempotently. There is no blocker or major finding. The disabled-module
rule holds for registered permissions and for model arguments, Owner
included, and concurrent switches are decided on the locked row.

Conditions:

- Findings 1, 2 and 5 before the first optional module or public customer
  page ships (M1).
- Finding 3 decided by `software-architect` before the first upgrade that
  adds a module or a hard edge.
- Findings 4 and 6 are follow-ups for `project-manager` to place.

Task status was left unchanged, as the caller asked.

## Resolution log

- 2026-12-14 - Review written; findings 1-6 open.
- 2026-12-22 - main session - findings 1, 2 and 5 fixed. (1) The gate refuses a check when the module its name starts with, or the module of any argument, is off, declared or not. A permission whose module is not registered stops the app at startup, instead of the proposed test. (2) Guests get the same step 1. (5) `EnsureModuleEnabled` runs before `Authorize`, whatever order a route lists them in. Checked with a throwaway test that failed without the fixes; 1563 existing tests pass. Regression tests postponed by the user, listed on TASK-0043. Findings 3, 4 and 6 stay open.
