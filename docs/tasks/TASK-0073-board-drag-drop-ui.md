---
id: TASK-0073
title: Add drag and drop to the board
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [47]
depends_on: [TASK-0072]
created: 2026-12-22
updated: 2026-12-23
related: [REQ-0001, DES-0007]
tags: [m1, pipelines, board, ui]
---

# TASK-0073: Add drag and drop to the board

## Description

Part 2 of 2 of plan row #47 (size L). Move deals by dragging them between columns.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #47. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #21.

## Acceptance criteria

- [x] Dragging a card to another open column moves it at once (optimistic update) and rolls back when the server refuses.
- [x] When required fields are missing, a dialog asks for them and retries the move.
- [x] Cards can also be moved with the keyboard (`@dnd-kit` keyboard sensor) and by touch.
- [x] Dropping on a won or lost column opens the won or lost dialog (wired in TASK-0074); until then such drops are refused.

## Implementation notes

- Files/areas: `resources/js/pages/pipelines/board/`.
- Depends on: [TASK-0072](TASK-0072-board-page-ui.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-22 - main session - moved to `todo`: its dependency is built (TASK-0072 in review).
- 2026-12-23 - main session - started (chosen by the user).
- 2026-12-23 - main session - built dragging by mouse, touch and keyboard, moves that show at once, and the missing-fields dialog. The board page now also gets `customFieldLayout`.
- 2026-12-23 - main session - a throwaway test of the requests the board sends (refused with field names, retried with the fields) and a throwaway check of `lib/board.ts` passed and were deleted; the other 1583 tests passed; PHPStan, Pint, `tsc`, `vp check` and `npm run build` clean. Dragging itself was not tried in a browser; no kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`.

## Outcome

- `components/pipelines/board/board-columns.tsx` holds the drag and drop; `useBoardMoves` sends the moves; `lib/board.ts` has the logic for open moves and loaded cards; `lib/board-keyboard.ts` moves a card one column per arrow key.
- The whole card is dragged by mouse, or by touch after a short press and hold; a move button on the card serves the keyboard. Cards the user may not change, and cards in won or lost columns, do not move.
- The optimistic update is a list of open moves on top of the server's columns, not Inertia's `router.optimistic()`: that one only changes page props, and cards loaded by scrolling are not in them.
- Cards loaded by scrolling now stay loaded after a move.
- Dropping on a won or lost column opens the dialogs of TASK-0074.
