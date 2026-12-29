---
id: TASK-0291
title: Remind customers of the next service
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: [TASK-0251, TASK-0260]
created: 2026-12-29
updated: 2026-12-29
related: [REQ-0001, DES-0028]
tags: [scheduling, phase-2]
---

# TASK-0291: Remind customers of the next service

## Description

Feature #33 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). Design: [DES-0028](../designs/DES-0028-service-reminders.md).

## Acceptance criteria

- [x] A job marked done plans the next service of its vehicles.
- [x] The customer gets one email before it is due, also for several vehicles.
- [x] The owner of the contact gets a task to call when no job is booked.
- [x] Nothing goes out while a job is booked or after unsubscribing.
- [ ] Received from the test server by a real mailbox.

## Implementation notes

- Files/areas: `PlanNextService`, `ServiceDays`, `ServicesDueTrigger` and its two steps in Scheduling; rules, text and settings of the mobile-service pack.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Scheduling/ServiceRemindersTest.php`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-29 - main session - created and built. Checked by tests and in a browser with demo data on MariaDB, not with a real mailbox.

## Outcome

`crm:upgrade` adds the rules, the text and the settings to existing installs and switches it on for jobs marked done from then on.
