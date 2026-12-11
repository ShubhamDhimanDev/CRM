---
id: TASK-0039
title: Set up named queues and the scheduler for dev and servers
type: task
status: done
owner: devops-engineer
priority: medium
plan: PLAN-0001
plan_rows: [33]
depends_on: [TASK-0010]
created: 2026-12-10
updated: 2026-12-11
related: [REQ-0001, ADR-0004, ADR-0007]
tags: [m0, devops, queues, scheduler]
---

# TASK-0039: Set up named queues and the scheduler for dev and servers

## Description

Make named queues and the scheduler work in development and on servers (ADR-0004 section 6, ADR-0007 section 3).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #33. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: -.

## Acceptance criteria

- [x] `composer run dev` runs workers for all named queues (`default`, `webhooks`, `notifications`, `integrations`, `automation`, `imports`, `reports`) and the scheduler (change approved as part of this task's review).
- [x] A GUIDE in `docs/guides/` gives supervisor or systemd programs per queue and the cron entry, restarted on deploy.
- [x] Failed jobs raise an alert to Owner/Admin (or the chosen channel) and are visible with `php artisan queue:failed`.
- [x] The guide is listed in `docs/guides/README.md`.

## Implementation notes

- Files/areas: `composer.json` (dev script), `docs/guides/`, `.env.example` comments if needed.
- Depends on: [TASK-0010](TASK-0010-design-automation-notifications-timed-jobs.md).
- No Redis or Horizon at S1.

## Checklist

- [x] Configuration or GUIDE written
- [ ] Verified on the staging server (where it applies)
- [x] `npm run check` clean for `docs/` changes
- [x] Reviewed (link REV): [REV-0003](../reviews/REV-0003-task-0039-queues-scheduler-operations.md)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-11 - main session - unblocked: all dependencies `done` (DES-0007 and DES-0008 approved); moved to `todo`.
- 2026-12-11 - devops-engineer - started; status `in-progress`.
- 2026-12-11 - devops-engineer - implemented. `php artisan dev` (what `composer run dev` calls) now runs one `queue:listen` for all seven named queues in priority order plus `schedule:work`, registered with Laravel's `DevCommands` API in `PlatformServiceProvider`; `composer.json` unchanged. Added `QueueName` enum, the failed-job alert listener (error log, plus a throttled email to `QUEUE_FAILED_ALERT_MAIL_TO` when set), daily `queue:prune-failed --hours=720`, the GUIDE and its index row. Results: `vendor/bin/pint --dirty --format agent` passed; `composer types:check` 0 errors; `php artisan test --compact` 137 passed (359 assertions), including the 8 new tests; `composer ci:check` (PowerShell) passed: vp check, tsc, Pint, Larastan, 137 tests; `npm run check:fix` then `npm run check` passed (167 files). `php artisan dev:list` shows queue, scheduler, server and vite; `composer run dev` started briefly in PowerShell: queue worker reported "Processing jobs from the [webhooks,notifications,default,automation,integrations,imports,reports] queues", scheduler "Running scheduled tasks", server on 127.0.0.1:8000, Vite on 5174 (5173 was taken by another project); stopped by PID tree and removed the leftover `public/hot`. `php artisan queue:failed` on the local database: "No failed jobs found" (driver `database-uuids`, table `failed_jobs`). Not verified on a staging server (no access). Status `in-review`.
- 2026-12-11 - qa-lead - reviewed in [REV-0003](../reviews/REV-0003-task-0039-queues-scheduler-operations.md): verdict **GO WITH FOLLOW-UPS**. All four criteria are met. `dev:list` shows the seven-queue worker and the scheduler, the listener is discovered, `schedule:list` shows the daily prune, and the guide matches the Laravel 13 docs and DES-0004/0008. Gate green (137 tests, Larastan 0 errors, `composer ci:check` passed). Follow-ups (all Minor): the throttle slot stays taken when the email fails, the exception message in the email needs a `security-analyst` decision, `toMail()` is untested, test helpers are global, there are `retry_after` gaps in the guide, the in-app Owner/Admin alert has no task, and staging verification is still open (TASK-0040). Status left `in-review`: the main session records the move to `done`.
- 2026-12-11 - main session - fixed REV-0003 findings 1, 2 and 5: the throttle slot is released when the alert email fails (test covers the retry); the email no longer carries the exception message, only its class and the failed job ID (the message stays in the log); the guide says to raise `DB_QUEUE_RETRY_AFTER` before adding an imports/reports worker and that a job's own `$timeout` must stay below `retry_after`. Moved to `done` on QA verdict GO WITH FOLLOW-UPS. Server verification stays with TASK-0040.

## Outcome

- **Dev processes:** `app/Modules/Platform/Providers/PlatformServiceProvider.php` registers `queue` (`queue:listen --queue=webhooks,notifications,default,automation,integrations,imports,reports --tries=1 --timeout=0`, replacing the framework default) and `scheduler` (`schedule:work`) through `Illuminate\Foundation\DevCommands`. `composer.json` needed no change: its `dev` script already runs `php artisan dev`, which uses `concurrently` via `npx` on Windows.
- **Queue names:** `app/Modules/Platform/Enums/QueueName.php` (cases in worker priority order, `priorityList()`), for jobs to set their queue explicitly (DES-0008).
- **Scheduler:** Platform schedules `queue:prune-failed --hours=720` daily, `onOneServer()` (DES-0008 scheduler table).
- **Failed-job alert (temporary channel):** `app/Modules/Platform/Listeners/AlertOperatorsOfFailedJob.php` (discovered listener on `JobFailed`, runs synchronously in the worker) logs every failed job at error level and, when `QUEUE_FAILED_ALERT_MAIL_TO` is set (comma-separated), sends `app/Modules/Platform/Notifications/FailedJobAlert.php` on demand with `notifyNow`, at most once per job class per 15 minutes (`queue.failed_alert.throttle_minutes`); a mail failure is logged, never thrown. **Follow-up:** once roles (TASK-0017) and the Notifications module exist, register a `platform.job_failed` notification type and send it with `NotifyUsers` to Owner/Admin (holders of an ops permission) in-app and by mail; keep the error log and the address list as an operator fallback.
- **Config:** `config/queue.php` `failed_alert` (`mail_to`, `throttle_minutes`); `.env.example` adds `QUEUE_FAILED_ALERT_MAIL_TO=` (empty) and comments on the named queues and `DB_QUEUE_RETRY_AFTER`.
- **Guide:** [queue-workers-and-scheduler.md](../guides/queue-workers-and-scheduler.md) (S1 single worker, S2+ per-queue supervisor and systemd programs, cron entry, `queue:restart` on deploy, failed jobs), listed in `docs/guides/README.md`.
- **Tests:** `tests/Feature/Modules/Platform/AlertOperatorsOfFailedJobTest.php` (worker run stores the job in `failed_jobs`, shown by `queue:failed`, and emails; error log context; no address, no email; throttle per job class; mail failure logged), `tests/Feature/Modules/Platform/QueueWorkersAndSchedulerTest.php` (dev queue and scheduler processes, prune schedule).
- **Routes:** none.
