---
id: TASK-0134
title: Write the M3 tests
type: task
status: in-review
owner: tester
priority: high
plan: PLAN-0001
plan_rows: [102]
depends_on:
    [
        TASK-0118,
        TASK-0119,
        TASK-0120,
        TASK-0121,
        TASK-0122,
        TASK-0123,
        TASK-0124,
        TASK-0125,
        TASK-0126,
        TASK-0127,
        TASK-0128,
        TASK-0129,
        TASK-0130,
        TASK-0131,
        TASK-0132,
        TASK-0133,
    ]
created: 2026-12-26
updated: 2026-12-28
related: [REQ-0001, DES-0008, DES-0010]
tags: [m3, tests]
---

# TASK-0134: Write the M3 tests

## Description

Plan row #102. Kept tests for milestone M3; postponed by the user together with those of M1 and M2. See [DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md) and [DES-0010](../designs/DES-0010-scheduling-bookings.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M3, plan row #102. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #26, #29-#31, #52, #58.

## Acceptance criteria

- [x] Clock changes and timezones in scheduling and reminders.
- [x] Timed steps run once; a cancelled or moved booking stops or moves its reminders.
- [x] Mailbox and SMS with faked providers.
- [x] Every role sees only the bookings and emails it may see.

## Implementation notes

- The list of what is missing is on TASK-0043.
- Depends on: [TASK-0118](TASK-0118-scheduling-schema.md), [TASK-0119](TASK-0119-sms-channel-contract.md), [TASK-0120](TASK-0120-design-mailbox-two-way-email.md), [TASK-0121](TASK-0121-mailbox-google-connection-sending.md), [TASK-0122](TASK-0122-mailbox-inbound-sync.md), [TASK-0123](TASK-0123-mailbox-pages-composer.md), [TASK-0124](TASK-0124-lead-acknowledgement-email.md), [TASK-0125](TASK-0125-response-time-escalation.md), [TASK-0126](TASK-0126-quote-follow-up-tasks.md), [TASK-0127](TASK-0127-daily-agenda-email.md), [TASK-0128](TASK-0128-technicians-hours-windows.md), [TASK-0129](TASK-0129-bookings-backend.md), [TASK-0130](TASK-0130-scheduling-settings-pages.md), [TASK-0131](TASK-0131-booking-calendar.md), [TASK-0132](TASK-0132-booking-dialog-page-my-jobs.md), [TASK-0133](TASK-0133-booking-messages-reminders.md).

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend): no frontend change
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M3 was planned; status `backlog`.
- 2026-12-28 - main session - tests written, one bug found and fixed; `in-review`. All pass on SQLite, MariaDB 10.11 and MySQL 8.0 with PHP 8.3.

## Outcome

Tests in `tests/Feature/Modules/` for Scheduling, Communications and the daily
agenda. The mailbox and the SMS service are fakes in `Communications/Fixtures/`.
All pass on SQLite, MariaDB 10.11 and MySQL 8.0 with PHP 8.3.

Fixed: 31 days of leave of a technician, the most allowed, were refused when
the clocks go back in that time.

Not covered: two requests at the same moment on two real connections (the lock is tested by changing the data between the check and the save); word search on MariaDB and MySQL, whose full-text index does not see rows of the open transaction a test runs in; everything TASK-0043 lists as a browser check; real Meta and Google accounts.
