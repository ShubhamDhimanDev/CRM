---
id: TASK-0103
title: Create invoices from won deals
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [81]
depends_on: [TASK-0056, TASK-0101]
created: 2026-12-23
updated: 2026-12-24
related: [REQ-0001, DES-0011]
tags: [m2, billing, backend]
---

# TASK-0103: Create invoices from won deals

## Description

Plan row #81. One invoice per won deal, and invoices by hand. See [DES-0011](../designs/DES-0011-invoices-payments-gateways.md) (V1-V4, V12, Billing Actions).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #81. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #43.

## Acceptance criteria

- [x] Settings `billing.invoicing` choose the trigger (`deal_won` or `manual`; `job_completed` is offered only once Scheduling exists) and what happens then (`draft`, `issue`, `issue_and_send`; default `draft`).
- [x] A won deal gets exactly one automatic invoice, also when the event arrives twice or the deal is won again after reopening.
- [x] Lines, tax setup and totals come from the accepted quote; without one, or when the deal's value differs, the invoice is always a draft marked for review.
- [x] Drafts can be edited and discarded; a discarded automatic draft is kept hidden so that no second one is created.
- [x] Accounts is alerted about drafts to review (`billing.invoice_review`).
- [x] A deal with an issued invoice cannot be deleted; deleting another deal discards its drafts. Invoices follow the deal's owner and contact merges as designed.

## Implementation notes

- Files/areas: `app/Modules/Billing/`.
- `issue` and `issue_and_send` take effect with TASK-0104 and TASK-0105.
- A deal won again after its invoice was voided needs an invoice by hand; the page has to say so (TASK-0110).
- Depends on: [TASK-0056](TASK-0056-won-lost-reopen-lost-reasons.md), [TASK-0101](TASK-0101-quote-acceptance-backend.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-24 - main session - unblocked: TASK-0056 and TASK-0101 built (both `in-review`); moved to `todo`. From TASK-0101: `AcceptedQuoteForDeal`, and `AcceptedQuote::$dealValue` to compare with the deal's value.
- 2026-12-24 - main session - built the settings group, the automatic and the manual invoice, editing, discarding, the alert and the rules for deals and contacts. Checked with a throwaway test of six cases, deleted after it passed. Gate: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass (two existing test files list every alert type and got the new one). Won deals cannot be reopened in this version, so "won again" was tried by sending the event again. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `app/Modules/Billing/`: `Actions/{CreateInvoiceForDeal,PriceInvoice,SaveInvoiceDraft,DiscardInvoiceDraft,InvoiceTimeline}.php`, `Data/Settings/InvoicingSettings.php`, `Events/InvoiceCreated.php`, `Policies/InvoicePolicy.php`, `Access/{DealsWithInvoices,InvoicesOfMergedContact}.php`, four listeners, routes `invoices.{store,update,destroy,calculate}`.
- Catalogue: the line rules of quotes moved to `PriceDocument`, `SaveDocumentLines` and `ReadsDocumentLines`; quotes use them too and behave as before.
- Platform: `PermissionHolders::activeUsersWith()` takes a scope.

Notes for the next tasks:

- TASK-0104, TASK-0105: read `InvoicingSettings::$auto_mode` after the automatic invoice is made, and only when `needs_review` is false. `NotifyInvoiceToReview` skips an invoice that is no longer a draft, but it can run before a queued issue; send the alert after that choice.
- TASK-0110: the alert leads to the deal page and the writes return there until the invoice page exists. An invoice written by hand before the deal is won does not stop the automatic one; the page should point that out. While Billing is switched off no invoice is made, and none is made later for those deals.
- TASK-0113: the settings page of `billing.invoicing`; there is none yet, so the defaults apply.
