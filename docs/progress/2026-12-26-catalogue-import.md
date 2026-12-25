---
id: LOG-2026-12-26
title: Catalogue import and bulk price changes
type: log
status: final
owner: main-session
created: 2026-12-26
updated: 2026-12-26
related: [PLAN-0001, TASK-0095, TASK-0096, DES-0007, DES-0009]
tags: [m2, catalogue, import]
---

# 2026-12-26: Catalogue import and bulk price changes

## Summary

Products and services can be imported from a CSV file, and many prices can be
changed at once with a preview first. The server side is ready; the pages of the
catalogue come with TASK-0096.

## Done

- TASK-0095: Build the catalogue import and the bulk price update → in-review
- Checks for TASK-0095: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass.

## Status changes

| ID        | From    | To        |
| --------- | ------- | --------- |
| TASK-0095 | todo    | in-review |
| TASK-0096 | backlog | todo      |

## Decisions made

- A row without a SKU is rejected when an item has the same name (DES-0009
  amended).
- One price change runs at a time and starts from the latest preview, so a second
  click cannot raise prices twice (DES-0009 amended).
- An item whose price would fall below zero keeps its price (DES-0009 amended).

## Blockers / risks

- Not tried on MySQL or with real queue workers, and no tests kept (QA postponed
  by the user; list on TASK-0043).
- Not committed: TASK-0095 and everything listed in the log of 2026-12-25.

## Next steps

- TASK-0096 (catalogue pages) or TASK-0114 (staff alerts).
