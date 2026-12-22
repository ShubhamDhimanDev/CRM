---
id: TASK-0053
title: Build the tasks backend
type: task
status: todo
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [52]
depends_on: [TASK-0047, TASK-0051]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, activities, tasks, backend]
---

# TASK-0053: Build the tasks backend

## Description

Plan row #52. Tasks with a type, due date or time and owner, linked to a deal or contact; "My tasks" and overdue. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#timeline-and-tasks) and K16.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #52. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #28.

## Acceptance criteria

- [ ] `CreateTask`, `UpdateTask`, `CompleteTask`, `CancelTask` and delete work with the `activities.task.*` permissions; the team is the deal's team, else the owner's primary team.
- [ ] Task types come from the `activities.task_types` setting; due dates without a time mean the end of that day in the install timezone.
- [ ] "My tasks" groups overdue, today and upcoming in the install timezone; overdue means open and due before now.
- [ ] Completing a task records `activities.task_completed` on the context timeline (counting as contact for call, email and message types).
- [ ] `CloseOpenTasksFor(context, reason)` cancels a record's open tasks; a deleted automation task keeps its (`origin`, `origin_ref`) key and is not created again (K16).
- [ ] `TaskCreated`, `TaskCompleted` and `TaskAssigned` are dispatched after commit; the `activities.tasks` list is defined.

## Implementation notes

- Files/areas: `app/Modules/Activities/`.
- Depends on: [TASK-0047](TASK-0047-leads-activities-import-schema.md), [TASK-0051](TASK-0051-deals-backend.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-22 - main session - unblocked: TASK-0047 and TASK-0051 built (`in-review`); moved to `todo`.

## Outcome
