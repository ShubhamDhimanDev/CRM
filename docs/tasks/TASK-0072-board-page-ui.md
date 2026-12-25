---
id: TASK-0072
title: Build the board page: columns, cards and pipeline switcher
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [47]
depends_on: [TASK-0012, TASK-0055]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, pipelines, board, ui]
---

# TASK-0072: Build the board page: columns, cards and pipeline switcher

## Description

Part 1 of 2 of plan row #47 (size L). The Kanban board without dragging yet.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #47. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #21.

## Acceptance criteria

- [x] `/pipelines/{pipeline}/board` shows one column per stage with count and value sum, and cards with title, contact, value, owner and time in stage.
- [x] A switcher changes the pipeline; each column loads more cards as the user scrolls (`useHttp` with the column cursor).
- [x] Won and lost columns show only recent deals and say so.
- [ ] Clicking a card opens the deal; the board scrolls sideways at 360 px width.

## Implementation notes

- Files/areas: `resources/js/pages/pipelines/board/`.
- Depends on: [TASK-0012](TASK-0012-record-phase-1-package-approvals.md), [TASK-0055](TASK-0055-board-backend-move-stage.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-22 - main session - moved to `todo`: its dependencies are built (TASK-0055 in review). Also needs a menu item, with an address that opens the default pipeline's board.
- 2026-12-22 - main session - started (chosen by the user).
- 2026-12-22 - main session - built the page, the menu item and its address. Updated `SharedNavigationAndPermissionsTest`: the Owner's menu now includes Board.
- 2026-12-22 - main session - a throwaway test (menu address, default and archived pipelines, empty page, permission) passed and was deleted; the other 1583 tests passed; PHPStan, Pint, `tsc`, `vp check` and `npm run build` clean. Not opened in a browser; no kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review` with the last criterion open until TASK-0071; TASK-0073 moved to `todo`.

## Outcome

- Pages `pipelines/board/show` and `pipelines/board/empty` (no active pipeline yet); components in `resources/js/components/pipelines/board/`; `useBoardCards` keeps a column's loaded cards and drops them when the page sends the column again.
- "Board" is in the main menu for anyone who can view deals. It opens `GET /pipelines` (`pipelines.board.index`), which redirects to the default pipeline's board.
- Main menu items now stay marked on the pages below them (a board, a contact), not only on their own address.
- Shared helpers: `lib/amount.ts` (also used by the contact's deals panel) and `lib/time-since.ts`. Amounts show no currency sign, because the currency is not shared with pages yet.
- Open criterion: a card links to `/deals/{deal}`, but that page comes with TASK-0071, so the click fails until then. Sideways scrolling at 360 px is built but was not checked in a browser.
