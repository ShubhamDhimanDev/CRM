---
id: TASK-0013
title: Scaffold the Platform module and the first architecture tests
type: task
status: done
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [11]
depends_on: [TASK-0001]
created: 2026-12-10
updated: 2026-12-11
related: [REQ-0001, ADR-0003, ADR-0005]
tags: [m0, platform, modules, architecture-tests]
---

# TASK-0013: Scaffold the Platform module and the first architecture tests

## Description

Create the `app/Modules/Platform` module per ADR-0005 and the approved module-map DES (TASK-0001): service provider registered first, route and migration loading, event discovery for module listeners, and the first Pest architecture tests that enforce module boundaries.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #11. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: -.

## Acceptance criteria

- [x] `App\Modules\Platform\Providers\PlatformServiceProvider` is listed first among module providers in `bootstrap/providers.php` and loads `routes/web.php` and `Database/Migrations` from the module.
- [x] `bootstrap/app.php` discovers listeners in `app/Listeners` and `app/Modules/*/Listeners`; `php artisan event:list` shows a module listener (checked with `search-docs` for the right syntax).
- [x] Architecture tests in `tests/Unit/Architecture/` fail when: a module's internals (`Http`, `Policies`, `Listeners`, `Jobs`, `Notifications`, `Database`, `Providers`) are used from another module; the shared kernel uses anything other than Platform's public surface; `dd`, `dump` or `ray` is called.
- [x] Existing auth and settings tests still pass; `composer ci:check` passes.

## Implementation notes

- Files/areas: `app/Modules/Platform/`, `bootstrap/providers.php`, `bootstrap/app.php`, `tests/Unit/Architecture/`.
- Depends on: [TASK-0001](TASK-0001-design-module-map-phase-1.md).
- Follow ADR-0005 sections 1-5 and the module-map DES from TASK-0001.
- Use `php artisan make:provider` with the fully-qualified class name.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [x] Reviewed (link REV) - [REV-0001](../reviews/REV-0001-task-0013-platform-module-scaffold.md)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-10 - main session - unblocked: TASK-0001 done (DES-0001 approved); moved to `todo`.
- 2026-12-11 - backend-developer - started.
- 2026-12-11 - backend-developer - built the Platform module skeleton (`PlatformServiceProvider` registered first among module providers, loading `routes/web.php` and `Database/Migrations`), the `ModuleDefinition` contract, `DependencyKind` enum and `PlatformModule` definition (DES-0001 D8, DES-0002 shape), `withEvents(discover: [app_path('Listeners'), app_path('Modules/*/Listeners')])` in `bootstrap/app.php`, and architecture tests for DES-0001 rules 1-6 driven by the module definition classes. Event discovery checked with a temporary listener in `app/Modules/Platform/Listeners` (`php artisan event:list` showed `Illuminate\Auth\Events\Login ⇂ App\Modules\Platform\Listeners\TemporaryDiscoveryProbe@handle`), then removed; `tests/Feature/EventDiscoveryTest.php` keeps the paths covered. Each rule was shown to fail with temporary fixture modules (undeclared use, event-only use outside `Events`, non-public use, internals used from another module, shared kernel using `PlatformModule`, `dd()`/`->dump()`/`ray()`, core-to-optional hard edge and a cycle, a module folder without a definition), all removed afterwards. Gate: `vendor/bin/pint --dirty --format agent` passed; `composer types:check` 0 errors; `php artisan test --compact` 66 passed (200 assertions); `composer ci:check` passed after `npm run check:fix` on the docs tables. Moved to `in-review`.
- 2026-12-11 - qa-lead - reviewed in [REV-0001](../reviews/REV-0001-task-0013-platform-module-scaffold.md): verdict GO WITH FOLLOW-UPS. Gate rerun: 66 tests passed (200 assertions), Larastan 0 errors, Pint clean, `composer ci:check` passed. Each DES-0001 rule was shown to fail with temporary fixture modules (all removed). Six minor findings (definition-class blind spot in rules 2-3, rule 4 scope, root seeder vs rule 1, event discovery test style, routes loading untested, global test helpers). Status left at `in-review` for the main session to move to `done`, as instructed.
- 2026-12-11 - main session - fixed REV-0001 finding 1: rules 2-3 no longer exempt the definition class (a fixture definition importing an undeclared module now fails rule 2; fixture removed). 66 tests pass. Moved to `done` on QA verdict GO WITH FOLLOW-UPS; TASK-0014 unblocked to `todo`. Findings 2-6 are follow-ups.

## Outcome

- Module: `app/Modules/Platform/PlatformModule.php`, `Contracts/ModuleDefinition.php`, `Enums/DependencyKind.php`, `Providers/PlatformServiceProvider.php`, `routes/web.php` (empty), `Database/Migrations/.gitkeep`.
- Bootstrap: `bootstrap/providers.php` (module providers after the shared-kernel providers, Platform first), `bootstrap/app.php` (`withEvents` discovery paths).
- Tests: `tests/Unit/Architecture/ModuleBoundaries.php` (shared constants: public, internal and shared-kernel namespaces; module discovery; graph check), `ModuleBoundariesTest.php` (rules 1-4), `DebugCallsTest.php` (rule 5), `ModuleGraphTest.php` (rule 6), `ModuleDefinitionsTest.php` (definition class per module folder, provider registration and order); `tests/Feature/EventDiscoveryTest.php`; `tests/Feature/Modules/Platform/PlatformServiceProviderTest.php`.
- Routes: none.
- Notes: where DES-0001 lists "H, E" for one module, the definition declares `Hard` (DES-0002 keeps one kind per module). Rules 2-3 also check each module's definition class, so every module must declare Platform as a dependency. Rule 5 is a token scan so it also catches `ray()` and `->dd()`/`->dump()`.
