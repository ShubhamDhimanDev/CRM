---
id: TASK-0018
title: Add the module registry, module enablement and server-built navigation
type: task
status: done
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [15]
depends_on: [TASK-0016, TASK-0017]
created: 2026-12-10
updated: 2026-12-14
related: [REQ-0001, ADR-0006, ADR-0009]
tags: [m0, platform, modules, navigation]
---

# TASK-0018: Add the module registry, module enablement and server-built navigation

## Description

Implement module registration and install-wide enablement (ADR-0009 section 5): the registry, `module:<key>` middleware, the disabled-module `Gate::before` rule, and navigation built on the server and shared with Inertia.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #15. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #64.

## Acceptance criteria

- [x] Modules register key, label, dependencies, core flag and navigation items; enablement is stored as a Platform setting and changed only through an audited Action.
- [x] A disabled module's routes return 404 through `module:<key>`; `Gate::before` denies its permissions and policy abilities before the Owner rule (feature tests, including the Owner).
- [x] Core modules cannot be disabled; a module others depend on cannot be disabled while they are enabled (tests).
- [x] Navigation is filtered by enabled modules and permissions and shared with Inertia; the user's permission names are shared as a once prop.

## Implementation notes

- Files/areas: `app/Modules/Platform/`, `app/Http/Middleware/HandleInertiaRequests.php`, `bootstrap/app.php`, `tests/Feature/Modules/Platform/`.
- Depends on: [TASK-0016](TASK-0016-settings-service-brand-settings.md), [TASK-0017](TASK-0017-install-permissions-registry.md).
- Check Inertia v3 once-prop syntax with `search-docs`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [x] Reviewed (link REV): [REV-0007](../reviews/REV-0007-task-0018-module-registry-navigation.md)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-14 - main session - unblocked: all dependencies `done` (TASK-0016 and TASK-0017 done); moved to `todo`.
- 2026-12-14 - backend-developer - started; status `in-progress`.
- 2026-12-14 - backend-developer - implemented the module registry, `platform.modules` settings group with its guard, `SetModuleEnabled`, `module:<key>` middleware, the disabled-module gate step, the navigation registry and the shared `navigation`, `modules` and `auth.permissions` (once) props. `UpdateSettings` now also accepts a closure that gets the locked current values (used by `SetModuleEnabled`, so concurrent switches cannot lose an update). Results: `php artisan test --compact` 465 passed (1318 assertions); `vendor/bin/pint --dirty --format agent` passed; `composer types:check` 0 errors; `composer ci:check` (PowerShell) passed: `vp check` formatted and lint-clean, `tsc --noEmit` clean, Pint, PHPStan and Pest passed. No routes added, so no Wayfinder change; no migration, no dependency, no frontend change. Status `in-review`.
- 2026-12-14 - qa-lead - reviewed in [REV-0007](../reviews/REV-0007-task-0018-module-registry-navigation.md): verdict GO WITH FOLLOW-UPS, all four criteria met. Checks: `php artisan test --compact` 534 passed / 1533 assertions; `composer types:check` 0 errors; `composer lint:check` passed; `composer ci:check` (PowerShell) passed; `migrate:fresh` then `crm:permissions:sync` twice created 13 permissions, 6 templates and 2 default grants, then nothing. MySQL 8 was not run. Minor follow-ups: gate step 1 misses undeclared `<module>.*` names and non-first arguments (finding 1); guest checks skip step 1 (finding 2); the effective state ignores hard dependencies after upgrades (finding 3, architect); other writers of `platform.modules` skip the version bump and events (finding 4); `module:` is not in the middleware priority list, so `can:` placed first gives 403 instead of 404 (finding 5); test gaps (finding 6). Findings 1, 2 and 5 must be fixed before the first optional module or public page (M1). Status left unchanged by request; ready to move to `done`.
- 2026-12-14 - main session - moved to `done` on QA verdict GO WITH FOLLOW-UPS (REV-0007); 534 tests pass. Findings 1, 2 and 5 (gate step 1 gaps, guest checks, middleware priority) must be fixed before the first optional module or public page (M1); finding 3 needs software-architect before an upgrade adds a module or hard dependency.

## Outcome

Handed to review 2026-12-14.

**How an ability maps to its module (gate step 1, before the Owner rule):** a registered permission name maps by its first part (`quotes.quote.send` -> `quotes`); otherwise the first check argument (a model or a class name) maps to the registered module whose definition class shares its root namespace (`App\Modules\Quotes\Models\Quote` -> `quotes`; `Extensions\<Client>\...` the same way). A registered module that is disabled denies, even the Owner. Abilities that map to no registered module (shared-kernel models such as `User`, plain gate abilities, names of unregistered module keys) go on to the Owner and permission steps.

**Dependency kinds:** only hard edges block. A module cannot be switched off while an enabled module depends on it hard, nor switched on while a hard dependency is off. Guarded dependents check `ModuleRegistry::isEnabled()` before each use and event dependents just stop receiving events, so neither blocks. Core modules are always on whatever is stored.

**Files added:** `app/Modules/Platform/Contracts/ModuleRegistry.php`, `Contracts/NavigationRegistry.php`, `Data/NavigationItem.php`, `Data/NavigationTree.php`, `Data/Settings/ModuleSettings.php`, `Enums/NavigationArea.php`, `Actions/SetModuleEnabled.php`, `Events/ModuleEnabled.php`, `Events/ModuleDisabled.php`, `Queries/PermissionNames.php`, `Http/Middleware/EnsureModuleEnabled.php`; tests `tests/Feature/Modules/Platform/{ModuleRegistryTest,SetModuleEnabledTest,EnsureModuleEnabledTest,NavigationRegistryTest,SharedNavigationAndPermissionsTest}.php` and fixture module definitions in `tests/Feature/Modules/Platform/Fixtures/`.

**Files changed:** `app/Modules/Platform/Providers/PlatformServiceProvider.php` (registries, Platform module and navigation items, `module` middleware alias, gate arguments), `Policies/PermissionGate.php` (step 1), `Actions/UpdateSettings.php` (closure values), `app/Http/Middleware/HandleInertiaRequests.php` (shared props), `tests/Pest.php` (`registerFixtureModules()`), `tests/Feature/Modules/Platform/PermissionGateTest.php` (disabled-module cases).

**Routes:** none added. Middleware alias `module` (`module:<key>`) registered by the Platform provider.

**Shared Inertia props (signed-in pages only; guests get none):**

- `navigation`: `{ main: { label: string | null, items: { key, label, href, icon }[] }[], user: { key, label, href, icon }[], hasAdmin: boolean }`; `href` is a relative URL.
- `modules`: `string[]` of enabled module keys.
- `auth.permissions`: `string[]` of declared permission names of enabled modules (all of them for the Owner), a once prop with key `auth.permissions.<userId>.<authzVersion>`.

**Left for later tasks:** TypeScript types for the new props and replacing the hard-coded sidebar items (TASK-0021/TASK-0022); the modules admin page and its controller authorising `platform.module.update` (TASK-0021); skipping a disabled module's queued listeners and scheduled tasks is done by each module when it adds them (DES-0002 "Modules page").
