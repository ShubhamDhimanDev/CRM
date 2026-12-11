---
id: TASK-0005
title: Design crm:install, crm:upgrade and the industry pack format
type: task
status: done
owner: software-architect
priority: high
plan: PLAN-0001
plan_rows: [4]
depends_on: [TASK-0002, TASK-0003]
created: 2026-12-10
updated: 2026-12-10
related: [REQ-0001, ADR-0004, ADR-0006, ADR-0008, DES-0006]
tags: [m0, design, install, upgrade, packs]
---

# TASK-0005: Design crm:install, crm:upgrade and the industry pack format

## Description

Design the install and upgrade commands, the stored version, and the industry pack format (ADR-0004 section 4-5, ADR-0006 section 8, ADR-0008 section 6), plus the contents of the first pack using the defaults in REQ-0001 "Configurable defaults".

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #4. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #21, #22, #35, #53.

## Acceptance criteria

- [x] A DES document is created in `docs/designs/` from `docs/templates/design.md` with the next free DES ID, linked to PLAN-0001 and REQ-0001, and listed in `docs/designs/README.md`.
- [x] Defines `crm:install` steps and flags (environment checks, migrations, first Owner, brand settings, `--pack=<key>`), idempotency, and `crm:upgrade` checks per ADR-0008 section 6.
- [x] Defines the version store (`config/crm.php` plus database) and the pack manifest (key, label, `core-majors`, contents).
- [x] Defines slug-keyed seeding that only creates what is missing and never overwrites admin edits, and how each module contributes its own pack data (so M1-M3 modules add pipelines, stages, lost reasons, templates and automation rules later).
- [x] Lists the first pack's contents (role labels, pipelines and stages, lost reasons, custom fields, timings) without any client name.
- [x] The user approves the DES (status `approved` in its front matter and in `docs/designs/README.md`); this task is not `done` before that.

## Implementation notes

- Files/areas: `docs/designs/DES-xxxx-*.md` only.
- Depends on: [TASK-0002](TASK-0002-design-platform-settings-admin-panel.md), [TASK-0003](TASK-0003-design-authorization-visibility-audit.md).
- Pack data owned by modules that do not exist in M0 is designed here but seeded by the module tasks in M1-M3.

## Checklist

- [x] DES created from `docs/templates/design.md` and indexed in `docs/designs/README.md`
- [x] Schema section by `database-engineer` (when the description says so) - not assigned by this task; the small Platform tables are drafted in DES-0006 for `database-engineer` to confirm in TASK-0014/TASK-0027
- [x] `npm run check:fix` / `npm run check` clean
- [x] User approval recorded (DES `approved`)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-10 - database-engineer - unblocked: TASK-0003 done; moved to `todo`.
- 2026-12-10 - software-architect - started.
- 2026-12-10 - software-architect - draft complete: [DES-0006](../designs/DES-0006-install-upgrade-pack-format.md) (status `draft`), indexed in `docs/designs/README.md`. Covers the version store (config/crm.php version and upgrade.minimum_from; crm_releases, crm_upgrade_steps, installed_packs, pack_records), crm:install steps and flags (environment checks, resumable idempotent steps, first Owner without a CLI password), crm:upgrade with the ADR-0008 section 6 checks, --dry-run and upgrade steps, the PHP-array pack format with module-owned section seeders and create-only seeding tracked in pack_records, and the generic and mobile-service packs (country values are install answers). Moved to `in-review`; `done` requires the user's approval of DES-0006.
- 2026-12-10 - main session - the user approved DES-0006 ("Approve, empties last"); DES-0006 `approved`; task `done`.

## Outcome

Delivered [DES-0006](../designs/DES-0006-install-upgrade-pack-format.md), approved by the user on 2026-12-10. Its draft tables (`crm_releases`, `crm_upgrade_steps`, `installed_packs`, `pack_records`) are confirmed by `database-engineer` in TASK-0014 or TASK-0027.
