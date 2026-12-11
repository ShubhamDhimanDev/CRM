---
id: TASK-0007
title: Design the CRM core domain and schema
type: task
status: done
owner: software-architect
priority: high
plan: PLAN-0001
plan_rows: [6]
depends_on: [TASK-0001, TASK-0003, TASK-0006]
created: 2026-12-10
updated: 2026-12-10
related: [REQ-0001, ADR-0005, ADR-0007, ADR-0009, DES-0007]
tags: [m0, design, domain, schema, leads, pipelines]
---

# TASK-0007: Design the CRM core domain and schema

## Description

Second half of plan row #6. Design the domain model and schema for contacts, leads/deals, pipelines and stages, sources and attribution, service areas, assignment, activities and tasks, search and import/export. Gates all of M1. `database-engineer` writes the schema section.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #6. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #5, #6, #9, #14, #16, #17, #19, #21, #22, #26, #28, #34, #35, #37, #61, A1.

## Acceptance criteria

- [x] A DES document is created in `docs/designs/` from `docs/templates/design.md` with the next free DES ID, linked to PLAN-0001 and REQ-0001, and listed in `docs/designs/README.md`.
- [x] Decides the lead vs deal model and the lifecycle through pipelines and stage types (open, won, lost) including won value, lost reasons and reopen.
- [x] Defines contacts with normalised email and E.164 phone columns for dedupe and merge (ADR-0007).
- [x] Defines sources, attribution fields (UTM, referrer, landing page, click IDs, campaign/ad set/ad/form), channel rules, service areas/zones and assignment rules.
- [x] Defines activities/timeline, tasks, the first-response timestamp, domain events (`LeadCaptured`, `DealStageChanged`, ...), the search query class (FULLTEXT on MySQL, LIKE on SQLite), and import/export runs (A1).
- [x] Every scoped table has `owner_id`/`team_id` and indexes for its common list queries (ADR-0009 section 4).
- [x] The user approves the DES (status `approved` in its front matter and in `docs/designs/README.md`); this task is not `done` before that.

## Implementation notes

- Files/areas: `docs/designs/DES-xxxx-*.md` only.
- Depends on: [TASK-0001](TASK-0001-design-module-map-phase-1.md), [TASK-0003](TASK-0003-design-authorization-visibility-audit.md), [TASK-0006](TASK-0006-design-custom-fields-tags-views.md).
- Plan row #6 is split into TASK-0006 and this task.

## Checklist

- [x] DES created from `docs/templates/design.md` and indexed in `docs/designs/README.md`
- [x] Schema section by `database-engineer` (when the description says so) - drafted by software-architect in DES-0007, reviewed by `database-engineer` 2026-12-11
- [x] `npm run check:fix` / `npm run check` clean
- [x] User approval recorded (DES `approved`)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-10 - main session - unblocked: all dependencies `done` (DES-0005 and DES-0006 approved); moved to `todo`.
- 2026-12-10 - software-architect - started. The task assigns the schema section to `database-engineer`; software-architect writes it as a clearly marked draft for `database-engineer` review.
- 2026-12-10 - software-architect - draft complete: [DES-0007](../designs/DES-0007-crm-core-domain-schema.md) (status `draft`), indexed in `docs/designs/README.md`. Resolves DES-0001 D3 as one record (a captured lead is a deal in the first open stage; Leads keeps lead_attributions and lead_submissions; UI noun from setting pipelines.labels). Covers contacts with email_normalized/phone_e164 and merge, pipelines/stages/lost reasons and the deal lifecycle (won final, lost reopenable), stage history, asynchronous capture with a dedupe window, channel rules, service areas, round-robin assignment, timeline with context, tasks, first-response time, quick search registry (custom text fields opt-in by config.searchable, prefix match), import/export runs, permissions, settings and pack sections. The schema section is a marked draft for `database-engineer` review. Moved to `in-review`.
- 2026-12-11 - database-engineer - schema section reviewed in DES-0007: passes with non-behavioural corrections applied in place, dated review note added, draft marker removed. Changes: contact scope indexes now (`owner_id`, `created_at`, `id`) and (`team_id`, `created_at`, `id`); `tasks` index (`status`, `due_at`, `id`) added and `created_by` index widened to (`created_by`, `status`, `due_at`, `id`); `activities` subject index ends with `id`; `utf8mb4_bin` on MySQL for `lead_sources.public_key`, `lead_submissions.external_id`, `tasks.origin_ref`; service-area postcodes stored trimmed and upper-cased; boolean defaults and the split `assignment_rules` `is_active`/`archived_at` rows; schema notes added (FULLTEXT creation, short-term fallback and operator stripping, board closed columns bounded on `stage_entered_at`, team-scope OR plans, K5 contributor id-set form for S2, NULL-safe sorts, decimal strings, bounded timed scans, chunked `MassPrunable` pruning, morph alias for submissions, key sizes, growth). Behavioural questions are left for the user and software-architect (not applied). Task and DES status unchanged. `npm run check:fix` and `npm run check` passed.
- 2026-12-11 - software-architect - applied the user's decisions on the five schema review questions to DES-0007.
- 2026-12-11 - main session - the user approved DES-0007 ("Approve as recommended"), including one record for lead and deal (K1) and the five review decisions (K16-K20); DES-0007 `approved`; task `done`.

## Outcome

Delivered [DES-0007](../designs/DES-0007-crm-core-domain-schema.md), approved by the user on 2026-12-11, with the schema reviewed by `database-engineer`. A lead is a deal (K1). Notes and call logs are soft-deleted and audited, board cards are ordered by time in stage, lead sources have an on/off switch, deleted automation tasks are not re-created, and `deals.value` follows the money rule TASK-0008 defines (3 minor-unit digits supported).
