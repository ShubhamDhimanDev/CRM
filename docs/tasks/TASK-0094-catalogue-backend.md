---
id: TASK-0094
title: Build the catalogue backend
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [73]
depends_on: [TASK-0048, TASK-0085]
created: 2026-12-23
updated: 2026-12-23
related: [REQ-0001, DES-0009, DES-0005]
tags: [m2, catalogue, backend]
---

# TASK-0094: Build the catalogue backend

## Description

Plan row #73. Products and services with prices, tax rate and custom attributes. See [DES-0009](../designs/DES-0009-money-tax-catalogue-quotes-numbering.md) (Catalogue).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #73. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #38.

## Acceptance criteria

- [x] Items can be created, edited, switched off, archived and restored; the SKU is unique whatever its letter case.
- [x] Custom attributes are custom fields of `catalogue.item`; the packs' item fields are seeded.
- [x] The list `catalogue.items` has the designed columns, filters, saved views and CSV export.
- [x] Cost prices appear nowhere without `catalogue.item.view_cost`, including filters, sorting and export.
- [x] `ItemSearch` finds active items by SKU, name and searchable custom fields, at most 20.
- [x] Only active tax rates can be chosen; no rate means the default. Every change is audited.

## Implementation notes

- Files/areas: `app/Modules/Catalogue/`.
- Depends on: [TASK-0048](TASK-0048-list-framework-saved-views.md), [TASK-0085](TASK-0085-communications-catalogue-schema.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-23 - main session - unblocked: TASK-0085 built (`in-review`); moved to `todo`.
- 2026-12-23 - main session - built the item Actions, the list with export, the search, the controllers and the routes. Found and fixed on the way: `AsMoney` saw an unchanged price as changed on SQLite and wrote an audit entry for it (it now compares amounts); the CSV export cut a unit price to the currency's decimals. New in Platform: `ListFilters::money()` and `RecordType::$restrictedAttributes`. Design changes recorded in DES-0009. Checked with a throwaway test (create, edit, switch off, archive, restore, SKU in other letter case, wrong values, a save without changes; cost prices in list, filter, sorting, export, item page, search and audit log; every filter; search; module off); deleted. Gate: 1608 tests, Larastan, Pint, `vp check` and `tsc` pass. The search was not tried on MySQL. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `app/Modules/Catalogue/`: `Data/ItemData.php`, `Enums/ItemAvailability.php`, `Actions/{ItemRules,CreateItem,UpdateItem,ArchiveItem,UnarchiveItem}.php`, `Queries/{ItemList,ItemSearch,ItemDetails}.php`, `Http/Controllers/{ItemController,ItemExportController,ItemSearchController}.php`, `Http/Requests/ItemRequest.php`, `routes/web.php`.

Notes for the next tasks:

- The pages `catalogue/index` and `catalogue/show` do not exist yet, so `/catalogue` cannot be opened in the browser until TASK-0096. That task also adds the menu item and registers `ItemSearch` in the `SearchProviderRegistry` for the top-bar search.
- The form posts `type`, `name`, `sku`, `description`, `unit`, `sell_price`, `cost_price` (leave the key out without `can.viewCost`, otherwise it is refused), `tax_rate_key` (null is the default rate), `is_active` and `custom_fields`. Prices are strings.
- The list has the first `money` filter (`gte`, `lte`, `between`, `empty`, `not_empty`); check that the filter input of the frontend takes amounts.
- The importer (TASK-0095) uses `CreateItem` and `UpdateItem` with `ItemData`; `includesCost: false` leaves the cost price alone.
- The quote builder (TASK-0097) gets items from `GET /catalogue/search?search=` or `ItemSearch::offered()`. The cost price of a quote line needs the same protection: declare it in `restrictedAttributes` when quote lines are audited.
