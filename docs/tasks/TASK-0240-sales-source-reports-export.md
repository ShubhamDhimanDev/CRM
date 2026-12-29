---
id: TASK-0240
title: Build the sales and source reports with CSV and PDF export
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: [TASK-0137]
created: 2026-12-28
updated: 2026-12-29
related: [REQ-0001, DES-0024]
tags: [reporting, phase-2]
---

# TASK-0240: Build the sales and source reports with CSV and PDF export

## Description

Feature #62 without ad spend and the export part of #63 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). Design: [DES-0024](../designs/DES-0024-reports-exports-email.md).

## Acceptance criteria

- [x] A report on sales by owner, and one on leads, wins and won value by source, channel and campaign, for a chosen period next to the one before it.
- [x] Only deals the reader may see count, and the figures agree with the dashboard.
- [x] Both can be downloaded as CSV and PDF with a permission of its own; every export is audited.
- [x] Ad spend, cost per lead and return on ad spend: moved to [TASK-0280](TASK-0280-ad-spend-in-reports.md).

## Implementation notes

- Files/areas: `app/Modules/Reporting/`, `resources/js/pages/reporting/report.tsx`, `resources/views/documents/reporting/`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Reporting`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-28 - main session - created and built. Tried in a browser with the demo data on MariaDB: both reports, own dates, both downloads, phone and dark.

- 2026-12-29 - main session - ad spend built in TASK-0280, by hand or from a file.

## Outcome

Routes `reporting.reports.show` (listed for Claude) and `reporting.reports.export` (left out: a file).
