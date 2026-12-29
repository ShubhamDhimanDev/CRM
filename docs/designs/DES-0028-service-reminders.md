---
id: DES-0028
title: Service reminders for vehicles
type: design
status: draft
owner: software-architect
area: scheduling
created: 2026-12-29
updated: 2026-12-29
related:
    [
        REQ-0001,
        DES-0008,
        DES-0010,
        DES-0014,
        DES-0025,
        DES-0026,
        TASK-0291,
        TASK-0292,
    ]
superseded_by:
tags: [scheduling, automation, email, companies]
---

# DES-0028: Service reminders for vehicles

## Context & goals

Feature #33 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md), the row "N
months after service, task to call customer". A customer whose vehicle was serviced hears
from the business when the next service is near, and a colleague calls when no job is booked
by then. By time only: nobody enters odometer readings, so there is nothing to count usage on.

## Decisions

| #   | Decision                                                                                                                                                                                                                                                                                                                                                      |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| R1  | A job marked done plans the next service of each of its vehicles, a number of months after the day of the job (6). What was planned for the vehicle before is done with it.                                                                                                                                                                                   |
| R2  | The vehicles are the ones the deal names from the company ([DES-0026](DES-0026-company-accounts-assets-credit-terms.md)), else a text field of the deal, chosen in the settings. Spaces, hyphens and capitals of a registration do not matter. A registration the company of the contact has is that vehicle. A job that names none still plans one reminder. |
| R3  | The customer gets one email some days before (14). It names everything of the customer due within 14 more days, so that a fleet gets one email. It is a follow-up email with an unsubscribe link ([DES-0025](DES-0025-follow-up-emails.md)).                                                                                                                  |
| R4  | The owner of the contact gets a task to call some days after it was due (7), on a business day.                                                                                                                                                                                                                                                               |
| R5  | Neither happens while a job is booked for the vehicle. A booked job that does not say which vehicle counts for all of the contact.                                                                                                                                                                                                                            |
| R6  | What cannot go out, because a job is booked, there is no email address or the customer unsubscribed, is tried every day until 30 days late.                                                                                                                                                                                                                   |
| R7  | Staff can add a reminder, move its date or say it is no longer needed. A moved one is emailed about again.                                                                                                                                                                                                                                                    |
| R8  | On after the upgrade for the mobile-service pack, for jobs marked done from then on. Older jobs plan nothing, so no customer is surprised by an old job.                                                                                                                                                                                                      |

## Why one sweep a day

[DES-0008](DES-0008-automation-notifications-templates-timed-jobs.md) can plan a step months
ahead for each job. Reminders use a daily recurring trigger, `scheduling.services_due`,
instead: switching a rule off would cancel planned steps for good, a moved date would need
its steps planned anew, and a fleet would get one email per vehicle. `reminded_at` and
`call_planned_at` make sure each happens once.

## Database schema

| Table               | Columns                                                                                                                                                                          |
| ------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `service_reminders` | contact, company asset or `vehicle_key` with `label`, booking, `serviced_on`, `due_on`, status (open, done, dismissed), `reminded_at`, `call_planned_at`, who closed it and when |

Settings group `scheduling.service_reminders`: `enabled`, `months`, `vehicle_field`,
`email_days_before`, `call_days_after`, `send_at`. The mobile-service pack brings the rules
`scheduling.service_reminders` and `scheduling.service_calls` and the text `service_reminder`.

## Authorization & tenancy

- No new permission. Who sees the contact sees its reminders; `contacts.contact.update` is
  needed to change them and opens the list.
- Merging contacts moves the reminders, erasing a contact deletes them.
- For Claude ([DES-0014](DES-0014-claude-admin-mcp-server.md)): list, add, move and dismiss.

## Open questions

- Are 6 months, 14 days before and 7 days after right for the first client?
- Should the last jobs of existing customers be planned once, from a chosen day on?
