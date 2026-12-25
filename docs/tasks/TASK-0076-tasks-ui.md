---
id: TASK-0076
title: Build the tasks pages and the task panel
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [53]
depends_on: [TASK-0053, TASK-0071]
created: 2026-12-22
updated: 2026-12-23
related: [REQ-0001, DES-0007]
tags: [m1, activities, tasks, ui]
---

# TASK-0076: Build the tasks pages and the task panel

## Description

Plan row #53. "My tasks" and the tasks panel on deal and contact pages.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #53. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #28.

## Acceptance criteria

- [x] `/tasks` shows "My tasks" grouped as overdue, today and upcoming; overdue tasks are highlighted.
- [x] Users create, edit, complete, cancel and delete tasks with type, due date and optional time, owner and linked record.
- [x] The deal and contact pages show their open tasks with a quick-add form.
- [ ] Works at 360 px width.

## Implementation notes

- Files/areas: `resources/js/pages/tasks/`, `resources/js/components/tasks/`.
- Depends on: [TASK-0053](TASK-0053-tasks-backend.md), [TASK-0071](TASK-0071-deal-page-forms-ui.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-23 - main session - moved to `todo`: its dependencies are built (in review). It also adds the menu item and the tasks section of the deal page (TASK-0071).
- 2026-12-23 - main session - started (chosen by the user), with a page for the `activities.tasks` list added to the scope, as suggested to the user.
- 2026-12-23 - main session - built "My tasks", "All tasks", the task form and dialogs, the tasks section of deal and contact pages, and the menu item.
- 2026-12-23 - main session - a throwaway test of the pages, the JSON the components load and their permissions passed and was deleted; the other 1583 tests passed (the menu test now expects "Tasks"); PHPStan, Pint, `tsc`, `vp check` and `npm run build` clean. Not opened in a browser, so the forms and dialogs were not clicked through; no kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`.

## Outcome

- `pages/tasks/index.tsx` ("My tasks") and `pages/tasks/list.tsx` ("All tasks", `GET /tasks/all`, with filters and saved views; the title opens the task in a dialog).
- `components/tasks/record-tasks.tsx` shows the open tasks of a deal or contact with a quick-add line; a contact's include those of its deals. It loads them itself with a skeleton, because the contact page's module cannot use Activities.
- `components/record-picker.tsx` finds a record of any type for a form; the contact picker is now a form of it.
- Server additions: `GET /tasks/{task}` (one task as JSON), `recordTypes` in the form options, and the record of a task whose deal was deleted, so editing the task keeps the link.
- **Open points:** the 360 px criterion is built for but not seen, so it is not ticked. A completed or cancelled task cannot be reopened. There is no settings page for the task types.
