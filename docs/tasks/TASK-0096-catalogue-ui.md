---
id: TASK-0096
title: Build the catalogue pages
type: task
status: in-review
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

- [x] The list shows items with search, filters, saved views, export and import.
- [x] Items are added and edited in a form with prices in the install's currency, tax rate and custom fields; the page says whether prices include tax.
- [x] The bulk price dialog shows the preview before anything changes, then the progress.
- [x] Cost prices and buttons follow the user's permissions.
- [ ] Works at 360 px and with the keyboard only.

## Implementation notes

- Files/areas: `resources/js/pages/catalogue/`, `resources/js/components/catalogue/`.
- Depends on: [TASK-0087](TASK-0087-money-tax-calculator.md), [TASK-0094](TASK-0094-catalogue-backend.md), [TASK-0095](TASK-0095-catalogue-import-bulk-price.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-23 - main session - from TASK-0094: also add the menu item, register `ItemSearch` for the top-bar search, and check that the filter input takes amounts (first `money` filter).
- 2026-12-26 - main session - unblocked: TASK-0095 built (`in-review`); moved to `todo`. Its outcome lists what the bulk price dialog and the import button get.
- 2026-12-26 - main session - built the list, the item page, the item form and the bulk price dialog. Checked with a throwaway test of two cases, deleted after it passed: the props of both pages, the menu item and the top-bar search; the preview and the start with what the dialog sends; adding an item; a filter on price; an agent without cost prices, import and price changes. The existing navigation test expects the new menu item. Gate: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass. Not tried in a browser, so the criterion on 360 px and the keyboard stays open. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `resources/js/pages/catalogue/{index,show}.tsx`; `resources/js/components/catalogue/{item-form-dialog,price-change-dialog,price-change-fields,price-change-preview-table,price-change-progress}.tsx`; `resources/js/lib/catalogue.ts`; types in `resources/js/types/catalogue.ts`.
- `CatalogueServiceProvider` adds the menu item (after Contacts) and registers `ItemSearch` for the top-bar search, which finds offered items only.
- `filter-value-input.tsx` checks the shape of an amount before it filters.

Notes for the next tasks:

- Raising and lowering are separate choices in the bulk price dialog, because many phones show no minus key for amounts.
- The page asks for `priceChange` every 3 seconds while a change is open, and then for the new rows.
