---
id: TASK-0017
title: Install spatie/laravel-permission and build the permission registry
type: task
status: todo
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [14]
depends_on: [TASK-0013, TASK-0015]
created: 2026-12-10
updated: 2026-12-11
related: [REQ-0001, ADR-0009]
tags: [m0, platform, permissions, roles]
---

# TASK-0017: Install spatie/laravel-permission and build the permission registry

## Description

Install the approved `spatie/laravel-permission` (teams feature off) and build the permission registry, sync step and audited role Actions from the TASK-0003 DES (ADR-0009 sections 1, 2 and 6).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #14. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #64.

## Acceptance criteria

- [ ] The package is installed with the teams feature disabled; its migrations run on SQLite and MySQL.
- [ ] Module providers declare permissions (name, label, description, group, scoped) in a registry; names not matching `<module-key>.<resource>.<ability>[.<scope>]` are rejected (unit test).
- [ ] A sync Action creates missing permissions and never deletes existing ones; role Actions create, update and delete non-system roles, set the matrix and assign roles to users; each writes an audit entry.
- [ ] The Owner role passes every check through `Gate::before`; the six default role templates exist after sync (feature tests).

## Implementation notes

- Files/areas: `composer.json`, `config/permission.php`, `app/Modules/Platform/`, `tests/Feature/Modules/Platform/`.
- Depends on: [TASK-0013](TASK-0013-scaffold-platform-module-arch-tests.md), [TASK-0015](TASK-0015-audit-log-writer.md).
- Direct per-user permissions are not used (ADR-0009 section 1).
- The disabled-module check is added to `Gate::before` by TASK-0018.

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-11 - main session - unblocked: all dependencies `done` (TASK-0015 done); moved to `todo`.

## Outcome

_Filled in when done or cancelled._
