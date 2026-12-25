---
id: TASK-0087
title: Build the money and tax calculator and show amounts in the currency
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [75]
depends_on: [TASK-0085]
created: 2026-12-23
updated: 2026-12-23
related: [REQ-0001, DES-0009]
tags: [m2, money, tax, catalogue]
---

# TASK-0087: Build the money and tax calculator and show amounts in the currency

## Description

Plan row #75. One calculator for quotes and invoices, the missing money operations, and one way to show amounts. See [DES-0009](../designs/DES-0009-money-tax-catalogue-quotes-numbering.md) (M1-M10, T1-T3, Calculation).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #75. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #41, #44.

## Acceptance criteria

- [x] `Money` gains multiplication, percentage, comparison and `allocate` (largest remainder); no float is used anywhere.
- [x] `CalculateTotals` turns a `DocumentInput` into `DocumentTotals` for inclusive and exclusive prices, `per_line` and `per_document` rounding, and line and document discounts, following the design's step table.
- [x] Lines and tax groups always add up to the printed totals in currencies with 0, 2 and 3 decimals.
- [x] Quantities, prices, discounts and percentages outside the rules are refused with an error at the field; `MoneyRules` holds the shared validation.
- [x] `MoneyFormatter` formats on the server; pages get a shared `currency` prop and show every amount through one helper. Deals, the board and the contact page show the currency too.

## Implementation notes

- Files/areas: `app/Modules/Platform/Data/Money.php`, `app/Modules/Catalogue/Actions/CalculateTotals.php`, `app/Http/Middleware/HandleInertiaRequests.php`, `resources/js/lib/amount.ts`.
- Closes a known M1 gap: amounts are shown without a currency today.
- Depends on: [TASK-0085](TASK-0085-communications-catalogue-schema.md).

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
- 2026-12-23 - main session - built `CalculateTotals` with its input and result Data in Catalogue; `Money` gained `times`, `percent`, `portion`, `allocate`, `compare` and `isStorable`; added the `MoneyRules` trait, `MoneyFormatter` and the shared `currency` prop. Pages show amounts with `<Money>` and take them with `<MoneyField>`: deals list, deal page, board, contact page and the deal dialogs. The `money` list column type exports `1234.50`; a won deal's timeline entry uses the formatter; a deal value too large for the column is refused instead of failing in the database. Checked with a throwaway test (hand-worked cases, 2,500 random documents in JPY, AUD and KWD over both price bases and both rounding modes, 15 refused inputs, the formatter and the prop); deleted. Gate: 1608 tests, Larastan, Pint, `vp check` and `tsc` pass. Pages not opened in a browser. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `app/Modules/Catalogue/Actions/CalculateTotals.php` takes a `DocumentInput` and gives `DocumentTotals`: lines, tax per rate and totals, all in whole minor units. It reads no settings and no data; the caller passes the document's own price basis, rounding, currency and rates.
- `app/Modules/Platform/Contracts/Concerns/MoneyRules.php`, `app/Modules/Platform/Contracts/MoneyFormatter.php`, `resources/js/components/money.tsx`, `resources/js/components/money-field.tsx`, `resources/js/lib/money.ts` (replaces `amount.ts`).

Notes for the next tasks:

- Errors are keyed `lines.<index>.quantity`, `.unit_price`, `.discount_value`, `.tax_rate_percent`, `discount_value` and `lines`. A form that sends a rate key must show `tax_rate_percent` errors at the rate.
- A document without lines has totals of zero, and refuses a fixed discount above zero.
- With tax per document, a line's tax is its share of the rate's tax, so equal lines can differ by one minor unit.
- Deal values are still rounded to the currency when saved; amounts on quotes and invoices with too many decimals are refused.
