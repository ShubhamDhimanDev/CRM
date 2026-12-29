---
id: LOG-2026-12-29-follow-up-emails
title: Follow-up emails with unsubscribe
type: log
status: final
owner: main-session
created: 2026-12-29
updated: 2026-12-29
related: [TASK-0250, TASK-0251, TASK-0252, TASK-0253, DES-0025]
tags: [email, automation, phase-2]
---

# 2026-12-29: Follow-up emails with unsubscribe

## Summary

The CRM asks for a review after a job, follows up deals in a stage with a
sequence of emails and writes to customers of lost deals after 30 days. Each of
these emails can be unsubscribed from, and opened emails are noted.

## Done

- TASK-0250: Add unsubscribe and open tracking to emails → in review
- TASK-0251: Ask for a review after a job → in review
- TASK-0252: Send email sequences when a deal enters a stage → in review
- TASK-0253: Email customers of lost deals after 30 days → in review

## Status changes

| ID        | From | To        |
| --------- | ---- | --------- |
| TASK-0250 | new  | in-review |
| TASK-0251 | new  | in-review |
| TASK-0252 | new  | in-review |
| TASK-0253 | new  | in-review |

## Decisions made

- none; DES-0025 is a draft for the user.

## Blockers / risks

- Delivery tracking waits for an email provider that reports it.
- The win-back rule is on after the upgrade, for deals lost from then on.
- The emails have not reached a real mailbox yet.

## Next steps

- Enter the review link under Admin, Reviews and tracking.
- Write the first sequence under Admin, Email sequences, and switch it on.
