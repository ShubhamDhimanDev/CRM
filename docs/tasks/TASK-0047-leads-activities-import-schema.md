---
id: TASK-0047
title: Create the Leads and Activities modules and the import and export tables
type: task
status: todo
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

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-22 - main session - unblocked: TASK-0046 built (`in-review`); moved to `todo`.

## Outcome
