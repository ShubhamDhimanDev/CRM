---
id: TASK-0053
title: Build the tasks backend
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [52]
depends_on: [TASK-0047, TASK-0051]
created: 2026-12-22
updated: 2026-12-23
related: [REQ-0001, DES-0007]
tags: [m1, activities, tasks, backend]
---

# TASK-0053: Build the tasks backend

## Description

Plan row #52. Tasks with a type, due date or time and owner, linked to a deal or contact; "My tasks" and overdue. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#timeline-and-tasks) and K16.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #52. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #28.

## Acceptance criteria

- [x] `CreateTask`, `UpdateTask`, `CompleteTask`, `CancelTask` and delete work with the `activities.task.*` permissions; the team is the deal's team, else the owner's primary team.
- [x] Task types come from the `activities.task_types` setting; due dates without a time mean the end of that day in the install timezone.
- [x] "My tasks" groups overdue, today and upcoming in the install timezone; overdue means open and due before now.
- [x] Completing a task records `activities.task_completed` on the context timeline (counting as contact for call, email and message types).
- [x] `CloseOpenTasksFor(context, reason)` cancels a record's open tasks; a deleted automation task keeps its (`origin`, `origin_ref`) key and is not created again (K16).
- [x] `TaskCreated`, `TaskCompleted` and `TaskAssigned` are dispatched after commit; the `activities.tasks` list is defined.

## Implementation notes

- Files/areas: `app/Modules/Activities/`.
- Depends on: [TASK-0047](TASK-0047-leads-activities-import-schema.md), [TASK-0051](TASK-0051-deals-backend.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-22 - main session - unblocked: TASK-0047 and TASK-0051 built (`in-review`); moved to `todo`.
- 2026-12-23 - main session - started (chosen by the user).
- 2026-12-23 - main session - built the task actions, events, policy, permissions, task types setting, "My tasks", a record's open tasks, the `activities.tasks` list and the routes.
- 2026-12-23 - main session - throwaway tests (due dates in another timezone, teams, linked records, permissions, completing, cancelling, deleting, automation keys, "My tasks" groups, the list and its overdue filter) passed and were deleted; the other 1583 tests passed; PHPStan, Pint, `tsc`, `vp check` and `npm run build` clean. Not run on MySQL; no kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`.

## Outcome

- Actions: `CreateTask`, `UpdateTask`, `CompleteTask`, `CancelTask`, `DeleteTask`, `CloseOpenTasksFor`. An automation step passes a `TaskOrigin`; a used key returns the old task, with `wasRecentlyCreated` false.
- Routes: `GET /tasks` renders the page `tasks/index`, built by TASK-0076; `/tasks/options` (types and active users), `/timeline/{target}/{id}/tasks` (a record's open tasks), and the task requests under `/tasks`.
- The person a task is assigned to may complete it without the edit permission, so a field technician can finish their own (DES-0007 amended). Accounts users see their own tasks by default.
- "My tasks" has a fourth group for tasks without a due date, and returns at most 100 tasks per group with the total.
- A task's team is set when it is created or its owner or record changes; it does not follow a deal that later moves to another team.
- **Open points:** there is no settings page for the task types; a completed task cannot be reopened (not in the design); deleting a deal leaves its open tasks open; `TaskAssigned` has no listener yet (the alert needs its own task, DES-0008).
