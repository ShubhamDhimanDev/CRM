---
id: TASK-0231
title: Give customers money back
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: [TASK-0230]
created: 2026-12-28
updated: 2026-12-28
related: [REQ-0001, DES-0011, DES-0023]
tags: [billing, payments]
---

# TASK-0231: Give customers money back

## Description

Part of feature #50 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md):
refund a payment by hand or through Stripe. The design is
[DES-0023](../designs/DES-0023-credit-notes-refunds.md).

## Acceptance criteria

- [x] A refund is at most what the invoice has to give back and what is left of the payment.
- [x] A refund by hand keeps method, date and reference, and can be undone.
- [x] A Stripe refund is asked for once, also when Stripe gives no answer or its webhook comes first.
- [x] A refund that Stripe refuses or that fails later is shown, and the amount is due again.
- [x] Refunds from before this change are counted by the migration.
- [ ] A refund is tried with a real Stripe account in test mode ([TASK-0161](TASK-0161-real-stripe-and-mail.md)).

## Implementation notes

- Files/areas: `app/Modules/Payments/`, `app/Modules/Integrations/` (Stripe), `resources/js/components/payments/refund-dialogs.tsx`.
- A restricted Stripe key also needs write access to Refunds.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-28 - backend-developer - built; status `in-review`. Tests on PHP 8.3 with main merged: 2,737 tests; SQLite 2,724 passed and 13 skipped, MariaDB 10.11 all passed.
- 2026-12-28 - backend-developer - combined with the technician, reports and lead scoring work: 2,853 tests pass on MariaDB 10.11; on SQLite one navigation test failed on the merge itself and passes since it was fixed, 13 skipped.

## Outcome

Waiting for review. Tests: `RefundTest`, `StripeRefundTest`, and refunds at the
same moment in `MoneyAtTheSameMomentTest`. Stripe is a fake in every test,
because no Stripe account is connected.
