---
id: TASK-0076
title: Build the tasks pages and the task panel
type: task
status: backlog
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [53]
depends_on: [TASK-0053, TASK-0071]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, activities, tasks, ui]
---

# TASK-0076: Build the tasks pages and the task panel

## Description

Plan row #53. "My tasks" and the tasks panel on deal and contact pages.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #53. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #28.

## Acceptance criteria

- [ ] `/tasks` shows "My tasks" grouped as overdue, today and upcoming; overdue tasks are highlighted.
- [ ] Users create, edit, complete, cancel and delete tasks with type, due date and optional time, owner and linked record.
- [ ] The deal and contact pages show their open tasks with a quick-add form.
- [ ] Works at 360 px width.

## Implementation notes

- Files/areas: `resources/js/pages/tasks/`, `resources/js/components/tasks/`.
- Depends on: [TASK-0053](TASK-0053-tasks-backend.md), [TASK-0071](TASK-0071-deal-page-forms-ui.md).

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
