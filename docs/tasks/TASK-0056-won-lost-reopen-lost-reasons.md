---
id: TASK-0056
title: Build won, lost and reopen, and the lost-reason list
type: task
status: backlog
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [48]
depends_on: [TASK-0053, TASK-0055]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, pipelines, won-lost, backend]
---

# TASK-0056: Build won, lost and reopen, and the lost-reason list

## Description

Plan row #48. Closing deals as won or lost, reopening lost deals, and the admin list of lost reasons. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#deal-lifecycle) and K15.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #48. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #34, #35, #37.

## Acceptance criteria

- [ ] `MarkDealWon` needs a final value (0 or more) and the won stage's required fields; it sets `won_at` and `closed_at`, moves the deal to the won stage, closes open tasks and dispatches `DealWon`.
- [ ] `MarkDealLost` needs an active lost reason and a note when the reason requires one; it sets `lost_at` and `closed_at`, closes open tasks and dispatches `DealLost`.
- [ ] `ReopenDeal` (`pipelines.deal.reopen`) moves a lost deal to a chosen open stage and clears the lost fields; the timeline keeps the lost reason. Won deals cannot be reopened.
- [ ] Won, lost and reopen are on the timeline and audited as business events.
- [ ] Admins add, rename, reorder and archive lost reasons; the `lost_reasons` pack section seeds them, with "Spam / not a lead" in the generic pack.

## Implementation notes

- Files/areas: `app/Modules/Pipelines/Actions/`.
- Depends on: [TASK-0053](TASK-0053-tasks-backend.md), [TASK-0055](TASK-0055-board-backend-move-stage.md).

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
