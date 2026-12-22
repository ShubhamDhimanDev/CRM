---
id: TASK-0048
title: Build the list framework: list registry, list query and saved views
type: task
status: todo
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [54]
depends_on: [TASK-0029, TASK-0042]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007, DES-0005]
tags: [m1, lists, saved-views, platform]
---

# TASK-0048: Build the list framework: list registry, list query and saved views

## Description

Part 1 of 2 of plan row #54. Every M1 list (contacts, deals, tasks) and both exports read through one list query, so it is built first, before the lists that use it. Build `ListRegistry`, `ListQuery` and saved views as [DES-0005](../designs/DES-0005-custom-fields-tags-saved-views.md) describes, sending the props that the M0 list components expect ([TASK-0042](TASK-0042-shared-ui-kit-data-table.md) outcome).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #54. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #20.

## Acceptance criteria

- [ ] A module declares a list with `ListRegistry::define()` (key, record type, view permission, columns, filters, default columns and sort) and other modules add columns and filters to it.
- [ ] `ListQuery` applies `visibleTo`, the filters (standard, custom field and tag), the sort and cursor pagination, and loads custom fields and tags in one query per page; nullable sorts use the DES-0005 NULL-safe technique.
- [ ] List endpoints send `ListPageProps` with `listState`; with `?view=<id>` a missing part means "as saved" and an empty part means "none".
- [ ] Users create, rename and delete their personal views; sharing a view or editing a shared one needs a permission; another user's personal view cannot be read or changed.
- [ ] An unknown filter, operator, column or sort key is refused with a validation error, not ignored.

## Implementation notes

- Files/areas: `app/Modules/Platform/Contracts/ListRegistry.php`, `app/Modules/Platform/Queries/ListQuery.php`, saved view controller and Actions.
- No list exists yet: test with a small list defined in the test.
- Depends on: [TASK-0029](TASK-0029-custom-field-filters-tags.md), [TASK-0042](TASK-0042-shared-ui-kit-data-table.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `todo`.

## Outcome
