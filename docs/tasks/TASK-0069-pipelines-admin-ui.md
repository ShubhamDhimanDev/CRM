---
id: TASK-0069
title: Build the pipelines and stages admin pages
type: task
status: todo
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [45]
depends_on: [TASK-0021, TASK-0050]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, pipelines, admin, ui]
---

# TASK-0069: Build the pipelines and stages admin pages

## Description

Plan row #45. Admin pages to manage pipelines and their stages.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #45. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #22.

## Acceptance criteria

- [ ] Admins list, create, rename, archive and reorder pipelines and choose the default.
- [ ] Stages are added, renamed, given a type and purpose, reordered by dragging (approved `@dnd-kit`) and archived; won and lost stay last.
- [ ] Required fields per stage are picked from value and the deal's custom fields.
- [ ] Refusals (stage holds deals, last open stage) show the server's message.
- [ ] The `pipelines.labels` setting ("Deal"/"Deals") can be changed.

## Implementation notes

- Files/areas: `resources/js/pages/admin/pipelines/`.
- Depends on: [TASK-0021](TASK-0021-admin-panel-shell-settings-ui.md), [TASK-0050](TASK-0050-pipelines-stages-backend.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-22 - main session - unblocked: TASK-0050 built (`in-review`); moved to `todo`. Page path per TASK-0050's outcome: `resources/js/pages/pipelines/admin/pipelines.tsx`.

## Outcome
