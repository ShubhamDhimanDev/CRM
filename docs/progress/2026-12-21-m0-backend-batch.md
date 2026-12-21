---
id: LOG-2026-12-21
title: M0 backend batch - users, install, tags, integrations, timed automation
type: log
status: final
owner: main-session
created: 2026-12-21
updated: 2026-12-21
related: [PLAN-0001, TASK-0020, TASK-0027, TASK-0029, TASK-0031, TASK-0038]
tags: [m0]
---

# 2026-12-21: M0 backend batch - users, install, tags, integrations, timed automation

## Summary

Covers 2026-12-18 and 2026-12-21. The previous batch was committed
(`f5a93b0`), and five backend tasks were built in parallel, reviewed by QA,
fixed and moved to `done`. 30 of the 45 M0 tasks are done.

## Done

- (2026-12-18) Committed TASK-0019, 0021, 0022, 0028, 0033 and 0037 on `dev`
  (`f5a93b0`) on the user's go-ahead; 1003 tests passed first.
- (2026-12-18) The user chose the backend set. Five `backend-developer`s built
  TASK-0020, 0027, 0029, 0031 and 0038 in one checkout. All five paused at the
  usage limit and resumed. Gate: 1392 tests, `composer ci:check` passed.
- (2026-12-18) Three `qa-lead`s wrote REV-0014 to REV-0018, all GO WITH
  FOLLOW-UPS, with eight major findings: concurrent installs, `--resume` with
  older code, a pack role label already in use, an endless tag merge loop on
  MySQL, secrets shown by `dump()`, one unreadable connection breaking the
  page, late "before" reminders, and duplicate jobs behind a slow worker.
- (2026-12-21) The developers fixed all eight majors and the code minors, with
  tests. A test with a hard-coded date (20 December) was fixed too. The main
  session read the riskiest fixes and reran the gate: 1508 tests pass,
  Larastan 0 errors, Pint, `vp check` and `tsc` clean. All migrations ran up,
  down and up on a scratch SQLite database, and a real `crm:install` worked
  there, refusing a second run.
- TASK-0020, 0027, 0029, 0031 and 0038 -> done
- (2026-12-21, later) Built the invitation acceptance page (TASK-0025) and
  tried it in the browser on a scratch database -> in-review.

## Status changes

| ID                            | From    | To                            |
| ----------------------------- | ------- | ----------------------------- |
| TASK-0020/0027/0029/0031/0038 | todo    | done                          |
| TASK-0024/0025/0030/0032/0040 | backlog | todo                          |
| REV-0014/0015                 | -       | resolved (GO WITH FOLLOW-UPS) |
| REV-0016/0017/0018            | -       | open (GO WITH FOLLOW-UPS)     |

## Decisions made

- None. Four wait for the user, with the main session's suggestion:
    - Integrations core (always on, DES-0001) or optional (as built,
      TASK-0031 criterion 4). Suggested: core. Decide before TASK-0032.
    - Overdue automation steps: run all (DES-0008) or only the latest.
      Suggested: latest only. Decide before the first reminder rule.
    - Require a role on every invitation. Suggested: yes.
    - Limit invited teams to the inviter's own, except for Owners. Suggested:
      yes.

## Blockers / risks

- Nothing has run on MySQL 8 yet: row locks, the custom field filters and
  sort, tag merges, and parallel automation sweeps (TASK-0040).
- The invitation page allows 10 requests a minute per IP, and a failed submit
  counts twice: several people joining from one office can hit the limit.
- Self-registration and self-service account deletion are gone. A local
  database needs `crm:install` to get its first user.
- The dependency advisories deferred by the user on 2026-12-17 are still open.

## Next steps

- `qa-lead`: review TASK-0025. `frontend-developer`: 0024, 0030, 0042, 0023, 0026,
  0034 and 0035. `backend-developer`: TASK-0032 after the Integrations
  decision. `devops-engineer`: TASK-0040.
- `software-architect`: update DES-0008 (REV-0018 findings 7 and 10, the
  requeue rule, offset limits, cancelling a running step, whether a
  re-activated booking restores its steps, a daily time moved later the same
  day); record the DES-0004 and DES-0006 deviations; write the filter meanings
  ("is not" includes empty values, "last N days" counts today) into DES-0005.
- `software-architect` with `security-analyst`: widen the audit secret-name
  list, including `private_key`, before the first real adapter (REV-0004
  finding 3, REV-0017 finding 7).
- `project-manager`: new tasks for the `saved_views` pack seeder and the admin
  "System" page (DES-0006); add the `ConnectionStatusChanged` alert to
  TASK-0032; place these follow-ups: `crm:install` resuming with older code
  than the failed run, queued tag merges, the contrast of `passkey-item.tsx`,
  focus after a successful disconnect, and queued work acting for a
  deactivated user (REV-0006 finding 5).
- `devops-engineer` (TASK-0041): releases must share one `storage/` folder, or
  the install and upgrade lock doesn't work; keep `SESSION_DRIVER=database`,
  or deactivation can't delete a user's sessions; write the upgrade guide.
- `backend-developer`: REV-0009 finding 7 before the first M1 record types.
