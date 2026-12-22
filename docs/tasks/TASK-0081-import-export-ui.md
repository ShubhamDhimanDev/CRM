---
id: TASK-0081
title: Build the import wizard and the export buttons
type: task
status: backlog
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [65]
depends_on: [TASK-0065, TASK-0066]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, import, export, ui]
---

# TASK-0081: Build the import wizard and the export buttons

## Description

Plan row #65. Upload, map and run imports; export lists.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #65. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #14, A1.

## Acceptance criteria

- [ ] The wizard uploads a CSV, shows the 20-row preview, maps columns to fields, sets options and starts the import.
- [ ] A run page shows progress and counts and offers the report when it is done.
- [ ] The deals and contacts lists have an Export button for users with the permission; large exports say the file will be ready shortly.

## Implementation notes

- Files/areas: `resources/js/pages/imports/`.
- Depends on: [TASK-0065](TASK-0065-csv-import.md), [TASK-0066](TASK-0066-csv-export.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.

## Outcome
