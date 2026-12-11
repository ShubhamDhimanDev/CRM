---
id: REV-0003
title: QA review - TASK-0039 Named queues and the scheduler for dev and servers
type: review
kind: qa
status: open
verdict: GO WITH FOLLOW-UPS
owner: qa-lead
created: 2026-12-11
updated: 2026-12-11
related:
    [TASK-0039, PLAN-0001, ADR-0004, ADR-0007, DES-0004, DES-0008, DES-0002]
tags: [m0, devops, queues, scheduler, alerts]
---

# REV-0003: QA review - TASK-0039 Named queues and the scheduler for dev and servers

## Scope

[TASK-0039](../tasks/TASK-0039-queues-scheduler-operations.md), checked
against [ADR-0004](../decisions/ADR-0004-single-brand-install-deployment.md)
section 6, [ADR-0007](../decisions/ADR-0007-mysql-production-vps-hosting.md)
section 3,
[DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md)
("Queues and scheduler", N12) and
[DES-0004](../designs/DES-0004-integration-adapters-webhooks.md) (retries and
timeouts). The change was uncommitted on `dev` at review time.

- `app/Modules/Platform/Providers/PlatformServiceProvider.php`,
  `app/Modules/Platform/Enums/QueueName.php`,
  `app/Modules/Platform/Listeners/AlertOperatorsOfFailedJob.php`,
  `app/Modules/Platform/Notifications/FailedJobAlert.php`
- `config/queue.php`, `.env.example` (`composer.json` unchanged)
- [queue-workers-and-scheduler.md](../guides/queue-workers-and-scheduler.md)
  and its row in `docs/guides/README.md`
- `tests/Feature/Modules/Platform/AlertOperatorsOfFailedJobTest.php`,
  `tests/Feature/Modules/Platform/QueueWorkersAndSchedulerTest.php`

No UI or routes. `composer run dev` was not started in this review;
`php artisan dev:list` and the framework source were enough to confirm what
it runs (see below).

## Checks run

| Check                         | Command                                                                                                              | Result                                                                                                                                                                                    |
| ----------------------------- | -------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Tests (full suite)            | `php artisan test --compact`                                                                                         | Passed: 137 tests, 359 assertions                                                                                                                                                         |
| Affected and regression paths | `php artisan test --compact tests/Unit/Architecture tests/Feature/Modules tests/Feature/Auth tests/Feature/Settings` | Passed: 132 tests, 352 assertions (architecture tests green)                                                                                                                              |
| Static analysis               | `composer types:check`                                                                                               | Passed: 0 errors (Larastan level 7)                                                                                                                                                       |
| PHP formatting                | `composer lint:check`                                                                                                | Passed                                                                                                                                                                                    |
| CI mirror                     | `composer ci:check` (PowerShell)                                                                                     | Passed: `vp check` (167 files formatted, no lint warnings in 64 files), `tsc --noEmit`, Pint, Larastan 0 errors, Pest 137 passed                                                          |
| Dev processes                 | `php artisan dev:list`                                                                                               | `queue`: `queue:listen --queue=webhooks,notifications,default,automation,integrations,imports,reports --tries=1 --timeout=0`; `scheduler`: `schedule:work`; `server`; `vite` (4 commands) |
| Override is reliable          | Read `Illuminate\Foundation\DevCommands::register()`/`resolvePriority()`                                             | App code registers with userland priority, which always replaces the framework default `queue` entry regardless of provider order. `composer run dev` already calls `php artisan dev`     |
| Listener discovery            | `php artisan event:list --event=JobFailed`                                                                           | `App\Modules\Platform\Listeners\AlertOperatorsOfFailedJob@handle`                                                                                                                         |
| Scheduler entry               | `php artisan schedule:list`                                                                                          | `0 0 * * * php artisan queue:prune-failed --hours=720` (matches the DES-0008 scheduler table)                                                                                             |
| Guide commands                | `php artisan queue:retry --help`; Laravel 13 queue docs (`search-docs`)                                              | `queue:retry --queue=` exists; supervisor directives, `stopwaitsecs` above the longest job, `--timeout` below `retry_after` and `--max-time` all match the docs                           |

## Review notes

- **Dev command (criterion 1):** one `queue:listen` serves all seven queues
  in `QueueName` order. This matches DES-0008 N12 (one worker at S1), and
  `composer.json` needed no change, so no approval was required.
- **Queue order:** `QueueName` cases follow the DES-0008 table order, so
  `priorityList()` and the guide's S1 command agree.
- **Failed-job alert (criterion 3):** the listener runs synchronously in the
  worker. It logs every failure at error level. When
  `QUEUE_FAILED_ALERT_MAIL_TO` is set, it sends one email per job class per
  15 minutes with `notifyNow`, so a broken queue cannot block the alert. Any
  error while sending is caught and logged, so the listener never breaks the
  worker. The text is brand-agnostic: the subject uses `config('app.name')`,
  which is the DES-0002 S6 hook for brand overrides, and nothing is
  hard-coded. Failed jobs land in `failed_jobs` and show in
  `queue:failed`; the first test proves this with a real `queue:work --once`.
  Owner/Admin in-app delivery is deferred until roles and Notifications
  exist. The criterion allows "the chosen channel", so the deferral is
  acceptable, but it needs a task (finding 6).
- **Guide (criterion 2):** S1 single-worker and S2 per-queue programs for
  supervisor and systemd, the cron entry, `queue:restart` on deploy, the
  failed-job commands, and the `retry_after` and stop-wait rules are all
  correct. The S2 `--tries` values follow DES-0004 (5) and DES-0008 (3). The
  guide also says that a job class's own `$tries` wins. Two gaps are listed
  in finding 5.

## Findings

| #   | Severity | Finding                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               | Location                                                                             | Owner                                  | Fix task               | Status |
| --- | -------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------ | -------------------------------------- | ---------------------- | ------ |
| 1   | Minor    | The throttle slot is taken before the email is sent. If sending fails (mail provider outage), no alert for that job class is emailed for the next 15 minutes; only the error log remains. Release the slot (`Cache::forget(...)`) in the `catch`.                                                                                                                                                                                                                                                                                                     | `app/Modules/Platform/Listeners/AlertOperatorsOfFailedJob.php:45-59`                 | devops-engineer                        | - (PM to assign)       | open   |
| 2   | Minor    | The alert email carries the exception message (up to 500 characters) to addresses that may be outside the business. Messages can contain customer data or secrets: a `QueryException` message includes the SQL with its bound values (names, emails, phones), and HTTP client errors include the request URL. Ask `security-analyst` (TASK-0044) to decide; a safe default is exception class plus failed-job UUID in the email, with the full message kept in the server log.                                                                        | `app/Modules/Platform/Notifications/FailedJobAlert.php:49`                           | security-analyst, then devops-engineer | TASK-0044 (to confirm) | open   |
| 3   | Minor    | `FailedJobAlert::toMail()` has no test: the subject built from `app.name` (the brand-agnostic contract), the `queue:retry <uuid>` line, and the branch without a UUID. A wrong placeholder or a hard-coded name would pass the suite.                                                                                                                                                                                                                                                                                                                 | `app/Modules/Platform/Notifications/FailedJobAlert.php:39-59`                        | tester                                 | - (PM to assign)       | open   |
| 4   | Minor    | Test helpers and a fixture class are declared globally in test files (`AlwaysFailingImportJob`, `failedJobEvent()`, `devProcesses()`). This is the same pattern as REV-0001 finding 6: a later file that reuses a name fails with "cannot redeclare". Fix with REV-0001 finding 6.                                                                                                                                                                                                                                                                    | `AlertOperatorsOfFailedJobTest.php:13`, `:26`; `QueueWorkersAndSchedulerTest.php:12` | backend-developer                      | - (with REV-0001 #6)   | open   |
| 5   | Minor    | Guide `retry_after` gaps. (a) The S1 advice to add an `imports,reports` worker "with settings from the S2 table" means `--timeout=300`. It does not say to raise `DB_QUEUE_RETRY_AFTER` to at least 330 first, so a long import would run twice. (b) The gotcha covers only the worker `--timeout`. A job's own `$timeout` must also stay below `retry_after`. Also mention that all queues on one connection share `retry_after`, so raising it slows crash recovery for `webhooks` as well; a second connection for long queues is the alternative. | `docs/guides/queue-workers-and-scheduler.md:120-123`, `:277-281`                     | devops-engineer                        | - (PM to assign)       | open   |
| 6   | Minor    | The follow-up "send a `platform.job_failed` notification to Owner/Admin in-app and by mail" is written only in the task's Outcome. No task or criterion carries it. Add it to TASK-0033 (notifications backend) or create a backlog task.                                                                                                                                                                                                                                                                                                             | TASK-0039 Outcome                                                                    | project-manager                        | -                      | open   |
| 7   | Minor    | Not verified on a server (task checklist item open): supervisor/systemd units, cron and `queue:restart` have not run anywhere. Verify them in TASK-0040 (staging).                                                                                                                                                                                                                                                                                                                                                                                    | TASK-0039 checklist                                                                  | devops-engineer                        | TASK-0040              | open   |
| 8   | Minor    | Advisory: `notifyNow` sends over SMTP inside the worker. A slow mail server holds the worker for up to the mailer timeout, at most once per job class per window. Acceptable at S1; revisit if alerts move to the Notifications module.                                                                                                                                                                                                                                                                                                               | `AlertOperatorsOfFailedJob.php:49`                                                   | devops-engineer                        | -                      | open   |

No Blocker or Major findings.

## Test quality

The worker test is the valuable one. It dispatches a real failing job onto
`imports`, runs `queue:work --once` and asserts `queue:failed` output and
the on-demand notification (recipients, job, queue, message). The log,
no-address, throttle (with `travel()`, deterministic) and mail-failure tests
each catch a distinct defect. The dev-command and schedule tests compare
against known literal values; they restate the registration, but they are
the acceptance contract and would catch a dropped queue or a wrong
frequency. Gaps: findings 3 and 4.

## Acceptance criteria coverage (QA)

| Criterion                                                                                                         | Code                                                                             | Test                                                                                      | Status                                         |
| ----------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------- | ---------------------------------------------- |
| `composer run dev` runs workers for all named queues and the scheduler                                            | `PlatformServiceProvider::registerDevProcesses()`, `QueueName::priorityList()`   | `QueueWorkersAndSchedulerTest` (queue and scheduler processes); `dev:list` in this review | Met                                            |
| A GUIDE gives supervisor or systemd programs per queue and the cron entry, restarted on deploy                    | `docs/guides/queue-workers-and-scheduler.md` sections 2-5                        | Reviewed against the Laravel 13 docs and DES-0004/0008                                    | Met (finding 5)                                |
| Failed jobs raise an alert to Owner/Admin (or the chosen channel) and are visible with `php artisan queue:failed` | `AlertOperatorsOfFailedJob`, `FailedJobAlert`, `config/queue.php` `failed_alert` | `AlertOperatorsOfFailedJobTest` (5 tests, including a real worker run and `queue:failed`) | Met with the chosen channel (findings 1, 2, 6) |
| The guide is listed in `docs/guides/README.md`                                                                    | Index row                                                                        | -                                                                                         | Met                                            |
| Scheduler entry `queue:prune-failed --hours=720` daily (DES-0008 table)                                           | `PlatformServiceProvider::boot()`                                                | `QueueWorkersAndSchedulerTest` (expression and `onOneServer`)                             | Met                                            |

## Verdict

**GO WITH FOLLOW-UPS.** All four criteria are met, the dev-command approach
is sound and needs no `composer.json` change, the alert is isolated from
failures and brand-agnostic, the guide is correct for S1 and S2, and the gate
is green. Findings 1, 3 and 5 are small fixes for the owners named; finding 2
needs a `security-analyst` decision before the first production install;
findings 6 and 7 need `project-manager` to place them in tasks.

## Resolution log

- 2026-12-11 - Review written; findings 1-8 open.
