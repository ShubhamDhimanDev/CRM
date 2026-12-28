---
id: LOG-2026-12-28-remaining-m2-checks
title: Remaining checks of quotes, invoices and payments
type: log
status: final
owner: main-session
created: 2026-12-28
updated: 2026-12-28
related: [TASK-0160, TASK-0161]
tags: [m2, tests]
---

# 2026-12-28: Remaining checks of quotes, invoices and payments

## Summary

The checks that TASK-0115 left open are written, and the money pages were
looked at in a browser. Two problems were found and fixed.

## Done

- TASK-0160: Cover the remaining postponed checks of M2 → in review

## Status changes

| ID        | From | To        |
| --------- | ---- | --------- |
| TASK-0160 | todo | in-review |
| TASK-0161 | new  | blocked   |

## Decisions made

- none

## Blockers / risks

- Real Stripe and a real mail server need accounts of the user (TASK-0161).

## Next steps

- QA of M2 (TASK-0117).
