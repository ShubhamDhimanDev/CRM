---
id: TASK-0096
title: Build the catalogue pages
type: task
status: todo
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [74]
depends_on: [TASK-0087, TASK-0094, TASK-0095]
created: 2026-12-23
updated: 2026-12-26
related: [REQ-0001, DES-0009]
tags: [m2, catalogue, ui]
---

# TASK-0096: Build the catalogue pages

## Description

Plan row #74. Pages for the product and service list.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #74. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #38.

## Acceptance criteria

- [ ] The list shows items with search, filters, saved views, export and import.
- [ ] Items are added and edited in a form with prices in the install's currency, tax rate and custom fields; the page says whether prices include tax.
- [ ] The bulk price dialog shows the preview before anything changes, then the progress.
- [ ] Cost prices and buttons follow the user's permissions.
- [ ] Works at 360 px and with the keyboard only.

## Implementation notes

- Files/areas: `resources/js/pages/catalogue/`, `resources/js/components/catalogue/`.
- Depends on: [TASK-0087](TASK-0087-money-tax-calculator.md), [TASK-0094](TASK-0094-catalogue-backend.md), [TASK-0095](TASK-0095-catalogue-import-bulk-price.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-23 - main session - from TASK-0094: also add the menu item, register `ItemSearch` for the top-bar search, and check that the filter input takes amounts (first `money` filter).
- 2026-12-26 - main session - unblocked: TASK-0095 built (`in-review`); moved to `todo`. Its outcome lists what the bulk price dialog and the import button get.

## Outcome

_Filled in when done or cancelled._
