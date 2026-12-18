---
id: TASK-0042
title: Build the shared UI kit: data table, filters and saved views
type: task
status: todo
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [35]
depends_on: [TASK-0012, TASK-0021]
created: 2026-12-10
updated: 2026-12-17
related: [REQ-0001, ADR-0005]
tags: [m0, ui, tables, filters]
---

# TASK-0042: Build the shared UI kit: data table, filters and saved views

## Description

Build reusable list components that every module uses: a server-driven data table with pagination, sorting and column visibility, a filter bar, a saved-view picker, and empty and skeleton states.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #35. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #20.

## Acceptance criteria

- [ ] The data table (approved `@tanstack/react-table`) takes server-paginated data, sorts and paginates through query parameters, and toggles columns.
- [ ] The filter bar supports text, select, date range and custom-field filters and updates the URL.
- [ ] The saved-view picker lists personal and shared views and applies one.
- [ ] Empty and skeleton states exist for deferred props; components are keyboard accessible; `npm run check` and `npm run types:check` pass.

## Implementation notes

- Files/areas: `resources/js/components/data-table/`, `resources/js/components/filters/`, `resources/js/components/ui/`.
- Depends on: [TASK-0012](TASK-0012-record-phase-1-package-approvals.md), [TASK-0021](TASK-0021-admin-panel-shell-settings-ui.md).
- Add the approved shadcn/ui dependency batch as needed.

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
