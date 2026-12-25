---
id: TASK-0106
title: Record payments and keep the balance right
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [83]
depends_on: [TASK-0086, TASK-0105]
created: 2026-12-23
updated: 2026-12-25
related: [REQ-0001, DES-0011]
tags: [m2, payments, billing, backend]
---

# TASK-0106: Record payments and keep the balance right

## Description

Plan row #83. Payments by hand, reversals and the balance. See [DES-0011](../designs/DES-0011-invoices-payments-gateways.md) (V5, V10, V13, lock order).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #83. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #46, #48.

## Acceptance criteria

- [x] `RecordManualPayment` takes amount, method, date and reference, up to the balance, for issued invoices that are not void.
- [x] The balance is always worked out from the recorded payments under a lock on the invoice, so two payments at once end in the right balance and status.
- [x] `ReversePayment` undoes a manual payment with a reason; the status goes back; nothing is deleted.
- [x] A payment above the balance, or on a void invoice, is recorded and accounts is alerted (`billing.overpayment`).
- [x] `InvoicePaid` stops pending reminders and alerts accounts (`billing.invoice_paid`).
- [x] Permissions, timeline and audit are as designed.

## Implementation notes

- Files/areas: `app/Modules/Payments/`, `app/Modules/Billing/Actions/RecordInvoicePayment.php`.
- Lock order: deal, quote, invoice, checkout or payment, number sequence.
- Depends on: [TASK-0086](TASK-0086-quotes-billing-payments-schema.md), [TASK-0105](TASK-0105-invoice-send-status-void.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-23 - main session - from TASK-0091: a receipt is rendered with a `Billing\Data\ReceivedPayment`; add the field `invoice.pay_url` when online payment has an address.
- 2026-12-25 - main session - unblocked: TASK-0086 and TASK-0105 built (both `in-review`); moved to `todo`.
- 2026-12-25 - main session - built recording, undoing, the balance, the timeline and the alerts. Checked with a throwaway test of four cases, deleted after it passed; two payments at the same moment were not tried. Gate: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `app/Modules/Payments/`: `Actions/{RecordManualPayment,ReversePayment,ApplyPayment}.php`, `Data/PaymentEntry.php`, `Queries/ReceivedPayments.php`, `Events/{PaymentRecorded,PaymentReversed}.php`, `Policies/PaymentPolicy.php`, `Http/Controllers/PaymentController.php`, routes `payments.{store,reverse}`.
- `app/Modules/Billing/`: `Actions/{RecordInvoicePayment,ReverseInvoicePayment,UpdateInvoiceBalance}.php`, `Events/{InvoicePaid,InvoicePaymentApplied}.php`, `Listeners/AlertAccountsOfPayment.php`; notification types `billing.invoice_paid` and `billing.overpayment`.

Notes for the next tasks:

- TASK-0107: in one transaction lock the invoice, then the checkout, `insertOrIgnore` the payment, and only when it is new call `ApplyPayment`. It does the balance, receipt, alerts and event, also for a void or already paid invoice. `insertOrIgnore` skips the audit trait, so write that entry yourself.
- TASK-0110: `payments.store` takes `amount`, `method` (`PaymentMethod::manual()`), `date`, `reference`, `note` and `send_receipt`; errors about the invoice itself are keyed `invoice`, those about undoing `payment`. There is no query yet for the payments of an invoice.
- TASK-0111: paying in full cancels every planned step of the invoice.
