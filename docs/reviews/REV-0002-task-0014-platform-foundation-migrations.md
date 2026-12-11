---
id: REV-0002
title: QA review - TASK-0014 Platform foundation migrations
type: review
kind: qa
status: open
verdict: GO WITH FOLLOW-UPS
owner: qa-lead
created: 2026-12-11
updated: 2026-12-11
related: [TASK-0014, PLAN-0001, DES-0002, DES-0003, DES-0005, ADR-0007]
tags: [m0, platform, migrations, schema]
---

# REV-0002: QA review - TASK-0014 Platform foundation migrations

## Scope

[TASK-0014](../tasks/TASK-0014-platform-foundation-migrations.md), checked
column by column against the schema sections of
[DES-0002](../designs/DES-0002-platform-settings-admin-registries.md),
[DES-0003](../designs/DES-0003-authorization-visibility-audit.md) and
[DES-0005](../designs/DES-0005-custom-fields-tags-saved-views.md), including
their `database-engineer` review notes. The amendments recorded from DES-0009,
DES-0010 and DES-0011 change only settings groups and other modules' tables,
so none of them changes these migrations. The change was uncommitted on `dev`
at review time.

- `app/Modules/Platform/Database/Migrations/2026_12_11_122744_*.php` to
  `2026_12_11_122755_*.php` (12 migrations)
- `tests/Feature/Modules/Platform/PlatformFoundationMigrationsTest.php`

Schema only: no routes, models, UI or queries, so browser, accessibility and
N+1 checks do not apply.

## Checks run

| Check                         | Command                                                                                                              | Result                                                                                                                                                                                                                                                                                                                                          |
| ----------------------------- | -------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Tests (full suite)            | `php artisan test --compact`                                                                                         | Passed: 137 tests, 359 assertions                                                                                                                                                                                                                                                                                                               |
| Affected and regression paths | `php artisan test --compact tests/Unit/Architecture tests/Feature/Modules tests/Feature/Auth tests/Feature/Settings` | Passed: 132 tests, 352 assertions (architecture tests green)                                                                                                                                                                                                                                                                                    |
| Static analysis               | `composer types:check`                                                                                               | Passed: 0 errors (Larastan level 7)                                                                                                                                                                                                                                                                                                             |
| PHP formatting                | `composer lint:check`                                                                                                | Passed                                                                                                                                                                                                                                                                                                                                          |
| CI mirror                     | `composer ci:check` (PowerShell)                                                                                     | Passed: `vp check` (167 files formatted, no lint warnings in 64 files), `tsc --noEmit`, Pint, Larastan 0 errors, Pest 137 passed                                                                                                                                                                                                                |
| Fresh migrate (SQLite)        | `php artisan migrate:fresh`                                                                                          | All 17 migrations ran (5 kernel + 12 Platform)                                                                                                                                                                                                                                                                                                  |
| Rollback to zero (SQLite)     | `php artisan migrate:rollback`, then `Schema::getTableListing()`                                                     | All 17 rolled back; only `migrations` left                                                                                                                                                                                                                                                                                                      |
| Re-migrate, partial rollback  | `php artisan migrate`, `php artisan migrate:rollback --step=12`, `php artisan migrate`                               | Platform-only rollback leaves the kernel tables; `users` back to its 11 original columns, indexes `primary` and `users_email_unique` only, no foreign keys; re-migrate ran all 12 (17 `Ran`)                                                                                                                                                    |
| Delete rule enforced (SQLite) | Tinker in a rolled-back transaction: user referenced by `audit_logs.actor_id`, then delete                           | Blocked with `FOREIGN KEY constraint failed` (restrict works with `foreign_key_constraints` on); transaction rolled back                                                                                                                                                                                                                        |
| MySQL 8 DDL (no server)       | Scratch script outside the repo: each migration's `up()`/`down()` under `pretend()` on the `mysql` connection        | 11 of 12 printed: lengths, `datetime(3)`, `char(64)`/`char(36)`, `json`, `tinyint(1) default '0'`, `int unsigned default '0'`, `utf8mb4_bin` on `tags.normalized_name`, every `on delete restrict/cascade` and every index as designed. `custom_field_values` needs a live server (the `date` type asks for the server version); not reproduced |
| MySQL 8 `migrate:fresh`       | -                                                                                                                    | Not run: no MySQL server or Docker available (finding 1)                                                                                                                                                                                                                                                                                        |

The local SQLite database ended migrated (all 17 `Ran`). No temporary files
were left in the repository; `git status` was unchanged.

## Schema comparison

Every table, column, type, length, nullability, default, delete rule and
index matches the DES tables, with the single documented deviation below.

| Table                       | Result                                                                                                                               |
| --------------------------- | ------------------------------------------------------------------------------------------------------------------------------------ |
| `settings`                  | Match, except `updated_by` is `restrictOnDelete` (DES-0002 says `nullOnDelete`; finding 2). FK indexed per the DES-0003 column rule  |
| `teams`                     | Match; no `archived_at` index, as designed                                                                                           |
| `team_user`                 | Match: unique (`team_id`, `user_id`) serves the team FK; (`user_id`, `team_id`); `user_id` cascades, `team_id` restricts             |
| `users` (Platform columns)  | Match; `down()` drops the FK, then the index, then both columns (correct order for MySQL)                                            |
| `invitations`               | Match, including `char(64)` unique `token_hash` and three restricting FKs                                                            |
| `audit_logs`                | Match: no `created_at`/`updated_at`, `occurred_at` `datetime(3)` indexed, the four (`...`, `id`) composites, `diff` (not `changes`)  |
| `custom_fields`             | Match, including `default(false)`/`default(0)` and both user FKs indexed                                                             |
| `custom_field_values`       | Match: unique (`field_id`, `entity_id`) and the four typed (`field_id`, `value_*`, `entity_id`) indexes; no (`entity_id`, ...) index |
| `custom_field_multi_values` | Match; no timestamps, as designed                                                                                                    |
| `tags`                      | Match; `utf8mb4_bin` applied only on `mysql`/`mariadb`                                                                               |
| `taggables`                 | Match: explicit columns instead of `morphs()`, `created_at` only, cascade from `tags`                                                |
| `saved_views`               | Match, including the nullable `key` in unique (`list_key`, `key`)                                                                    |

Module states have no table: DES-0002 S11 stores them as the
`platform.modules` settings group, so the task description's "module states"
is covered by `settings`.

## Findings

| #   | Severity | Finding                                                                                                                                                                                                                                                                                                                                                                                                                                                                  | Location                                                                     | Owner                                                              | Fix task                                         | Status |
| --- | -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ---------------------------------------------------------------------------- | ------------------------------------------------------------------ | ------------------------------------------------ | ------ |
| 1   | Major    | Criterion 1 is half open: `migrate:fresh` and rollback have never run on MySQL 8. The DDL review lowers the risk but cannot catch server-side errors (FK/index creation, collation, key length). The MySQL CI job is deferred to Phase 2 (ADR-0007 note of 2026-12-10), so nothing will catch this automatically. Not a blocker for `done` (dev and tests are SQLite and no MySQL install exists yet), but it must be run before the first staging or production deploy. | Criterion 1; all 12 migrations                                               | database-engineer (with devops-engineer for the MySQL environment) | - (PM to assign; natural home TASK-0040 staging) | open   |
| 2   | Minor    | `settings.updated_by` is `restrictOnDelete`; DES-0002 still says `nullOnDelete`. The choice is right (DES-0003 rule for every FK to `users`), but DES-0002 needs the amending note so design and schema agree.                                                                                                                                                                                                                                                           | `2026_12_11_122744_create_settings_table.php:22`; DES-0002 "Database schema" | software-architect (note recorded by the main session)             | -                                                | open   |
| 3   | Minor    | No automated check that `down()` works. Rollback was proven by hand (above), but a later edit to a `down()` (the `users` one at `2026_12_11_122747_add_team_columns_to_users_table.php:29-33` is the fragile one) would go unnoticed. Add a test or CI step that rolls back the Platform migrations and asserts the tables and the `users` columns are gone, then migrates again.                                                                                        | `tests/Feature/Modules/Platform/PlatformFoundationMigrationsTest.php`        | tester                                                             | - (PM to assign)                                 | open   |
| 4   | Minor    | Platform-owned tables with no owning task: `number_sequences` and `public_links` (DES-0009) are listed as "not in this task" but no task or plan row names them. The DES-0006 tables (`crm_releases`, `crm_upgrade_steps`, `installed_packs`, `pack_records`) are only implied by TASK-0027's criteria.                                                                                                                                                                  | TASK-0014 Outcome; TASK-0027                                                 | project-manager                                                    | -                                                | open   |
| 5   | Minor    | The test is a declaration contract (tables, columns, 34 indexes, 16 FK delete rules). The criterion asks for it and it catches a dropped column, index or FK, or a changed delete rule. It does not check lengths, nullability or defaults; those were verified here by reading and by the MySQL DDL, and the behaviour tests of TASK-0015/0016/0019/0020/0028 will exercise them. No change required.                                                                   | `PlatformFoundationMigrationsTest.php:11-116`                                | tester                                                             | -                                                | open   |

No Blocker findings.

## Acceptance criteria coverage (QA)

| Criterion                                                                                                          | Code                                                                                                                      | Test                                                                                       | Status                                  |
| ------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------ | --------------------------------------- |
| Migrations live in `app/Modules/Platform/Database/Migrations` and run from `migrate:fresh` on SQLite and MySQL 8   | 12 files in that folder, loaded by `PlatformServiceProvider`                                                              | Every test run migrates in-memory SQLite; `migrate:fresh` re-run in this review            | SQLite met; MySQL 8 not run (finding 1) |
| Every FK uses `foreignId()->constrained()` with an explicit delete rule; no DB enums; string lengths match the DES | All 16 FKs use `foreignId()->...->constrained(...)->restrictOnDelete()/cascadeOnDelete()`; enum-like columns are `string` | FK dataset asserts table, column and delete rule; lengths checked by reading and MySQL DDL | Met (deviation in finding 2)            |
| Indexes match the DES (team tree, audit filters, custom field value filters)                                       | Index map per table above                                                                                                 | Index dataset (34 cases, uniqueness included)                                              | Met                                     |
| Every migration has a working `down()`; a test asserts the tables and key columns exist                            | `down()` in every file                                                                                                    | Column dataset and `audit_logs` timestamp test; rollback proven by hand only               | Met (finding 3)                         |

## Verdict

**GO WITH FOLLOW-UPS.** The schema matches the three designs exactly, apart
from the one documented and justified deviation. `down()` works on SQLite,
including a Platform-only rollback over the shared `users` table. The delete
rules are enforced, and the full gate is green. The MySQL 8 run (finding 1)
does not block `done`, because no MySQL install exists yet and the Phase 1 CI
is SQLite by user decision. It is a release condition: run `migrate:fresh`,
`migrate:rollback` and `migrate` on MySQL 8 before the first staging or
production deploy, then tick criterion 1. Findings 2-4 go to their owners
through `project-manager`. Finding 5 is advisory.

## Resolution log

- 2026-12-11 - Review written; findings 1-5 open.
