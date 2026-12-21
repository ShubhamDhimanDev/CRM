---
id: TASK-0023
title: Build the roles list and permission matrix UI
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [21]
depends_on: [TASK-0017, TASK-0021]
created: 2026-12-10
updated: 2026-12-21
related: [REQ-0001, ADR-0009]
tags: [m0, admin, roles, permissions, ui]
---

# TASK-0023: Build the roles list and permission matrix UI

## Description

Build the roles admin: list roles, create/rename/delete non-system roles, and edit the permission matrix (modules and resources as rows, roles as columns, scope selector for scoped abilities).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #21. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #64.

## Acceptance criteria

- [ ] Permissions are grouped by module and resource; permissions of disabled modules are hidden.
- [ ] Scoped abilities offer own/team/all; saving calls the audited role Actions and the change applies on the next request (feature test).
- [ ] System roles cannot be deleted; the Owner column is read-only.
- [ ] Works with keyboard only; `npm run check` and `npm run types:check` pass.

## Implementation notes

- Files/areas: `resources/js/pages/admin/roles/`, `resources/js/components/admin/`.
- Depends on: [TASK-0017](TASK-0017-install-permissions-registry.md), [TASK-0021](TASK-0021-admin-panel-shell-settings-ui.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-17 - main session - unblocked: all dependencies `done`; moved to `todo`.
- 2026-12-21 - main session - built: `RoleController`, `RoleMatrix` query, `/admin/platform/roles` with the role list and the matrix (one role edited at a time, only changed rows saved, by `UpdateRolePermissions`). A new role gets its key from its name; the key of a default role is never reused. `AccessRules::refusalsToManageRolesFor()` tells the page why a role cannot be changed. Existing checks: 1563 tests, Larastan, Pint, `vp check`, `tsc` and the build pass, but no test covers the new code and the pages were not opened in a browser. The user postponed new tests, browser checks and QA ("We will QA testing later"), so this waits `in-review` for TASK-0043 and TASK-0045.

## Outcome

Roles page in the admin panel under Access. Files are in `resources/js/pages/platform/admin/roles.tsx` and `resources/js/components/admin/roles/`, the convention since TASK-0021, not the paths named above.
