---
id: TASK-0056
title: Build won, lost and reopen, and the lost-reason list
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [48]
depends_on: [TASK-0053, TASK-0055]
created: 2026-12-22
updated: 2026-12-23
related: [REQ-0001, DES-0007]
tags: [m1, pipelines, won-lost, backend]
---

# TASK-0056: Build won, lost and reopen, and the lost-reason list

## Description

Plan row #48. Closing deals as won or lost, reopening lost deals, and the admin list of lost reasons. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#deal-lifecycle) and K15.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #48. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #34, #35, #37.

## Acceptance criteria

- [x] `MarkDealWon` needs a final value (0 or more) and the won stage's required fields; it sets `won_at` and `closed_at`, moves the deal to the won stage, closes open tasks and dispatches `DealWon`.
- [x] `MarkDealLost` needs an active lost reason and a note when the reason requires one; it sets `lost_at` and `closed_at`, closes open tasks and dispatches `DealLost`.
- [x] `ReopenDeal` (`pipelines.deal.reopen`) moves a lost deal to a chosen open stage and clears the lost fields; the timeline keeps the lost reason. Won deals cannot be reopened.
- [x] Won, lost and reopen are on the timeline and audited as business events.
- [x] Admins add, rename, reorder and archive lost reasons; the `lost_reasons` pack section seeds them, with "Spam / not a lead" in the generic pack.

## Implementation notes

- Files/areas: `app/Modules/Pipelines/Actions/`.
- Depends on: [TASK-0053](TASK-0053-tasks-backend.md), [TASK-0055](TASK-0055-board-backend-move-stage.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-23 - main session - moved to `todo`: its dependencies are built (in review). `CloseOpenTasksFor` is ready for won and lost deals.
- 2026-12-23 - main session - started (chosen by the user); built the Actions, events, routes, the lost-reason admin and the pack section.
- 2026-12-23 - main session - 4 throwaway tests (won, a value of 0 and other users, lost and reopened, reasons and packs; 115 assertions) passed and were deleted; the other 1583 tests passed; PHPStan, Pint, `tsc` and `npm run build` clean. No kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`.

## Outcome

- Actions: `MarkDealWon`, `MarkDealLost`, `ReopenDeal`, and `Create`-, `Update`-, `Reorder`-, `Archive`- and `UnarchiveLostReason`. Events: `DealWon`, `DealLost`, `DealReopened`; nothing listens to them yet.
- Routes: `POST /deals/{deal}/won`, `/lost` and `/reopen`; `/admin/lost-reasons` renders `pipelines/admin/lost-reasons`, built by TASK-0074.
- Fields the won or lost stage requires may be sent along; a refused change saves nothing (`SaveMoveFields`, now also used by moves).
- Closing writes a `pipelines.won` or `pipelines.lost` timeline entry instead of "stage changed", so it does not count as contacting the customer, and does not dispatch `DealStageChanged`.
- The audit log has two entries for each: the business event, and `pipelines.deal.updated` with the changed columns.
- Reopening does not ask for the stage's required fields, does not bring back cancelled tasks, and is refused while the pipeline is archived.
- Packs: six reasons in `generic` (with "Spam / not a lead"), seven in `mobile-service`. Existing installs get them with `crm:upgrade`.
- **Open points:** all reasons can be archived, and then no deal can be marked lost until one is restored. The deal-won alert (DES-0008) needs its own task.
