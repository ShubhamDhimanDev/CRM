---
id: TASK-0037
title: Build the automation rule registry and run log
type: task
status: todo
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [32]
depends_on: [TASK-0010, TASK-0018]
created: 2026-12-10
updated: 2026-12-14
related: [REQ-0001, ADR-0003, ADR-0006]
tags: [m0, automation]
---

# TASK-0037: Build the automation rule registry and run log

## Description

First half of plan row #32 (split because the row is size L). Implement the automation registry (triggers, conditions, actions), rule storage and the run log from the TASK-0010 DES.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #32. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #26, #29, #30, #31, #49.

## Acceptance criteria

- [ ] Modules, packs and extensions register triggers, conditions and actions; rules are stored as data with stable slugs.
- [ ] When a registered event fires, matching enabled rules run their actions; each run is logged with outcome (tests with a test trigger and action).
- [ ] Rules, triggers and actions of disabled modules are skipped (test).
- [ ] Rule changes are audited.

## Implementation notes

- Files/areas: `app/Modules/Automation/`, `tests/Feature/Modules/Automation/`.
- Depends on: [TASK-0010](TASK-0010-design-automation-notifications-timed-jobs.md), [TASK-0018](TASK-0018-module-registry-navigation.md).
- Plan row #32 is split into this task and TASK-0038.

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-14 - main session - unblocked: all dependencies `done` (TASK-0018 done); moved to `todo`.

## Outcome

_Filled in when done or cancelled._
