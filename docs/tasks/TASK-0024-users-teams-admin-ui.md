---
id: TASK-0024
title: Build the users and teams admin UI
type: task
status: todo
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [22]
depends_on: [TASK-0019, TASK-0020, TASK-0021]
created: 2026-12-10
updated: 2026-12-21
related: [REQ-0001, ADR-0009]
tags: [m0, admin, users, teams, ui]
---

# TASK-0024: Build the users and teams admin UI

## Description

Build user administration (invite, resend, revoke, deactivate, roles, teams, primary team) and the teams tree editor.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #22. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #64, A3.

## Acceptance criteria

- [ ] Admins can invite a user with roles and teams, resend or revoke a pending invitation, and deactivate or reactivate a user.
- [ ] Admins can create, rename, move and delete teams in a tree with an admin-defined type label, and manage members with a primary team.
- [ ] Last-Owner protection errors from the server are shown clearly.
- [ ] Server validation errors show per field; `npm run check` and `npm run types:check` pass.

## Implementation notes

- Files/areas: `resources/js/pages/admin/users/`, `resources/js/pages/admin/teams/`, `resources/js/components/admin/`.
- Depends on: [TASK-0019](TASK-0019-teams-record-visibility.md), [TASK-0020](TASK-0020-invitation-only-user-admin.md), [TASK-0021](TASK-0021-admin-panel-shell-settings-ui.md).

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
