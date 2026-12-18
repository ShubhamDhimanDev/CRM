---
id: TASK-0037
title: Build the automation rule registry and run log
type: task
status: done
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [32]
depends_on: [TASK-0010, TASK-0018]
created: 2026-12-10
updated: 2026-12-17
related: [REQ-0001, ADR-0003, ADR-0006]
tags: [m0, automation]
---

# TASK-0037: Build the automation rule registry and run log

## Description

First half of plan row #32 (split because the row is size L). Implement the automation registry (triggers, conditions, actions), rule storage and the run log from the TASK-0010 DES.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #32. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #26, #29, #30, #31, #49.

## Acceptance criteria

- [x] Modules, packs and extensions register triggers, conditions and actions; rules are stored as data with stable slugs.
- [x] When a registered event fires, matching enabled rules run their actions; each run is logged with outcome (tests with a test trigger and action).
- [x] Rules, triggers and actions of disabled modules are skipped (test).
- [x] Rule changes are audited.

## Implementation notes

- Files/areas: `app/Modules/Automation/`, `tests/Feature/Modules/Automation/`.
- Depends on: [TASK-0010](TASK-0010-design-automation-notifications-timed-jobs.md), [TASK-0018](TASK-0018-module-registry-navigation.md).
- Plan row #32 is split into this task and TASK-0038.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend) (no frontend in this task)
- [x] Reviewed (link REV): [REV-0011](../reviews/REV-0011-task-0037-automation-rule-registry.md)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-14 - main session - unblocked: all dependencies `done` (TASK-0018 done); moved to `todo`.
- 2026-12-15 - backend-developer - started; set `in-progress`.
- 2026-12-15 - backend-developer - built the Automation module (`app/Modules/Automation`) per [DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md): registry, rules as data, the generic trigger listener, `EvaluateTrigger` and `RunScheduledAction` on the `automation` queue, `scheduled_actions` with idempotency keys, the run log, disabled-module skipping and audited rule changes. Made four Platform tests list only Platform and the fixture modules or `testing.*` permissions, because new core modules (Automation, Notifications) broke their exact-list assertions. Removed the `trait.unused` ignore for `RecordsAudit` from `phpstan.neon`, since `AutomationRule` uses the trait now.
- 2026-12-15 - backend-developer - gate: `php artisan test --compact tests/Feature/Modules/Automation` 44 passed (160 assertions); `tests/Unit/Architecture` 36 passed; the four changed Platform test files 42 passed; `vendor/bin/pint --format agent` passed. `composer types:check`: 0 errors in Automation; 4 errors in other open tasks' files (`StoreBrandImage`, `StoreBrandImageRequest`, unused trait `HasCustomFields`). Full `php artisan test --compact`: 910 tests, 888 passed and 22 failed before my Platform test fixes; the 9 failures caused by the new modules are fixed. The other 13 are in other open tasks: `SettingsSectionControllerTest` (Vite manifest has no `platform/admin/settings/brand.tsx`) and `SaveCustomFieldValuesTest` (extra validation messages). Set `in-review`.
- 2026-12-15 - backend-developer - re-ran `composer ci:check` (PowerShell): vp check and tsc passed, Pint passed, PHPStan 0 errors, `php artisan test` 970 passed (2,995 assertions). The other tasks' errors listed above were fixed in the meantime.
- 2026-12-15 - qa-lead - reviewed in [REV-0011](../reviews/REV-0011-task-0037-automation-rule-registry.md): verdict GO WITH FOLLOW-UPS. Gate: `php artisan test --compact` 972 passed, `composer types:check` 0 errors, `composer lint:check` passed, `composer ci:check` (PowerShell) passed; retries proven on a real `database` queue worker (60 s, 300 s, then `failed`). 2 Major findings (`EvaluateTrigger` swallows transient planning errors with no retry; the `automation.rule_failed` notification needs a DES-0001 decision) and 6 Minor, listed for `project-manager`. Status left `in-review` as instructed; the main session or `project-manager` moves it.
- 2026-12-17 - backend-developer - fixed [REV-0011](../reviews/REV-0011-task-0037-automation-rule-registry.md) findings 1, 5 and part of 8.
    - Finding 1: `EvaluateTrigger` now plans every other rule, then rethrows the first planning exception, so the queue retries the job; later ones are reported.
    - Finding 5: `SaveAutomationRule` refuses a rule key whose module part is not a registered module (`ModuleRegistry::has()`).
    - Finding 8: new tests for the retry delays (`withFakeQueueInteractions()`, released after 60 s, then 300 s, not after the last attempt) and for a condition that throws.
    - New tests for findings 1 and 5: a planning error (an SQLite trigger aborting the insert) fails the evaluation after planning the healthy rule; a retry plans the missing step and nothing twice; an uninstalled module key is refused. Both fix tests fail when their fix is reverted.
    - Findings 2, 3, 4, 6 and 7 stay as follow-ups.
    - Gate: `tests/Feature/Modules/Automation` 51 passed (181 assertions); Pint on my files passed; `composer types:check` 0 errors; full `php artisan test --compact` 1,002 passed. `composer ci:check` stopped at `vp check`: 2 lint warnings in another task's in-flight frontend (an unhandled `withConfirmedPassword` promise), not in this task's files. Status stays `in-review`.
- 2026-12-17 - main session - moved to `done` on QA verdict GO WITH FOLLOW-UPS (REV-0011) after the review's major findings were fixed; main session reran the gate: 1003 tests pass, `composer ci:check` passes. Remaining findings are follow-ups listed in REV-0011.

## Outcome

Built the Automation module (core, depends on Platform hard) from [DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md) "Automation registry". No routes and no frontend.

**Files**

- `app/Modules/Automation/AutomationModule.php`; `Providers/AutomationServiceProvider.php` (registered in `bootstrap/providers.php`): migrations, morph aliases `automation.rule`, `automation.scheduled_action`, `automation.run`, permissions `automation.rule.update` (admin) and `automation.run.view` (admin, manager), and resolves the registry after boot so every trigger event is listened to.
- `Contracts/AutomationRegistry.php` (`addTrigger`, `addCondition`, `addAction`, lookups, `triggersFor`, `unavailableModuleReason`); `Contracts/Trigger.php`, `Condition.php`, `Action.php`. Keys are `<module-key>.<snake_case>` and must start with the entry's `module()`; extensions use `ext-<slug>`.
- `Actions/SaveAutomationRule.php` + `Data/RuleData.php`: create or update by stable key, validated against the registry (including each entry's `paramRules()`; only declared parameters are stored); switching a rule off cancels its pending steps.
- `Models/AutomationRule.php` (uses `RecordsAudit`, so changes are audited as `automation.rule.created` and `automation.rule.updated`), `ScheduledAction.php`, `AutomationRun.php`; factories with states for each.
- `Listeners/QueueTriggerEvaluation.php` (not discovered; registered per trigger event), `Jobs/EvaluateTrigger.php`, `Jobs/RunScheduledAction.php`, `Queries/ActiveRules.php` (versioned cache `automation:rules:{version}`), `Data/ActionContext.php`, `Enums/RunOutcome.php`, `Enums/ScheduledActionStatus.php`, `Events/AutomationRuleFailed.php`.
- Migrations (`Database/Migrations/2026_12_15_11150{1,2,3}_*`): `automation_rules`, `scheduled_actions`, `automation_runs` as in DES-0008.

**Tests:** `tests/Feature/Modules/Automation/` (`AutomationRegistryTest`, `RuleRunsTest`, `SaveAutomationRuleTest`, fixtures in `Fixtures/`).

**Left for TASK-0038:** step offsets (an `offset` is refused by validation for now), `Clock`, recurring triggers and `automation_schedules`, `automation:sweep` (due steps, resetting stuck `queued`/`running` rows), `CancelScheduledActions`/`ReplanScheduledActions`, pruning after 90 days.

**Open:** DES-0008 sends the `automation.rule_failed` notification from Automation, but DES-0001 gives Automation no edge to Notifications. This task only dispatches `AutomationRuleFailed`; who sends the notification needs a decision.
