---
id: TASK-0114
title: Alert staff about won deals, handed-over deals and assigned tasks
type: task
status: in-review
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [123]
depends_on: [TASK-0033, TASK-0053, TASK-0056]
created: 2026-12-23
updated: 2026-12-26
related: [REQ-0001, DES-0008]
tags: [m2, notifications, pipelines, activities]
---

# TASK-0114: Alert staff about won deals, handed-over deals and assigned tasks

## Description

Plan row #123. Three alerts are designed ([DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md), Phase 1 types) but no plan row covered them, and M1 left them out.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #123. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #34.

## Acceptance criteria

- [x] `pipelines.deal_won` tells the team's managers and accounts that a deal was won, with its value.
- [x] `pipelines.deal_assigned` tells the new owner of a deal that somebody else gave them.
- [x] `activities.task_assigned` tells the person a task was given to by somebody else.
- [x] Nobody is alerted about what they did themselves, about records they may not see, or about imports; a new lead gives one alert, not two.
- [x] Each type is in the preferences with the designed default channels.

## Implementation notes

- Files/areas: `app/Modules/Pipelines/`, `app/Modules/Activities/`.
- Both edges to Notifications are allowed in the DES-0001 matrix, but the module definitions do not list them yet.
- Needs no M2 table, so it can start at once.
- Depends on: [TASK-0033](TASK-0033-notifications-backend-preferences.md), [TASK-0053](TASK-0053-tasks-backend.md), [TASK-0056](TASK-0056-won-lost-reopen-lost-reasons.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-23 - main session - moved to `todo`: its dependencies are built (in review or done).
- 2026-12-26 - main session - built the three alerts. Checked with a throwaway test of four cases, deleted after it passed: who is told of a won deal, also when a manager wins it and when there is no manager and no accounts; a deal given by somebody else, twice, by oneself, by the CRM, with only another team and to nobody; a task given on creation and later, saved without a new owner, given to oneself and by a rule. The existing tests that list every type expect the new ones. Gate: 1608 tests, Larastan, Pint, `tsc`, `vp check` and the production build pass. Emails, push messages and real queue workers not tried. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `Pipelines/Listeners/{NotifyDealWon,NotifyNewDealOwner}.php`, `Activities/Listeners/NotifyTaskAssignee.php`; the types are registered in the service providers of both modules, which now declare Notifications as a hard dependency.
- `Platform/Queries/RoleHolders.php`: the active users with a default role, here `accounts`.
- Decisions are in the amendment of DES-0008.

Notes for the next tasks:

- A task alert opens the page My tasks, because a task has no page of its own.
