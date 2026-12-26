---
id: TASK-0138
title: Build the dashboard page
type: task
status: in-review
owner: frontend-developer
priority: high
plan: PLAN-0001
plan_rows: [106]
depends_on: [TASK-0137]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, DES-0001]
tags: [m4, reporting, dashboard, ui]
---

# TASK-0138: Build the dashboard page

## Description

Plan row #106. The page with the figures and two charts, without a chart package. See [DES-0001](../designs/DES-0001-module-map-phase-1.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M4, plan row #106. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md).

## Acceptance criteria

- [x] Tiles for the figures, the won revenue of six months and the open deals by stage.
- [x] Placeholders while the figures load; a message for users without any section.
- [x] Figures lead to the list of the deals behind them.
- [x] Every value in a chart can be read as text.
- [ ] Works at 360 px width and with the keyboard only.

## Implementation notes

- Files/areas: `resources/js/pages/dashboard.tsx`, `resources/js/components/{dashboard,reporting}/`.
- Depends on: [TASK-0137](TASK-0137-sales-dashboard-backend.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M4 was planned; status `todo`.
- 2026-12-26 - main session - built the page, the tiles and the charts with plain HTML and CSS. Gate: Pint passed, 1618 tests passed (7008 assertions), PHPStan 0 errors, frontend checks and build clean. Not tried: a browser, MySQL and real queue workers. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `resources/js/pages/dashboard.tsx`, `components/dashboard/dashboard-sections.tsx`, `components/reporting/{sales-dashboard,stat-tile,won-by-month,open-by-stage}.tsx`, `lib/duration.ts`.
- Another module adds a section with a component in `dashboard-sections.tsx`.
