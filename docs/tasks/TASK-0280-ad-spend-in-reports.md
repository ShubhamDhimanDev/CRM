---
id: TASK-0280
title: Add ad spend, cost per lead and return on ad spend to the reports
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: [TASK-0240]
created: 2026-12-29
updated: 2026-12-29
related: [REQ-0001, DES-0024]
tags: [reporting, ads, import, phase-2]
---

# TASK-0280: Add ad spend, cost per lead and return on ad spend to the reports

## Description

The rest of feature #62 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). No Meta or Google account is connected, so staff enter spend by hand or import a CSV file. Design: [DES-0024](../designs/DES-0024-reports-exports-email.md), "Ad spend".

## Acceptance criteria

- [x] Ad spend can be added, changed, deleted, listed and exported, with permissions of its own, and is audited.
- [x] A CSV file with the column names of Google Ads or Meta imports without matching columns by hand, and importing it again counts nothing twice.
- [x] The source report shows spend, cost per lead and return on ad spend, in total, by channel and by campaign, on the page, in the CSV and PDF files and in the email.
- [x] Only people who see all deals get those figures.
- [x] Claude can read and enter ad spend.

## Implementation notes

- Files/areas: `app/Modules/Reporting/`, `resources/js/pages/reporting/ad-spend.tsx`, `resources/js/components/reporting/`.
- A Google Ads file starts with title lines above the column names; delete them first, and add the segment "Day" to the report.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Reporting`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-29 - main session - created and built. The reporting tests also pass on MariaDB 10.11. Tried in a browser with the demo data: adding, a refused entry, an import, deleting, the report, phone and dark. Not tried with a real export of Google Ads or Meta.

## Outcome

Routes `reporting.ad-spend.*`, table `ad_spends`, importer `reporting.ad_spend`. Role Accounts can now open the import page, for ad spend only.
