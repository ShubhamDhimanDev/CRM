---
id: LOG-2026-12-28-report-exports
title: Reports with exports and an email
type: log
status: final
owner: main-session
created: 2026-12-28
updated: 2026-12-28
related: [TASK-0240, TASK-0241, DES-0024]
tags: [reporting, phase-2]
---

# 2026-12-28: Reports with exports and an email

## Summary

The CRM has a sales report and a source report, both as CSV and PDF, and an
email with the figures of the last week or month, which is off by default.

## Done

- TASK-0240: Build the sales and source reports with CSV and PDF export → in review
- TASK-0241: Email the report every week or month → in review

## Status changes

| ID        | From | To        |
| --------- | ---- | --------- |
| TASK-0240 | new  | in-review |
| TASK-0241 | new  | in-review |

## Decisions made

- none; DES-0024 is a draft for the user.

## Blockers / risks

- Ad spend and return on ad spend wait for a real Meta or Google account.
- The email has not reached a real mailbox yet.

## Next steps

- Switch the email on under Admin, Report email, for somebody with a real address.
