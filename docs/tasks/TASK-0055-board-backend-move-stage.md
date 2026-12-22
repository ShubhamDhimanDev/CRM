---
id: TASK-0055
title: Build the board backend and moving deals between stages
type: task
status: backlog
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

- [ ] `GET /pipelines/{pipeline}/board` returns columns with count and value sum (one grouped query with `visibleTo`) and the first 25 cards per column ordered by time in stage (K20); more cards load per column with a cursor.
- [ ] Won and lost columns show only deals closed within `pipelines.board.closed_days_shown` days.
- [ ] `MoveDealToStage` and `MoveDealToPipeline` move only open deals to open, not archived stages of the right pipeline; missing required fields give a 422 that names them.
- [ ] A move writes `stage_entered_at`, a stage history row, a timeline entry (counts as contact), an audit entry and `DealStageChanged`.
- [ ] `AdvanceDealToPurpose` moves only forward, only open deals, and does nothing when the pipeline has no stage with that purpose.
- [ ] Moving needs `pipelines.deal.update` on the deal; `PATCH /deals/{deal}/stage` never moves a deal into a won or lost stage.

## Implementation notes

- Files/areas: `app/Modules/Pipelines/Queries/BoardColumns.php`, `app/Modules/Pipelines/Actions/`.
- Depends on: [TASK-0050](TASK-0050-pipelines-stages-backend.md), [TASK-0051](TASK-0051-deals-backend.md), [TASK-0052](TASK-0052-timeline-backend.md).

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
