---
id: TASK-0097
title: Build the quote builder backend
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [77]
depends_on: [TASK-0051, TASK-0086, TASK-0087, TASK-0088, TASK-0094]
created: 2026-12-23
updated: 2026-12-23
related: [REQ-0001, DES-0009]
tags: [m2, quotes, backend]
---

# TASK-0097: Build the quote builder backend

## Description

Plan row #77. Creating and changing quotes on a deal. See [DES-0009](../designs/DES-0009-money-tax-catalogue-quotes-numbering.md) (Quotes, T2, T6, T7).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #77. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #41.

## Acceptance criteria

- [x] `CreateQuote` makes a draft on an open deal the user may see, with number, contact, owner, team, and the currency and tax setup of that moment.
- [x] `SaveQuoteLines` saves catalogue and free lines with discounts on drafts only and stores the calculated totals; `POST /quotes/calculate` gives the same totals without saving.
- [x] `ReviseQuote` copies a sent quote into a new draft; `CancelQuote` cancels a draft or sent one; nothing is ever deleted.
- [x] The list `quotes.quotes` respects own, team and all visibility; cost prices need `catalogue.item.view_cost`.
- [x] Quotes follow the deal's owner until accepted, move when contacts are merged, and drafts and sent quotes are cancelled when the deal is deleted.
- [x] `quotes.defaults` holds days of validity, introduction and terms; changes are audited.

## Implementation notes

- Files/areas: `app/Modules/Quotes/`.
- Depends on: [TASK-0051](TASK-0051-deals-backend.md), [TASK-0086](TASK-0086-quotes-billing-payments-schema.md), [TASK-0087](TASK-0087-money-tax-calculator.md), [TASK-0088](TASK-0088-numbering-service.md), [TASK-0094](TASK-0094-catalogue-backend.md).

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
- 2026-12-23 - main session - built the quote Actions, the preview, the list with export and search, the policy, the listeners, the merge participant, the settings group and the routes. `SaveQuoteLines` became `SaveQuote`; the changes to the design are recorded in DES-0009. Found and fixed while trying it: lines came out in another order when some left out optional fields (validated arrays are built rule by rule). Checked with a throwaway test (create, save, preview equal to the stored totals, reorder and remove, wrong values, closed deal, no currency; own quotes only; cost and margin hidden in pages, preview and export; states, filters, search; new version, cancelling with its link; owner change, merge, deleted deal); deleted. Gate: 1608 tests, Larastan, Pint, `vp check` and `tsc` pass. Locks and search were not tried on MySQL. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `app/Modules/Quotes/`: `Actions/{CreateQuote,SaveQuote,PriceQuote,ReviseQuote,CancelQuote,QuoteTimeline}.php`, `Data/{QuoteContent,QuoteLineContent,PricedQuote,QuoteMargin}.php`, `Data/Settings/QuoteDefaultsSettings.php`, `Enums/QuoteState.php`, `Events/QuoteCancelled.php`, `Listeners/{MoveQuotesToDealOwner,CancelQuotesOfDeletedDeal}.php`, `Access/QuotesOfMergedContact.php`, `Policies/QuotePolicy.php`, `Queries/{QuoteList,QuoteSearch,QuoteStates,QuoteDetails}.php`, `Http/`, `routes/web.php`.

Notes for the next tasks:

- The pages `quotes/index`, `quotes/show` and `quotes/edit` do not exist yet, so nothing under `/quotes` opens in the browser until TASK-0099 and TASK-0100. TASK-0099 also adds the menu item, registers `QuoteSearch` for the top-bar search and shows the errors `deal` and `currency` of `POST /deals/{deal}/quotes`.
- The builder sends `title`, `intro`, `terms`, `discount_type`, `discount_value` and `lines` (`id`, `catalogue_item_id`, `sku`, `description`, `quantity`, `unit`, `unit_price`, `tax_rate_key`, `discount_type`, `discount_value`, `cost_price`); numbers are strings. Leave `cost_price` out without `can.viewCost`, otherwise it is refused. Send `quote_id` too for the preview. The error `quote` means the quote was changed or sent meanwhile.
- After saving, take the line ids from the new props; a line sent without its id again is stored as another line.
- Sending (TASK-0098) sets `issue_date` and `valid_until` from `QuoteDefaultsSettings::$valid_days`, counting from `QuoteStates::today()`; add its timeline entries to `QuoteTimeline`. Lock in the order deal, quote, number.
- The purpose `quotes.view` is not registered yet; `IssuePublicLink` refuses it until a `PublicLinkHandler` exists.
