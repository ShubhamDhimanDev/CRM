---
id: TASK-0055
title: Build the board backend and moving deals between stages
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [46]
depends_on: [TASK-0050, TASK-0051, TASK-0052]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, pipelines, board, backend]
---

# TASK-0055: Build the board backend and moving deals between stages

## Description

Plan row #46. The board's columns and moving a deal to another stage or pipeline. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#deal-lifecycle), K20 and the board notes.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #46. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #21.

## Acceptance criteria

- [x] `GET /pipelines/{pipeline}/board` returns columns with count and value sum (one grouped query with `visibleTo`) and the first 25 cards per column ordered by time in stage (K20); more cards load per column with a cursor.
- [x] Won and lost columns show only deals closed within `pipelines.board.closed_days_shown` days.
- [x] `MoveDealToStage` and `MoveDealToPipeline` move only open deals to open, not archived stages of the right pipeline; missing required fields give a 422 that names them.
- [x] A move writes `stage_entered_at`, a stage history row, a timeline entry (counts as contact), an audit entry and `DealStageChanged`.
- [x] `AdvanceDealToPurpose` moves only forward, only open deals, and does nothing when the pipeline has no stage with that purpose.
- [x] Moving needs `pipelines.deal.update` on the deal; `PATCH /deals/{deal}/stage` never moves a deal into a won or lost stage.

## Implementation notes

- Files/areas: `app/Modules/Pipelines/Queries/BoardColumns.php`, `app/Modules/Pipelines/Actions/`.
- Depends on: [TASK-0050](TASK-0050-pipelines-stages-backend.md), [TASK-0051](TASK-0051-deals-backend.md), [TASK-0052](TASK-0052-timeline-backend.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-22 - main session - moved to `todo`: its dependencies are built (TASK-0052 in review).
- 2026-12-22 - main session - started (chosen by the user).
- 2026-12-22 - main session - built `MoveDealToStage`, `MoveDealToPipeline`, `AdvanceDealToPurpose`, their shared `DealMoves` and `DealPlacement` (which `CreateDeal` now uses too), `DealStageChanged`, `BoardColumns`, `BoardController` and `DealMoveController`. Corrected TASK-0052: `pipelines.stage_changed` now counts as contact, as DES-0007 says. DES-0007 amended.
- 2026-12-22 - main session - a throwaway test (moves, refusals, required fields, purposes, history, audit, first contact, board counts, sums, cursor and visibility) passed and was deleted; full suite 1583 passed; PHPStan, Pint and `tsc` clean. Not run on MySQL. No kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`; TASK-0072 moved to `todo`.

## Outcome

- Routes: `GET /pipelines/{pipeline}/board` (`pipelines.board.show`, page `pipelines/board/show`), `GET /pipelines/{pipeline}/board/stages/{stage}?cursor=` (`pipelines.board.column`, JSON `cards` and `nextCursor`), `PATCH /deals/{deal}/stage` (`deals.stage`) and `PATCH /deals/{deal}/pipeline` (`deals.pipeline`).
- Missing required fields come back keyed like the deal form (`value`, `custom_fields.<key>`). Both PATCH routes also accept those fields, save them and move the deal in one transaction, so the missing-fields dialog (TASK-0073) sends one request.
- `AdvanceDealToPurpose` does not check required fields: the quote or booking already happened.
- A move counts as contact, so it can set the deal's first-response time.
- Each card says whether the user may move it (`canMove`).
- The board has no menu item and no address without a pipeline id yet; TASK-0072 adds them with the page.
