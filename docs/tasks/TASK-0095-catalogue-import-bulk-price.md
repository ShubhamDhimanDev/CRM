---
id: TASK-0095
title: Build the catalogue import and the bulk price update
type: task
status: in-review
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [73]
depends_on: [TASK-0065, TASK-0094]
created: 2026-12-23
updated: 2026-12-26
related: [REQ-0001, DES-0009]
tags: [m2, catalogue, import, backend]
---

# TASK-0095: Build the catalogue import and the bulk price update

## Description

Plan row #73. Price lists come in by CSV, and many prices change at once. See [DES-0009](../designs/DES-0009-money-tax-catalogue-quotes-numbering.md) (CSV import, Bulk price update).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #73. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #38.

## Acceptance criteria

- [x] The importer `catalogue.items` updates by SKU or creates, maps columns to item and custom fields, takes a tax rate by key or name, and reports rejected rows.
- [x] A bulk change works on the filtered list, for sell or cost price, by percentage, amount or a fixed price, with a preview of the count and the first 50 changes.
- [x] It runs in the background in chunks and continues after a stop without changing any item twice; progress and result are visible.
- [x] Every changed price is audited, with one summary entry; existing quotes stay as they are.

## Implementation notes

- Files/areas: `app/Modules/Catalogue/Actions/`; import framework from TASK-0065.
- Depends on: [TASK-0065](TASK-0065-csv-import.md), [TASK-0094](TASK-0094-catalogue-backend.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-23 - main session - unblocked: TASK-0094 built (`in-review`); moved to `todo`.
- 2026-12-26 - main session - built the importer and the bulk price change (backend). Checked with a throwaway test of five cases, deleted after it passed: one file with new, changed and rejected rows; no cost column without the permission; preview, start and a second click; a run of 1,203 items stopped in its second part and continued, with every item changed once; a starter who lost the permission. Gate: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass. Not tried on MySQL or with real queue workers. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- Import: `Actions/ItemImporter.php`, key `catalogue.items`, permission `catalogue.item.update`. It already works on the general import page (`/imports`).
- Bulk prices: `Actions/{PreviewPriceChange,ApplyPriceChange,FinishPriceChange,PriceChangeRules}.php`, `Data/PriceAdjustment.php`, `Queries/{PriceChangeItems,LatestPriceChange}.php`, `Jobs/RunPriceChange.php`, `Events/CatalogueItemsRepriced.php`, `Http/Controllers/PriceChangeController.php`, migration `2026_12_26_100000`.
- Platform: `RecordAudit::many()`; `Importer::fields(User $user)`.

Notes for the next tasks:

- `POST /catalogue/price-changes/preview` answers JSON: `count`, `keptCount`, `changes` (the first 50 by name; `newPrice` null keeps its price) and `previousChangeId`. `POST /catalogue/price-changes` takes the same fields (`filters`, `search`, `target`, `operation`, `value`) and `previous_change_id`. Errors are keyed `filters…`, `target`, `value` and `price_change`. Always send `filters`, also when it is empty.
- The page `catalogue/index` gets `priceChange` (the latest run; ask for this prop alone to follow it) and `importer` for the import button. `POST /catalogue/price-changes/{id}/resume` goes on when `canResume` is true.
- A running change cannot be cancelled, and a finished one cannot be undone; the audit log has the old price of every item.
- Nobody gets a notification when a change ends; `CatalogueItemsRepriced` is there for it.
- An install that ran the earlier migrations needs `php artisan crm:upgrade` for the new columns.
