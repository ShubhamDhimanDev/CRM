---
id: TASK-0028
title: Build custom field definitions and typed value storage
type: task
status: todo
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [25]
depends_on: [TASK-0014, TASK-0016]
created: 2026-12-10
updated: 2026-12-14
related: [REQ-0001, ADR-0006, ADR-0007]
tags: [m0, platform, custom-fields]
---

# TASK-0028: Build custom field definitions and typed value storage

## Description

First half of plan row #25 (split because the row is size L). Implement custom field definitions per entity, typed value storage and validation from the TASK-0006 DES.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #25. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #20.

## Acceptance criteria

- [ ] Admins define fields (text, number, date, select, multi-select, boolean) per entity through audited Actions; keys are unique per entity.
- [ ] A model trait reads and writes custom values; values are validated by type and options, with errors keyed per field (feature tests).
- [ ] A custom-field-type registry lets packs and extensions add types.
- [ ] Values are stored as designed for indexed filtering on SQLite and MySQL.

## Implementation notes

- Files/areas: `app/Modules/Platform/` (custom fields), `tests/Feature/Modules/Platform/`.
- Depends on: [TASK-0014](TASK-0014-platform-foundation-migrations.md), [TASK-0016](TASK-0016-settings-service-brand-settings.md).
- Plan row #25 is split into this task and TASK-0029.

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-14 - main session - unblocked: all dependencies `done` (TASK-0016 and TASK-0017 done); moved to `todo`.

## Outcome

_Filled in when done or cancelled._
