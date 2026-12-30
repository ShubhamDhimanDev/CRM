---
id: TASK-0161
title: Try real Stripe in test mode and a real mail server
type: task
status: blocked
owner: tester
priority: medium
plan: PLAN-0001
plan_rows: [87]
depends_on: [TASK-0160]
created: 2026-12-28
updated: 2026-12-29
related: [TASK-0040, TASK-0115, TASK-0160]
tags: [m2, tests, stripe, mail]
---

# TASK-0161: Try real Stripe in test mode and a real mail server

## Description

The tests use a fake payment provider and a fake mail server. This tries both
for real on staging. It is blocked: it needs a Stripe account in test mode and
a mail account of the user.

## Acceptance criteria

- [ ] A customer pays an invoice in full and in part with a Stripe test card; the payment, the receipt and the alert arrive.
- [ ] A refused card, a payment that is left half way and a refund in the Stripe dashboard do what [DES-0011](../designs/DES-0011-invoices-payments-gateways.md) says.
- [ ] A quote and an invoice arrive in a real mailbox with their PDF, not as spam, and an answer goes to the right address.

## Implementation notes

- Files/areas: staging only. Keys are entered in the admin panel, never in the repository.

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-28 - tester - created from TASK-0160; status `blocked` by the accounts of the user.
- 2026-12-28 - backend-developer - also try a refund from the invoice page (TASK-0231): one that works, one that Stripe refuses.
- 2026-12-29 - user - postponed: the test site keeps its default SMTP for now, and Stripe is tried on the copy of the first client. Nothing of this was tested.

## Outcome

_Filled in when done or cancelled._
