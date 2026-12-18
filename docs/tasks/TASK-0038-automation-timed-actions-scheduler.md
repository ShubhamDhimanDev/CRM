---
id: TASK-0038
title: Add timed automation actions and the scheduler
type: task
status: todo
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [32]
depends_on: [TASK-0037]
created: 2026-12-10
updated: 2026-12-17
related: [REQ-0001, ADR-0004, ADR-0007]
tags: [m0, automation, scheduler, timezones]
---

# TASK-0038: Add timed automation actions and the scheduler

## Description

Second half of plan row #32. Add timed actions with configurable offsets, the scheduling mechanism chosen in the DES, idempotency, and the shared timezone/business-day helper.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #32. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #26, #29, #30, #31, #49.

## Acceptance criteria

- [ ] A rule can schedule an action at an offset from a trigger time (for example 24 hours before, 3 days after); offsets come from data, not code.
- [ ] Due actions run once even if the scheduler runs twice or a worker retries (test); cancelled subjects cancel pending actions.
- [ ] Times are stored in UTC and computed in the install timezone, including across DST changes (tests on both DST boundaries).
- [ ] Work runs on the `automation` queue; the schedule is registered by the module provider.

## Implementation notes

- Files/areas: `app/Modules/Automation/`, `tests/Feature/Modules/Automation/`, `tests/Unit/Modules/Automation/`.
- Depends on: [TASK-0037](TASK-0037-automation-rule-registry.md).
- Plan row #32 is split into TASK-0037 and this task.

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-17 - main session - unblocked: all dependencies `done`; moved to `todo`.

## Outcome

_Filled in when done or cancelled._
