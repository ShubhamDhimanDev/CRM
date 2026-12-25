---
id: TASK-0110
title: Build the invoices and payments pages
type: task
status: in-review
owner: frontend-developer
priority: high
plan: PLAN-0001
plan_rows: [85]
depends_on: [TASK-0105, TASK-0106]
created: 2026-12-23
updated: 2026-12-25
related: [REQ-0001, DES-0011]
tags: [m2, billing, payments, ui]
---

# TASK-0110: Build the invoices and payments pages

## Description

Plan row #85. Where staff work with invoices.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #85. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #48.

## Acceptance criteria

- [x] The list has the statuses, due date and balance with filters, saved views and export; drafts to review stand out.
- [x] The invoice page shows lines, totals, payments, refunds and history with the actions the user may take: edit, issue, send, download, void, discard.
- [x] Issuing says that the invoice cannot be changed afterwards.
- [x] Payments are recorded and reversed in dialogs; the receipt can be switched off.
- [x] The deal page has a panel with its invoices and a button for a new one.
- [ ] Works at 360 px and with the keyboard only.

## Implementation notes

- Files/areas: `resources/js/pages/billing/`, `resources/js/components/billing/`.
- Depends on: [TASK-0105](TASK-0105-invoice-send-status-void.md), [TASK-0106](TASK-0106-payment-recording.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-25 - main session - unblocked: TASK-0105 and TASK-0106 built (both `in-review`); moved to `todo`.
- 2026-12-25 - main session - built the list, the invoice page, the draft form, the dialogs, the payments panel and the panel on the deal page. The line editor moved out of the quote pages, which now share it. Checked with a throwaway test of three cases, deleted after it passed, and by rendering the pages on the server with its data; no browser was used, so 360 px and working with the keyboard only are not checked. Gate: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- Pages `billing/invoices/{index,show,edit}`; `components/billing/`, `components/payments/`; menu item `billing.invoices`; deal panel `billing/deal-invoices`; invoice panel `payments/invoice-payments`.
- Shared with quotes: `components/documents/`, `hooks/use-document-builder.ts`, `hooks/use-document-calculation.ts`, `hooks/use-queued-email.ts`, `lib/document-builder.ts`, `types/documents.ts`; on the server `Catalogue\Queries\TaxChoices`.
- Server: `Billing\Queries\{InvoiceDetails,InvoicesOfDeal}`, `Billing\Contracts\InvoicePanelRegistry`, `Payments\Queries\PaymentsOfInvoice`, routes `invoices.{index,show,edit}`. Search results and alerts now open the invoice.
- Fixed on the way: leaving the quote form through "Review and send" did not ask about unsaved changes, because that page has the address the form saves to.

Notes for the next tasks:

- TASK-0107: `PaymentsOfInvoice` already sends the refunds and the panel lists them; confirming one still needs its button. Online payments show without "Undo".
- TASK-0111: overdue invoices already stand out in the list, on the page and on the deal.
