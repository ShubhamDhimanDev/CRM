---
id: LOG-2026-12-28-credit-notes-refunds
title: Credit notes and refunds
type: log
status: final
owner: main-session
created: 2026-12-28
updated: 2026-12-28
related: [TASK-0230, TASK-0231, DES-0023]
tags: [billing, payments]
---

# 2026-12-28: Credit notes and refunds

## Summary

Feature #50 is built: credit notes with GST on issued invoices, and refunds by
hand or through Stripe.

## Done

- TASK-0230: Build credit notes for issued invoices → in review
- TASK-0231: Give customers money back → in review

## Status changes

| ID        | From | To        |
| --------- | ---- | --------- |
| TASK-0230 | new  | in-review |
| TASK-0231 | new  | in-review |

## Decisions made

- none; [DES-0023](../designs/DES-0023-credit-notes-refunds.md) is a draft for the user.

## Blockers / risks

- Stripe refunds are only tested with a fake: no account is connected (TASK-0161).
- The contents of an Australian adjustment note need the word of an accountant.

## Next steps

- Review of the tasks, and approval of DES-0023.
