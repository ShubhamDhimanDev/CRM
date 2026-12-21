---
id: TASK-0024
title: Build the users and teams admin UI
type: task
status: done
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [22]
depends_on: [TASK-0019, TASK-0020, TASK-0021]
created: 2026-12-10
updated: 2026-12-21
related: [REQ-0001, ADR-0009, DES-0003]
tags: [m0, admin, users, teams, ui]
---

# TASK-0024: Build the users and teams admin UI

## Description

Build user administration (invite, resend, revoke, deactivate, roles, teams, primary team) and the teams tree editor.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #22. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #64, A3.

## Acceptance criteria

- [x] Admins can invite a user with roles and teams, resend or revoke a pending invitation, and deactivate or reactivate a user.
- [x] Admins can create, rename, move and delete teams in a tree with an admin-defined type label, and manage members with a primary team.
- [x] Last-Owner protection errors from the server are shown clearly.
- [x] Server validation errors show per field; `npm run check` and `npm run types:check` pass.

## Implementation notes

- Files/areas: `resources/js/pages/platform/admin/{users,teams}.tsx`, `resources/js/components/admin/{users,teams}/`, `Http/Controllers/Admin/{User,Team}Controller.php`, `Queries/{UserDirectory,TeamList}.php`.
- "Delete" a team means archive it (DES-0003 A6). There is no way to bring an archived team back, and the dialog says so.
- The pages offer only what the server allows, through `AccessRules::rolesFor()` and `refusalsToManageFor()`; the Actions still decide.
- Depends on: [TASK-0019](TASK-0019-teams-record-visibility.md), [TASK-0020](TASK-0020-invitation-only-user-admin.md), [TASK-0021](TASK-0021-admin-panel-shell-settings-ui.md).

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [x] Reviewed ([REV-0020](../reviews/REV-0020-task-0024-users-teams-admin-ui.md))

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-21 - main session - unblocked: all dependencies `done`; moved to `todo`.
- 2026-12-21 - main session - built the users and teams pages, the team endpoints and the two invitation rules the user approved (DES-0003 D9). Tried in the browser as an Admin on a scratch install, on desktop and phone width. Gate: 1547 tests, Larastan, Pint, `vp check` and `tsc` clean. Moved to `in-review`.
- 2026-12-21 - qa-lead - reviewed: GO WITH FOLLOW-UPS, eight minor findings ([REV-0020](../reviews/REV-0020-task-0024-users-teams-admin-ui.md)).
- 2026-12-21 - main session - fixed all eight findings with tests; the teams page now names each team's members. Gate: 1554 tests, Larastan, Pint, `vp check` and `tsc` clean. Moved to `done`.
- 2026-12-21 - main session - on the user's decision, D9 now also limits adding existing people to teams and moving teams, on the server and on both pages. Tried in the browser as an Admin. Not part of REV-0020. Gate: 1563 tests, everything else clean.

## Outcome

- Users page: list with search, status and team filters, 25 a page; invite, resend, revoke, change roles and teams, deactivate and reactivate. It gives the reason when someone's access cannot be changed.
- Teams page: the tree with add, edit, move and archive, and each team's active members by name.
- Not seen in the browser: the last-Owner messages. An Owner cannot change their own roles or deactivate themselves (D4), so only two Owners acting at the same moment can cause them. They use the error keys (`roles`, `user`) those dialogs show.
- The own-teams limit (DES-0003 D9) also covers adding existing people to teams and moving teams; the pages offer only those teams.
