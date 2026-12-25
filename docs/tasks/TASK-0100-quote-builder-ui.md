---
id: TASK-0100
title: Build the quote builder page
type: task
status: in-review
owner: frontend-developer
priority: high
plan: PLAN-0001
plan_rows: [78]
depends_on: [TASK-0097]
created: 2026-12-23
updated: 2026-12-24
related: [REQ-0001, DES-0009]
tags: [m2, quotes, ui]
---

# TASK-0100: Build the quote builder page

## Description

Plan row #78. The page on which a quote is written.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #78. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #41.

## Acceptance criteria

- [x] Lines are added from the catalogue by search or as free text, changed, reordered and removed, also with the keyboard.
- [x] Quantity, price, discount and tax rate per line and a discount on the whole quote can be set; errors show at their field.
- [x] Totals come from the server while typing; the page never calculates them itself and shows when they are being updated.
- [x] Users with the permission see cost and margin; others do not get the figures.
- [x] Unsaved changes are not lost without a question. Works at 360 px.

## Implementation notes

- Files/areas: `resources/js/pages/quotes/edit.tsx`.
- Depends on: [TASK-0097](TASK-0097-quote-builder-backend.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-23 - main session - unblocked: TASK-0097 built (`in-review`); moved to `todo`.
- 2026-12-24 - main session - built the page `quotes/edit` and, so that it can be reached, the deal page panel with the deal's quotes and "New quote" (from TASK-0099). Checked with a throwaway test of the panel and the page's props and by rendering the page once on the server with real props; both deleted. Gate: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass. Not tried in a browser: typing, dragging, the keyboard, the questions before leaving and 360 px. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `resources/js/pages/quotes/edit.tsx`; `resources/js/components/quotes/` (`quote-line-list`, `quote-line-card`, `discount-fields`, `catalogue-item-search`, `quote-totals`, `deal-quotes-panel`); `resources/js/lib/{quote-builder,quote-states}.ts`; `resources/js/hooks/{use-quote-calculation,use-unsaved-changes,use-typed-search,use-focus-invalid}.ts`; `resources/js/types/{quotes,catalogue}.ts`; `app/Modules/Quotes/Queries/QuotesOfDeal.php`.
- Shared parts split off for reuse: `SearchCombobox` and `useTypedSearch` (from `RecordPicker` and `useQuickSearch`), `useFocusInvalid` (from `FormDialog`); `Money` and `MoneyField` take the currency of a document.

Notes for the next tasks:

- TASK-0099: link the numbers in `DealQuotesPanel` to the quote page (now only drafts link, to the builder); reuse `QuoteTotals` and `quoteStateLabels`; the builder has no buttons for sending and cancelling yet. `GET /quotes/{quote}/edit` of a quote that is no draft goes to the quote page, which does not exist yet.
- `useUnsavedChanges` works for any page with a form of its own.
