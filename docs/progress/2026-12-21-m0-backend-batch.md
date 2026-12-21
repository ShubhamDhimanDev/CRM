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
fixed and moved to `done`, followed by the invitation page (TASK-0025) and
the users and teams pages (TASK-0024). 32 of the 45 tasks are done.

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
- (2026-12-21, later) Committed the batch on `dev` (`6c2aaf8`) on the user's
  request. `qa-lead` reviewed TASK-0025 (REV-0019, GO WITH FOLLOW-UPS, six
  minor findings); all fixed -> done. The user chose to raise the invitation
  rate limit from 10 to 30 requests a minute (DES-0003 amended).
- (2026-12-21, later) Built the users and teams admin pages (TASK-0024) with
  the team endpoints and the two invitation rules. Browser check on a scratch
  install found a squeezed search box and a lost keyboard focus after
  reactivating someone in a filtered list; both fixed. Gate: 1547 tests,
  Larastan, Pint, `vp check` and `tsc` clean -> in-review.
- (2026-12-21, later) `qa-lead` reviewed TASK-0024 on the user's request
  (REV-0020, GO WITH FOLLOW-UPS, eight minor findings); all fixed with tests
  -> done. Gate: 1554 tests, everything else clean.
- (2026-12-21, later) Closed two ways around the invitation limit on the
  user's decision: non-Owners add existing people only to their own teams and
  move only their own teams (DES-0003 D9). Tried in the browser as an Admin;
  not reviewed by `qa-lead`. Gate: 1563 tests, everything else clean.
- (2026-12-21, later) The user asked to skip QA and testing for now and keep
  building. Built the roles page with the permission matrix (TASK-0023), the
  audit log viewer (TASK-0026) and the notification centre with preferences
  (TASK-0034) -> in-review. No new tests, no browser check, no QA. The
  existing gate still passes: 1563 tests, Larastan, Pint, `vp check`, `tsc`
  and the build.
- (2026-12-21, later) Committed all of the above on `dev` (`02a8f1b`) on the
  user's request. Built the shared list components (TASK-0042) -> in-review:
  table, columns, filters, saved-view picker. Added two approved npm packages.
  No page uses them yet. Gate: 1563 tests, everything else clean.
- (2026-12-21, later) Committed TASK-0042 on `dev` (`8ca7af2`) on the user's
  request. Built the custom fields admin page, the field inputs and the tag
  input (TASK-0030) -> in-review, and fixed a false audit entry that saving a
  custom field unchanged would have written on MySQL. Gate: 1563 tests,
  everything else clean.
- (2026-12-21, later) Committed TASK-0030 on `dev` (`9f269b8`) on the user's
  request. Built the installable app (TASK-0035) -> in-review: manifest from
  the brand, service worker with an offline page, install button, fallback
  icons. Not installed on any device yet. Gate: 1563 tests, everything else
  clean.
- (2026-12-21, later) Committed TASK-0035 on `dev` (`0ddfeb9`) on the user's
  request. The user decided that clients can switch Integrations off (DES-0001
  D12). Built the webhook pipeline and the outbound HTTP rules (TASK-0032) ->
  in-review, including the connection alert REV-0017 asked for. Gate: 1563
  tests, everything else clean.
- (2026-12-21, later) Committed TASK-0032 on `dev` (`19ad045`) on the user's
  request. Built push notifications (TASK-0036) -> in-review: keys per
  install, devices per user, sending through the approved
  `minishlink/web-push`. No real push sent yet. Gate: 1563 tests, everything
  else clean.

## Status changes

| ID                                      | From    | To                            |
| --------------------------------------- | ------- | ----------------------------- |
| TASK-0020/0027/0029/0031/0038           | todo    | done                          |
| TASK-0024/0025/0030/0032/0040           | backlog | todo                          |
| TASK-0023/0026/0030/0032/0034/0035/0042 | todo    | in-review                     |
| TASK-0036                               | backlog | in-review                     |
| REV-0014/0015                           | -       | resolved (GO WITH FOLLOW-UPS) |
| REV-0016/0017/0018                      | -       | open (GO WITH FOLLOW-UPS)     |

## Decisions made

- The user approved both invitation rules: a role on every invitation, and
  only the inviter's own teams (sub-teams included), except for Owners.
  Recorded as DES-0003 D9. Later the user extended the same limit to adding
  existing people to teams and to moving teams.
- The user postponed tests, browser checks and QA until after development.
  Tasks built meanwhile stay `in-review`; TASK-0043 lists the missing tests.
- The user decided that Integrations is optional: each client can switch it
  off (DES-0001 D12).
- One waits for the user, with the main session's suggestion:
    - Overdue automation steps: run all (DES-0008) or only the latest.
      Suggested: latest only. Decide before the first reminder rule.

## Blockers / risks

- Nothing has run on MySQL 8 yet: row locks, the custom field filters and
  sort, tag merges, and parallel automation sweeps (TASK-0040).
- Self-registration and self-service account deletion are gone. A local
  database needs `crm:install` to get its first user.
- The dependency advisories deferred by the user on 2026-12-17 are still open.
- TASK-0023, 0026, 0030, 0034, 0035, 0036 (its page) and 0042 have never been run, only type-checked and built.
  Problems there show up late, at the postponed QA.

## Next steps

- `devops-engineer`: TASK-0040.
- `software-architect`: decide what a signed-in visitor sees on an invitation
  link (REV-0019).
- `software-architect`: update DES-0008 (REV-0018 findings 7 and 10, the
  requeue rule, offset limits, cancelling a running step, whether a
  re-activated booking restores its steps, a daily time moved later the same
  day); record the DES-0004 and DES-0006 deviations; write the filter meanings
  ("is not" includes empty values, "last N days" counts today) into DES-0005.
- `software-architect` with `security-analyst`: widen the audit secret-name
  list, including `private_key`, before the first real adapter (REV-0004
  finding 3, REV-0017 finding 7).
- `project-manager`: new tasks for the `saved_views` pack seeder and the admin
  "System" page (DES-0006); place these follow-ups: `crm:install` resuming with older code
  than the failed run, queued tag merges, the contrast of `passkey-item.tsx`,
  focus after a successful disconnect, and queued work acting for a
  deactivated user (REV-0006 finding 5).
- `devops-engineer` (TASK-0041): releases must share one `storage/` folder, or
  the install and upgrade lock doesn't work; keep `SESSION_DRIVER=database`,
  or deactivation can't delete a user's sessions; write the upgrade guide.
- `backend-developer`: REV-0009 finding 7 before the first M1 record types.
- `software-architect`: add to DES-0005 how a saved view is overridden in the
  address (TASK-0042, Outcome), before PLAN-0001 row 54.
- `project-manager`: a task for a tag management page (rename, colour, merge,
  delete); the Actions exist, no task covers the page (TASK-0030, Outcome).
- `software-architect`: confirm two deviations in DES-0002: uploaded icons are
  not `maskable`, and the manifest's ETag is a content hash (TASK-0035,
  Outcome). Decide whether `favicon.ico` and `favicon.svg`, still the starter
  kit's logo, get the neutral icon.
- `software-architect`: confirm the deviations from DES-0004 in TASK-0032's
  Outcome before the first real adapter.
