---
id: REV-0000
title: <QA|Security> review - <scope>
type: review
kind: qa # qa | security
status: open # open | resolved
verdict: GO # GO | GO WITH FOLLOW-UPS | NO-GO (qa); PASS | PASS WITH FINDINGS | FAIL (security)
owner: qa-lead # or security-analyst
created: YYYY-MM-DD
updated: YYYY-MM-DD
related: [] # TASK/PLAN ids reviewed
tags: []
---

# REV-0000: <Title>

## Scope

<Tasks, files and flows reviewed.>

## Checks run

| Check | Command                      | Result          |
| ----- | ---------------------------- | --------------- |
| Tests | `php artisan test --compact` | <actual result> |

## Findings

| #   | Severity                                                       | Finding | Location  | Owner   | Fix task  | Status |
| --- | -------------------------------------------------------------- | ------- | --------- | ------- | --------- | ------ |
| 1   | Blocker/Major/Minor (QA) · Critical/High/Medium/Low (security) | <...>   | file:line | <agent> | TASK-xxxx | open   |

## Acceptance criteria coverage (QA)

| Criterion | Code | Test | Status |
| --------- | ---- | ---- | ------ |

## Verdict

<Verdict and the conditions attached to it.>

## Resolution log

- YYYY-MM-DD - <finding # resolved by TASK-xxxx / re-verified>.
