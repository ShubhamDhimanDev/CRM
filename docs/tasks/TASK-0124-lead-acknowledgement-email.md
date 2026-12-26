---
id: TASK-0124
title: Acknowledge a new lead by email
type: task
status: in-review
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [95]
depends_on: [TASK-0111, TASK-0092]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, DES-0008]
tags: [m3, leads, automation]
---

# TASK-0124: Acknowledge a new lead by email

## Description

Plan row #95. A customer who sends an enquiry gets an email at once. The rule `leads.acknowledge_new_lead` belongs to the core pack. See [DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M3, plan row #95. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #24, #53.

## Acceptance criteria

- [x] Trigger `leads.lead_captured` and conditions `leads.sent_by_customer` and `leads.channel_is` are registered (`leads.is_new_deal` was not needed, DES-0008 amended).
- [x] The packs ship the template `lead_acknowledgement` and the rule; an install can switch either off.
- [x] A lead that joins an open deal, an imported lead and a lead typed in by staff get no acknowledgement.
- [x] A captured lead gets it once, also when the job runs twice.

## Implementation notes

- Files/areas: `app/Modules/Leads/`, `app/Modules/Platform/Packs/`.
- Imported leads must be skipped (noted when the import was built).
- Depends on: [TASK-0111](TASK-0111-overdue-reminders.md), [TASK-0092](TASK-0092-customer-message-sending.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M3 was planned; status `todo`.
- 2026-12-26 - main session - built the trigger, the two conditions, the template and the rule. Checked with a throwaway test, deleted after it passed. Gate: Pint passed, 1618 tests passed (7008 assertions), PHPStan 0 errors, frontend checks and build clean. Not tried: a browser, MySQL, real queue workers and real emails or push messages. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `app/Modules/Leads/Automation/{LeadCapturedTrigger,LeadSentByCustomer,LeadChannelIs}.php`; Leads depends on Automation now.
- `Packs/core/{templates,automation}.php`: the core pack has templates and rules now.
- An existing install gets both with `php artisan crm:upgrade`.
