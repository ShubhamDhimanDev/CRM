---
id: LOG-2026-12-22
title: Review fixes before M1
type: log
status: final
owner: main-session
created: 2026-12-22
updated: 2026-12-22
related: [PLAN-0001, TASK-0018, TASK-0028, TASK-0036, REV-0007, REV-0009]
tags: [m0]
---

# 2026-12-22: Review fixes before M1

## Summary

Push notifications (TASK-0036) were committed on `dev` (`d0981c6`) on the
user's request. The four review findings that had to be fixed before M1 are
fixed.

## Done

- REV-0007 findings 1, 2 and 5: permission checks refuse everything of a
  switched-off module, also for guests and for undeclared abilities, and its
  pages always answer 404.
- REV-0009 finding 7: a record type with the wrong alias, and a permission of a
  module that is not registered, stop the app at startup with a clear message.
- Gate: 1563 existing tests, Larastan, Pint, `vp check` and `tsc` pass. The
  fixes were checked with throwaway tests; no new tests, as the user asked.

## Status changes

| ID                      | From | To    |
| ----------------------- | ---- | ----- |
| REV-0007 findings 1/2/5 | open | fixed |
| REV-0009 finding 7      | open | fixed |

## Decisions made

- none

## Blockers / risks

- The risks in the [2026-12-21 log](2026-12-21-m0-backend-batch.md) still hold.
- One decision waits for the user, before the first reminder rule: run all
  overdue automation steps, or only the latest (suggested).

## Next steps

- M1, contacts and pipelines first: check with `project-manager` which M1
  tasks exist and what must be `todo`.
- The other next steps of the [2026-12-21 log](2026-12-21-m0-backend-batch.md),
  except REV-0009 finding 7, which is done.
