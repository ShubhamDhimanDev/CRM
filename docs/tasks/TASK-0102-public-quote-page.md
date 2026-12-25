---
id: TASK-0102
title: Build the public quote page
type: task
status: in-review
owner: frontend-developer
priority: high
plan: PLAN-0001
plan_rows: [80]
depends_on: [TASK-0101]
created: 2026-12-23
updated: 2026-12-24
related: [REQ-0001, DES-0009]
tags: [m2, quotes, public, ui]
---

# TASK-0102: Build the public quote page

## Description

Plan row #80. What the customer sees when opening the link in the email.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #80. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #42.

## Acceptance criteria

- [x] The page shows the brand, the quote with lines, tax and total, how long it is valid, and the PDF.
- [x] Accepting asks for a name and a confirmation, and then shows that it was accepted.
- [x] Accepted, expired, replaced and cancelled quotes each have a clear page without an accept button.
- [x] Nothing internal is in the page or its data: no costs, notes, owner details or other records.
- [ ] Works at 360 px, with the keyboard and a screen reader.

## Implementation notes

- Files/areas: `resources/js/pages/quotes/public/`.
- Depends on: [TASK-0101](TASK-0101-quote-acceptance-backend.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-24 - main session - from TASK-0098: the customer's link shows the PDF for now (`QuoteLinkHandler`); this page takes its place and gives the PDF an address of its own.
- 2026-12-24 - main session - unblocked: TASK-0101 built (`in-review`); moved to `todo`. From it: the address `quotes.public.accept` with `name` and `confirmed`; links of replaced and cancelled quotes are revoked and show the general page for links that no longer work, so decide here whether they need a page of their own.
- 2026-12-24 - main session - built the page, the PDF address and the words for links that stopped working. Checked with a throwaway test of three cases, deleted after it passed, and by rendering each state of the page outside a browser with its data. Gate: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass. Not tried in a browser, so the criterion on 360 px, keyboard and screen reader stays open. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `resources/js/pages/quotes/public/show.tsx`, `resources/js/components/quotes/{accept-quote-form,customer-quote-content}.tsx`; `pages/public/link-invalid.tsx` shows a reason when there is one.
- `app/Modules/Quotes/Queries/CustomerQuote.php` names every key the page gets; `QuoteLinkHandler` shows the page; route `quotes.public.pdf`.
- Platform: `PublicLinkHandler::closedReason()`, `ResolvePublicLink::closedReason()`.

Notes for the next tasks:

- The public invoice page can work the same way: own handler, own PDF address, `closedReason()`. `TotalRow` in `quote-totals.tsx` takes amounts the server wrote.
- The page shows the phone and email of the business settings, and none when they are empty.
