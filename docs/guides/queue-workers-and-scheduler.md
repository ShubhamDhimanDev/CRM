---
id: GUIDE-queue-workers-and-scheduler
title: How to run queue workers and the scheduler (local and servers)
type: guide
status: current
owner: devops-engineer
created: 2026-12-11
updated: 2026-12-11
related: [TASK-0039, ADR-0004, ADR-0007, DES-0004, DES-0008, DES-0010]
tags: [devops, queues, scheduler, supervisor, systemd, cron]
---

# How to run queue workers and the scheduler (local and servers)

## When to use this

- Setting up a new install's server (ADR-0007 section 3), or moving an install
  from scale level S1 to S2 (ADR-0004 section 6).
- Deploying a release: workers must be restarted after every deploy.
- Checking or retrying failed jobs, or setting up the failed-job alert.
- Running the app locally with workers and the scheduler.

## Named queues

Every install uses the same seven queues from day one, even on the database
driver (ADR-0004 section 6, DES-0008 "Queues and scheduler"). The list, in
worker priority order, lives in `app/Modules/Platform/Enums/QueueName.php`.
Every job sets its queue explicitly.

| Priority | Queue           | Work                                                   |
| -------- | --------------- | ------------------------------------------------------ |
| 1        | `webhooks`      | Inbound provider calls (DES-0004)                      |
| 2        | `notifications` | Staff notifications, agenda emails, customer emails    |
| 3        | `default`       | Lead submissions, quick listeners, user-triggered PDFs |
| 4        | `automation`    | Rule evaluation and timed steps (DES-0008)             |
| 5        | `integrations`  | Outbound provider calls (DES-0004)                     |
| 6        | `imports`       | CSV imports, large upgrade back-fills                  |
| 7        | `reports`       | Queued exports, heavy report queries                   |

A worker started with `--queue=a,b,c` always takes the next job from the first
non-empty queue in that list.

## Steps

### 1. Local development

1. Run `composer run dev` (it calls `php artisan dev`). It starts:
    - `server`: `php artisan serve`
    - `queue`: `php artisan queue:listen --queue=webhooks,notifications,default,automation,integrations,imports,reports --tries=1 --timeout=0`
    - `scheduler`: `php artisan schedule:work`
    - `vite`: `npm run dev`
2. See the list without starting anything: `php artisan dev:list`.
3. The extra processes are registered in
   `app/Modules/Platform/Providers/PlatformServiceProvider.php` with Laravel's
   `DevCommands` API; `composer.json` is unchanged. On Windows the command runs
   the processes through `concurrently` (via `npx`); on Linux and macOS through
   `@laravel/multiplex`.
4. `queue:listen` reloads the code for every job, so code changes apply
   without restarting. `--tries=1` sends a failing job straight to the failed
   jobs list unless the job class sets its own `$tries`.

### 2. Server at S1: one worker for all queues

DES-0008 N12: one worker serves every queue in priority order. The examples
use the install name `crm`, the path `/var/www/crm`, PHP at `/usr/bin/php`
and the deploy user `deploy`; replace them for each install (one set per
install when several installs share a server).

Supervisor, `/etc/supervisor/conf.d/crm-queue.conf`:

```ini
[program:crm-queue]
process_name=%(program_name)s_%(process_num)02d
command=/usr/bin/php /var/www/crm/artisan queue:work database --queue=webhooks,notifications,default,automation,integrations,imports,reports --sleep=1 --tries=3 --timeout=60 --max-time=3600
directory=/var/www/crm
user=deploy
numprocs=1
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=70
redirect_stderr=true
stdout_logfile=/var/www/crm/storage/logs/queue-worker.log
stdout_logfile_maxbytes=10MB
stdout_logfile_backups=5
```

Load it: `sudo supervisorctl reread && sudo supervisorctl update`, then
`sudo supervisorctl status`.

Or systemd, `/etc/systemd/system/crm-queue.service`:

```ini
[Unit]
Description=CRM queue worker (all named queues)
After=network.target mysql.service

[Service]
User=deploy
Group=deploy
WorkingDirectory=/var/www/crm
ExecStart=/usr/bin/php /var/www/crm/artisan queue:work database --queue=webhooks,notifications,default,automation,integrations,imports,reports --sleep=1 --tries=3 --timeout=60 --max-time=3600
Restart=always
RestartSec=3
KillSignal=SIGTERM
TimeoutStopSec=70

[Install]
WantedBy=multi-user.target
```

Load it: `sudo systemctl daemon-reload && sudo systemctl enable --now crm-queue`,
then `systemctl status crm-queue`.

`--sleep=1` keeps the new-lead alert inside its 10-second budget (DES-0008).
`--max-time=3600` makes the worker exit every hour so memory is released; the
process manager starts it again.

ADR-0004 allows 1-2 workers at S1. If imports or exports keep the single
worker busy long enough to delay alerts, add a second program for
`--queue=imports,reports` (settings from the S2 table) and remove those two
queues from the first worker. First raise `DB_QUEUE_RETRY_AFTER` to at least
330, because that worker uses `--timeout=300` (see Gotchas).

### 3. Server at S2 and above: one program per queue

From S2 each queue gets its own worker(s) (ADR-0004 section 6). At S2 the
connection becomes `redis` (`QUEUE_CONNECTION=redis`); replace `database` in
the commands below with the connection in use.

| Queue           | Processes | `--tries` | `--timeout` | `--sleep` | Stop wait (s) | Source                                 |
| --------------- | --------- | --------- | ----------- | --------- | ------------- | -------------------------------------- |
| `webhooks`      | 2         | 5         | 60          | 1         | 70            | DES-0004: 5 tries with backoff         |
| `notifications` | 2         | 3         | 60          | 1         | 70            | DES-0008: 10 s alert budget            |
| `default`       | 2         | 3         | 120         | 1         | 130           | PDF rendering for user-triggered sends |
| `automation`    | 1         | 3         | 120         | 1         | 130           | DES-0008: `RunScheduledAction` 3 tries |
| `integrations`  | 2         | 5         | 120         | 3         | 130           | DES-0004: 5 tries, 10 s HTTP timeouts  |
| `imports`       | 1         | 3         | 300         | 3         | 310           | Chunked imports (DES-0006, DES-0007)   |
| `reports`       | 1         | 3         | 300         | 3         | 310           | Queued exports                         |

`--tries` is only the fallback: a job class that declares `$tries`, `#[Tries]`
or `retryUntil()` wins. Start with these process counts and adjust to the
install's load.

Supervisor, one block per queue in `/etc/supervisor/conf.d/crm-queues.conf`
(the `webhooks` and `imports` blocks shown; the others follow the table):

```ini
[program:crm-queue-webhooks]
process_name=%(program_name)s_%(process_num)02d
command=/usr/bin/php /var/www/crm/artisan queue:work database --queue=webhooks --sleep=1 --tries=5 --timeout=60 --max-time=3600
directory=/var/www/crm
user=deploy
numprocs=2
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=70
redirect_stderr=true
stdout_logfile=/var/www/crm/storage/logs/queue-webhooks.log

[program:crm-queue-imports]
process_name=%(program_name)s_%(process_num)02d
command=/usr/bin/php /var/www/crm/artisan queue:work database --queue=imports --sleep=3 --tries=3 --timeout=300 --max-time=3600
directory=/var/www/crm
user=deploy
numprocs=1
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=310
redirect_stderr=true
stdout_logfile=/var/www/crm/storage/logs/queue-imports.log

[group:crm-queues]
programs=crm-queue-webhooks,crm-queue-notifications,crm-queue-default,crm-queue-automation,crm-queue-integrations,crm-queue-imports,crm-queue-reports
```

Or systemd, with one template unit and one small settings file per queue.
`/etc/systemd/system/crm-queue@.service`:

```ini
[Unit]
Description=CRM queue worker for the %i queue
After=network.target mysql.service

[Service]
User=deploy
Group=deploy
WorkingDirectory=/var/www/crm
EnvironmentFile=/etc/crm/queue-%i.env
ExecStart=/usr/bin/php /var/www/crm/artisan queue:work ${QUEUE_CONNECTION_NAME} --queue=%i --sleep=${WORKER_SLEEP} --tries=${WORKER_TRIES} --timeout=${WORKER_TIMEOUT} --max-time=3600
Restart=always
RestartSec=3
KillSignal=SIGTERM
# systemd does not expand variables here: one value above the longest --timeout.
TimeoutStopSec=310

[Install]
WantedBy=multi-user.target
```

`/etc/crm/queue-webhooks.env` (one file per queue, values from the table):

```ini
QUEUE_CONNECTION_NAME=database
WORKER_SLEEP=1
WORKER_TRIES=5
WORKER_TIMEOUT=60
```

Enable each queue: `sudo systemctl enable --now crm-queue@webhooks`, and so
on for the other six. For two processes on one queue, use a second template
(for example `crm-queue2@.service`) or run that queue twice under supervisor;
systemd instance names must be unique.

### 4. Scheduler

One cron entry per install runs every scheduled task (ADR-0007 section 3).
Add it to the deploy user's crontab (`sudo crontab -u deploy -e`):

```cron
* * * * * cd /var/www/crm && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

Check what is scheduled with `php artisan schedule:list`. Modules register
their own entries in their service providers (ADR-0005). Platform registers
`queue:prune-failed --hours=720` daily, so failed jobs older than 30 days are
removed. Keep the server timezone UTC.

### 5. On every deploy

After `composer install`, `npm run build`, `php artisan migrate --force` and
`php artisan optimize` (ADR-0007 section 4):

1. `php artisan queue:restart`. Each worker finishes its current job, exits,
   and is started again by supervisor or systemd with the new code and
   config.
2. Only when a program or unit file changed:
   `sudo supervisorctl reread && sudo supervisorctl update`, or
   `sudo systemctl daemon-reload` and restart the units.
3. Check: `sudo supervisorctl status` or `systemctl status 'crm-queue*'`,
   and `php artisan schedule:list`.

While the app is down (`php artisan down`) workers do not take jobs; they
resume after `php artisan up`.

### 6. Failed jobs

A job that uses up its tries is stored in the `failed_jobs` table.

| Task                        | Command                                                                               |
| --------------------------- | ------------------------------------------------------------------------------------- |
| List failed jobs            | `php artisan queue:failed`                                                            |
| Retry one job after the fix | `php artisan queue:retry <uuid>`                                                      |
| Retry all jobs of one queue | `php artisan queue:retry --queue=imports`                                             |
| Delete one failed job       | `php artisan queue:forget <uuid>`                                                     |
| Pending jobs per queue      | `php artisan queue:monitor database:webhooks,database:notifications,database:default` |

Alerts (`app/Modules/Platform/Listeners/AlertOperatorsOfFailedJob.php`):

- Every failed job is logged at error level as `Queued job [<class>] failed.`
  with the queue, connection, failed-job ID and exception.
- When `QUEUE_FAILED_ALERT_MAIL_TO` is set in the install's `.env` (one
  address or a comma-separated list), those addresses also get an email with
  the job, the error and the retry command. At most one email per job class
  every 15 minutes (`queue.failed_alert.throttle_minutes`); later failures in
  that window are only logged. The email is sent at once from the worker,
  through the install's normal mail settings (`MAIL_*`).
- After changing `.env`, run `php artisan optimize` and
  `php artisan queue:restart` so workers read the new value.

## Gotchas

- **`--timeout` must stay below `retry_after`.** `retry_after` is per
  connection (`DB_QUEUE_RETRY_AFTER`, default 90 s; `REDIS_QUEUE_RETRY_AFTER`
  at S2). When a worker uses `--timeout=300`, set the connection's
  `retry_after` to at least 330, otherwise a long job can run twice. The cost:
  a job whose worker crashed waits that long before another worker takes it.
  All queues on one connection share that `retry_after`, and a job's own
  `$timeout` property must stay below it too.
- **Stop wait must exceed `--timeout`** (`stopwaitsecs`, `TimeoutStopSec`),
  or supervisor/systemd kills a job mid-run on restart.
- **`queue:restart` and `onOneServer()` use the cache.** With
  `CACHE_STORE=database` this works on one server; from S2 all servers must
  share the cache (Redis).
- **Run workers as the user that owns `storage/`**, or log and cache writes
  fail. Never run them as root.
- **No cron, no pruning and no timed automation.** If `schedule:list` shows
  tasks but nothing happens, check the crontab and the cron log.
- **Local SQLite** handles one worker well; do not start extra `queue:work`
  processes against `database/database.sqlite`.
- The failed-job email goes to configured addresses only. In-app alerts to
  Owner/Admin come with the Notifications module (follow-up of TASK-0039).
