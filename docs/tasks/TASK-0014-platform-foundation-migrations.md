---
id: TASK-0014
title: Create the Platform foundation migrations
type: task
status: todo
owner: database-engineer
priority: high
plan: PLAN-0001
plan_rows: [12]
depends_on: [TASK-0002, TASK-0003, TASK-0006, TASK-0013]
created: 2026-12-10
updated: 2026-12-11
related: [REQ-0001, ADR-0007, ADR-0009]
tags: [m0, platform, migrations, schema]
---

# TASK-0014: Create the Platform foundation migrations

## Description

Write the Platform module's migrations from the approved designs (TASK-0002, TASK-0003, TASK-0006): settings, module states, teams and memberships, invitations, audit log, custom field definitions and values, tags and saved views.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #12. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #20, #64, #65, A3.

## Acceptance criteria

- [ ] Migrations live in `app/Modules/Platform/Database/Migrations` and run from `migrate:fresh` on SQLite and on MySQL 8 (Sail).
- [ ] Every foreign key uses `foreignId()->constrained()` with an explicit delete rule; no database `enum` columns; string lengths match the DES.
- [ ] Indexes match the DES (including team tree lookups, audit log filters by actor/subject/date, custom field value filters).
- [ ] Every migration has a working `down()`; a test asserts the tables and key columns exist.

## Implementation notes

- Files/areas: `app/Modules/Platform/Database/Migrations/`, `tests/Feature/Modules/Platform/`.
- Depends on: [TASK-0002](TASK-0002-design-platform-settings-admin-panel.md), [TASK-0003](TASK-0003-design-authorization-visibility-audit.md), [TASK-0006](TASK-0006-design-custom-fields-tags-views.md), [TASK-0013](TASK-0013-scaffold-platform-module-arch-tests.md).
- Use `php artisan make:migration --path=app/Modules/Platform/Database/Migrations`.
- spatie's permission tables are added by TASK-0017, not here.

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-11 - main session - unblocked: TASK-0013 done (TASK-0002/0003/0006 already done); moved to `todo`.

## Outcome

_Filled in when done or cancelled._
