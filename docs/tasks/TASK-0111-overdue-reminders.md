---
id: TASK-0111
title: Mark invoices overdue and remind customers
type: task
status: in-review
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [86]
depends_on: [TASK-0038, TASK-0092, TASK-0104, TASK-0105]
created: 2026-12-23
updated: 2026-12-25
related: [REQ-0001, DES-0011, DES-0008, DES-0006]
tags: [m2, billing, automation]
---

# TASK-0111: Mark invoices overdue and remind customers

## Description

Plan row #86. Runs on the automation engine. See [DES-0011](../designs/DES-0011-invoices-payments-gateways.md) (Overdue detection) and [DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md) (Phase 1 rules).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #86. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #49.

## Acceptance criteria

- [x] The pack section `automation` gets its seeder (Automation has none yet), and the packs ship the rule `billing.overdue_reminders`.
- [x] An unpaid invoice becomes overdue one day after its due date; the customer is reminded and accounts alerted after 3, 7 and 14 days at 09:00 local time.
- [x] Paying or voiding stops the reminders, also at the last moment before sending.
- [x] No reminder goes out twice; an invoice without a reachable contact still alerts accounts.
- [x] Reminders that are past due at the same time are handled as the user decides (see the notes).

## Implementation notes

- Files/areas: `app/Modules/Billing/`, `app/Modules/Automation/Database/PackSeeders/`.
- **User decision needed before this task:** after an outage or a late issue, send every missed reminder or only the latest one (REV-0018 question 1; suggested: only the latest). Marking the invoice overdue must run either way.
- Depends on: [TASK-0038](TASK-0038-automation-timed-actions-scheduler.md), [TASK-0092](TASK-0092-customer-message-sending.md), [TASK-0104](TASK-0104-invoice-issue-tax-pdf.md), [TASK-0105](TASK-0105-invoice-send-status-void.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-25 - main session - the user decided: after an outage only the latest missed reminder is sent.
- 2026-12-25 - main session - built the step option `latest_only`, the `automation` pack section, marking invoices overdue, the alert to accounts and the rule `billing.overdue_reminders`. Checked with a throwaway test of twelve cases that moves the clock and runs the sweep, deleted after it passed. Not tried on MySQL or with real queue workers. Gate: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- Automation: `latest_only` on a timed step (`SaveAutomationRule`, `EvaluateTrigger`, `RunScheduledAction`); `Database/PackSeeders/AutomationSeeder`.
- Billing: `Actions/MarkInvoiceOverdue`, `Actions/AlertInvoiceOverdue`, `Events/InvoiceOverdue`; the condition `billing.invoice_is_unpaid` and the steps `billing.mark_overdue` and `billing.alert_accounts_overdue`; notification type and timeline entry `billing.invoice_overdue`.
- Packs: `generic/automation.php`, also used by `mobile-service`. An existing install gets the rule with `crm:upgrade`.

The rule plans its steps when an invoice is issued. Invoices issued before the rule existed get no reminders.

Note for TASK-0112: the page should show `latest_only` in words, and the run log message names the step that ran instead.
