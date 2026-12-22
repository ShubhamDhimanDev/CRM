---
id: TASK-0072
title: Build the board page: columns, cards and pipeline switcher
type: task
status: backlog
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

- [ ] `/pipelines/{pipeline}/board` shows one column per stage with count and value sum, and cards with title, contact, value, owner and time in stage.
- [ ] A switcher changes the pipeline; each column loads more cards as the user scrolls (`useHttp` with the column cursor).
- [ ] Won and lost columns show only recent deals and say so.
- [ ] Clicking a card opens the deal; the board scrolls sideways at 360 px width.

## Implementation notes

- Files/areas: `resources/js/pages/pipelines/board/`.
- Depends on: [TASK-0012](TASK-0012-record-phase-1-package-approvals.md), [TASK-0055](TASK-0055-board-backend-move-stage.md).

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
