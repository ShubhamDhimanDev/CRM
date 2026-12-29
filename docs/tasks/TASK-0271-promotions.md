---
id: TASK-0271
title: Give quotes promotions by themselves
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: [TASK-0270]
created: 2026-12-29
updated: 2026-12-29
related: [REQ-0001, DES-0009, DES-0027]
tags: [catalogue, promotions, quotes]
---

# TASK-0271: Give quotes promotions by themselves

## Description

Feature #40 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md).
The design is [DES-0027](../designs/DES-0027-stock-levels-promotions.md).

## Acceptance criteria

- [x] A page lists the promotions; staff with the right add, change and switch them off.
- [x] Buy N and pay for M, an amount off each, and a percentage off a first order work, on the days they run.
- [x] The preview, the saved quote, the page of the customer and the PDF show the same price and the name of the promotion.
- [x] A discount by hand wins, and a quote can go without promotions.
- [x] A sent quote keeps its price; a draft with a promotion that is over is not sent.
- [x] Claude has the actions.

## Implementation notes

- Files/areas: `app/Modules/Catalogue/Actions/PromoteLines.php`, `app/Modules/Quotes/Actions/PriceQuote.php`, `resources/js/pages/catalogue/promotions.tsx`.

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

Waiting for review. Tests: `PromotionTest`, `QuotePromotionTest`.
