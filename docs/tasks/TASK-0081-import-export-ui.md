---
id: TASK-0081
title: Build the import wizard and the export buttons
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [65]
depends_on: [TASK-0065, TASK-0066]
created: 2026-12-22
updated: 2026-12-23
related: [REQ-0001, DES-0007, DES-0008]
tags: [m1, import, export, ui]
---

# TASK-0081: Build the import wizard and the export buttons

## Description

Plan row #65. Upload, map and run imports; export lists.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #65. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #14, A1.

## Acceptance criteria

- [x] The wizard uploads a CSV, shows the 20-row preview, maps columns to fields, sets options and starts the import.
- [x] A run page shows progress and counts and offers the report when it is done.
- [x] The deals and contacts lists have an Export button for users with the permission; large exports say the file will be ready shortly.

## Implementation notes

- Files/areas: `resources/js/pages/imports/`.
- Depends on: [TASK-0065](TASK-0065-csv-import.md), [TASK-0066](TASK-0066-csv-export.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-23 - main session - from TASK-0066: the Export button has to submit an ordinary form (not an Inertia visit), because the answer can be a file; large exports come back to the list with a message. The pages still need to know whether the user may export.
- 2026-12-23 - main session - from TASK-0065: `ImportController` renders `imports/index` and `imports/show` with the preview, the suggested mapping, the fields by group and the options; both pages are part of this task, and so are the links to them. A failed import can go on and an open one can be cancelled.
- 2026-12-23 - main session - moved to `todo`: its dependencies are built (in review).
- 2026-12-23 - main session - started (chosen by the user); built the upload page, the page of one import, and the Export and Import buttons on both lists. The Export button asks with `fetch` instead of an ordinary form, so it can show that it is busy and why it was refused; `ExportList` answers such a request with a message (202) when the file comes later. The notification about a finished import now opens the page of the import (DES-0008 amended).
- 2026-12-23 - main session - 3 throwaway tests passed and were deleted: the new page props per role, an export as a file, as a message and refused, and an import from the upload to its report. All 1583 existing tests passed, PHPStan, Pint, `tsc`, `vp check` and the build clean. Not opened in a browser; no kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`.

## Outcome

- **Getting there:** an Import button on the contacts and the deals list, for users who may import; it preselects what to import. There is no menu item. The upload page also lists the user's 20 most recent imports.
- **Setting up:** each column shows its first values and a choice of fields by group; a field that takes one column cannot be chosen twice. The page says which required fields have no column, and the import only starts with a field that identifies the contact. The options and the first 20 rows are below.
- **Running:** the page asks for the progress every 3 seconds until the end, then offers the report. A stopped import can go on, an open one can be cancelled.
- **Export:** the button exports what the page address names: filters, order, columns, search and saved view. Up to 1,000 rows download at once; for more, a message says that a notification follows.
- **Components:** `ExportButton` (`components/data-table`) and `ImportButton` (`components/imports`) work for any list with an export or an importer; `ImporterRegistry::getForRecords()` finds the importer of a list.
- **Open point:** an upload over the server's own limit fails before the CRM can explain it, so the 20 MB setting from TASK-0065 matters.
