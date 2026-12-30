---
id: LOG-2026-12-30-sms-and-phone-calls
title: SMS, click-to-call and leads from missed calls
type: log
status: final
owner: main-session
created: 2026-12-30
updated: 2026-12-30
related: [TASK-0340, TASK-0341, TASK-0342, TASK-0343, TASK-0344, DES-0034]
tags: [sms, phone, twilio, phase-2]
---

# 2026-12-30: SMS, click-to-call and leads from missed calls

## Summary

The CRM can call customers, turn missed calls into leads and write SMS through Twilio. All of it
is off until an account is connected.

## Done

- TASK-0340: Connect Twilio for SMS and calls → in review
- TASK-0341: Call customers from the CRM and log the call → in review
- TASK-0342: Make leads of missed calls and unknown SMS → in review
- TASK-0343: Send booking messages and hot lead alerts by SMS → in review
- TASK-0344: Send SMS campaigns to customers who agreed → in review

## Status changes

| ID                     | From | To        |
| ---------------------- | ---- | --------- |
| TASK-0340 to TASK-0344 | new  | in-review |

## Decisions made

- Twilio for SMS and calls: chosen by the user.
- DES-0034 is a draft for the user.

## Blockers / risks

- Tested with simulated answers of Twilio only. There is no account yet.

## Next steps

- Connect a Twilio account on the test site, then make one call, miss one call and send one SMS.
