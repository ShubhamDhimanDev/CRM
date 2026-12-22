---
id: TASK-0071
title: Build the deal page and the create and edit forms
type: task
status: backlog
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [43]
depends_on: [TASK-0054, TASK-0070]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, deals, ui]
---

# TASK-0071: Build the deal page and the create and edit forms

## Description

Part 2 of 2 of plan row #43 (size L). The deal page and the forms to create and edit a deal.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #43. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #14, #20.

## Acceptance criteria

- [ ] The deal page shows title, stage, value, priority, owner, team, contact, custom fields, tags and the panels other modules register (such as Attribution); timeline and tasks are deferred props with a loading skeleton.
- [ ] The create form finds an existing contact or enters a new one, then pipeline, title, value, priority, custom fields and tags; it posts to manual entry.
- [ ] The edit form changes the same fields; changing the owner needs the assign permission.
- [ ] Deleting asks for confirmation and shows the guard's message when refused.
- [ ] Works at 360 px width.

## Implementation notes

- Files/areas: `resources/js/pages/pipelines/deals/`.
- Depends on: [TASK-0054](TASK-0054-lead-capture-manual-entry.md), [TASK-0070](TASK-0070-deals-list-ui.md).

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
