---
id: LOG-2026-12-30-accounting-sync-xero
title: Accounting sync with Xero
type: log
status: final
owner: main-session
created: 2026-12-30
updated: 2026-12-30
related: [TASK-0350, TASK-0351, DES-0035]
tags: [accounting, xero, phase-2]
---

# 2026-12-30: Accounting sync with Xero

## Summary

Issued invoices go to Xero with their customer, credit notes, payments and refunds. Built and
tested with simulated answers; off until a Xero account is connected.

## Done

- TASK-0350: Send invoices, payments and credit notes to the books → in review
- TASK-0351: Connect Xero → in review

## Status changes

| ID        | From | To        |
| --------- | ---- | --------- |
| TASK-0350 | new  | in-review |
| TASK-0351 | new  | in-review |

## Decisions made

- Xero is the first accounting system, built with simulated answers for now (user, 2026-12-30).
- DES-0035 is a draft for the user.

## Blockers / risks

- Nothing was checked with a real Xero account yet.
- Payments entered in Xero do not come back to the CRM.

## Next steps

- Create a Xero app, connect the Demo Company and send a few invoices.
