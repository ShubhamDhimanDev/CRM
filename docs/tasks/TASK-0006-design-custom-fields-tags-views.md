---
id: TASK-0006
title: Design custom fields, tags and saved views
type: task
status: done
owner: software-architect
priority: high
plan: PLAN-0001
plan_rows: [6]
depends_on: [TASK-0001, TASK-0003]
created: 2026-12-10
updated: 2026-12-10
related: [REQ-0001, ADR-0006, ADR-0007, DES-0005]
tags: [m0, design, custom-fields, tags, saved-views]
---

# TASK-0006: Design custom fields, tags and saved views

## Description

First half of plan row #6 (split because the row is size L). Design the Platform-owned custom fields engine, tags and saved views, with the schema section by `database-engineer`. Delivered before the CRM core design because the Platform migrations (TASK-0014) need it.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #6. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #20.

## Acceptance criteria

- [x] A DES document is created in `docs/designs/` from `docs/templates/design.md` with the next free DES ID, linked to PLAN-0001 and REQ-0001, and listed in `docs/designs/README.md`.
- [x] Defines field types (text, number, date, select, multi-select, boolean), definitions per entity, validation, layout/order, and the "show on documents" flag.
- [x] Decides typed value storage so values can be filtered and sorted with indexes on SQLite and MySQL (ADR-0007: no JSON-path filtering).
- [x] Defines tags (shared, polymorphic) and saved views (personal or shared; filters and columns) with their schema.
- [x] Defines the custom-field-type registry so packs and extensions can add types (ADR-0006 section 7).
- [x] The user approves the DES (status `approved` in its front matter and in `docs/designs/README.md`); this task is not `done` before that.

## Implementation notes

- Files/areas: `docs/designs/DES-xxxx-*.md` only.
- Depends on: [TASK-0001](TASK-0001-design-module-map-phase-1.md), [TASK-0003](TASK-0003-design-authorization-visibility-audit.md).
- Plan row #6 is split into this task and TASK-0007.

## Checklist

- [x] DES created from `docs/templates/design.md` and indexed in `docs/designs/README.md`
- [x] Schema section by `database-engineer` (when the description says so) - drafted by software-architect in DES-0005, reviewed by `database-engineer` 2026-12-10
- [x] `npm run check:fix` / `npm run check` clean
- [x] User approval recorded (DES `approved`)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-10 - database-engineer - unblocked: TASK-0003 done; moved to `todo`.
- 2026-12-10 - software-architect - started. The task assigns the schema section to `database-engineer`; software-architect writes it as a clearly marked draft for `database-engineer` review.
- 2026-12-10 - software-architect - draft complete: [DES-0005](../designs/DES-0005-custom-fields-tags-saved-views.md) (status `draft`), indexed in `docs/designs/README.md`. Covers typed EAV value storage (custom_field_values with typed indexed columns, custom_field_multi_values), the six core field types and the field-type registry, the record-type registry, shared polymorphic tags, saved views (personal/shared, new permission platform.saved_view.share) and the list registry with the ListQuery pipeline (visibleTo first, indexed EXISTS filters, cursor pagination). The schema section is written by software-architect as a marked draft for `database-engineer` review. Moved to `in-review`; `done` requires that review and the user's approval of DES-0005.
- 2026-12-10 - database-engineer - schema section reviewed in DES-0005: passes with non-behavioural corrections applied in place, dated review note added, draft marker removed. Changes: dropped the redundant (`entity_id`, `field_id`) indexes on `custom_field_values` and `custom_field_multi_values` (every value query includes `field_id`; the unique index serves page loads and purges); `taggables` lookup index widened to (`taggable_type`, `taggable_id`, `tag_id`); `tags.normalized_name` collation `utf8mb4_bin` on MySQL only (the accent-insensitive default would merge distinct tags); `position` columns `default(0)`; option `value` limited to 64 characters; notes on `Y-m-d` date storage (not Eloquent's `date` cast), SQLite decimal precision, NULL-safe custom-field sorting with cursor pagination, upserts on the unique index, reserved words `key`/`group`, chunked tag delete/merge with duplicate handling, and index use per access path. One behavioural question for the user: where records without a value go when sorting by a custom field. DES-0005 stays `draft` and this task stays `in-review` until the user approves DES-0005. `npm run check:fix` and `npm run check` passed.
- 2026-12-10 - main session - the user approved DES-0005 ("Approve, empties last") and decided that records without a value sort last in both directions; rule added to DES-0005's list pipeline and review note. DES-0005 `approved`; task `done`.

## Outcome

Delivered [DES-0005](../designs/DES-0005-custom-fields-tags-saved-views.md), approved by the user on 2026-12-10, with the schema reviewed by `database-engineer`. Custom-field sorts put records without a value last in both directions.
