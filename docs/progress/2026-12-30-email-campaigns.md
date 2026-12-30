---
id: LOG-2026-12-30-email-campaigns
title: Email campaigns
type: log
status: final
owner: main-session
created: 2026-12-30
updated: 2026-12-30
related: [TASK-0330, TASK-0331, DES-0033]
tags: [communications, email, phase-3]
---

# 2026-12-30: Email campaigns

## Summary

One email to many customers, chosen with the filters of the contacts list. It goes only to
customers who agreed to marketing emails, which the CRM now records.

## Done

- TASK-0330: Record who agreed to marketing emails → in review
- TASK-0331: Send email campaigns to filtered customers → in review

## Status changes

| ID        | From | To        |
| --------- | ---- | --------- |
| TASK-0330 | new  | in-review |
| TASK-0331 | new  | in-review |

## Decisions made

- none; DES-0033 is a draft for the user. Asking for consent first is our default.
- Campaigns go only to customers who agreed to marketing emails (user, 2026-12-30, after
  this session).
- DES-0033 approved (user, 2026-12-30, after this session).

## Blockers / risks

- Existing customers have no consent on record, so campaigns reach nobody at first.
- The email provider's limit must be above the pace of the settings.

## Next steps

- The user confirms the consent rule.
- Add the tick box to the website forms.
