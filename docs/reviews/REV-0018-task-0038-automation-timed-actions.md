---
id: REV-0018
title: QA review - TASK-0038 Timed automation actions and the scheduler
type: review
kind: qa
status: open
verdict: GO WITH FOLLOW-UPS
owner: qa-lead
created: 2026-12-18
updated: 2026-12-25
related:
    [
        TASK-0038,
        TASK-0037,
        PLAN-0001,
        REQ-0001,
        DES-0008,
        DES-0001,
        REV-0010,
        REV-0011,
    ]
tags: [m0, automation, scheduler, timezones]
---

# REV-0018: QA review - TASK-0038 Timed automation actions and the scheduler

## Scope

[TASK-0038](../tasks/TASK-0038-automation-timed-actions-scheduler.md),
checked against
[DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md)
(N1, N4-N8, sweep, offsets, amendment 2026-12-17),
[DES-0001](../designs/DES-0001-module-map-phase-1.md) (amendment
`automation -> notifications`) and
[REV-0011](REV-0011-task-0037-automation-rule-registry.md) findings 2, 3
and 4. The change was uncommitted on `dev` (last commit `f5a93b0`), in a
tree shared with four other tasks.

Reviewed: the Automation files listed in the task's Outcome,
`app/Modules/Platform/Queries/PermissionHolders.php`, the order of
`bootstrap/providers.php`, and their tests. No routes or frontend.

No module registers a trigger or an action yet, so no finding below can
reach a user today.

## Checks run

| Check                                | Command or method                                                                                                             | Result                                                                                                                       |
| ------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| Targeted tests                       | `php artisan test --compact` on Automation, Notifications, `PermissionHoldersTest`, `Unit/Architecture`, `EventDiscoveryTest` | 227 passed, 808 assertions                                                                                                   |
| Full gate                            | `composer ci:check`                                                                                                           | Not rerun; the main session reports 1,392 tests passing and static checks clean                                              |
| Scheduler and listeners              | `php artisan schedule:list`, `event:list`                                                                                     | Sweep every minute, prune at 03:00, each new listener registered once                                                        |
| Concurrency, real processes          | 4 parallel `automation:sweep`, 3 rounds, 400 due steps of which 150 stuck, on a scratch SQLite file; then 3 parallel workers  | 400 jobs, all distinct, every round; 400 run rows, all distinct (each step ended as a skip, because no action is registered) |
| `Clock` against an independent check | Wall times every 15 minutes around every transition of every PHP time zone, 2026-2035                                         | 44,308 compared, 0 differences; includes midnight changes (Santiago), 30-minute changes (Lord Howe)                          |
| Behaviour probes                     | Throwaway tests in `tests/Feature/QaProbeAutomation/`, most on the `database` queue with `queue:work`; deleted afterwards     | See Findings                                                                                                                 |

**Not checked:** MySQL 8 (locking, deadlocks, which index the optimiser
picks), real cron, a worker killed by a signal (`pcntl` is missing on
Windows), Redis.

## Findings

| #   | Severity | Finding                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       | Location                                                                                                                                   | Owner              | Fix task       | Status   |
| --- | -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------ | ------------------ | -------------- | -------- |
| 1   | Major    | A "before" reminder is sent after its anchor when the sweep or worker was down. Planning skips this case, running does not. Probe: 24 h and 2 h reminders for a meeting on 21 Dec 13:00, first sweep on 22 Dec 09:00: both ran, 20 hours after the meeting. Fix: in `skipReason()`, skip with `skipped_guard` when the context has `anchor_at`, `due_at` is before it and it has passed. Add a test.                                                                                                                                                                                                                                                          | `app/Modules/Automation/Jobs/RunScheduledAction.php:125-163`                                                                               | backend-developer  | PM to schedule | resolved |
| 2   | Major    | When the worker is more than 15 minutes behind, the sweep treats waiting `queued` steps as stuck and queues them again. (a) A failing step then loses its retry delays: probe, worker down 47 minutes, 3 jobs for one step, all 3 attempts in the same second, step `failed` for good. (b) Jobs pile up: 8,001 steps gave 20,000 jobs in 40 sweeps with no worker. (c) Re-queued steps use the whole batch of 500: the newly due step was still `pending` after those 40 sweeps. No step ran twice. Fix: give each claim a token, carried by the job and checked in the claim, so old jobs do nothing; keep recovered steps from using up the due-step batch. | `app/Modules/Automation/Console/Commands/SweepAutomationCommand.php:174-261`, `app/Modules/Automation/Jobs/RunScheduledAction.php:81-92`   | backend-developer  | PM to schedule | resolved |
| 3   | Minor    | An action still running after 15 minutes is run again, and the first run's late result overwrites the second's. Probe: two runs; when the first then failed, the `done` step went back to `queued` and ran a third time. The documented workers stop jobs at 60 s (300 s for imports), so this needs a worker without that limit. Fix: set `$timeout` on the job, and have `finish()` update only a step still `running` under the same claim token (finding 2).                                                                                                                                                                                              | `app/Modules/Automation/Jobs/RunScheduledAction.php:186-215`                                                                               | backend-developer  | PM to schedule | resolved |
| 4   | Minor    | A cancellation that arrives while a step is running is lost if that attempt fails: the step returns to `queued` and runs again. Probe: `CancelScheduledActions` returned 0, the action ran twice. Conditions and guard are checked again first (N5), so a wrong effect needs a weak guard. Related: switching a rule off cancels `pending` steps only, so a step waiting for a retry survives off-then-on (probe). Fix: record the cancellation on running steps and honour it before a retry; cancel `queued` steps in `SaveAutomationRule` too.                                                                                                             | `app/Modules/Automation/Actions/CancelScheduledActions.php:31-42`, `app/Modules/Automation/Actions/SaveAutomationRule.php:94-99`           | backend-developer  | PM to schedule | resolved |
| 5   | Minor    | A failed queue push loses work. The recurring schedule moves on before the push: probe, the occurrence never fired and the next was three days later. On a step's last attempt the step is stored as `failed` first: probe, no alert was ever sent. Fix: put `next_run_at` back when the dispatch throws; make the alert recoverable.                                                                                                                                                                                                                                                                                                                         | `app/Modules/Automation/Console/Commands/SweepAutomationCommand.php:155-169`, `app/Modules/Automation/Jobs/RunScheduledAction.php:169-181` | backend-developer  | PM to schedule | resolved |
| 6   | Minor    | Re-planning matches old steps by the rule's current step keys. Probe: after a step was renamed, moving the meeting left the old reminder `pending` for the old time beside the new one. The action's guard is the only protection. Fix: select the pending steps by the `anchor` in their context.                                                                                                                                                                                                                                                                                                                                                            | `app/Modules/Automation/Jobs/EvaluateTrigger.php:160-169`                                                                                  | backend-developer  | PM to schedule | resolved |
| 7   | Minor    | The key of a date-only anchor holds its UTC time, so it changes with the install timezone. Probe: step done, timezone changed, re-planned with the same date: the step ran again. Fix: document that modules re-plan only when the date changed, or key date-only anchors by local date.                                                                                                                                                                                                                                                                                                                                                                      | `app/Modules/Automation/Jobs/EvaluateTrigger.php:275-276`                                                                                  | software-architect | PM to schedule | open     |
| 8   | Minor    | Offset validation is too loose. A setting that is not a number is accepted (probe: `platform.regional.timezone`), and every step is then skipped. The allowed 100,000 business days took 17.8 s to compute on this machine, and setting values have no upper limit (code path). Fix: require a whole-number setting, cap the resolved value, and use a lower cap for days.                                                                                                                                                                                                                                                                                    | `app/Modules/Automation/Queries/OffsetSettings.php:28-56`, `app/Modules/Automation/Contracts/Clock.php:169-183`                            | backend-developer  | PM to schedule | resolved |
| 9   | Minor    | Test gaps: a `running` step with attempts left is recovered (only `queued`, and `running` on the last attempt, are tested); a zone without DST and one that changes at midnight; findings 1 and 2.                                                                                                                                                                                                                                                                                                                                                                                                                                                            | `tests/Feature/Modules/Automation/TimedStepsTest.php:287-316`, `tests/Unit/Modules/Automation/ClockTest.php`                               | tester             | PM to schedule | resolved |
| 10  | Minor    | DES-0008 is behind the code: the "Past due" row (deviation 1), the retry text "1, 5, 15 minutes" (REV-0011 finding 3), and "Automation and Notifications have no edge to each other".                                                                                                                                                                                                                                                                                                                                                                                                                                                                         | `docs/designs/DES-0008-automation-notifications-templates-timed-jobs.md`                                                                   | software-architect | PM to schedule | open     |

## Acceptance criteria coverage (QA)

| Criterion                                                                                               | Code                                                                                 | Test                                                                                             | Status              |
| ------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------ | ------------------- |
| A step is scheduled at an offset from a trigger time; offsets are data                                  | `Data/StepOffset.php`, `Queries/OffsetSettings.php`, `Jobs/EvaluateTrigger.php`      | `TimedStepsTest`, `StepOffsetTest`, `SaveAutomationRuleTest`                                     | Met (findings 1, 8) |
| Due actions run once under a doubled sweep or a worker retry; cancelled subjects cancel pending actions | `SweepAutomationCommand.php`, `RunScheduledAction.php`, `CancelScheduledActions.php` | `TimedStepsTest` (doubled sweep, job delivered twice, cancel); parallel processes in this review | Met (findings 2-4)  |
| UTC storage, install timezone, both DST boundaries                                                      | `Contracts/Clock.php`, `Data/StepOffset.php`                                         | `ClockTest`, `StepOffsetTest`, `TimedStepsTest` (New York, Sydney); all zones in this review     | Met                 |
| `automation` queue; schedule registered by the module provider                                          | `Providers/AutomationServiceProvider.php`                                            | `AutomationSchedulerTest`, `TimedStepsTest`                                                      | Met                 |

Other points checked:

- **Alert:** goes to active holders of `automation.rule.update` and active
  Owners only, once per rule per UTC hour (tests). The text has the rule
  name, step, action key, record type and id, no error message. A failing
  alert ends in `failed_jobs` and raises no new alert (probe).
- **`PermissionHolders`:** reads roles only, which is right because users
  never get direct permissions (DES-0003).
- **Pruning:** only `done`, `skipped` and `cancelled` steps older than 90
  days; `pending`, `queued`, `running` and `failed` are never selected.
- **Disabled module:** due steps are skipped with a run row, recurring
  triggers move on without firing, as DES-0008 says.
- **Provider order:** matches the new dependency; both modules register
  through `callAfterResolving`, so the order is not load-bearing.
- **Timezone change:** planned steps keep their UTC time, recurring
  triggers are recomputed. If a send time is moved later on a day it
  already fired, it fires again that day (probe); see Questions.
- **Sweep speed:** 0.9 s for 500 recovered and 500 dispatched out of
  20,001 rows. The due query is covered by (`status`, `due_at`); the
  stuck-step query uses it for `status` and sorts (SQLite).
- **REV-0011:** finding 2 is done; findings 3 and 4 are fixed in code
  (the retry text of finding 3 remains, finding 10).

### The five deviations

| Deviation                                                               | Assessment                                                                                                         |
| ----------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------ |
| A "before" step whose time had passed when the trigger fired is skipped | Acceptable. It is the only reading that fits the design's own example; the rule text needs correcting (finding 10) |
| `CancelScheduledActions` also cancels `queued` steps                    | Acceptable, and better than the design                                                                             |
| Overlap lock of 10 minutes                                              | Acceptable. Overlapping sweeps were harmless in the parallel run                                                   |
| A stuck step with no attempts left becomes `failed` and alerts          | Acceptable. It stops an endless crash loop                                                                         |
| The alert names the action by key                                       | Acceptable for now; add a label with the rules admin page                                                          |

## Questions

1. **Catch-up after an outage (user, already raised; not a defect).** See
   the note below for what "latest only" would involve.
2. **Send time moved later the same day (architect).** Should the daily
   agenda go out a second time that day?
3. **Re-activated bookings (architect, Scheduling).** Cancelled steps stay
   cancelled unless the module calls `ReplanScheduledActions`. Is that the
   agreed contract?

**What "latest only" would involve.** One check in
`RunScheduledAction::skipReason()`: skip a step when another step of the
same rule, subject, action and anchor occurrence has a later `due_at` that
has also passed. Checking there covers the sweep, late planning and the
500 limit. "Same action" matters: `billing.mark_overdue` must still run
beside the reminders. It needs a DES-0008 amendment, a choice between
always-on and a per-step setting, a run-log reason and tests; no migration
if the anchor is read from `context`. The same burst happens without an
outage: moving an old due date by one day ran the past steps again (probe:
2 runs became 4).

## Verdict

**GO WITH FOLLOW-UPS.** All four criteria are met and no step ran twice in
the parallel runs. Nothing has to be fixed before the commit, because no
module registers a trigger yet. Findings 1 and 2 must be fixed before the
first timed rule ships (M1). The rest are minor. Repeat the parallel sweep
check on MySQL 8 before the first release.

## Resolution log

- 2026-12-18 - Review opened.
- 2026-12-21 - backend-developer: findings 1-6, 8 and 9 fixed with tests. Findings 7
  and 10 stay open for `software-architect`. Main session: checked the fixes and reran the gate, 1508 tests pass.
- 2026-12-25 - main session: question 1 answered by the user: only the latest missed reminder is
  sent. Built with TASK-0111 as the step option `latest_only` (DES-0008 amended).
