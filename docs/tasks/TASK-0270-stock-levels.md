---
id: TASK-0270
title: Keep the quantity on hand and show it on quotes
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: []
created: 2026-12-29
updated: 2026-12-29
related: [REQ-0001, DES-0009, DES-0027]
tags: [catalogue, stock, quotes, billing]
---

# TASK-0270: Keep the quantity on hand and show it on quotes

## Description

Feature #39 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md).
The design is [DES-0027](../designs/DES-0027-stock-levels-promotions.md).

## Acceptance criteria

- [x] A product shows how many are on hand and the latest changes, with who made them.
- [x] Staff with the right count, add and take out, and set from when stock is low.
- [x] An issued invoice takes its products off once; a voided one puts them back.
- [x] Quote lines show the stock and warn when there is not enough; the customer never sees it.
- [x] The list has a stock column and filter, and the import a stock column.
- [x] Claude has the actions.

## Implementation notes

- Files/areas: `app/Modules/Catalogue/`, two listeners in `app/Modules/Billing/Listeners/`, `resources/js/components/catalogue/`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-29 - backend-developer - built; status `in-review`. Tests on PHP 8.3: 2,919; SQLite 2,906 passed and 13 skipped, MariaDB 10.11 2,918 passed and one import test failed while both runs shared the folders for test files; it passes five times out of five on its own.

## Outcome

Waiting for review. Tests: `StockTest`, `ImportItemsTest`.
