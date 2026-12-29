---
id: DES-0029
title: Telling the customer that the technician is on the way
type: design
status: draft
owner: software-architect
area: cross-cutting
created: 2026-12-29
updated: 2026-12-29
related: [REQ-0001, DES-0008, DES-0010, DES-0014, DES-0022, TASK-0300]
superseded_by:
tags: [scheduling, bookings, technicians, email]
---

# DES-0029: Telling the customer that the technician is on the way

## Context & goals

SOW #32 asks for an SMS to the customer when the technician sets off. There is no SMS
provider yet, so it goes by email (user decision 2026-12-29). It extends the job page of
[DES-0022](DES-0022-technician-job-sheet.md).

## Decisions

| #   | Decision                                                                                                                                 | Why                                                                                                |
| --- | ---------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------- |
| W1  | The technician presses "On my way" and says how long it takes, or gives no time.                                                         | A travel time worked out by the CRM needs a Google Maps key.                                       |
| W2  | The arrival is rounded up to five minutes.                                                                                               | Nobody knows it to the minute.                                                                     |
| W3  | The message is an automation rule with a template, like the other booking messages.                                                      | Admins switch it off and change its text; with an SMS provider the same template also goes by SMS. |
| W4  | Pressing again changes nothing and sends nothing. There is no undo.                                                                      | A double tap must not send two emails, and a sent email cannot be taken back.                      |
| W5  | A job that is moved or given to another technician is no longer on the way; whoever goes presses again. Another vehicle changes nothing. | The name and the time in the first email no longer hold.                                           |
| W6  | Reminders timed before the job are not sent once the technician is on the way.                                                           | "We will be with you today" after "on the way" confuses.                                           |
| W7  | The rule does not run when the queue takes it up more than an hour later.                                                                | Old news is worse than none.                                                                       |
| W8  | The job page says whether the customer was told, and asks for a call when no message can reach them.                                     | The technician is the one who can still do something.                                              |

## Database schema

| Table      | Column          | Type     | Null | Notes                                              |
| ---------- | --------------- | -------- | ---- | -------------------------------------------------- |
| `bookings` | `on_the_way_at` | datetime | yes  | When the technician set off, UTC                   |
| `bookings` | `arrives_at`    | datetime | yes  | Expected arrival, UTC; null when no time was given |

## Application structure

- Action `LeaveForJob`, route `scheduling.bookings.leave`, event `TechnicianOnTheWay`.
- Trigger `scheduling.technician_on_the_way`, template `technician_on_the_way` and the
  merge field `booking.arrival_time`. The mobile-service pack brings the rule and the text;
  `crm:upgrade` adds both to an existing install.
- Timeline entry `scheduling.on_the_way` on the deal.
- Shown on "My jobs", the job page and the dispatch board.

## Authorization & tenancy

`scheduling.booking.complete` on the job, from its day on and while it is booked. No new
permission. For Claude the action is sensitive, because a customer gets a message.

## Performance & scale

One more query on the job page; none on the lists.

## Open questions

- SMS: needs a provider (REQ-0001 C2). Then only the SMS text of the template is missing.
