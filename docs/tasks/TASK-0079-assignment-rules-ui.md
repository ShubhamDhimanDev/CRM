---
id: TASK-0079
title: Build the assignment rules admin page
type: task
status: backlog
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [61]
depends_on: [TASK-0062]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, leads, assignment, ui]
---

# TASK-0079: Build the assignment rules admin page

## Description

Plan row #61. Admin page for assignment rules.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #61. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #17.

## Acceptance criteria

- [ ] Admins create, order, switch on or off and archive rules with conditions (pipelines, sources, service areas, channels), strategy, users and team.
- [ ] Round-robin users can be reordered; deactivated users are marked.
- [ ] The default owner and team (no rule matched) can be set.

## Implementation notes

- Files/areas: `resources/js/pages/admin/leads/`.
- Depends on: [TASK-0062](TASK-0062-auto-assignment-engine.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.

## Outcome
