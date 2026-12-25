---
id: TASK-0079
title: Build the assignment rules admin page
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [61]
depends_on: [TASK-0062]
created: 2026-12-22
updated: 2026-12-23
related: [REQ-0001, DES-0007]
tags: [m1, leads, assignment, ui]
---

# TASK-0079: Build the assignment rules admin page

## Description

Plan row #61. Admin page for assignment rules.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #61. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #17.

## Acceptance criteria

- [x] Admins create, order, switch on or off and archive rules with conditions (pipelines, sources, service areas, channels), strategy, users and team.
- [x] Round-robin users can be reordered; deactivated users are marked.
- [x] The default owner and team (no rule matched) can be set.

## Implementation notes

- Files/areas: `resources/js/pages/leads/admin/`.
- Depends on: [TASK-0062](TASK-0062-auto-assignment-engine.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-23 - main session - moved to `todo`: TASK-0062 is built (in review). Its Actions and the settings group `leads.assignment` exist; the routes, controller and settings section do not.
- 2026-12-23 - main session - started (chosen by the user); built the routes, the controller, the default owner and team, and the page.
- 2026-12-23 - main session - 7 throwaway tests (the page's data, every change, the refusals, and access for each default role: only Owner and Admin) passed and were deleted; the other 1583 tests passed; PHPStan, Pint, `tsc`, `vp check` and `npm run build` clean. Not opened in a browser, no kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`.

## Outcome

- Admin > Sales > Assignment rules (`/admin/leads/assignment-rules`): the rules in order with a switch, move buttons, edit and archive; the default owner and team; the archived rules with restore.
- A rule is for sources, channels, service areas and pipelines, and gives leads to several users in turn or always to the same one, with an optional team.
- Archived records and deactivated users stay visible where a rule uses them, marked, but cannot be newly chosen. A rule without an active user says that it is passed over.
- The defaults are on this page instead of in a settings section, saved by `SaveAssignmentDefaults` under the same permission, `leads.assignment_rule.update`.
- `ReorderChannelRulesRequest` is now `ReorderRequest`, shared by both kinds of rules.
