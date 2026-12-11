---
id: TASK-0014
title: Create the Platform foundation migrations
type: task
status: done
owner: database-engineer
priority: high
plan: PLAN-0001
plan_rows: [12]
depends_on: [TASK-0002, TASK-0003, TASK-0006, TASK-0013]
created: 2026-12-10
updated: 2026-12-11
related: [REQ-0001, ADR-0007, ADR-0009]
tags: [m0, platform, migrations, schema]
---

# TASK-0014: Create the Platform foundation migrations

## Description

Write the Platform module's migrations from the approved designs (TASK-0002, TASK-0003, TASK-0006): settings, module states, teams and memberships, invitations, audit log, custom field definitions and values, tags and saved views.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #12. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #20, #64, #65, A3.

## Acceptance criteria

- [ ] Migrations live in `app/Modules/Platform/Database/Migrations` and run from `migrate:fresh` on SQLite and on MySQL 8 (Sail).
- [x] Every foreign key uses `foreignId()->constrained()` with an explicit delete rule; no database `enum` columns; string lengths match the DES.
- [x] Indexes match the DES (including team tree lookups, audit log filters by actor/subject/date, custom field value filters).
- [x] Every migration has a working `down()`; a test asserts the tables and key columns exist.

## Implementation notes

- Files/areas: `app/Modules/Platform/Database/Migrations/`, `tests/Feature/Modules/Platform/`.
- Depends on: [TASK-0002](TASK-0002-design-platform-settings-admin-panel.md), [TASK-0003](TASK-0003-design-authorization-visibility-audit.md), [TASK-0006](TASK-0006-design-custom-fields-tags-views.md), [TASK-0013](TASK-0013-scaffold-platform-module-arch-tests.md).
- Use `php artisan make:migration --path=app/Modules/Platform/Database/Migrations`.
- spatie's permission tables are added by TASK-0017, not here.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [x] Reviewed (link REV): [REV-0002](../reviews/REV-0002-task-0014-platform-foundation-migrations.md)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-11 - main session - unblocked: TASK-0013 done (TASK-0002/0003/0006 already done); moved to `todo`.
- 2026-12-11 - database-engineer - started; moved to `in-progress`.
- 2026-12-11 - database-engineer - added 12 Platform migrations in `app/Modules/Platform/Database/Migrations` (settings; teams, team_user and the `users.primary_team_id`/`deactivated_at` columns; invitations; audit_logs; custom_fields, custom_field_values, custom_field_multi_values; tags, taggables; saved_views) following DES-0002, DES-0003 and DES-0005 column names, types, lengths, nullability, defaults, delete rules and index maps. Module states are the `platform.modules` settings group (DES-0002 S11), so no table. One deviation: `settings.updated_by` is `restrictOnDelete` instead of DES-0002's draft `nullOnDelete`, to match the DES-0003 rule for every FK to `users` outside `team_user`; DES-0002 needs that one-word amendment. `tags.normalized_name` gets `utf8mb4_bin` on MySQL/MariaDB only. SQLite: `php artisan migrate:fresh` ran all 17 migrations; `php artisan migrate:rollback` rolled back all 17 (including the `users` column drop); `php artisan migrate` re-ran them. MySQL 8: not run, the Docker daemon is not running and Sail is not set up (no `compose.yaml`); nothing was installed. The MySQL DDL was generated with the schema grammar in pretend mode (no server) and reviewed: varchar lengths, `datetime(3)`, `decimal(20, 6)`, `char(64)`/`char(36)`, `utf8mb4_bin` on `tags.normalized_name`, `on delete restrict/cascade` and all index names (longest 57 characters) are as designed. Added `tests/Feature/Modules/Platform/PlatformFoundationMigrationsTest.php` (tables and columns, 34 indexes, 16 foreign keys with their delete rules). Gate: `vendor/bin/pint --dirty --format agent` passed; `composer types:check` 0 errors; `php artisan test --compact` 137 passed (359 assertions); `npm run check:fix`, `npm run check` and `composer ci:check` results below. Moved to `in-review`; the MySQL half of criterion 1 stays open until a MySQL 8 run.
- 2026-12-11 - database-engineer - docs and full gate: `npm run check:fix` passed (formatting completed, no lint errors); `npm run check` passed (166 files formatted, no lint errors in 64 files); `composer ci:check` passed (vp check, `tsc --noEmit`, Pint, PHPStan 0 errors, Pest 137 passed, 359 assertions).
- 2026-12-11 - qa-lead - reviewed in [REV-0002](../reviews/REV-0002-task-0014-platform-foundation-migrations.md): verdict **GO WITH FOLLOW-UPS**. Schema matches DES-0002/0003/0005 except the documented `settings.updated_by` deviation. On SQLite: `migrate:fresh`, rollback to zero, re-migrate and a Platform-only `migrate:rollback --step=12` all passed, and a restrict FK blocked a delete. Gate green (137 tests, Larastan 0 errors, `composer ci:check` passed). Release condition: run on MySQL 8 before the first staging or production deploy (finding 1, criterion 1 stays open). Findings 2-4 go to `project-manager`. Status left `in-review`: the main session records the move to `done`.
- 2026-12-11 - main session - moved to `done` on QA verdict GO WITH FOLLOW-UPS (REV-0002). The MySQL 8 run (criterion 1, still unticked) is a release condition: it must pass before the first staging or production deploy (TASK-0040). DES-0002 amended for `settings.updated_by` (restrict). TASK-0015 unblocked to `todo`.

## Outcome

- Migrations (`app/Modules/Platform/Database/Migrations/`):
  `2026_12_11_122744_create_settings_table.php`,
  `2026_12_11_122745_create_teams_table.php`,
  `2026_12_11_122746_create_team_user_table.php`,
  `2026_12_11_122747_add_team_columns_to_users_table.php`,
  `2026_12_11_122748_create_invitations_table.php`,
  `2026_12_11_122749_create_audit_logs_table.php`,
  `2026_12_11_122750_create_custom_fields_table.php`,
  `2026_12_11_122751_create_custom_field_values_table.php`,
  `2026_12_11_122752_create_custom_field_multi_values_table.php`,
  `2026_12_11_122753_create_tags_table.php`,
  `2026_12_11_122754_create_taggables_table.php`,
  `2026_12_11_122755_create_saved_views_table.php`.
- Tests: `tests/Feature/Modules/Platform/PlatformFoundationMigrationsTest.php`.
- Routes, models, factories: none (schema only).
- Deviation from DES-0002: `settings.updated_by` is `restrictOnDelete` (DES-0003 rule for FKs to `users`), not `nullOnDelete`.
- Not in this task: spatie tables and the `roles` columns (TASK-0017), `number_sequences` and `public_links` (DES-0009), `crm_releases`, `crm_upgrade_steps`, `installed_packs`, `pack_records` (DES-0006, TASK-0027).
- Open: `migrate:fresh` and rollback on MySQL 8 (Sail is not set up and Docker was not running).
