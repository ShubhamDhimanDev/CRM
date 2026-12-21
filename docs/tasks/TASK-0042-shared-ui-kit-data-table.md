---
id: TASK-0042
title: Build the shared UI kit: data table, filters and saved views
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [35]
depends_on: [TASK-0012, TASK-0021]
created: 2026-12-10
updated: 2026-12-21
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

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-17 - main session - unblocked: all dependencies `done`; moved to `todo`.
- 2026-12-21 - main session - built `ListView` (`components/data-table/`): the table, column picker, cells by type, empty and loading states; the filter bar and the saved-view picker (`components/filters/`); `useListNavigation`, which keeps it all in the page address; and the props every list page sends (`types/lists.ts`). Added the approved `@tanstack/react-table` 9.3.3 and `@radix-ui/react-popover` 1.3.4 (1.3.4 and not newer, so it shares its helper packages with the other Radix components). Existing checks: 1563 tests, Larastan, Pint, `vp check`, `tsc` and the build pass. No page uses these components yet, so only the type check covers them: nothing has been seen in a browser. Tests, browser check and QA are postponed by the user; this waits `in-review` for TASK-0043 and TASK-0045.

## Outcome

A list page passes the props of `ListPageProps` to `ListView` with its address and the name of its records. The first pages to use it come in M1.

For the backend (PLAN-0001 row 54), beyond DES-0005:

- `listState` is a prop: the filters, sort and columns as the server understood the address.
- With `?view=<id>`, a part that is missing means "as saved" and a part that is present but empty (`filters=`) means "none". DES-0005 does not say this; without it a user could not clear the filters of a saved view.
- `cells` holds each row's values by column key.

Not here: saving, renaming and deleting views, which need the backend of row 54, and searching long option lists on the server (tags, users). The date fields use the browser's own date picker, so `react-day-picker` was not added.
