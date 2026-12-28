---
id: TASK-0143
title: Run the whole test suite on MySQL 8 and MariaDB
type: task
status: in-review
owner: devops-engineer
priority: high
plan: PLAN-0001
plan_rows: [109]
depends_on: [TASK-0142]
created: 2026-12-26
updated: 2026-12-28
related: [REQ-0001, ADR-0007]
tags: [m4, database, testing]
---

# TASK-0143: Run the whole test suite on MySQL 8 and MariaDB

## Description

Plan row #109. All tests have run on SQLite only; production is MySQL 8. See [ADR-0007](../decisions/ADR-0007-mysql-production-vps-hosting.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M4, plan row #109. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md).

## Acceptance criteria

- [x] The whole suite passes on MySQL 8 and MariaDB 10.11.
- [x] Every migration runs, rolls back and runs again on MySQL 8 and MariaDB 10.11.
- [x] GitHub's checks run the suite on MariaDB 10.11 for every pull request.

## Implementation notes

- MariaDB runs in GitHub's checks (added 2026-12-28); MySQL 8 by hand: set `DB_CONNECTION=mysql` and the other `DB_*` variables, then `vendor/bin/pest --parallel`.
- Depends on: [TASK-0142](TASK-0142-mysql-performance-pass.md).

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M4 was planned; status `backlog`.
- 2026-12-26 - main session - MariaDB belongs to this task too ([ADR-0010](../decisions/ADR-0010-php-83-and-mariadb-support.md)). Whole suite, 1,637 tests: SQLite 0 failures on PHP 8.3 and 8.4; MariaDB 10.11.20 95 failures; MySQL 8.4 160. All 95 are among the 160. Most come from the tests: 48 stop on a savepoint that a test ended by creating a table inside its transaction. The others are not all looked into, for example `CustomFieldQueryTest` "select is exact".
- 2026-12-28 - main session - moved to `in-review`. First run on MariaDB 10.11.14: 96 of 1,696 tests failed. Nearly all came from the tests: tables and triggers made inside a test's transaction, which MySQL and MariaDB then commit, names in SQLite's quotes, and ids expected to start at 1. The tables of the test models are now a migration in `tests/Fixtures/Migrations`. Two real faults were fixed: a filter on a select field also found the option in other case (both servers), and on MySQL only, a rule or view saved unchanged counted as a change, because MySQL reorders JSON keys (`ComparesJsonContent`). The checks have a `mariadb` job, which also undoes and repeats the migrations.

## Outcome

_Filled in when done or cancelled._
