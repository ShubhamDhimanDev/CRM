---
id: TASK-0099
title: Build the quotes list, the quote page and the panel on the deal
type: task
status: in-review
owner: frontend-developer
priority: high
plan: PLAN-0001
plan_rows: [78]
depends_on: [TASK-0098]
created: 2026-12-23
updated: 2026-12-24
related: [REQ-0001, DES-0009]
tags: [m2, quotes, ui]
---

# TASK-0099: Build the quotes list, the quote page and the panel on the deal

## Description

Plan row #78. Finding quotes and working with them after they are written.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #78. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #41.

## Acceptance criteria

- [x] The list shows quotes with status, filters and saved views; expired quotes are marked.
- [x] The quote page shows lines, totals, status, history of revisions and the PDF, with the actions the user may take.
- [x] The deal page has a panel with its quotes and a button for a new one.
- [x] The send dialog shows the recipient and an optional message and says when the contact has no email address.
- [ ] Works at 360 px and with the keyboard only.

## Implementation notes

- Files/areas: `resources/js/pages/quotes/`, `resources/js/components/quotes/` (panel through `DealPanelRegistry`).
- Depends on: [TASK-0098](TASK-0098-quote-sending-pdf.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-23 - main session - from TASK-0097: also add the menu item and register `QuoteSearch` for the top-bar search.
- 2026-12-24 - main session - from TASK-0100: the deal page panel and its button for a new quote exist (`DealQuotesPanel`, `QuotesOfDeal`); still to do here: links to the quote page.
- 2026-12-24 - main session - unblocked: TASK-0098 built (`in-review`); moved to `todo`. See the notes in its outcome for the send dialog, the state of the email and the PDF link.
- 2026-12-24 - main session - built the list, the quote page and the send dialog; the menu item and the top-bar search are registered. Checked with a throwaway test of three cases, deleted after it passed, and by rendering both pages outside a browser with its data. Gate: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass (one existing test lists the whole menu and got the new item; it was run again on its own). Not tried in a browser, so the 360 px and keyboard criterion stays open. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `resources/js/pages/quotes/{index,show}.tsx`, `resources/js/components/quotes/{send-quote-dialog,quote-line-summary,quote-state-badge}.tsx`; `deal-quotes-panel.tsx` links to the quote page and, for drafts, to the builder; the builder has a button to the quote page.
- `app/Modules/Quotes/Queries/QuoteVersions.php`; the page props `versions` and `taxLabel`; `quote.hasPdf` and `quote.deal.isOpen` in `QuoteDetails` (`quote.revisions` is gone). `can.send` and `can.revise` are false on a closed deal.
- Shared: `components/record-details.tsx` (`Detail`, `Section`; the deal and contact pages use it too), `closeLabel` on `FormDialog`, an optional `value` on a list label.

Notes for the next tasks:

- TASK-0101: the page shows `acceptedAt` and `acceptedName` already.
- The page does not show the customer's link; staff send it again by email.
