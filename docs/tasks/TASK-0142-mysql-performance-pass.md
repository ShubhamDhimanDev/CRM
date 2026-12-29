---
id: TASK-0142
title: Check the speed on MySQL with realistic amounts
type: task
status: in-review
owner: database-engineer
priority: high
plan: PLAN-0001
plan_rows: [108]
depends_on: [TASK-0137]
created: 2026-12-26
updated: 2026-12-29
related: [REQ-0001, ADR-0007]
tags: [m4, database, performance]
---

# TASK-0142: Check the speed on MySQL with realistic amounts

## Description

Plan row #108. Indexes, repeated queries and the time of the board, the lists and the dashboard with the reference amounts of ADR-0004 (S1), on MySQL 8. See [ADR-0007](../decisions/ADR-0007-mysql-production-vps-hosting.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M4, plan row #108. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md).

## Acceptance criteria

- [x] Example data of S1 size can be made with one command that never runs in production.
- [x] Board, lists, search and dashboard stay within the times of REQ-0001; slow queries have an index or a reason.

## Implementation notes

- Example data: `php artisan db:seed --class=ExampleDataSeeder` after `crm:install`, in a fresh install only.
- Needs MySQL 8; none was available on the development computer.
- Depends on: [TASK-0137](TASK-0137-sales-dashboard-backend.md).

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M4 was planned; status `backlog`.
- 2026-12-26 - main session - wrote `database/seeders/ExampleDataSeeder.php` (30,000 deals, 24,000 contacts, about 150,000 notes and calls, quotes, invoices and jobs over two years; one minute) and timed 24 pages as owner, manager and agent. This was on SQLite on the development computer, not on MySQL, so it finds bad queries but proves no times for production.
- 2026-12-26 - main session - found and fixed: the contacts list looked for a deal of every contact, which took 2.7 seconds for an agent and 42 seconds with a search; now 0.25 seconds (DES-0007 amended). Afterwards every page answers in less than a second, and no page repeats a query per row, except "My tasks".
- 2026-12-26 - main session - left as it is: "My tasks" takes about 1.5 seconds with several hundred open tasks, and the board about 0.8 seconds with 150 cards, for everybody but the owner. The time goes into checking the rights of every row, about 1 ms per check, because spatie's index of permissions works only with its own model class, not with ours. Remembering the answers would help, but it is a change to access control and belongs in front of the security review. Gate: Pint passed, 1618 tests passed (7008 assertions), PHPStan 0 errors, frontend checks and build clean. Still open: everything on MySQL 8.
- 2026-12-26 - main session - rights checks made faster: `Platform\Access\IndexedPermissionRegistrar` looks a permission up by its name instead of comparing all 128. It keeps no answers about users, so a changed role still applies as before, and the answers of all six default roles for every permission are the same (DES-0003 amended). On SQLite with the example data, old and new in the same run: "My tasks" of an agent from 0.82 to 0.41 seconds and of a manager from 0.75 to 0.56, all tasks from about 0.12 to 0.07, the board from 0.31 to 0.26 and 0.27 to 0.23. Pint, 1618 tests (7150 assertions) and PHPStan pass; the frontend did not change. Still open: everything on MySQL 8.
- 2026-12-29 - database-engineer - timed on MariaDB 10.11.14 and PHP 8.3 with default settings, on 2 CPU cores, with 50,000 deals, 40,000 contacts and 250,495 activities (the example data now has the amounts of REQ-0001). 55 pages as owner, manager and agent: 95% under 0.4 s each; slowest My tasks 0.36 s, reports 0.25 s, board 0.19 s, search 0.19 s; 10 users at once 95% under 0.33 s. Two limits failed and were fixed: an import of 10,000 leads took about 7.6 minutes and now 4, and a new-lead alert during an import took up to 9.7 s and now at most 4.4 s. The full import was timed before the job time went from 30 to 5 seconds. Not timed on the live server. Suite on MySQL 8.0: 2,856 passed, with the fixes of this review. Status `in-review`.

## Outcome

_Filled in when done or cancelled._
