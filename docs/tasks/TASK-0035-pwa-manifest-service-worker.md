---
id: TASK-0035
title: Make the CRM an installable web app
type: task
status: todo
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [30]
depends_on: [TASK-0022]
created: 2026-12-10
updated: 2026-12-17
related: [REQ-0001, ADR-0004]
tags: [m0, pwa, ui]
---

# TASK-0035: Make the CRM an installable web app

## Description

Add a web app manifest generated from brand settings, a small hand-written service worker, icons and an install prompt, and check that the existing layouts work at 360 px.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #30. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #67.

## Acceptance criteria

- [ ] The manifest uses the brand name, colours and icons from settings and is served by a route (feature test).
- [ ] The service worker registers on supported browsers, has no offline data caching of CRM records, and is ready for push events.
- [ ] The app passes the browser installability check on Android Chrome and can be added to the iOS home screen (manual check recorded in the activity log).
- [ ] Starter-kit layouts (sidebar, settings, auth) are usable at 360 px width.

## Implementation notes

- Files/areas: `public/` (service worker), `resources/views/app.blade.php`, `resources/js/`, `app/Modules/Platform/routes/web.php` (manifest route).
- Depends on: [TASK-0022](TASK-0022-branding-delivery-frontend.md).
- `vite-plugin-pwa` is not approved; use a hand-written service worker.

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-17 - main session - unblocked: all dependencies `done`; moved to `todo`.

## Outcome

_Filled in when done or cancelled._
