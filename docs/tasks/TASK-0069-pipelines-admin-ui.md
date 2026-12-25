---
id: TASK-0069
title: Build the pipelines and stages admin pages
type: task
status: in-review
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

- [x] Admins list, create, rename, archive and reorder pipelines and choose the default.
- [x] Stages are added, renamed, given a type and purpose, reordered by dragging (approved `@dnd-kit`) and archived; won and lost stay last.
- [x] Required fields per stage are picked from value and the deal's custom fields.
- [x] Refusals (stage holds deals, last open stage) show the server's message.
- [x] The `pipelines.labels` setting ("Deal"/"Deals") can be changed.

## Implementation notes

- Files/areas: `resources/js/pages/admin/pipelines/`.
- Depends on: [TASK-0021](TASK-0021-admin-panel-shell-settings-ui.md), [TASK-0050](TASK-0050-pipelines-stages-backend.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-22 - main session - unblocked: TASK-0050 built (`in-review`); moved to `todo`. Page path per TASK-0050's outcome: `resources/js/pages/pipelines/admin/pipelines.tsx`.
- 2026-12-22 - main session - started; installed the approved `@dnd-kit/core` 6.3 and `@dnd-kit/sortable` 10 (PLAN-0001 packages, approved 2026-12-10).
- 2026-12-22 - main session - built `pages/pipelines/admin/pipelines.tsx` (the `<module>/admin/<page>` convention, as TASK-0050's outcome notes) with `components/pipelines/admin/` (pipeline card, stage list, pipeline name, stage and archive dialogs), and the settings pages `pipelines/admin/settings/labels.tsx` and `board.tsx`. Registered the admin menu item (Sales group) and the two settings sections in `PipelinesServiceProvider`.
- 2026-12-22 - main session - a throwaway test of the admin page, the menu item, both settings pages, saving the deal names and an agent's refusal passed and was deleted; full suite 1583 passed; PHPStan, Pint, `tsc`, `vp check` and `npm run build` clean. No browser check (dragging included), no kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`.

## Outcome

- Admin > Sales > Pipelines: pipeline cards with the default mark and open-deal count; add, rename, make default, archive (not the default) and restore; pipelines reordered with the up and down buttons.
- Stages: open stages reordered by dragging the handle or with the keyboard (Space, arrows, Space); won and lost listed last and fixed. Add an open stage, edit name, purpose (open stages; purposes taken by another stage are not offered) and required fields (value and the deal custom fields); archive open stages and restore them. Refusals show the server's message in the dialog or under the list.
- Admin > Sales > Deal names (`pipelines.labels`) and Board (`pipelines.board`, closed days shown) settings pages.
- Stage type is shown, not chosen: the backend adds only open stages, and each pipeline has exactly one won and one lost stage.
