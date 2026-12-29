---
id: LOG-2026-12-29-ad-spend-reports
title: Ad spend in the reports
type: log
status: final
owner: main-session
created: 2026-12-29
updated: 2026-12-29
related: [TASK-0280, TASK-0240, DES-0024]
tags: [reporting, phase-2]
---

# 2026-12-29: Ad spend in the reports

## Summary

Staff enter what they spent on ads, or import it from a file, and the source report
shows the cost per lead and the return on ad spend.

## Done

- TASK-0280: Add ad spend, cost per lead and return on ad spend to the reports → in review

## Status changes

| ID        | From | To        |
| --------- | ---- | --------- |
| TASK-0280 | new  | in-review |

## Decisions made

- none; the "Ad spend" part of DES-0024 is a draft for the user.

## Blockers / risks

- The import knows the column names of Google Ads and Meta, but was not tried with a real file of theirs.

## Next steps

- Read spend from the ad platforms by itself once an account is connected.
