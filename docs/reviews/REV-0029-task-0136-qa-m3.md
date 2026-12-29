---
id: REV-0029
title: QA review - TASK-0136 M3 bookings and mailboxes
type: review
kind: qa
status: open
verdict: NO-GO
owner: qa-lead
created: 2026-12-29
updated: 2026-12-29
related: [TASK-0136, PLAN-0001, REQ-0001, DES-0010]
tags: [m3, qa]
---

# REV-0029: QA review - TASK-0136 M3 bookings and mailboxes

## Scope

[TASK-0136](../tasks/TASK-0136-qa-review-m3.md): bookings, reminders and conversations
from a Google mailbox.

The test site is crm.insanedev.in with demo data. The user approved one run there
with dummy records; it was done on 2026-12-29. The other checks ran on a local copy.

## Checks run

| Check                  | Command                                               | Result                                                                          |
| ---------------------- | ----------------------------------------------------- | ------------------------------------------------------------------------------- |
| Suite on SQLite        | `php artisan test --parallel`                         | 2,853 tests; 2 failed on files shared with a second run and pass when run apart |
| Suite on MariaDB 10.11 | same, PHP 8.3                                         | 2,853 tests; 6 failed for the same reason and pass when run apart               |
| Suite on MySQL 8.0     | same, PHP 8.3                                         | 2,856 passed, with the fixes of this review                                     |
| Style and types        | Pint, PHPStan, `npm run check`, `npm run types:check` | clean                                                                           |

## Findings

| #   | Severity | Finding                                                                            | Location       | Owner   | Fix task  | Status |
| --- | -------- | ---------------------------------------------------------------------------------- | -------------- | ------- | --------- | ------ |
| 1   | Blocker  | No Google mailbox was ever connected, so no real conversation was seen on a record | Communications | qa-lead | TASK-0147 | open   |
| 2   | Major    | Emails are marked as sent, but nobody saw them arrive in a real mailbox            | Mail server    | qa-lead | TASK-0161 | open   |

## Acceptance criteria coverage (QA)

| Criterion                             | Code                              | Test                                   | Status                                                                                                            |
| ------------------------------------- | --------------------------------- | -------------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| A booking sends a confirmation        | `Confirm booked jobs`             | `BookingRemindersTest`                 | shown: sent 1 second after booking 51                                                                             |
| Reminders go out on time              | `Remind customers of booked jobs` | `BookingRemindersTest`                 | shown: the one of the day before went out 11 seconds after its time; none after cancelling, only the cancellation |
| Gmail conversations are on the record | `Communications`                  | `MailboxTest`, `EmailThreadAccessTest` | tests pass; **not shown**, needs Google                                                                           |

## Verdict

NO-GO for the mailbox until it was tried once with a real Google account. Bookings
and their messages are ready.

## Resolution log

- 2026-12-29 - review written; findings marked fixed were fixed in the same change.
