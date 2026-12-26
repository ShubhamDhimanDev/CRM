---
id: LOG-2026-12-26
title: Catalogue import and bulk price changes
type: log
status: final
owner: main-session
created: 2026-12-26
updated: 2026-12-26
related:
    [
        PLAN-0001,
        TASK-0095,
        TASK-0096,
        TASK-0114,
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
        TASK-0137,
        TASK-0138,
        TASK-0139,
        TASK-0140,
        TASK-0141,
        TASK-0142,
        TASK-0144,
        TASK-0149,
        TASK-0150,
        TASK-0151,
        TASK-0152,
        TASK-0153,
        TASK-0041,
        DES-0003,
        DES-0006,
        DES-0013,
        TASK-0145,
        DES-0001,
        DES-0007,
        DES-0008,
        DES-0009,
        DES-0010,
        DES-0012,
    ]
tags: [m2, m3, catalogue, import, automation, scheduling]
---

# 2026-12-26: Catalogue import and bulk price changes

## Summary

Products and services can be imported from a CSV file, and many prices can be
changed at once with a preview first. The catalogue has its pages: a list, a page
per item, the form and the bulk price dialog. Staff are alerted about won deals and
about deals and tasks somebody else gave them. All work up to there
is committed on `dev`.

M3 is planned and built except the mailbox: new leads are acknowledged and
escalated, quotes get follow-up tasks, users get a daily agenda, and jobs can be
booked for technicians, with a calendar, messages, reminders and an invoice when
the job is done. SMS has its contract but no provider.

M4 is planned. The dashboard, three settings pages, the planned steps on the deal
page and the privacy guide are built; the changelog is a draft.

Later that day the user approved the design of two-way email (DES-0012), and the
mailbox was built: connecting a Google mailbox, sending from it, logging emails of
known contacts, and the conversations on the contact and deal page. That was the
last part of M3.

## Done

- TASK-0095: Build the catalogue import and the bulk price update → in-review
- Checks for TASK-0095: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass.
- TASK-0096: Build the catalogue pages → in-review
- Checks for TASK-0096: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass.
- TASK-0114: Alert staff about won deals, handed-over deals and assigned tasks → in-review
- Checks for TASK-0114: 1608 tests, Larastan, Pint, `tsc`, `vp check` and the production build pass.
- M3 planned: TASK-0118 to TASK-0136
- TASK-0124: Acknowledge a new lead by email → in-review
- TASK-0125: Escalate leads nobody contacted in time → in-review
- TASK-0126: Create follow-up tasks for a sent quote → in-review
- TASK-0127: Email the daily agenda → in-review
- TASK-0118, TASK-0128 to TASK-0133: Scheduling, from its tables to the calendar and the reminders → in-review
- TASK-0119: Add the SMS channel contract → in-review
- TASK-0120: DES-0012 (two-way email) written as a draft → in-review
- Checks for all of M3 so far: Pint passed, 1618 tests passed (7008 assertions), PHPStan 0 errors, frontend checks and build clean.
- M4 planned: TASK-0137 to TASK-0148
- TASK-0137, TASK-0138: The dashboard and its figures → in-review
- TASK-0139: Settings pages for repeat leads, channels and task types → in-review
- TASK-0140: Planned automatic steps on the deal page → in-review
- TASK-0144: Privacy guide → in-review
- TASK-0145: Changelog and upgrade notes drafted → in-progress
- TASK-0142: Example data, first timing of the pages on SQLite, slow contacts list fixed → in-progress
- TASK-0120: DES-0012 approved by the user → done
- TASK-0121, TASK-0122, TASK-0123: The Google mailbox, reading and matching, and its pages → in-review
- Checks for the mailbox: Pint, 1618 tests (7044 assertions), PHPStan, tsc, vp check and the production build pass.
- TASK-0141: Two-factor login required for Owner and Admin → in-review
- Checks for TASK-0141: Pint, 1618 tests (7044 assertions), PHPStan, tsc, vp check and the production build pass.
- TASK-0149: Design for erasing personal data (DES-0013, draft) → in-review
- TASK-0149: DES-0013 approved by the user → done
- TASK-0150, TASK-0151, TASK-0152: Erasing the personal data of a contact, in every module and with its page → in-review
- Checks for the erasing: Pint, 1618 tests (7112 assertions), PHPStan, tsc, vp check and the production build pass.
- TASK-0142: Permission checks made faster ("My tasks" of an agent in half the time) → in-progress
- TASK-0153: The ready-made list view of the mobile-service pack → in-review
- TASK-0041: Guide for bringing a release to staging and the clients → in-review
- Checks for these three: Pint, 1618 tests (7150 assertions) and PHPStan pass; the frontend did not change.

## Status changes

| ID        | From      | To          |
| --------- | --------- | ----------- |
| TASK-0095 | todo      | in-review   |
| TASK-0096 | backlog   | in-review   |
| TASK-0114 | todo      | in-review   |
| TASK-0118 | todo      | in-review   |
| TASK-0119 | todo      | in-review   |
| TASK-0120 | todo      | in-review   |
| TASK-0124 | todo      | in-review   |
| TASK-0125 | todo      | in-review   |
| TASK-0126 | todo      | in-review   |
| TASK-0127 | todo      | in-review   |
| TASK-0128 | backlog   | in-review   |
| TASK-0129 | backlog   | in-review   |
| TASK-0130 | backlog   | in-review   |
| TASK-0131 | backlog   | in-review   |
| TASK-0132 | backlog   | in-review   |
| TASK-0133 | backlog   | in-review   |
| TASK-0137 | -         | in-review   |
| TASK-0138 | -         | in-review   |
| TASK-0139 | -         | in-review   |
| TASK-0140 | -         | in-review   |
| TASK-0144 | -         | in-review   |
| TASK-0145 | -         | in-progress |
| TASK-0142 | -         | in-progress |
| TASK-0141 | -         | blocked     |
| TASK-0120 | in-review | done        |
| TASK-0121 | backlog   | in-review   |
| TASK-0122 | backlog   | in-review   |
| TASK-0123 | backlog   | in-review   |
| TASK-0141 | blocked   | in-review   |
| TASK-0149 | -         | in-review   |
| TASK-0150 | -         | backlog     |
| TASK-0151 | -         | backlog     |
| TASK-0152 | -         | backlog     |
| DES-0013  | -         | draft       |
| TASK-0149 | in-review | done        |
| TASK-0150 | backlog   | in-review   |
| TASK-0151 | backlog   | in-review   |
| TASK-0152 | backlog   | in-review   |
| DES-0013  | draft     | approved    |
| TASK-0153 | -         | in-review   |
| TASK-0041 | backlog   | in-review   |

## Decisions made

- A row without a SKU is rejected when an item has the same name (DES-0009
  amended).
- One price change runs at a time and starts from the latest preview, so a second
  click cannot raise prices twice (DES-0009 amended).
- An item whose price would fall below zero keeps its price (DES-0009 amended).
- A won deal is told to the Owners when its team has no manager and nobody has the
  accounts role; tasks created by automation rules give no alert (DES-0008
  amended).
- Booking and moving a job are pages instead of a dialog, and the default business
  hours do not follow the regional business days (DES-0010 amended).
- Field technicians do not see deals by default any more, as DES-0010 says.
- An enquiry that joins an open deal gets no acknowledgement (DES-0008 amended).
- Two-way email as DES-0012 recommends, decided by the user: everybody who can see
  the contact or deal reads its emails, and the mailbox owner can make a
  conversation private; no older emails; emails written in Gmail are logged; files
  stay in the mailbox; logged emails stay after disconnecting; unknown senders do
  not become leads; answers to quotes and invoices go to the deal owner's mailbox.
- Two-factor login is required for Owner and Admin and optional for the others; an
  Owner can change that per role (user decision).
- Version 1.0.0 can erase the personal data of a contact, as DES-0013 recommends
  (user decision): accepted quotes, issued invoices and payments stay; refused while
  something is open; names and values leave the audit log; shared conversations go as
  a whole; Owner and Admin may do it; deleted and merged contacts are erased after 30
  days.

## Blockers / risks

- Not tried on MySQL, with real queue workers or in a browser, and no tests kept (QA postponed
  by the user; list on TASK-0043).
- Everything is committed on `dev`, not pushed.
- The release guide was not tried on a server.
- The mailbox was only tried against a faked Google. It needs a Google Workspace
  with its own app (user type "Internal") for a real try.
- An existing install needs `php artisan crm:upgrade` for the new tables, rules,
  texts and permissions.
- Contacts deleted or merged more than 30 days ago are erased the first night after an
  upgrade, for good.
- "My tasks" still takes about half a second on SQLite for users with hundreds of open
  tasks, because the rights are checked per row (TASK-0142).

## Next steps

- Try the mailbox with a real Google Workspace.
- MySQL runs, staging, the postponed tests and reviews, then the release.
