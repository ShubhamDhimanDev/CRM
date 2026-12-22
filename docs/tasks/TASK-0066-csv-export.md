---
id: TASK-0066
title: Build CSV export of the visible deals and contacts
type: task
status: todo
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [64]
depends_on: [TASK-0048, TASK-0049, TASK-0051]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, export, backend]
---

# TASK-0066: Build CSV export of the visible deals and contacts

## Description

Part 2 of 2 of plan row #64 (size L). Export the current list as CSV, only with records the user may see. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#lists-record-types-and-exports) (Exporters).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #64. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: A1.

## Acceptance criteria

- [ ] `POST /deals/export` and `POST /contacts/export` export the list with its current filters, columns and sort through `ListQuery`, so `visibleTo` applies.
- [ ] Up to 1,000 rows stream at once; larger exports run on the `reports` queue and the user is notified when the file is ready.
- [ ] Exports need `.export` at the user's scope and are audited with the filters and row count.
- [ ] Files are on the private disk, downloadable only by the requester through a temporary signed URL, and deleted after 7 days.
- [ ] Cells that start with `=`, `+`, `-` or `@` are escaped so spreadsheets do not run them as formulas.

## Implementation notes

- Files/areas: `app/Modules/Platform/` (`Exporter` contract, `QueueListExport`), exporters in Pipelines and Contacts.
- Depends on: [TASK-0048](TASK-0048-list-framework-saved-views.md), [TASK-0049](TASK-0049-contacts-backend.md), [TASK-0051](TASK-0051-deals-backend.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-22 - main session - unblocked: TASK-0048, TASK-0049 and TASK-0051 built (`in-review`); moved to `todo`.

## Outcome
