---
id: TASK-0027
title: Build crm:install, the crm:upgrade skeleton and the pack loader
type: task
status: done
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [24]
depends_on: [TASK-0005, TASK-0016, TASK-0017]
created: 2026-12-10
updated: 2026-12-21
related: [REQ-0001, ADR-0004, ADR-0006, ADR-0008, REV-0015]
tags: [m0, platform, install, upgrade, packs]
---

# TASK-0027: Build crm:install, the crm:upgrade skeleton and the pack loader

## Description

Implement the install and upgrade commands, the stored version and the pack loader from the TASK-0005 DES, plus the Platform-owned part of the first pack (role labels, settings defaults, custom field definitions).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #24. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #21, #22, #35, #53.

## Acceptance criteria

- [x] `php artisan crm:install` checks the environment, migrates, creates the first Owner, sets brand settings and applies `--pack=<key>`; it runs interactively or fully from flags (feature test with flags).
- [x] Running `crm:install` twice changes nothing; pack records are matched by slug and admin-edited records are never overwritten (tests).
- [x] `config/crm.php` holds the version; the installed version is stored in the database; `crm:upgrade` refuses a downgrade or a jump of more than one major (tests).
- [x] The first pack applies its Platform data; module-owned pack data is registered by modules as they are built (M1-M3).

## Implementation notes

- Files/areas: `app/Modules/Platform/` (commands, pack loader, `Packs/<PackKey>`), `config/crm.php`, `tests/Feature/Modules/Platform/`.
- Depends on: [TASK-0005](TASK-0005-design-install-upgrade-pack-format.md), [TASK-0016](TASK-0016-settings-service-brand-settings.md), [TASK-0017](TASK-0017-install-permissions-registry.md).
- Production seeders and packs never use factories or Faker (ADR-0005).
- No client name anywhere in the pack.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [x] Reviewed ([REV-0015](../reviews/REV-0015-task-0027-install-upgrade-packs.md))

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-14 - main session - unblocked: all dependencies `done` (TASK-0016 and TASK-0017 done); moved to `todo`.
- 2026-12-18 - backend-developer - started: status `in-progress`.
- 2026-12-18 - backend-developer - implemented the commands, version store, pack loader and packs; status `in-review`. `php artisan test --compact` on the four new test files: 44 passed. `tests/Feature/Modules/Platform` plus `tests/Unit/Architecture`: 1062 passed (run just before two small type fixes in `ApplyPack::newItems()` and `RunsMigrations`; the four new files were re-run after them). Larastan: 1 error left, in TASK-0031's `ProviderRegistry.php`, none in this task's files. Pint run on this task's files only. Not run: the commands on a real server or on MySQL 8.
- 2026-12-21 - backend-developer - fixed findings 1-7 of [REV-0015](../reviews/REV-0015-task-0027-install-upgrade-packs.md), each with a test that failed before the fix. `php artisan test --compact` on the four test files: 65 passed (321 assertions). `tests/Feature/Modules/Platform` plus `tests/Unit/Architecture`: 1106 passed (3564 assertions). `composer types:check`: 0 errors. Pint run on this task's files only. The lock was also checked with two real processes on Windows, including a killed one. Not run: the commands on a real server or on MySQL 8.
- 2026-12-21 - main session - moved to `done` on QA verdict GO WITH FOLLOW-UPS (REV-0015) after the findings were fixed; main session reran the gate: 1508 tests pass, static analysis, style and type checks clean.

## Outcome

Awaiting review.

**Delivered**

- `crm:install` and `crm:upgrade` (`app/Modules/Platform/Console/`), `config/crm.php` (`version`, `upgrade.minimum_from`, `default_pack`).
- Tables `crm_releases`, `crm_upgrade_steps`, `installed_packs`, `pack_records`, with models and factories.
- Pack loader: `Actions/ApplyPack`, `Contracts/PackRegistry` (reads pack files), `Contracts/PackSectionRegistry` and `Contracts/PackSectionSeeder`. Modules register their seeders, and the settings groups packs may set, from their provider.
- Upgrade steps: `Contracts/UpgradeStep` and `Contracts/UpgradeStepRegistry`.
- Platform seeders (`Database/PackSeeders/`) for `roles`, `modules`, `settings` and `custom_fields`; packs `core`, `generic` and `mobile-service`.
- `Actions/CreateFirstOwner`.
- Tests: `ApplyPackTest`, `InstallCommandTest`, `UpgradeCommandTest`, `InstallEnvironmentTest`. No routes.

**Waiting on other modules:** the first pack's custom fields and module switches stay pending until `pipelines.deal`, `catalogue.item` and the optional modules exist; the first `crm:upgrade` after that seeds them.

**Not built (in DES-0006)**

- The `saved_views` seeder: there is no saved view model or Action yet, so the section is reported pending.
- The read-only admin "System" page: not in this task's acceptance criteria.

**Differences from DES-0006**

- Migrations run before the `crm_releases` install row is written, because that table does not exist on a fresh database. A failed migration therefore leaves no install row.
- The environment checks run before the "already installed" check, which needs the database.
- Seeders return `Data\SeededRecord` instead of a model (settings have no public model), and have an extra `pendingReason()`.
- An untouched role template is relabelled by the pack and recorded as `created`.
- Interactive production runs may confirm at a prompt instead of passing `--force`; non-interactive runs need `--force`.

**After REV-0015 (2026-12-21)**

- One install or upgrade at a time: `Console/ReleaseLock` holds a lock file (`storage/framework/cache/crm-release.lock`) from before the version check until the command ends. It covers one server and one storage folder. `CreateFirstOwner` takes the authorization lock before it looks for an Owner.
- `crm:upgrade`, with or without `--resume`, refuses code older than the last unfinished upgrade.
- A pack role whose label another role uses is skipped and reported (`--dry-run`, install and upgrade output) and seeded by a later `crm:upgrade` once the label is free. A failing seeder names the pack, section and item.
- `crm:upgrade` gives pack seeders the answers stored at install.
- A re-run that keeps the Owner prints a new set-password link; an earlier link stops working.
- A re-run names every answer that differs from what is in effect, and stores the values in effect. The business identifier's value is compared but never printed or stored on the run.
- The upgrade guide line is printed only when the guide file exists.
