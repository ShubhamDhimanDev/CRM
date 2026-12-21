---
id: REV-0015
title: QA review - TASK-0027 crm:install, crm:upgrade and the pack loader
type: review
kind: qa
status: resolved
verdict: GO WITH FOLLOW-UPS
owner: qa-lead
created: 2026-12-18
updated: 2026-12-21
related:
    [
        TASK-0027,
        TASK-0020,
        PLAN-0001,
        REQ-0001,
        DES-0006,
        ADR-0004,
        ADR-0006,
        ADR-0008,
    ]
tags: [m0, platform, install, upgrade, packs]
---

# REV-0015: QA review - TASK-0027 crm:install, crm:upgrade and the pack loader

## Scope

[TASK-0027](../tasks/TASK-0027-crm-install-upgrade-pack-loader.md), checked
against [DES-0006](../designs/DES-0006-install-upgrade-pack-format.md),
[ADR-0004](../decisions/ADR-0004-single-brand-install-deployment.md),
[ADR-0006](../decisions/ADR-0006-customisation-and-extensibility.md) and
[ADR-0008](../decisions/ADR-0008-release-versioning-support-policy.md). The
change was uncommitted on `dev` (last commit `f5a93b0`).
[TASK-0020](../tasks/TASK-0020-invitation-only-user-admin.md) is reviewed in
[REV-0014](REV-0014-task-0020-invitation-only-users.md).

- `app/Modules/Platform/Console/`, `Actions/{ApplyPack,CreateFirstOwner}.php`
- `Contracts/{PackRegistry,PackSectionRegistry,PackSectionSeeder,UpgradeStep,UpgradeStepRegistry}.php`,
  `Queries/{InstallEnvironment,InstalledVersion,InstalledExtensions,UpgradeChecks}.php`,
  `Data/{CrmVersion,InstallAnswers}.php`, `Models/CrmRelease.php`
- `Database/PackSeeders/`, `Packs/`, `config/crm.php`

Probes were a temporary Pest folder (deleted) and real command runs against
scratch SQLite databases with scratch storage and public paths. The
development database was not touched.

## Checks run

| Check                   | Command                                                                                                                      | Result                                                                                                                                                                             |
| ----------------------- | ---------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Targeted tests          | `php artisan test --compact` on `tests/Feature/Auth`, `tests/Feature/Settings` and both tasks' Platform tests                | Passed: 244 tests, 958 assertions                                                                                                                                                  |
| Full gate               | `composer ci:check`                                                                                                          | Not run by this review. The main session reported 1392 tests passing and all linters clean                                                                                         |
| Real install            | `crm:install` from flags on an empty SQLite file, then again                                                                 | First run exits 0; the second refuses with exit 1 and the row counts are unchanged                                                                                                 |
| Resume                  | Probe: one failure injected at each of the 62 writes after the migrations (writes to `crm_releases` excluded), then a re-run | All 62 re-runs completed with the same users, roles, grants, pack records and settings count as a clean install. In the last two the set-password link was not printed (finding 5) |
| Parallel installs       | Four pairs of real `crm:install` processes, each pair on one migrated SQLite file                                            | One Owner each time: the loser stopped with "database is locked". MySQL does not lock the whole database like this (finding 1)                                                     |
| Dry run                 | Real `crm:upgrade --dry-run`, and a probe in production                                                                      | Exit 0, no rows written                                                                                                                                                            |
| Production confirmation | Probe: `crm:upgrade --no-interaction` in production, without and with `--force`                                              | Without: exit 1, no release row. With: exit 0                                                                                                                                      |
| Pack contents           | Read the pack files; searched for Faker and factories                                                                        | Industry data only; no client name, Faker or factory found                                                                                                                         |
| Not checked             | -                                                                                                                            | MySQL 8, a real server, the interactive prompts by hand (covered by a feature test)                                                                                                |

## Review notes

- **Admin edits and deletions survive:** `pack_records` decides, so seeded
  items are never updated or created again (tested with a second pack release).
- **Secrets:** the set-password link is printed only for a non-interactive
  install, as P8 decides. It is single use and valid for 60 minutes, so a
  deploy log that keeps the output holds a working link for that time. Stored
  errors leave out SQL and bindings, and stored answers leave out the Owner
  and the identifier value.
- **Shared user creation:** `CreateFirstOwner` and `AcceptInvitation` should
  stay separate. They share only a few lines (create, verify email, set roles
  with a null actor). Their locks, checks and audit events differ. Extract a
  helper if a third way to create users appears.

## Findings

| #   | Severity | Finding                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       | Location                                                                                                                             | Owner             | Fix task         | Status   |
| --- | -------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------ | ----------------- | ---------------- | -------- |
| 1   | Major    | Nothing stops two `crm:install` runs at once. (a) `CreateFirstOwner` looks for an Owner before the authorization lock is taken, so two runs can each create one. Probe: an Owner created between the check and the insert left two Owners. (b) The second run "resumes" the first run's `running` row and shares it. Probe: when the first run completes and the second then fails, the row becomes `failed` and the install counts as not installed. Both were shown by simulating the order of events, not on MySQL. Fix: call `AccessRules::lock()` first in the `CreateFirstOwner` transaction, and hold a process lock (MySQL `GET_LOCK` or a lock file) for the whole of both commands. | `app/Modules/Platform/Actions/CreateFirstOwner.php:68-69`; `Console/Commands/InstallCommand.php:120-126`; `Models/CrmRelease.php:93` | backend-developer | - (PM to assign) | resolved |
| 2   | Major    | `--resume` accepts a downgrade after a failed upgrade. The checks compare the code only with the last completed version. Probe: installed 1.0.0, upgrade to 2.0.0 failed, code put back to 1.0.0, `crm:upgrade --resume` exits 0 and records 1.0.0 as completed, although the database may be half migrated to 2.0.0. Later runs then start without a warning. Fix: refuse when the code is older than the version of the last unfinished upgrade, and tell the operator to restore the backup.                                                                                                                                                                                               | `app/Modules/Platform/Queries/UpgradeChecks.php:39`, `:55`                                                                           | backend-developer | - (PM to assign) | resolved |
| 3   | Major    | A new pack role can block an upgrade. Role labels are unique, but the seeder looks only for the same key. Probe: an admin created a role labelled "Surveyor", the next pack release added a role with that label, and `crm:upgrade` failed after the migrations with "Another role already uses this label." `--resume` fails the same way until someone renames the role. The error names neither the pack item nor the role. Fix: handle a taken label in the seeder (a suffixed label, or skip and report), show it in `--dry-run`, and name the pack, section and item in seeder errors.                                                                                                  | `app/Modules/Platform/Database/PackSeeders/RolesSeeder.php:75-78`; `Actions/ApplyPack.php`                                           | backend-developer | - (PM to assign) | resolved |
| 4   | Minor    | `crm:upgrade` applies packs without the install answers. Probe: a section pending at install was seeded by the upgrade with empty `PackContext` answers, while the install row held all of them. No seeder reads the answers yet, but module sections from M1 on arrive this way. Fix: pass the stored answers of the install run.                                                                                                                                                                                                                                                                                                                                                            | `app/Modules/Platform/Console/Commands/UpgradeCommand.php:125`                                                                       | backend-developer | - (PM to assign) | resolved |
| 5   | Minor    | If an install stops after creating the Owner but before printing the link, the re-run prints "kept" and no link. The random password is known to nobody. "Forgot password" works once mail does. Fix: on resume, say how to get a new link, or print one while the kept Owner has never signed in.                                                                                                                                                                                                                                                                                                                                                                                            | `app/Modules/Platform/Console/Commands/InstallCommand.php:202`                                                                       | backend-developer | - (PM to assign) | resolved |
| 6   | Minor    | A re-run with corrected flags keeps the old settings but stores the new answers. Probe: after a failed run with AUD, a re-run with NZD finished with AUD in the settings and NZD in `crm_releases.answers`. The output says only "kept". This becomes a real defect once the stored answers are used (finding 4). Fix: warn when a kept value differs from the flag, and store the values in effect.                                                                                                                                                                                                                                                                                          | `app/Modules/Platform/Console/Commands/InstallCommand.php:126`, `:178`                                                               | backend-developer | - (PM to assign) | resolved |
| 7   | Minor    | Every successful upgrade points to `docs/guides/upgrade-to-v1.md`, which does not exist. Fix: create the guide with the release flow ([TASK-0041](../tasks/TASK-0041-release-flow-guide.md)) or print the line only when the file exists.                                                                                                                                                                                                                                                                                                                                                                                                                                                     | `app/Modules/Platform/Console/Commands/UpgradeCommand.php:99`                                                                        | devops-engineer   | - (PM to assign) | resolved |

## Deviations from DES-0006

| Deviation                                                       | Assessment                                                                                                                                           |
| --------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- |
| Migrations run before the install row is written                | Acceptable: the table does not exist yet. The error is printed and the operator re-runs                                                              |
| Environment checks run before "already installed"               | Acceptable: the version check needs the database                                                                                                     |
| Seeders return `SeededRecord` and have `pendingReason()`        | Acceptable: settings have no public model, and pending items need a reason                                                                           |
| An untouched role template is relabelled and recorded `created` | Acceptable: it gives the labels DES-0006 lists, and a template an admin changed is adopted instead                                                   |
| Interactive production runs may confirm instead of `--force`    | Acceptable: non-interactive runs still need `--force` (probed on `crm:upgrade`)                                                                      |
| `saved_views` seeder not built                                  | Acceptable for now: there is no saved view model and the section is reported pending. DES-0006 assigns it to this task, so it needs a new owner task |
| Admin "System" page not built                                   | Acceptable: not in the acceptance criteria. No open task was found for it                                                                            |

`software-architect` should record these in DES-0006.

## Test quality

Good. The tests compare full table state before and after refusals and
repeated runs, and use a two-release test pack to prove that edits and
deletions survive. The upgrade policy has a dataset for the refused versions.
Gaps: findings 1-6 have no tests, and resume is not tested after a failure at
each step (the probe covered every write).

## Acceptance criteria coverage (QA)

| Criterion                                                                                             | Code                                                                         | Test                                           | Status                                                     |
| ----------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------- | ---------------------------------------------- | ---------------------------------------------------------- |
| `crm:install` checks, migrates, creates the Owner, sets the brand, applies the pack; prompts or flags | `InstallCommand`, `InstallEnvironment`, `InstallAnswers`, `CreateFirstOwner` | `InstallCommandTest`, `InstallEnvironmentTest` | Met (parallel runs: finding 1)                             |
| A second run changes nothing; records matched by slug; admin edits never overwritten                  | `ApplyPack`, pack seeders, `pack_records`                                    | `InstallCommandTest`, `ApplyPackTest`          | Met                                                        |
| Version in `config/crm.php` and the database; refuses a downgrade or a jump of more than one major    | `InstalledVersion`, `UpgradeChecks`, `UpgradeCommand`                        | `UpgradeCommandTest`                           | Met, except a downgrade after a failed upgrade (finding 2) |
| The first pack applies its Platform data; modules register their own                                  | `Packs/mobile-service`, `PackSectionRegistry`                                | `ApplyPackTest`                                | Met                                                        |

## Verdict

**GO WITH FOLLOW-UPS.** Install, resume and repeated runs are solid, and the
normal upgrade refusals work. Nothing must be fixed before the commit, because
no client install exists yet. Conditions:

- Finding 1 before the first client install.
- Findings 2 and 3 before the first release after 1.0.0.
- Findings 4 and 6 before the first module seeder that reads install answers.
- A full install and upgrade on MySQL 8 before the first client install
  ([TASK-0040](../tasks/TASK-0040-staging-environment-setup.md)).
- Findings 5 and 7, and tasks for `saved_views` and the "System" page, are for
  `project-manager` to place.

The task status was left `in-review`; the main session updates the task and
the board together.

## Resolution log

- 2026-12-18 - Review written; findings 1-7 open.
- 2026-12-21 - backend-developer: findings 1-7 fixed with tests (7: the guide line
  prints only when the guide exists; writing the guide stays with
  TASK-0041). Main session: checked the fixes and reran the gate, 1508 tests pass. A real install on a scratch
  SQLite database also worked. The MySQL 8 run stays with TASK-0040.
