---
id: TASK-0038
title: Add timed automation actions and the scheduler
type: task
status: done
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [32]
depends_on: [TASK-0037]
created: 2026-12-10
updated: 2026-12-21
related: [REQ-0001, ADR-0004, ADR-0007]
tags: [m0, automation, scheduler, timezones]
---

# TASK-0038: Add timed automation actions and the scheduler

## Description

Second half of plan row #32. Add timed actions with configurable offsets, the scheduling mechanism chosen in the DES, idempotency, and the shared timezone/business-day helper.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #32. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #26, #29, #30, #31, #49.

## Acceptance criteria

- [x] A rule can schedule an action at an offset from a trigger time (for example 24 hours before, 3 days after); offsets come from data, not code.
- [x] Due actions run once even if the scheduler runs twice or a worker retries (test); cancelled subjects cancel pending actions.
- [x] Times are stored in UTC and computed in the install timezone, including across DST changes (tests on both DST boundaries).
- [x] Work runs on the `automation` queue; the schedule is registered by the module provider.

## Implementation notes

- Files/areas: `app/Modules/Automation/`, `tests/Feature/Modules/Automation/`, `tests/Unit/Modules/Automation/`.
- Depends on: [TASK-0037](TASK-0037-automation-rule-registry.md).
- Plan row #32 is split into TASK-0037 and this task.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend) - not run: no frontend files in this task
- [x] Reviewed ([REV-0018](../reviews/REV-0018-task-0038-automation-timed-actions.md))

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-17 - main session - unblocked: all dependencies `done`; moved to `todo`.
- 2026-12-18 - backend-developer - started (status `in-progress`).
- 2026-12-18 - backend-developer - built, status `in-review`. Results:
    - `php artisan test --compact tests/Feature/Modules/Automation tests/Unit/Modules/Automation tests/Feature/Modules/Notifications`: 181 passed (565 assertions). `PermissionHoldersTest` and `tests/Unit/Architecture`: 45 passed (241 assertions). Full suite on the shared tree: 1,392 passed (4,451 assertions).
    - `composer types:check`: 0 errors (run with its own temp folder; the shared PHPStan cache was locked by a parallel run). Pint run on this task's paths only.
    - Breaking the run-once claim, the cancellation, the first-occurrence rule and the local-time arithmetic one at a time made the tests fail each time.
    - Not checked: MySQL 8 (tests run on SQLite) and a real queue worker or cron (tests use the `sync` queue and call the command).
- 2026-12-21 - backend-developer - fixed [REV-0018](../reviews/REV-0018-task-0038-automation-timed-actions.md) findings 1-6, 8 and 9; 7 and 10 stay with the architect. Each fix has a test that failed before it. Also pinned the date in the re-planning test that broke once 20 December had passed. Automation tests: 163 passed (482 assertions); Notifications 58 (196); architecture 42 (237); `composer types:check` 0 errors; Pint on this task's paths. Not checked: MySQL 8, a worker killed by its timeout.
- 2026-12-21 - main session - moved to `done` on QA verdict GO WITH FOLLOW-UPS (REV-0018) after the findings were fixed; main session reran the gate: 1508 tests pass, static analysis, style and type checks clean. Findings 7 and 10 are with software-architect.

## Outcome

Built the timing half of [DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md) and the `automation.rule_failed` alert ([REV-0011](../reviews/REV-0011-task-0037-automation-rule-registry.md) finding 2). No routes, Inertia props or frontend.

**Files** (under `app/Modules/Automation/` unless noted)

- Offsets: `Data/StepOffset.php`, `Enums/OffsetUnit.php`, `Enums/OffsetDirection.php`, `Queries/OffsetSettings.php` (offsets that refer to a setting); validated and stored by `Actions/SaveAutomationRule.php`.
- Time rules: `Contracts/Clock.php`, the shared timezone and business-day helper. Resolve it from the container.
- Planning: `Jobs/EvaluateTrigger.php`, `Data/TriggerSubject.php`; guards and conditions also receive `anchor` and `anchor_at`.
- Scheduler: `Console/Commands/SweepAutomationCommand.php` (`automation:sweep`, every minute), and `model:prune` for steps and runs daily at 03:00 UTC, both registered in the provider. The sweep also recovers stuck steps (REV-0011 findings 3 and 4).
- Public Actions: `Actions/CancelScheduledActions.php`, `Actions/ReplanScheduledActions.php`.
- Recurring triggers: `Contracts/RecurringTrigger.php`, `AutomationRegistry::addRecurringTrigger()`, `Models/AutomationSchedule.php` and factory, `Listeners/RescheduleRecurringTriggers.php`.
- Alert: `Listeners/NotifyRuleFailed.php`, `app/Modules/Platform/Queries/PermissionHolders.php`, hard dependency on Notifications in `AutomationModule.php`; `bootstrap/providers.php` now lists Notifications before Automation.
- Migrations: `Database/Migrations/2026_12_18_090000_create_automation_schedules_table.php` and `2026_12_21_090000_add_claim_tracking_to_scheduled_actions_table.php` (`claim_token`, `cancel_requested_at`, `failure_announced_at`). Not run on the shared development database.

**Tests:** `TimedStepsTest`, `StepRecoveryTest`, `RecurringTriggersTest`, `AutomationSchedulerTest`, `NotifyRuleFailedTest` and new cases in `SaveAutomationRuleTest` (feature); `ClockTest`, `StepOffsetTest` (unit); `PermissionHoldersTest` (Platform). Two Notifications test files now expect the new type.

**Differences from DES-0008**

- A "before" step is skipped when its time had passed before the trigger fired, as well as when its anchor has passed. The design's rule names only the second case, but its example (a 24-hour reminder for a booking made 3 hours ahead) needs the first.
- `CancelScheduledActions` cancels `queued` steps as well as `pending` ones, and a `running` step is not retried after its current attempt. Switching a rule off does the same.
- The sweep's overlap lock expires after 10 minutes instead of Laravel's 24 hours, so a crash cannot stop timed work for a day.
- A stuck step that has used its three attempts becomes `failed` and sends the alert instead of returning to `pending`.
- The alert names the action by its key: the `Action` contract has no label.
- A step `queued` for more than 15 minutes gets a new job only while the `automation` queue is empty, or after 6 hours. Otherwise the worker is only behind, and new jobs would pile up. Each claim has a token, so an older job does nothing.
- Offsets have a limit per unit: 100,000 minutes, 87,600 hours, 3,650 days, 520 weeks. A setting above it makes the step `skipped` with the reason in the run log, instead of moving it to another date.

**Open questions**

1. Is the reading of the "before" step rule above right?
2. After a long outage, or when an invoice is issued late, every past "after" step runs at once (for example the 3, 7 and 14 day reminders together), as DES-0008 says. Should only the latest run?
3. Steps on a declared anchor are unique per subject and anchor time (the DES-0008 key). If a subject is cancelled and its trigger fires again for the same time, the steps stay cancelled unless the module calls `ReplanScheduledActions`. Scheduling should confirm this suits re-activated bookings.
4. The preferences page shows the alert type to every user, also those who can never receive it ([REV-0010](../reviews/REV-0010-task-0033-notifications-backend.md) finding 9, still open).
