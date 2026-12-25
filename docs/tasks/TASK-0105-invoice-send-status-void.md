---
id: TASK-0105
title: Send, track, void and export invoices
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [82]
depends_on: [TASK-0092, TASK-0104]
created: 2026-12-23
updated: 2026-12-25
related: [REQ-0001, DES-0011]
tags: [m2, billing, backend]
---

# TASK-0105: Send, track, void and export invoices

## Description

Plan row #82. What happens to an invoice after it was issued. See [DES-0011](../designs/DES-0011-invoices-payments-gateways.md) (V5, V6, V13, status machine).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #82. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #45, #48.

## Acceptance criteria

- [x] `SendInvoice` emails `invoice_sent` with PDF and link; sending again keeps the status; an invoice that may not be sent is refused.
- [x] Opening the public link sets "viewed" once and writes a timeline entry; staff opening it from the CRM does not count.
- [x] The shown status follows the designed order (void, paid, overdue, partly paid, viewed, sent, issued, draft), in lists, filters and merge fields alike.
- [x] `VoidInvoice` needs a reason and no recorded payment, keeps the number, ends the link and stops the reminders.
- [x] The list `billing.invoices` has status, due date, balance and visibility, with CSV export.
- [x] Download and print are for users who may see the invoice; all changes are audited.

## Implementation notes

- Files/areas: `app/Modules/Billing/`.
- Ending open checkouts when voiding is added by TASK-0107, because Billing does not know Payments.
- Depends on: [TASK-0092](TASK-0092-customer-message-sending.md), [TASK-0104](TASK-0104-invoice-issue-tax-pdf.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-23 - main session - from TASK-0091: the templates `invoice_sent`, `payment_receipt` and `invoice_overdue` and the fields `invoice.*` and `payment.*` exist; issue the public link with `Invoice::LINK_PURPOSE` before the email is rendered.
- 2026-12-25 - main session - unblocked: TASK-0092 and TASK-0104 built (both `in-review`); moved to `todo`. From TASK-0104: `StoreInvoicePdf`, the public link made at issue and `SettleAutomaticInvoice`, where `issue_and_send` still has to send.
- 2026-12-25 - main session - built sending, viewing, voiding, the shown status, the list, its export and the search; `issue_and_send` now sends. Checked with a throwaway test of five cases, deleted after it passed. Gate: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `app/Modules/Billing/`: `Actions/{SendInvoice,RecordInvoiceView,VoidInvoice}.php`, `Events/{InvoiceSent,InvoiceViewed,InvoiceVoided}.php`, `Enums/InvoiceState.php`, `Queries/{InvoiceStates,InvoiceList,InvoiceSearch}.php`, `Listeners/SendAutomaticInvoice.php`, `Http/Controllers/InvoiceExportController.php`, routes `invoices.{send,void,export}`. Merge field `invoice.status`.
- Platform: `ListFilters::day()` for columns without a time and `ListFilters::boolean()`.

Notes for the next tasks:

- TASK-0106: take the shown status from `InvoiceStates`; `VoidInvoice` already refuses an invoice with a payment. "Paid" in the list reads `status`, `amount_paid` and `paid_at`.
- TASK-0107: end the open checkouts on `InvoiceVoided`.
- TASK-0110: the list `billing.invoices` is registered and has no page or menu item yet; `InvoiceSearch` and the redirects lead to the deal until the invoice page exists. In TypeScript the void route is `invoices.void` or `voidMethod`.
- TASK-0111: overdue is `overdue_at` on an unpaid invoice; nothing sets it yet.
