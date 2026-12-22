---
id: TASK-0067
title: Alert staff to new leads
type: task
status: backlog
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [66]
depends_on: [TASK-0033, TASK-0036, TASK-0054]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007, DES-0008]
tags: [m1, notifications, leads]
---

# TASK-0067: Alert staff to new leads

## Description

Plan row #66. The assignee hears about a new lead at once. See [DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md) (`leads.new_lead_assigned`).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #66. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #24.

## Acceptance criteria

- [ ] On `LeadCaptured` for a new deal with an owner, the owner gets the `leads.new_lead_assigned` notification by in-app, email and push, per their preferences.
- [ ] The in-app notification arrives within 10 s (p95) with the workers as configured (three queue hops).
- [ ] An unassigned new deal sends nothing; a re-submission attached to an existing deal sends nothing.
- [ ] The notification links to the deal and shows the contact name and source.

## Implementation notes

- Files/areas: `app/Modules/Leads/Listeners/`, `app/Modules/Leads/Notifications/`.
- The customer acknowledgement email is an automation rule (M3).
- Depends on: [TASK-0033](TASK-0033-notifications-backend-preferences.md), [TASK-0036](TASK-0036-web-push-channel.md), [TASK-0054](TASK-0054-lead-capture-manual-entry.md).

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
