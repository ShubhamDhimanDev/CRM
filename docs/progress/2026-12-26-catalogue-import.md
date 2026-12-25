---
id: LOG-2026-12-26
title: Catalogue import and bulk price changes
type: log
status: final
owner: main-session
created: 2026-12-26
updated: 2026-12-26
related:
    [PLAN-0001, TASK-0095, TASK-0096, TASK-0114, DES-0007, DES-0008, DES-0009]
tags: [m2, catalogue, import]
---

# 2026-12-26: Catalogue import and bulk price changes

## Summary

Products and services can be imported from a CSV file, and many prices can be
changed at once with a preview first. The catalogue has its pages: a list, a page
per item, the form and the bulk price dialog. Staff are alerted about won deals and
about deals and tasks somebody else gave them. All work since b2c152c was
committed on `dev` in 18 commits; TASK-0096 and TASK-0114 came after them.

## Done

- TASK-0095: Build the catalogue import and the bulk price update → in-review
- Checks for TASK-0095: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass.
- TASK-0096: Build the catalogue pages → in-review
- Checks for TASK-0096: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass.
- TASK-0114: Alert staff about won deals, handed-over deals and assigned tasks → in-review
- Checks for TASK-0114: 1608 tests, Larastan, Pint, `tsc`, `vp check` and the production build pass.

## Status changes

| ID        | From    | To        |
| --------- | ------- | --------- |
| TASK-0095 | todo    | in-review |
| TASK-0096 | backlog | in-review |
| TASK-0114 | todo    | in-review |

## Decisions made

- A row without a SKU is rejected when an item has the same name (DES-0009
  amended).
- One price change runs at a time and starts from the latest preview, so a second
  click cannot raise prices twice (DES-0009 amended).
- An item whose price would fall below zero keeps its price (DES-0009 amended).
- A won deal is told to the Owners when its team has no manager and nobody has the
  accounts role; tasks created by automation rules give no alert (DES-0008
  amended).

## Blockers / risks

- Not tried on MySQL, with real queue workers or in a browser, and no tests kept (QA postponed
  by the user; list on TASK-0043).
- Not committed: TASK-0096 and TASK-0114.

## Next steps

- Planning M3 (bookings, mailbox, reminders): everything to build in M2 is in
  review.
