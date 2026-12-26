---
id: TASK-0125
title: Escalate leads nobody contacted in time
type: task
status: in-review
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [96]
depends_on: [TASK-0111, TASK-0062]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, DES-0008, DES-0007]
tags: [m3, leads, automation, notifications]
---

# TASK-0125: Escalate leads nobody contacted in time

## Description

Plan row #96. When nobody contacts a new lead within the configured minutes, the managers of the team are alerted and, if switched on, the lead goes to somebody else. See [DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md) and [DES-0007](../designs/DES-0007-crm-core-domain-schema.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M3, plan row #96. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #26.

## Acceptance criteria

- [x] Settings `leads.escalation` (on or off, minutes, reassign) with their page.
- [x] A lead without a logged call, email or stage change after that time alerts the managers of its team, once per lead.
- [x] With reassigning on, the assignment rules choose another owner.
- [x] A contacted, closed or deleted deal is not escalated.
- [x] Notification type `leads.response_escalated` with the designed channels.

## Implementation notes

- Files/areas: `app/Modules/Leads/`.
- `lead_attributions.escalated_at` exists.
- Depends on: [TASK-0111](TASK-0111-overdue-reminders.md), [TASK-0062](TASK-0062-auto-assignment-engine.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M3 was planned; status `todo`.
- 2026-12-26 - main session - built the escalation with its settings page, the alert and a deals list column and filter. Checked with a throwaway test, deleted after it passed. Gate: Pint passed, 1618 tests passed (7008 assertions), PHPStan 0 errors, frontend checks and build clean. Not tried: a browser, MySQL, real queue workers and real emails or push messages. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `app/Modules/Leads/Automation/EscalateResponseStep.php`, `Actions/EscalateLead.php`, `Listeners/StopEscalationOfHandledLead.php`, `Data/Settings/LeadEscalationSettings.php`.
- Page `resources/js/pages/leads/admin/settings/escalation.tsx`; permission `leads.settings.update`.
- The deals list has the column and filter `leads.escalated`.

Notes for the next tasks:

- The minutes count day and night, not business hours.
