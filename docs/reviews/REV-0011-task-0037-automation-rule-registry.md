---
id: REV-0011
title: QA review - TASK-0037 Automation rule registry and run log
type: review
kind: qa
status: open
verdict: GO WITH FOLLOW-UPS
owner: qa-lead
created: 2026-12-15
updated: 2026-12-25
related:
    [
        TASK-0037,
        TASK-0038,
        PLAN-0001,
        DES-0008,
        DES-0001,
        ADR-0006,
        ADR-0009,
        REQ-0001,
    ]
tags: [m0, automation]
---

# REV-0011: QA review - TASK-0037 Automation rule registry and run log

## Scope

[TASK-0037](../tasks/TASK-0037-automation-rule-registry.md), checked against
[DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md)
("Automation registry", "Rule evaluation", "Running a step", N3, N4, N5,
schema) and [DES-0001](../designs/DES-0001-module-map-phase-1.md) (D4,
module table, dependency matrix, published events). The change was
uncommitted on `dev` (last commit `e463472`) at review time, built in
parallel with five other tasks.

- `app/Modules/Automation/` (module definition, provider, registry and
  contracts, `Actions/SaveAutomationRule.php`, `Data/*`, `Jobs/{EvaluateTrigger,RunScheduledAction}.php`,
  `Listeners/QueueTriggerEvaluation.php`, `Queries/ActiveRules.php`,
  models, factories, enums, event, three migrations)
- `phpstan.neon` (the `RecordsAudit` `trait.unused` ignore removed),
  `bootstrap/providers.php`, the four Platform tests narrowed to fixture
  modules
- Tests: `tests/Feature/Modules/Automation/` (3 files and fixtures)

Throwaway probes (written in `tests/Feature/`, run, then deleted) ran a real
`database` queue worker (`queue:work --once`) in the test process with time
travel to prove the retries, broke the `scheduled_actions` table during
planning and the `automation_runs` table during a run, saved a rule of an
unknown module, and stored nested parameters.

## Checks run

| Check                           | Command                                                  | Result                                                                                                                              |
| ------------------------------- | -------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| Full suite                      | `php artisan test --compact`                             | Passed: 972 tests, 3,003 assertions                                                                                                 |
| Static analysis                 | `composer types:check`                                   | Passed: PHPStan level 7, 0 errors (no unmatched ignore)                                                                             |
| PHP style                       | `composer lint:check`                                    | Passed (Pint)                                                                                                                       |
| CI mirror (PowerShell)          | `composer ci:check`                                      | Passed: `vp check`, `tsc --noEmit`, Pint, PHPStan 0 errors, Pest 972 passed (3,003 assertions)                                      |
| Probe: retries on a real queue  | `database` queue, `queue:work --once`, `travel()`        | Attempt 1 released to +60 s, attempt 2 to +300 s, attempt 3 marked `failed`, 3 `failed` runs, event dispatched, `failed_jobs` empty |
| Probe: transient planning error | `scheduled_actions` renamed during `EvaluateTrigger`     | Job completed: `jobs` 0, `failed_jobs` 0, steps 0, never retried (finding 1)                                                        |
| Docs format                     | `npx vp check --fix` on the edited docs, `npm run check` | Passed                                                                                                                              |

## Findings

| #   | Severity | Finding                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                 | Location                                                        | Owner                                                    | Fix task       | Status                                |
| --- | -------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------- | -------------------------------------------------------- | -------------- | ------------------------------------- |
| 1   | Major    | `EvaluateTrigger` catches every `Throwable` per rule and only reports it, so a transient error while planning (database hiccup, deadlock) ends the job successfully: no retry, the trigger occurrence is lost. Probe: table missing during the job, then restored: no job, no failed job, no step. Planning is idempotent (`insertOrIgnore` on a key that includes the occurrence id), so a retry is safe. Fix: keep going with the other rules, then rethrow the first exception after the loop so the job's 3 tries apply; add a test that a retried evaluation plans the rule that failed and does not duplicate the others.                                                                                                                                                                                                                                                         | `app/Modules/Automation/Jobs/EvaluateTrigger.php:83-89`         | backend-developer, tester                                | PM to schedule | open                                  |
| 2   | Major    | Open design question: DES-0008 sends `automation.rule_failed` to holders of `automation.rule.update` (at most once per rule per hour), but DES-0001 gives Automation no edge to Notifications, and `AutomationRuleFailed` has no listener. Today a step that fails for good is visible only in the log and the run log. Recommendation: add the edge `automation -> notifications` to DES-0001 (acyclic: Notifications depends only on Platform, and D4 keeps both engines at the bottom) and follow DES-0001's "Staff alerts" rule: Automation registers the `automation.rule_failed` type and its own listener on `AutomationRuleFailed` calls `NotifyUsers` with idempotency key `automation.rule_failed:{rule id}:{UTC hour}`, which gives "once per rule per hour" through the 24-hour lock. A listener in Notifications would invert D4. Decide before the first rule ships (M1). | `app/Modules/Automation/Jobs/RunScheduledAction.php:180`        | software-architect (DES-0001 amendment), project-manager | PM to schedule | resolved                              |
| 3   | Minor    | On the `sync` queue `release()` does nothing (`SyncJob`), so a failed attempt leaves the step `queued` with `attempts` 1 until TASK-0038's sweep picks it up; the failure stays isolated (the producer's request does not fail), which is the intent. On the `database` queue the retries work (probe above). Also DES-0008 lists backoff "1, 5, 15 minutes" with 3 tries; only the first two can apply. Fix: make sure TASK-0038's sweep re-dispatches stale `queued` rows, and correct the backoff text in DES-0008.                                                                                                                                                                                                                                                                                                                                                                  | `app/Modules/Automation/Jobs/RunScheduledAction.php:174-175`    | project-manager, software-architect                      | TASK-0038      | open (code fixed; DES-0008 text open) |
| 4   | Minor    | An exception outside the `try` (writing the run log in `recordFailure()`, `findOrFail`) leaves the step `running`; the job's own retry then returns early because the claim needs `queued`. Probe: `automation_runs` missing, step stayed `running` with `attempts` 1. Recovery depends on TASK-0038's sweep resetting stuck `running` rows (listed in the task Outcome); TASK-0038's criteria must include it.                                                                                                                                                                                                                                                                                                                                                                                                                                                                         | `app/Modules/Automation/Jobs/RunScheduledAction.php:94,116`     | project-manager                                          | TASK-0038      | resolved                              |
| 5   | Minor    | `SaveAutomationRule` accepts a rule key whose module part is not a registered module (`nosuchmodule.do_it` saved); the rule is then skipped with a `skipped_module_disabled` run row on every event. Fix: validate the key's module part against `ModuleRegistry::has()`.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               | `app/Modules/Automation/Actions/SaveAutomationRule.php:93`      | backend-developer                                        | PM to schedule | open                                  |
| 6   | Minor    | Undeclared parameters are dropped at the top level only: keys inside a declared array parameter are kept (probe: `tags => ['a', 'evil' => 'b']` stored as is). Values are still checked by the entry's `tags.*` rule, so this is low risk; document it on `Action::paramRules()` or filter nested keys too.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                             | `app/Modules/Automation/Actions/SaveAutomationRule.php:161-166` | backend-developer                                        | -              | open                                  |
| 7   | Minor    | The run log stores the raw exception message (up to 1,000 characters); a `QueryException` message includes SQL and bound values, which managers with `automation.run.view` will see once the run-log page exists. `security-analyst` to decide on redaction before that page ships.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     | `app/Modules/Automation/Jobs/RunScheduledAction.php:171`        | security-analyst                                         | -              | open                                  |
| 8   | Minor    | Test gaps: no automated test of the release delays (the suite runs `sync`, where `release()` is a no-op, so the 60/300 s path is only proven by this review's probe); no test of a condition that throws during planning or at run time. Fix: test `RunScheduledAction` with `withFakeQueueInteractions()` and `assertReleased(delay: 60)`; add the throwing-condition cases.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           | `tests/Feature/Modules/Automation/RuleRunsTest.php:226-276`     | tester                                                   | PM to schedule | open                                  |

## Acceptance criteria coverage (QA)

| Criterion                                                                                               | Code                                                                                              | Test                                                                                                                                                            | Status                 |
| ------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------- |
| Modules, packs and extensions register triggers, conditions and actions; rules stored with stable slugs | `Contracts/AutomationRegistry.php`, `Actions/SaveAutomationRule.php`, `Models/AutomationRule.php` | `AutomationRegistryTest` (incl. `ext-acme` key, key and module checks), `SaveAutomationRuleTest` (upsert by key, validation matrix, declared params only)       | Met (finding 5)        |
| A registered event runs matching enabled rules; each run logged with its outcome                        | `Listeners/QueueTriggerEvaluation.php`, `Jobs/EvaluateTrigger.php`, `Jobs/RunScheduledAction.php` | `RuleRunsTest` (success, off/archived, every step, queue names, retried evaluation, double dispatch, conditions, guard, subject gone, failure and last failure) | Met (findings 1, 3, 4) |
| Rules, triggers and actions of disabled modules are skipped                                             | `AutomationRegistry::unavailableModuleReason()`, `EvaluateTrigger::handle()`                      | `RuleRunsTest` "nothing runs while the trigger module is disabled", dataset for action, condition and rule (extension) module, unregistered action              | Met                    |
| Rule changes are audited                                                                                | `RecordsAudit` on `AutomationRule`                                                                | `SaveAutomationRuleTest` (created with actor, updated with diff, unchanged writes nothing, invalid writes nothing)                                              | Met                    |

Points the brief asked about, verified:

- **Idempotent planning:** key `<rule>:<step>:<alias>:<id>:<occurrence>`,
  hashed past 191 characters; a new UUID per event firing, so a retried
  `EvaluateTrigger` plans nothing new and a new firing runs again (tests).
- **Claims:** `pending -> queued` in planning and `queued -> running` in the
  run are conditional updates; a doubled dispatch runs once (test).
- **Retries:** `attempts` counted in the row at each claim and aligned with
  the job's `$tries = 3`; the run log gets one row per attempt; after the
  third the step is `failed` and `AutomationRuleFailed` is dispatched (test
  and real-queue probe).
- **Failure isolation:** the action runs in a transaction with its run row,
  so its writes roll back (test). Catching in `RunScheduledAction` does not
  hide errors: each is `report()`ed, logged as a `failed` run and retried.
  Catching in `EvaluateTrigger` does hide transient errors (finding 1).
- **Disabled or unregistered modules:** the rule's own module comes from its
  key prefix, so an extension's rules stop with the extension (test);
  unregistered entries are skipped and logged.
- **Params:** only declared top-level parameters are stored (test,
  finding 6); timed steps (`offset`) are refused with a message (test).
- **Cache:** `automation:rules:{version}:{trigger}`, version read once per
  call and bumped after commit by the model's `saved`/`deleted` hooks; raw
  attributes cached, so no objects are unserialised; a saved change applies
  to the next trigger (test).
- **`phpstan.neon`:** removing the `RecordsAudit` ignore is right; the trait
  is now used, and PHPStan would report the ignore as unmatched. 0 errors.
- **Core module:** yes. DES-0001 lists Automation as core; other modules
  depend on its registry, and each rule already stops with its own module.

## Verdict

**GO WITH FOLLOW-UPS.** All four criteria are met and the full gate passes.
Finding 1 must be fixed and finding 2 decided before the first module
registers a trigger and the first rule ships (M1). Findings 3 and 4 belong
in TASK-0038's acceptance criteria. The rest are minor and listed for
`project-manager` to schedule.

## Resolution log

- 2026-12-15 - Review opened.
- 2026-12-21 - Finding 2 (alert), 4 and the code part of 3 closed by TASK-0038; see
  REV-0018.
- 2026-12-25 - main session: finding 7 closed by TASK-0112: the log page never shows the stored
  message. The column itself still holds it, for developers. Not yet looked at by
  `security-analyst`; listed for TASK-0116.
