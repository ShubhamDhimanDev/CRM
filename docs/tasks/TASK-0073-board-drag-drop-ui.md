---
id: TASK-0073
title: Add drag and drop to the board
type: task
status: backlog
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [47]
depends_on: [TASK-0072]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, pipelines, board, ui]
---

# TASK-0073: Add drag and drop to the board

## Description

Part 2 of 2 of plan row #47 (size L). Move deals by dragging them between columns.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #47. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #21.

## Acceptance criteria

- [ ] Dragging a card to another open column moves it at once (optimistic update) and rolls back when the server refuses.
- [ ] When required fields are missing, a dialog asks for them and retries the move.
- [ ] Cards can also be moved with the keyboard (`@dnd-kit` keyboard sensor) and by touch.
- [ ] Dropping on a won or lost column opens the won or lost dialog (wired in TASK-0074); until then such drops are refused.

## Implementation notes

- Files/areas: `resources/js/pages/pipelines/board/`.
- Depends on: [TASK-0072](TASK-0072-board-page-ui.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.

## Outcome
