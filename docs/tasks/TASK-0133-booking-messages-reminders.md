---
id: TASK-0133
title: Send booking confirmations, reminders and the next-day list
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [101]
depends_on: [TASK-0129, TASK-0111]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, DES-0010, DES-0008]
tags: [m3, scheduling, automation, communications]
---

# TASK-0133: Send booking confirmations, reminders and the next-day list

## Description

Plan row #101. The customer gets a confirmation and two reminders, the technician the list for the next day. See [DES-0010](../designs/DES-0010-scheduling-bookings.md) and [DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M3, plan row #101. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #31.

## Acceptance criteria

- [x] Merge fields `booking.*` and the templates for confirmation, both reminders, a moved and a cancelled booking.
- [x] The pack ships the rules; the reminders go out 24 and 2 hours before, once.
- [x] Moving a booking plans its reminders again; cancelling or completing stops them.
- [x] A technician with jobs on the next day gets the list at the configured time.

## Implementation notes

- Files/areas: `app/Modules/Scheduling/`, `app/Modules/Platform/Packs/`.
- Depends on: [TASK-0129](TASK-0129-bookings-backend.md), [TASK-0111](TASK-0111-overdue-reminders.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M3 was planned; status `backlog`.
- 2026-12-26 - main session - built the merge fields, templates, rules and the list for the next day. Checked with a throwaway test, deleted after it passed: the confirmation, both reminders once and at the moved time, the message about a new time, the cancellation, and one list per technician. Gate: Pint passed, 1618 tests passed (7008 assertions), PHPStan 0 errors, frontend checks and build clean. Not tried: a browser, MySQL, real queue workers and real emails or push messages. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `app/Modules/Scheduling/{MergeFields,Automation}/`, `Jobs/SendNextDayJobs.php`; texts and rules in `Packs/mobile-service/{booking_templates,booking_automation}.php`.

Notes for the next tasks:

- Only the mobile-service pack brings the rules and texts. An install without it has no booking messages until the admin writes the texts, and no rules.
- The reminder 2 hours before a job at 07:00 goes out at 05:00.
