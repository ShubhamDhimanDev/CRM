---
id: TASK-0022
title: Deliver brand settings to the frontend
type: task
status: todo
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [20]
depends_on: [TASK-0016]
created: 2026-12-10
updated: 2026-12-14
related: [REQ-0001, ADR-0004, ADR-0005]
tags: [m0, branding, ui]
---

# TASK-0022: Deliver brand settings to the frontend

## Description

Apply brand settings on every page: name, logo, favicon and colours as CSS variables read by the Tailwind v4 theme, with logo and favicon upload in the brand settings section.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #20. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #67.

## Acceptance criteria

- [ ] Brand name, logo URL and colours are shared props on every Inertia page and replace starter-kit names and logos.
- [ ] Colours are emitted as CSS variables used by the theme tokens; changing a colour needs no rebuild (feature test of the shared props; manual check in the browser).
- [ ] Logo and favicon upload validate type and size and are stored on the configured `Storage` disk.
- [ ] Saving colours with insufficient contrast against text shows a warning.

## Implementation notes

- Files/areas: `app/Http/Middleware/HandleInertiaRequests.php`, `resources/css/app.css`, `resources/js/components/app-logo*.tsx`, `resources/views/app.blade.php`.
- Depends on: [TASK-0016](TASK-0016-settings-service-brand-settings.md).
- The shared kernel may read Platform's public surface only (ADR-0005).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-14 - main session - unblocked: all dependencies `done` (TASK-0016 and TASK-0017 done); moved to `todo`.

## Outcome

_Filled in when done or cancelled._
