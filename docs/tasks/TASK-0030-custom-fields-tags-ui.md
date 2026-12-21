---
id: TASK-0030
title: Build the custom field admin, field components and tag input
type: task
status: todo
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [26]
depends_on: [TASK-0021, TASK-0029]
created: 2026-12-10
updated: 2026-12-21
related: [REQ-0001, ADR-0006]
tags: [m0, custom-fields, tags, ui]
---

# TASK-0030: Build the custom field admin, field components and tag input

## Description

Build the admin page to define custom fields per entity and the reusable components that render, edit and filter custom fields and tags in any module's forms and lists.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #26. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #20.

## Acceptance criteria

- [ ] Admins add, edit, reorder and retire custom fields per entity, including select options and the "show on documents" flag.
- [ ] A form component renders the right input per field type and shows server validation errors per field.
- [ ] A tag input adds and removes tags with suggestions; a filter component filters by custom fields and tags.
- [ ] `npm run check` and `npm run types:check` pass.

## Implementation notes

- Files/areas: `resources/js/pages/admin/custom-fields/`, `resources/js/components/custom-fields/`, `resources/js/components/tags/`.
- Depends on: [TASK-0021](TASK-0021-admin-panel-shell-settings-ui.md), [TASK-0029](TASK-0029-custom-field-filters-tags.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-21 - main session - unblocked: all dependencies `done`; moved to `todo`.

## Outcome

_Filled in when done or cancelled._
