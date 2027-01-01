---
id: TASK-0400
title: Take card payments in person from an invoice
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: []
created: 2027-01-01
updated: 2027-01-01
related: [REQ-0001, DES-0040]
tags: [payments, card-reader, phase-2]
---

# TASK-0400: Take card payments in person from an invoice

## Description

Staff send the amount to a card reader and the CRM records the payment (#47). Design:
[DES-0040](../designs/DES-0040-card-reader-payments.md).

## Acceptance criteria

- [x] Staff who may record payments choose an amount and a reader on an invoice.
- [x] The page shows that the reader waits, and then whether it was paid or why not.
- [x] A paid invoice gets its payment and receipt once, also when Stripe reports it twice.
- [x] A declined or cancelled payment charges nothing, and can be tried again.
- [x] A payment that nobody finishes ends after 10 minutes.
- [x] It can be refunded to the card, and not undone.
- [x] Without a chosen reader nothing changes for users.

## Implementation notes

- Files/areas: `app/Modules/Payments`, `resources/js/components/payments/reader-payment.tsx`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Integrations/StripeCardReaderTest.php`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2027-01-01 - main session - created and built. Checked by tests and in the browser with simulated answers of Stripe.

## Outcome

"Take card payment" on the invoice page.
