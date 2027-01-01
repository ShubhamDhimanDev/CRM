---
id: LOG-2026-12-31-email-delivery-tracking
title: Delivered and bounced emails
type: log
status: final
owner: main-session
created: 2026-12-31
updated: 2026-12-31
related: [TASK-0390, DES-0039]
tags: [email, postmark, phase-2]
---

# 2026-12-31: Delivered and bounced emails

## Summary

The CRM shows whether an email to a customer arrived or came back, and stops writing to wrong
addresses. Built for Postmark with simulated reports; off until an account is connected.

## Done

- TASK-0390: Track delivered and bounced emails → in review

## Status changes

| ID        | From | To        |
| --------- | ---- | --------- |
| TASK-0390 | new  | in-review |

## Decisions made

- Build it with simulated answers (user, 2026-12-30 and 2026-12-31).
- Postmark was chosen by the developer; the user has not confirmed it.

## Blockers / risks

- Nothing was checked with a real Postmark account yet.

## Next steps

- Confirm Postmark, connect an account and send an email to a wrong address.
