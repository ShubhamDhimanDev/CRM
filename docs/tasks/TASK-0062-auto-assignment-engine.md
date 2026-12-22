---
id: TASK-0062
title: Build the auto-assignment engine
type: task
status: backlog
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [60]
depends_on: [TASK-0019, TASK-0058]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, leads, assignment, backend]
---

# TASK-0062: Build the auto-assignment engine

## Description

Plan row #60. Give each captured lead an owner and team by ordered rules. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#lead-capture-k8-k9) (Assignment).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #60. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #17.

## Acceptance criteria

- [ ] `AssignLead` uses the active rules in order (first match wins) on pipeline, source, service area and channel; an empty condition always matches.
- [ ] `round_robin` picks the next active user after the last one under a row lock, so two leads at once never get the same pointer; deactivated users are skipped; `fixed` uses its one user.
- [ ] With no matching rule the `leads.assignment` default owner and team apply; with none set the deal stays unassigned.
- [ ] `CaptureLead` calls it for new deals; manual entry calls it only when "apply assignment rules" is chosen.
- [ ] Admin Actions for rules (`leads.assignment_rule.update`) are audited.

## Implementation notes

- Files/areas: `app/Modules/Leads/Actions/AssignLead.php`.
- Escalation reuses this engine later (M3), excluding the current owner.
- Depends on: [TASK-0019](TASK-0019-teams-record-visibility.md), [TASK-0058](TASK-0058-attribution-channels-service-areas.md).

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
