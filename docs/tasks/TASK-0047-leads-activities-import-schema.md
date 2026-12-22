---
id: TASK-0047
title: Create the Leads and Activities modules and the import and export tables
type: task
status: in-review
owner: database-engineer
priority: high
plan: PLAN-0001
plan_rows: [39]
depends_on: [TASK-0046]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, leads, activities, schema]
---

# TASK-0047: Create the Leads and Activities modules and the import and export tables

## Description

Part 2 of 2 of plan row #39 (size L). Create the core modules `leads` and `activities` and their tables, and the Platform `import_runs` and `export_runs` tables, as [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#database-schema) lists them.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #39. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #5, #6, #9, #14, #17, #19, #28, A1.

## Acceptance criteria

- [ ] `app/Modules/Leads` and `app/Modules/Activities` exist as core modules and pass the module architecture tests.
- [ ] Migrations create `lead_sources`, `lead_submissions`, `lead_attributions`, `channel_rules`, `service_areas`, `service_area_locations`, `assignment_rules`, `assignment_rule_users`, `activities`, `tasks`, `import_runs` and `export_runs` with the DES-0007 columns, indexes and foreign keys; `migrate:fresh` and a rollback work on SQLite.
- [ ] `lead_sources.public_key`, `lead_submissions.external_id` and `tasks.origin_ref` use `utf8mb4_bin` on MySQL only.
- [ ] `activities.occurred_at` keeps milliseconds (`datetime(3)` and the model's `$dateFormat`, like `audit_logs`).
- [ ] `LeadSubmission` uses `MassPrunable`: rejected rows after 30 days, others after 365 days.
- [ ] Models, enums (`SourceType`, `SubmissionStatus`, `AssignmentStrategy`, `TaskStatus`) and factories exist; `Task` implements `HasVisibility` (owner and creator columns, team).
- [ ] The DES-0007 morph aliases for these models are in the enforced map and the app starts.

## Implementation notes

- Files/areas: `app/Modules/Leads/`, `app/Modules/Activities/`, `app/Modules/Platform/Database/Migrations/`.
- Service-area postcodes are stored trimmed and upper-cased (ADR-0007 matching rule).
- Depends on: [TASK-0046](TASK-0046-contacts-pipelines-modules-schema.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-22 - main session - unblocked: TASK-0046 built (`in-review`); moved to `todo`.
- 2026-12-22 - main session - built the `leads` and `activities` core modules (definitions, providers, registered after Contacts and Pipelines) and the twelve DES-0007 tables: eight in Leads, `activities` and `tasks`, and Platform's `import_runs` and `export_runs`. `public_key`, `external_id` and `origin_ref` use `utf8mb4_bin` on MySQL only; `activities.occurred_at` is `datetime(3)` with the model's millisecond date format; `LeadSubmission` prunes rejected rows after 30 days and others after 365. Models, the four enums plus `ImportRunStatus` and `ExportRunStatus`, factories with states, and the nine morph aliases (DES-0007's eight plus `leads.submission`). `Task` uses `AppliesVisibility` with owner and creator columns. `LeadSource` keeps `public_key` out of audit diffs. The architecture test caught the first Activities factories using Pipelines' `Deal`; they now take any record (`on()`, `about()`). Checked with two throwaway tests (9 checks: modules and aliases, tables and a 12-step rollback, every factory state, milliseconds, pruning, task visibility for owner, creator and stranger, unique keys, audit redaction); both deleted. Gate: 1583 tests, Larastan, Pint, `vp check` and `tsc` pass. MySQL not tried. Tests and QA postponed by the user; missing tests listed on TASK-0043.

## Outcome

Modules `app/Modules/Leads` and `app/Modules/Activities` (core); migrations `2026_12_22_110000` to `110700` (Leads), `111000` and `111100` (Activities), `112000` and `112100` (Platform); models `LeadSource`, `LeadSubmission`, `LeadAttribution`, `ChannelRule`, `ServiceArea`, `ServiceAreaLocation`, `AssignmentRule`, `Activity`, `Task`, `ImportRun`, `ExportRun`; menu icons `inbox` and `list-checks`.

Notes for the next tasks:

- Leads declares Platform and Pipelines, Activities declares Platform and Contacts; the other DES-0001 edges are added when the code that uses them lands.
- Activities must not use Pipelines (Pipelines will depend on Activities), so its factories take any record: `Activity::factory()->on($deal)` and `Task::factory()->about($deal)`.
- Tasks have no permissions yet; TASK-0053 declares `activities.task.*` and uses `Task::visibleTo()`.
- `lead_attributions` and `service_area_locations` have no timestamps; the `manual` and `import` sources are made by the factory states `manual()` and `import()` until a pack or installer seeds them (TASK-0054, TASK-0065).
