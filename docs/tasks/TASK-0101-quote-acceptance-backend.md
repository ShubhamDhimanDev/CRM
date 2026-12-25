---
id: TASK-0101
title: Build the online acceptance of quotes
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [79]
depends_on: [TASK-0033, TASK-0098]
created: 2026-12-23
updated: 2026-12-24
related: [REQ-0001, DES-0009, DES-0008]
tags: [m2, quotes, public, backend]
---

# TASK-0101: Build the online acceptance of quotes

## Description

Plan row #79. The customer accepts a quote through the link. See [DES-0009](../designs/DES-0009-money-tax-catalogue-quotes-numbering.md) (`AcceptQuote`).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #79. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #42.

## Acceptance criteria

- [x] `AcceptQuote` records name, time, address and browser; a second acceptance changes nothing and shows the accepted quote.
- [x] Expired, replaced and cancelled quotes cannot be accepted, also when two quotes of a deal are accepted at the same moment.
- [x] The deal's other drafts and sent quotes are replaced and their links stop working; the deal value becomes the quote's total; the deal moves to the stage with the purpose `quotes.quote_accepted` when one is set.
- [x] The deal's owner and the team's managers are alerted (`quotes.quote_accepted`); timeline, audit and `QuoteAccepted` are written.
- [x] `AcceptedQuoteForDeal` gives Billing the accepted quote with its lines and totals.
- [x] Pending follow-up steps stop when the quote is no longer open or the deal is closed.

## Implementation notes

- Files/areas: `app/Modules/Quotes/Actions/AcceptQuote.php`.
- Setting the deal value needs a small Action in Pipelines, because `UpdateDeal` always writes title and priority too.
- The won dialog needs no extra link to Quotes: it already starts with the deal's value.
- Depends on: [TASK-0033](TASK-0033-notifications-backend-preferences.md), [TASK-0098](TASK-0098-quote-sending-pdf.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-24 - main session - unblocked: TASK-0098 built (`in-review`); moved to `todo`. From it: `SupersedeQuote` also takes drafts; the stage purpose `quotes.quote_accepted` is still to be registered.
- 2026-12-24 - main session - built accepting a quote with its effects, the alert and the query for Billing. Checked with a throwaway test of four cases, deleted after it passed. Two acceptances at the very same moment were not tried, because SQLite cannot show it; the deal is locked first, and a quote replaced meanwhile is refused. Gate: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass (three existing tests list every alert type and got the new one; their two files were run again on their own). Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- Quotes: `Actions/AcceptQuote.php`, `Events/QuoteAccepted.php`, `Data/{QuoteAcceptance,AcceptedQuote,AcceptedQuoteLine}.php`, `Queries/AcceptedQuoteForDeal.php`, `Quote::dealValue()`, `Listeners/{NotifyQuoteAccepted,StopFollowUpsOfClosedDeal}.php`, `Http/Controllers/PublicQuoteController.php`, `Http/Requests/AcceptQuoteRequest.php`; route `quotes.public.accept`. `SupersedeQuote` and `CancelQuote` cancel the quote's waiting automation steps.
- Registered: stage purpose, notification type and timeline entry for an accepted quote; Quotes now depends on Notifications.
- Pipelines: `Actions/SetDealValue.php`. Platform: `Queries/TeamManagers.php`.

Notes for the next tasks:

- TASK-0102: post `name` and `confirmed` to `quotes.public.accept`; errors come back at `name`, `confirmed` and `quote`, always to the address of the link. Replaced and cancelled quotes have revoked links, so the customer sees the general page that the link is no longer valid (410), not a page of the quote.
- TASK-0103: use `AcceptedQuoteForDeal::find($dealId)`; compare the deal's value with `AcceptedQuote::$dealValue`, not with the total. A quote can be accepted after its deal was won.
- The condition `quotes.quote_is_open` and the follow-up rule belong to the automation tasks; there is no automation trigger for an accepted quote.
