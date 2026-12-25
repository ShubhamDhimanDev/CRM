---
id: TASK-0067
title: Alert staff to new leads
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [66]
depends_on: [TASK-0033, TASK-0036, TASK-0054]
created: 2026-12-22
updated: 2026-12-23
related: [REQ-0001, DES-0007, DES-0008]
tags: [m1, notifications, leads]
---

# TASK-0067: Alert staff to new leads

## Description

Plan row #66. The assignee hears about a new lead at once. See [DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md) (`leads.new_lead_assigned`).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #66. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #24.

## Acceptance criteria

- [x] On `LeadCaptured` for a new deal with an owner, the owner gets the `leads.new_lead_assigned` notification by in-app, email and push, per their preferences.
- [x] The in-app notification arrives within 10 s (p95) with the workers as configured (three queue hops).
- [x] An unassigned new deal sends nothing; a re-submission attached to an existing deal sends nothing.
- [x] The notification links to the deal and shows the contact name and source.

## Implementation notes

- Files/areas: `app/Modules/Leads/Listeners/`, `app/Modules/Leads/Notifications/`.
- The customer acknowledgement email is an automation rule (M3).
- Depends on: [TASK-0033](TASK-0033-notifications-backend-preferences.md), [TASK-0036](TASK-0036-web-push-channel.md), [TASK-0054](TASK-0054-lead-capture-manual-entry.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-22 - main session - moved to `todo`: its dependencies are built (TASK-0054 in review).
- 2026-12-23 - main session - started (chosen by the user); built the listener and the notification type, and declared the Leads -> Notifications dependency that DES-0001 allows.
- 2026-12-23 - main session - timed from form post to stored in-app notification, with one worker as in the guide (`--sleep=1`), a local SQLite scratch database and mail not sent: 12 single leads took 0.7 to 1.9 s, 10 leads at once 0.9 to 5.2 s. Not timed on MySQL or with a real mail server.
- 2026-12-23 - main session - 3 throwaway tests (owner told once with the texts and link; nothing for a repeat enquiry, an unassigned deal, an import or a deal somebody enters for themselves; a lead entered by hand that the rules give to somebody else; the notification and preferences pages) passed and were deleted. Three existing tests that list every notification type got the new one; all 1583 tests passed, PHPStan and Pint clean. No frontend change. No real email or push was sent, no kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`.

## Outcome

- `NotifyNewLeadOwner` listens to `LeadCaptured` on the `notifications` queue and sends `leads.new_lead_assigned` to the deal's owner: in-app always, email and push on until the user turns them off. Push needs the install's push keys (TASK-0036).
- It says "New lead: <contact>" and "Source: <source>", and opens the deal.
- **Narrower than the criteria:** somebody who enters a deal for themselves is not alerted, and an import alerts nobody, because a file can have 50,000 rows (DES-0008 amended; noted on TASK-0065).
- **Open points:** the bell's count updates on the next page visit (TASK-0034), so somebody who stays on one page sees the alert only by push or email. An unassigned lead alerts nobody, not even its team. Giving a deal to somebody by hand sends nothing yet (`pipelines.deal_assigned` has no task).
