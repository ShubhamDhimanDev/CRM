---
id: TASK-0137
title: Build the sales figures for the dashboard
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [105]
depends_on: [TASK-0051, TASK-0054]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, DES-0001, ADR-0009]
tags: [m4, reporting, dashboard]
---

# TASK-0137: Build the sales figures for the dashboard

## Description

Plan row #105. The figures of the sales dashboard, limited to the deals a user may see and counted in the timezone of the install. See [DES-0001](../designs/DES-0001-module-map-phase-1.md), [ADR-0009](../decisions/ADR-0009-authorization-roles-permissions-visibility.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M4, plan row #105. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md).

## Acceptance criteria

- [x] New leads today, average response time, open value, won revenue this month and conversion rate (REQ-0001 #61).
- [x] Every figure counts only deals the user may see; day and month start in the timezone of the install.
- [x] The dashboard is made of sections that modules register; a section of a switched-off module or without permission is not shown.
- [x] The figures are read after the page is shown.

## Implementation notes

- Files/areas: `app/Modules/Reporting/`, `app/Modules/Platform/Contracts/DashboardRegistry.php`.
- No design of its own; DES-0001 says the row follows the module map and ADR-0009.
- Depends on: [TASK-0051](TASK-0051-deals-backend.md), [TASK-0054](TASK-0054-lead-capture-manual-entry.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M4 was planned; status `todo`.
- 2026-12-26 - main session - built the Reporting module and the registry of dashboard sections. Checked with a throwaway test, deleted after it passed: bounds of day and month, visibility, links, a role without the permission. Gate: Pint passed, 1618 tests passed (7008 assertions), PHPStan 0 errors, frontend checks and build clean. Not tried: a browser, MySQL and real queue workers. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `app/Modules/Reporting` (no tables): `Queries/{SalesDashboard,LeadResponse,OpenDeals,ClosedDeals,DealSums}.php`, `Data/ReportPeriod.php`, permission `reporting.dashboard.view`.
- Platform: `Contracts/DashboardRegistry.php`, `Data/DashboardSection.php`, `Http/Controllers/DashboardController.php`; the route `dashboard` moved into the module.

What the figures mean:

- New leads today: every deal created today, imported ones included.
- Response time: from the creation of a deal to its first contact, for leads from website forms and ads of the last 30 days; the leads still waiting are counted next to it.
- Conversion rate: won deals divided by won and lost deals, of those closed in the last 30 days.
- Won revenue: the value of the deals won this month, not the money received.
