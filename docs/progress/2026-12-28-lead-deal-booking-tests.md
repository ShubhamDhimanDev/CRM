---
id: LOG-2026-12-28-lead-deal-booking-tests
title: Tests for leads, deals and bookings
type: log
status: final
owner: main-session
created: 2026-12-28
updated: 2026-12-28
related: [TASK-0082, TASK-0134, TASK-0043]
tags: [tests, m1, m3]
---

# 2026-12-28: Tests for leads, deals and bookings

## Summary

The kept tests of M1 and M3 were written, and two bugs they found were fixed.

## Done

- TASK-0082: Write the M1 tests → in review
- TASK-0134: Write the M3 tests → in review

## Status changes

| ID        | From    | To        |
| --------- | ------- | --------- |
| TASK-0082 | backlog | in-review |
| TASK-0134 | backlog | in-review |

## Decisions made

- none

## Blockers / risks

- Not tested: two requests at once on two connections, word search on MySQL,
  pages in a browser, real Meta and Google accounts.

## Next steps

- QA reviews of M1 and M3 (TASK-0084, TASK-0136).
