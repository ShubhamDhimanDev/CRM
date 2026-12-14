---
id: TASK-0019
title: Implement the teams tree and own/team/all record visibility
type: task
status: todo
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [16]
depends_on: [TASK-0014, TASK-0015, TASK-0017]
created: 2026-12-10
updated: 2026-12-14
related: [REQ-0001, ADR-0004, ADR-0009]
tags: [m0, platform, teams, visibility]
---

# TASK-0019: Implement the teams tree and own/team/all record visibility

## Description

Implement teams, branches and regions as Platform data and the shared visibility service (ADR-0009 sections 3 and 4) that every module's policies and list queries will use.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #16. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #64.

## Acceptance criteria

- [ ] Audited Actions create, update, move and delete teams (tree via `parent_id`) and manage memberships with one primary team per user.
- [ ] `RecordVisibility` decides own/team/all for a user, a permission prefix and a record; team scope includes descendant teams; the widest scope across roles wins (unit and feature tests).
- [ ] A Platform trait and contract give models `visibleTo($user, '<module>.<resource>.view')` as a local scope (never a global scope).
- [ ] Visible team IDs are cached per user and invalidated when membership or the tree changes (test).
- [ ] Reusable Pest helpers assert that an `own` user cannot see another user's record and a `team` user cannot see another team's record.

## Implementation notes

- Files/areas: `app/Modules/Platform/`, `tests/Feature/Modules/Platform/`, `tests/Pest.php` helpers only if needed.
- Depends on: [TASK-0014](TASK-0014-platform-foundation-migrations.md), [TASK-0015](TASK-0015-audit-log-writer.md), [TASK-0017](TASK-0017-install-permissions-registry.md).
- Teams are not tenancy: no global scopes, no team ID in cache keys or job context (ADR-0004).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-14 - main session - unblocked: all dependencies `done` (TASK-0016 and TASK-0017 done); moved to `todo`.

## Outcome

_Filled in when done or cancelled._
