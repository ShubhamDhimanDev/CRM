---
id: LOG-2027-01-01-card-reader-payments
title: Payments on a card reader
type: log
status: final
owner: main-session
created: 2027-01-01
updated: 2027-01-01
related: [TASK-0400, TASK-0401, DES-0040]
tags: [payments, card-reader, stripe, phase-2]
---

# 2027-01-01: Payments on a card reader

## Summary

Staff take a card payment in person from an invoice, on a card reader of Stripe. Built and tested
with simulated answers; off until Stripe is connected and a reader is chosen.

## Done

- TASK-0400: Take card payments in person from an invoice → in review
- TASK-0401: Connect the card readers of Stripe → in review

## Status changes

| ID        | From | To        |
| --------- | ---- | --------- |
| TASK-0400 | new  | in-review |
| TASK-0401 | new  | in-review |

## Decisions made

- Built with simulated answers for now (user, 2026-12-31).
- DES-0040 is a draft for the user.

## Blockers / risks

- Nothing was checked with a real Stripe account or reader yet.

## Next steps

- Connect Stripe in test mode, register a reader, and take, decline, cancel and refund a payment.
