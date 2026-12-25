---
id: TASK-0062
title: Build the auto-assignment engine
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [60]
depends_on: [TASK-0019, TASK-0058]
created: 2026-12-22
updated: 2026-12-23
related: [REQ-0001, DES-0007]
tags: [m1, leads, assignment, backend]
---

# TASK-0062: Build the auto-assignment engine

## Description

Plan row #60. Give each captured lead an owner and team by ordered rules. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#lead-capture-k8-k9) (Assignment).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #60. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #17.

## Acceptance criteria

- [x] `AssignLead` uses the active rules in order (first match wins) on pipeline, source, service area and channel; an empty condition always matches.
- [x] `round_robin` picks the next active user after the last one under a row lock, so two leads at once never get the same pointer; deactivated users are skipped; `fixed` uses its one user.
- [x] With no matching rule the `leads.assignment` default owner and team apply; with none set the deal stays unassigned.
- [x] `CaptureLead` calls it for new deals; manual entry calls it only when "apply assignment rules" is chosen.
- [x] Admin Actions for rules (`leads.assignment_rule.update`) are audited.

## Implementation notes

- Files/areas: `app/Modules/Leads/Actions/AssignLead.php`.
- Escalation reuses this engine later (M3), excluding the current owner.
- Depends on: [TASK-0019](TASK-0019-teams-record-visibility.md), [TASK-0058](TASK-0058-attribution-channels-service-areas.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-23 - main session - moved to `todo`: its dependencies are built (TASK-0058 in review). The service area and channel to match on are in `lead_attributions`.
- 2026-12-23 - main session - started (chosen by the user); built the engine, its settings, the rule Actions and the choice on the new-deal form.
- 2026-12-23 - main session - 4 throwaway tests (rotation with deactivated users and an exception, each condition, archived team, defaults, manual entry with and without the choice, the rule Actions and their refusals) passed and were deleted; the other 1583 tests passed; PHPStan, Pint, `tsc`, `vp check` and `npm run build` clean. The row lock was not tried with two leads at once on MySQL; no browser check, no kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`; TASK-0079 moved to `todo`.

## Outcome

- `AssignLead` runs in `CaptureLead` for every new deal from a form, ad platform or import. The timeline shows "Lead captured" and then "Assigned to ...".
- A matching rule whose users are all deactivated is passed over, and the next matching rule or the default decides. An archived team counts as not set, so the new owner's primary team applies.
- `AssignLead::handle($deal, exceptUserId: ...)` is there for the escalation (M3): it never picks that user and leaves the deal as it is when there is nobody else.
- Settings group `leads.assignment` with the default owner and team. A default team without an owner is that team's unassigned queue.
- The new-deal form has "Let the assignment rules choose the owner", off by default. When no rule or default decides, the deal stays with whoever entered it.
- `SaveAssignmentRule`, `ReorderAssignmentRules`, `SetAssignmentRuleActive` and `SetAssignmentRuleArchived`, audited, with the permission `leads.assignment_rule.update` for admins. A rule that is brought back is last and switched off. Whose turn it is changes with every lead and is not audited.
- **Open points:** no rules can be made on screen until TASK-0079, so new form leads stay unassigned until then. Nobody is told about a lead they get until TASK-0067.
