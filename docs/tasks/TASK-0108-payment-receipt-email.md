---
id: TASK-0108
title: Email a receipt for every payment
type: task
status: in-review
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [117]
depends_on: [TASK-0092, TASK-0106]
created: 2026-12-23
updated: 2026-12-25
related: [REQ-0001, DES-0011]
tags: [m2, billing, email]
---

# TASK-0108: Email a receipt for every payment

## Description

Plan row #117. See [DES-0011](../designs/DES-0011-invoices-payments-gateways.md) (Receipt).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #117. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: A2 (part of #50).

## Acceptance criteria

- [x] A recorded payment sends `payment_receipt` with amount, date, invoice number and remaining balance.
- [x] One payment never sends two receipts, also when the webhook arrives twice.
- [x] No receipt goes out for a payment on a void invoice, or when the person recording a manual payment switches it off.

## Implementation notes

- Files/areas: `app/Modules/Billing/`.
- Depends on: [TASK-0092](TASK-0092-customer-message-sending.md), [TASK-0106](TASK-0106-payment-recording.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-23 - main session - from TASK-0091 and TASK-0092: send `payment_receipt` with `records: ['payment' => new ReceivedPayment(...)]` and the key `billing.receipt:payment:<id>`.
- 2026-12-25 - main session - built together with TASK-0106. Checked with its throwaway test and one that ran the receipt twice. Gate: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `app/Modules/Billing/Jobs/SendPaymentReceipt.php`, queued by `RecordInvoicePayment` with the key `billing.receipt:payment:<id>`. It sends nothing for a void invoice or when the person who records the payment switches it off.
