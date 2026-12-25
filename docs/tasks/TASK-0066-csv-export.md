---
id: TASK-0066
title: Build CSV export of the visible deals and contacts
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [64]
depends_on: [TASK-0048, TASK-0049, TASK-0051]
created: 2026-12-22
updated: 2026-12-23
related: [REQ-0001, DES-0007, DES-0008]
tags: [m1, export, backend]
---

# TASK-0066: Build CSV export of the visible deals and contacts

## Description

Part 2 of 2 of plan row #64 (size L). Export the current list as CSV, only with records the user may see. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#lists-record-types-and-exports) (Exporters).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #64. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: A1.

## Acceptance criteria

- [x] `POST /deals/export` and `POST /contacts/export` export the list with its current filters, columns and sort through `ListQuery`, so `visibleTo` applies.
- [x] Up to 1,000 rows stream at once; larger exports run on the `reports` queue and the user is notified when the file is ready.
- [x] Exports need `.export` at the user's scope and are audited with the filters and row count.
- [x] Files are on the private disk, downloadable only by the requester through a temporary signed URL, and deleted after 7 days.
- [x] Cells that start with `=`, `+`, `-` or `@` are escaped so spreadsheets do not run them as formulas.

## Implementation notes

- Files/areas: `app/Modules/Platform/` (`Exporter` contract, `QueueListExport`), exporters in Pipelines and Contacts.
- Depends on: [TASK-0048](TASK-0048-list-framework-saved-views.md), [TASK-0049](TASK-0049-contacts-backend.md), [TASK-0051](TASK-0051-deals-backend.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-22 - main session - unblocked: TASK-0048, TASK-0049 and TASK-0051 built (`in-review`); moved to `todo`.
- 2026-12-23 - main session - started (chosen by the user); built the export of a list, the job for large ones, the download, the notification and the daily cleanup. DES-0007 and DES-0008 amended.
- 2026-12-23 - main session - 4 throwaway tests (contents and escaping, filters and order, a manager who sees more contacts than they may export, a queued file with its notification, download by the requester only, the cleanup, both kinds of failure) passed and were deleted. Writing 50,000 contacts took 4.1 s and 5 MB of memory (local SQLite). Two existing tests that list every notification type got the new one; all 1583 tests passed, PHPStan, Pint, `tsc` and the build clean. Not tried on MySQL, with a real worker or in a spreadsheet program; no kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`.

## Outcome

- `POST /deals/export` and `POST /contacts/export` take what the list's address takes (filters, sort, columns, search, saved view) and need the list's export permission. A record is in the file only when the user may both view and export it.
- Up to 1,000 rows are the answer itself. A larger export becomes a run on the `reports` queue; the requester is told when the file is ready or could not be made: in the app always, by email until turned off, by push when turned on.
- The file is on the private disk. Its signed link works for the requester only, for 7 days; `platform:prune-exports` deletes expired files daily at 03:00 and keeps the runs.
- Every export is audited as `contacts.contact.exported` or `pipelines.deal.exported`, with the filters, columns, order, search and row count.
- Texts that start with `=`, `+`, `-` or `@` get an apostrophe in front, so a phone number such as `+61412345678` does too. Dates are written as `2026-12-23 14:05` in the install's timezone, numbers without separators.
- **How to add an export to a list:** set `exportPermission` on its `ListDefinition` and add a route whose controller calls `ExportList`.
- **Open points:** there is no Export button yet (TASK-0081). With more than one server, the web and worker servers must share the private disk.
