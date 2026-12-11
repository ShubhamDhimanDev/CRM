---
id: TASK-0013
title: Scaffold the Platform module and the first architecture tests
type: task
status: todo
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [11]
depends_on: [TASK-0001]
created: 2026-12-10
updated: 2026-12-10
related: [REQ-0001, ADR-0003, ADR-0005]
tags: [m0, platform, modules, architecture-tests]
---

# TASK-0013: Scaffold the Platform module and the first architecture tests

## Description

Create the `app/Modules/Platform` module per ADR-0005 and the approved module-map DES (TASK-0001): service provider registered first, route and migration loading, event discovery for module listeners, and the first Pest architecture tests that enforce module boundaries.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #11. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: -.

## Acceptance criteria

- [ ] `App\Modules\Platform\Providers\PlatformServiceProvider` is listed first among module providers in `bootstrap/providers.php` and loads `routes/web.php` and `Database/Migrations` from the module.
- [ ] `bootstrap/app.php` discovers listeners in `app/Listeners` and `app/Modules/*/Listeners`; `php artisan event:list` shows a module listener (checked with `search-docs` for the right syntax).
- [ ] Architecture tests in `tests/Unit/Architecture/` fail when: a module's internals (`Http`, `Policies`, `Listeners`, `Jobs`, `Notifications`, `Database`, `Providers`) are used from another module; the shared kernel uses anything other than Platform's public surface; `dd`, `dump` or `ray` is called.
- [ ] Existing auth and settings tests still pass; `composer ci:check` passes.

## Implementation notes

- Files/areas: `app/Modules/Platform/`, `bootstrap/providers.php`, `bootstrap/app.php`, `tests/Unit/Architecture/`.
- Depends on: [TASK-0001](TASK-0001-design-module-map-phase-1.md).
- Follow ADR-0005 sections 1-5 and the module-map DES from TASK-0001.
- Use `php artisan make:provider` with the fully-qualified class name.

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-10 - main session - unblocked: TASK-0001 done (DES-0001 approved); moved to `todo`.

## Outcome

_Filled in when done or cancelled._
