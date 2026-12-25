---
id: TASK-0074
title: Build the won, lost and reopen dialogs and the lost-reason admin page
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [49]
depends_on: [TASK-0056, TASK-0073]
created: 2026-12-22
updated: 2026-12-23
related: [REQ-0001, DES-0007]
tags: [m1, pipelines, won-lost, ui]
---

# TASK-0074: Build the won, lost and reopen dialogs and the lost-reason admin page

## Description

Plan row #49. The dialogs that close and reopen deals, from the deal page and the board.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #49. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #34, #35, #37.

## Acceptance criteria

- [x] The won dialog asks for the final value (and required fields); the lost dialog asks for a reason and a note when the reason needs one.
- [x] A lost deal offers "Reopen" with a choice of open stage, for users with the reopen permission.
- [x] Dropping a card on the won or lost column of the board opens the matching dialog; cancelling leaves the card where it was.
- [x] Admins add, rename, reorder and archive lost reasons and set "note required".

## Implementation notes

- Files/areas: `resources/js/components/deals/`, `resources/js/pages/admin/lost-reasons/`.
- Depends on: [TASK-0056](TASK-0056-won-lost-reopen-lost-reasons.md), [TASK-0073](TASK-0073-board-drag-drop-ui.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-23 - main session - moved to `todo`: its dependencies are built (in review). It also adds the menu item for the lost reasons, and the props its dialogs need (active reasons, open stages, the closed stages' required fields).
- 2026-12-23 - main session - started (chosen by the user); built the three dialogs, the board drops and the lost-reasons admin page with its menu item.
- 2026-12-23 - main session - 4 throwaway tests of the pages, the data the dialogs get and their messages passed and were deleted; the other 1583 tests passed; PHPStan, Pint, `tsc`, `vp check` and `npm run build` clean. Not opened in a browser, so the dialogs and the drops were not tried; no kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`.

## Outcome

- Deal page: "Won" and "Lost" while the deal is open, "Reopen" while it is lost, by permission (`can.close`, `can.reopen`, `openStages`).
- Board: a card dropped on the won or lost column opens the dialog and stays where it is until the dialog is saved.
- `won-deal-dialog.tsx`, `lost-deal-dialog.tsx` and `reopen-deal-dialog.tsx` in `components/pipelines/deals/`. The fields a stage requires show up in the dialog after the server names the missing ones, as with a move; `required-deal-fields.tsx` and `lib/required-fields.ts` are shared with the board's missing-fields dialog.
- The lost dialog loads the active reasons itself from the new `GET /deals/lost-reasons` (JSON, for users who may edit deals).
- `pages/pipelines/admin/lost-reasons.tsx`, in the admin menu under Sales, after Pipelines.
- **Open points:** a closed deal cannot be changed from the board; reopening is on the deal page only.
