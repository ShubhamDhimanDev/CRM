---
id: TASK-0031
title: Build integration connections with encrypted credentials
type: task
status: done
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [27]
depends_on: [TASK-0004, TASK-0018]
created: 2026-12-10
updated: 2026-12-21
related: [REQ-0001, ADR-0003, ADR-0004, ADR-0006]
tags: [m0, integrations, credentials]
---

# TASK-0031: Build integration connections with encrypted credentials

## Description

First half of plan row #27 (split because the row is size L). Implement per-install integration connections from the TASK-0004 DES: adapter registration, encrypted credentials, connection status and the admin connections page.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #27. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #1, #2, #8, #46, #52.

## Acceptance criteria

- [x] Connections store credentials with the `encrypted` cast; credentials never appear in logs, audit diffs, Inertia props or exceptions (tests).
- [x] Adapters register with the Integrations module by capability; a fake adapter is available for tests.
- [x] An admin page lists connections with status (connected, error, disconnected) and last check time; connect, update and disconnect are audited.
- [x] The Integrations module can be switched off like any optional module.

## Implementation notes

- Files/areas: `app/Modules/Integrations/`, `resources/js/pages/integrations/`, `tests/Feature/Modules/Integrations/`.
- Depends on: [TASK-0004](TASK-0004-design-integration-adapters-webhooks.md), [TASK-0018](TASK-0018-module-registry-navigation.md).
- Plan row #27 is split into this task and TASK-0032.
- The status page is a simple Inertia page using the admin shell components from TASK-0021.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [x] Reviewed ([REV-0017](../reviews/REV-0017-task-0031-integration-connections.md))

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-14 - main session - unblocked: all dependencies `done` (TASK-0018 done); moved to `todo`.
- 2026-12-18 - backend-developer - started; status `in-progress`.
- 2026-12-18 - backend-developer - built the Integrations module, its connections page and tests; moved to `in-review`. Results: `php artisan test --compact tests/Feature/Modules/Integrations` 46 passed (230 assertions); `tests/Unit/Architecture` 42 passed (237 assertions); Larastan 0 errors (run with a private cache folder, the shared one was locked by parallel agents); `npm run types:check` clean; `vp check` clean on this task's files, while `npm run check` as a whole stops on formatting of `docs/tasks/README.md` (not this task's file, so that checklist row stays open). Page checked by hand in a local preview with the fake provider (list, connect; edit and disconnect dialogs opened) on a throwaway database. `npm run build` was run because page tests need the Vite manifest.
- 2026-12-18 - backend-developer - **deviation, needs a decision (software-architect, user):** criterion 4 asks for a module that can be switched off, but approved [DES-0001](../designs/DES-0001-module-map-phase-1.md) lists Integrations as **core**. Built as optional, on by default (`IntegrationsModule::isCore()` returns false). Either DES-0001 is amended, or that method returns true and criterion 4 is dropped.
- 2026-12-18 - backend-developer - [REV-0004](../reviews/REV-0004-task-0015-audit-log-writer.md) finding 3 is **still open** (DES-0003 not amended, `SECRET_NAME_WORDS` unchanged). This module does not rely on that word list: secrets are never put in an audit entry, and the `credentials` attribute is hidden and encrypted, so the writer redacts it. Decide it before the first real adapter.
- 2026-12-21 - backend-developer - fixed the findings of [REV-0017](../reviews/REV-0017-task-0031-integration-connections.md) (its numbers): 1 (dumps leak), 2 (unreadable keys), 3 (checks after a settings change or a re-entered key), 4 (stuck on "Checking"), 5 (stale error, overlapping checks), 6 (encoded secrets in error text), 7 (the registry refuses a plain field named like a secret), 8 (lock timeout), 9 (dialog focus), 10 (contrast). Backend fixes have tests that failed first. The two frontend fixes have no automated test, because the project has no frontend test setup; checked in the browser on a throwaway database (focus returns to Connect and Edit; "Disconnect" measures 6.85:1 in dark mode). Results: Integrations tests 73 passed (335 assertions); `tests/Unit/Architecture` 42 passed (237 assertions); Larastan 0 errors; `npm run check` and `npm run types:check` clean. **Still open:** `private_key` and similar names pass finding 7's check until the shared word list is extended (REV-0004 finding 3); a key the provider cuts short is not redacted, so adapters must report a status and an error code only.
- 2026-12-21 - main session - moved to `done` on QA verdict GO WITH FOLLOW-UPS (REV-0017) after the findings were fixed; main session reran the gate: 1508 tests pass, static analysis, style and type checks clean. Whether the module stays optional (criterion 4) or becomes core (DES-0001) waits for the user.

## Outcome

- **Module:** `app/Modules/Integrations/` (provider registered in `bootstrap/providers.php`), table `integration_connections` (migration `2026_12_18_120000`), permissions `integrations.connection.view` and `integrations.connection.manage` (Admin by default), admin menu item "Connections".
- **Adapters:** a `ProviderDefinition` registered with `Contracts\ProviderRegistry` names its consumer contracts and adapter classes; the registry tags each adapter with its contract, so consumers use `app()->tagged(Contract::class)`. `Queries\ActiveConnection` answers `isAvailable()`.
- **Routes** (`/admin/integrations/connections`, names `integrations.connections.*`): `index` GET, `store` POST, `update` PUT `/{connection}`, `check` POST `/{connection}/check`, `destroy` DELETE `/{connection}`.
- **Health:** `CheckConnection` on the `integrations` queue after a connect or a change of secrets or settings, from "Check now" and hourly; dispatches `ConnectionStatusChanged`.
- **Frontend:** `resources/js/pages/integrations/admin/connections.tsx` (the `admin/` folder selects the admin layout), `resources/js/components/integrations/`, `resources/js/types/integrations.ts`, `plug` icon.
- **Platform:** route middleware alias `admin.navigation`, so other modules' admin pages can show the admin menu.
- **Tests:** `tests/Feature/Modules/Integrations/`; the fake provider and adapter are in its `Fixtures/`.
- **Not built here:** real providers (so the page is empty on an install until the first adapter), `integration_apps` and the OAuth flow, revoking at the provider, alerts to connection managers, and the webhook and outbound HTTP parts (TASK-0032).
