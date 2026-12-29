---
id: LOG-2026-12-29-service-reminders
title: Service reminders for vehicles
type: log
status: final
owner: main-session
created: 2026-12-29
updated: 2026-12-29
related: [TASK-0291, TASK-0292, DES-0028]
tags: [scheduling, automation, phase-2]
---

# 2026-12-29: Service reminders for vehicles

## Summary

After a job the CRM plans the next service of the vehicle, emails the customer
before it is due and asks a colleague to call when no job is booked.

## Done

- TASK-0291: Remind customers of the next service → in review
- TASK-0292: Show and change service reminders → in review

## Status changes

| ID        | From | To        |
| --------- | ---- | --------- |
| TASK-0291 | new  | in-review |
| TASK-0292 | new  | in-review |

## Decisions made

- none; DES-0028 is a draft for the user.

## Blockers / risks

- On after the upgrade, for jobs marked done from then on.
- The email has not reached a real mailbox yet.

## Next steps

- Look at the months and days under Admin, Service reminders.
