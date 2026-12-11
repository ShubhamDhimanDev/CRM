---
id: REV-0001
title: QA review - TASK-0013 Platform module scaffold and architecture tests
type: review
kind: qa
status: open
verdict: GO WITH FOLLOW-UPS
owner: qa-lead
created: 2026-12-11
updated: 2026-12-11
related:
    [TASK-0013, PLAN-0001, DES-0001, DES-0002, DES-0004, DES-0006, ADR-0005]
tags: [m0, platform, modules, architecture-tests]
---

# REV-0001: QA review - TASK-0013 Platform module scaffold and architecture tests

## Scope

[TASK-0013](../tasks/TASK-0013-scaffold-platform-module-arch-tests.md), checked
against [DES-0001](../designs/DES-0001-module-map-phase-1.md) (D6-D9,
"Architecture-test rules" 1-6) and
[ADR-0005](../decisions/ADR-0005-module-structure-app-modules.md). The change
was uncommitted on `dev` at review time.

- `bootstrap/app.php`, `bootstrap/providers.php`
- `app/Modules/Platform/` (`PlatformModule.php`, `Contracts/ModuleDefinition.php`,
  `Enums/DependencyKind.php`, `Providers/PlatformServiceProvider.php`,
  `routes/web.php`, `Database/Migrations/.gitkeep`)
- `tests/Unit/Architecture/` (`ModuleBoundaries.php`, `ModuleBoundariesTest.php`,
  `DebugCallsTest.php`, `ModuleGraphTest.php`, `ModuleDefinitionsTest.php`)
- `tests/Feature/EventDiscoveryTest.php`,
  `tests/Feature/Modules/Platform/PlatformServiceProviderTest.php`

No UI, routes or migrations are part of this task, so browser, accessibility
and N+1 checks do not apply.

## Checks run

| Check                         | Command                                                                                                         | Result                                                                                      |
| ----------------------------- | --------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------- |
| Tests (full suite)            | `php artisan test --compact`                                                                                    | Passed: 66 tests, 200 assertions (run before and again after the fixture experiments)       |
| Auth and settings regression  | `php artisan test --compact tests/Feature/Auth tests/Feature/Settings`                                          | Passed: 38 tests, 142 assertions                                                            |
| Task tests                    | `php artisan test --compact tests/Unit/Architecture tests/Feature/EventDiscoveryTest.php tests/Feature/Modules` | Passed: 24 tests, 53 assertions                                                             |
| Static analysis               | `composer types:check`                                                                                          | Passed: 0 errors (Larastan level 7)                                                         |
| PHP formatting                | `composer lint:check`                                                                                           | Passed                                                                                      |
| CI mirror                     | `composer ci:check` (PowerShell)                                                                                | Passed: `vp check` formatted and lint clean, `tsc --noEmit` clean, Pint, Larastan, 66 tests |
| Event discovery in modules    | `php artisan event:list` with a temporary listener in a fixture module                                          | Listed `App\Modules\QaFixtureA\Listeners\QaFixtureLoginProbe@handle` under `Login`          |
| Rules fail on real violations | Temporary fixture modules, then `vendor/bin/pest tests/Unit/Architecture`                                       | Every rule failed on its violation; allowed cases passed (see below). All fixtures deleted  |
| Docs formatting               | `npm run check:fix`, `npm run check`                                                                            | Passed after `check:fix`: 166 files formatted, no lint warnings in 64 files                 |

### Fixture experiments (all files removed; `git status` unchanged afterwards)

| Violation planted                                                                   | Expected              | Actual                           |
| ----------------------------------------------------------------------------------- | --------------------- | -------------------------------- |
| Module B (declares A as Hard) uses `A\Http\Controllers\AlphaController`             | rule 1 and 3 fail     | Both failed                      |
| Shared-kernel class in `App\Http` uses `Platform\Providers\PlatformServiceProvider` | rule 1 and 4 fail     | Both failed                      |
| Module C uses A without declaring it                                                | rule 2 fails          | Failed                           |
| Module D declares A as Event and uses `A\Actions`                                   | rule 2 fails          | Failed                           |
| Module L declares A as Event and uses only `A\Events`                               | passes                | Passed                           |
| Module E (Hard on A) uses `A\Support` (non-public, non-internal folder)             | rule 3 fails          | Failed                           |
| Module F (Hard on A) uses root class `A\QaFixtureAModule`                           | rule 3 fails          | Failed                           |
| `dd(1)` inside a module Action                                                      | rule 5 fails          | Failed with file and line        |
| Core module with Hard edge to an optional module; J -> K -> J cycle (E and G)       | rule 6 fails          | Both reported                    |
| Module folder with no definition class                                              | definition test fails | Failed with a clear message      |
| Shared kernel uses only `Platform\Contracts` and `Platform\Enums`                   | passes                | Passed                           |
| `App\Console` class uses another module's Action                                    | (gap check)           | Passed - not covered (finding 2) |
| `Database\Seeders` class uses a module's `Database\Seeders` class                   | (gap check)           | Rule 1 failed (finding 3)        |
| Definition class of M imports an undeclared module's Action                         | (gap check)           | Passed - not covered (finding 1) |

## Findings

| #   | Severity | Finding                                                                                                                                                                                                                                                                                                                                                                                                            | Location                                                                                    | Owner              | Fix task         | Status |
| --- | -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------- | ------------------ | ---------------- | ------ |
| 1   | Minor    | Rules 2-3 ignore each module's own definition class. Every DES-0001 module declares Platform as Hard and `ModuleDefinition`/`DependencyKind` sit in Platform's public `Contracts`/`Enums`, so the exclusion is not needed; it only creates a blind spot. Proven: a definition class importing an undeclared module's Action passed. Remove `->ignoring(...)` (or narrow it to Platform's `Contracts` and `Enums`). | `tests/Unit/Architecture/ModuleBoundariesTest.php:69`, `:88`                                | backend-developer  | - (PM to assign) | open   |
| 2   | Minor    | Rule 4 checks only the five DES-0001 namespaces. `App\Console` (folder exists), `App\Listeners` (a discovery path added by this task), `Database\Seeders` and root `routes/*.php` are not covered. Proven: an `App\Console` class using another module's Action passed. Matches the DES text, so it is a design question, not a defect.                                                                            | `tests/Unit/Architecture/ModuleBoundaries.php:60-66`                                        | software-architect | - (PM to assign) | open   |
| 3   | Minor    | Rule 1 will fail as soon as the root `Database\Seeders\DatabaseSeeder` calls a module's `Database\Seeders` class (proven with a fixture). Decide how local seeding reaches module seeders before the first one lands (DES-0006 P4 covers pack seeding only).                                                                                                                                                       | `tests/Unit/Architecture/ModuleBoundariesTest.php:47-50`                                    | software-architect | - (PM to assign) | open   |
| 4   | Minor    | `EventDiscoveryTest` reads the configured paths through the protected framework method `discoverEventsWithin()` of an anonymous subclass. It guards the configuration but would not catch a glob that discovers nothing, and is coupled to framework internals. Behaviour was confirmed here with `event:list`. Acceptable for now.                                                                                | `tests/Feature/EventDiscoveryTest.php:6-19`                                                 | tester             | -                | open   |
| 5   | Minor    | No test shows that the provider loads `routes/web.php` (the file is empty, so nothing is observable yet). Code is correct by reading (`PlatformServiceProvider.php:25-27`). Add a route assertion with the first Platform route.                                                                                                                                                                                   | `tests/Feature/Modules/Platform/PlatformServiceProviderTest.php`                            | backend-developer  | -                | open   |
| 6   | Minor    | Test helpers are global functions in test files (`forbiddenNamespacesFor`, `debugCallLines`, `registeredModuleProviders`) and the `module folders` dataset is declared twice. A later test file reusing a name fails with "cannot redeclare". Move them into `ModuleBoundaries` (static methods) or `tests/Datasets`.                                                                                              | `ModuleBoundariesTest.php:18,30`; `DebugCallsTest.php:22`; `ModuleDefinitionsTest.php:7,14` | backend-developer  | -                | open   |

No Blocker or Major findings. Rules 2 and 3 currently run without assertions
(`expectNotToPerformAssertions`, `ModuleBoundariesTest.php:59-63`, `:78-82`)
because only Platform exists; the fixtures above show they fail correctly once
a second module exists.

## Documented deviations

| Deviation                                                          | Assessment                                                                                                                                                                                                                                                                                                                                      |
| ------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| "H, E" in the DES-0001 matrix declared as `Hard`                   | Sound. DES-0002 fixes `dependencies()` as `array<string, DependencyKind>` (one kind per module). Hard permits everything Event permits, and module switch-off already blocks on the H edge, so nothing is lost.                                                                                                                                 |
| Definition class ignored in rules 2-3                              | Works, but unnecessary and leaves a blind spot (finding 1).                                                                                                                                                                                                                                                                                     |
| Rule 5 as a token scan                                             | Sound. It also catches `ray()` (spatie/ray is not installed), `\dd()`, upper-case and `->dd()`/`?->dump()` forms; the scanner has its own positive and negative dataset tests. Scope is `app/` as the DES states.                                                                                                                               |
| Root module classes treated as non-public                          | Sound and consistent with D8 and the ADR-0009 amendment: each module registers its own definition from its own provider, so no module needs another's definition class. Consequence for TASK-0018: the Platform module registry must not import other modules' definition classes (rule 2 would fail, since Platform declares no dependencies). |
| `Console`, `Upgrades`, `Adapters` added to the internal namespaces | Required by DES-0006 P10 and DES-0004 I1, not a deviation.                                                                                                                                                                                                                                                                                      |

## Acceptance criteria coverage (QA)

| Criterion                                                                                                                      | Code                                                                                    | Test                                                                                                                     | Status                                                   |
| ------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------- |
| `PlatformServiceProvider` first among module providers; loads `routes/web.php` and `Database/Migrations`                       | `bootstrap/providers.php`, `app/Modules/Platform/Providers/PlatformServiceProvider.php` | `ModuleDefinitionsTest` (registration, Platform first), `PlatformServiceProviderTest` (provider loaded, migrations path) | Met; routes loading verified by reading only (finding 5) |
| `bootstrap/app.php` discovers listeners in `app/Listeners` and `app/Modules/*/Listeners`; `event:list` shows a module listener | `bootstrap/app.php` (`withEvents(discover: ...)`)                                       | `EventDiscoveryTest`; `event:list` re-checked in this review with a fixture listener                                     | Met                                                      |
| Architecture tests fail when module internals are used from another module                                                     | `ModuleBoundaries::INTERNAL_NAMESPACES`                                                 | `ModuleBoundariesTest` rule 1 (proven with fixtures)                                                                     | Met                                                      |
| Architecture tests fail when the shared kernel uses anything but Platform's public surface                                     | `ModuleBoundaries::SHARED_KERNEL_NAMESPACES`                                            | `ModuleBoundariesTest` rule 4 (proven)                                                                                   | Met for the five DES namespaces (finding 2)              |
| Architecture tests fail when `dd`, `dump` or `ray` is called                                                                   | `DebugCallsTest::debugCallLines()`                                                      | `DebugCallsTest` (proven)                                                                                                | Met                                                      |
| DES-0001 rules 2, 3 and 6 (dependency list, public surface, acyclic graph and D7)                                              | `ModuleBoundaries::graphViolations()`, `forbiddenNamespacesFor()`                       | `ModuleBoundariesTest` rules 2-3, `ModuleGraphTest` (proven)                                                             | Met (finding 1)                                          |
| Existing auth and settings tests pass; `composer ci:check` passes                                                              | -                                                                                       | 38 auth/settings tests pass; `composer ci:check` passed                                                                  | Met                                                      |
| Cross-module writes (DES-0001 review item)                                                                                     | -                                                                                       | Not statically checkable                                                                                                 | Not applicable: no module writes anything yet            |

## Verdict

**GO WITH FOLLOW-UPS.** Every acceptance criterion is met and every DES-0001
architecture-test rule was shown to fail on a real violation. The gate is
green. The six findings are minor: 1, 5 and 6 are small test fixes for
`backend-developer`; 2 and 3 are design questions for `software-architect`
(already listed as next steps in the 2026-12-10 progress log); 4 is advisory.
None of them blocks the M0 tasks that depend on TASK-0013. `project-manager`
should turn findings 1-3 and 6 into tasks.

## Resolution log

- 2026-12-11 - Review written; findings 1-6 open.
