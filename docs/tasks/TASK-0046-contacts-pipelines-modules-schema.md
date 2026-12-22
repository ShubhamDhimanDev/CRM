---
id: TASK-0046
title: Create the Contacts and Pipelines modules and their tables
type: task
status: in-review
owner: database-engineer
priority: high
plan: PLAN-0001
plan_rows: [39]
depends_on: [TASK-0007, TASK-0014]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007, DES-0009]
tags: [m1, contacts, pipelines, schema]
---

# TASK-0046: Create the Contacts and Pipelines modules and their tables

## Description

Part 1 of 2 of plan row #39 (size L). Create the two core modules `contacts` and `pipelines` and their tables exactly as [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#database-schema) lists them: contacts, pipelines, pipeline stages, lost reasons, deals and deal stage changes. Also add the install-wide money type that `deals.value` needs ([DES-0009](../designs/DES-0009-money-tax-catalogue-quotes-numbering.md) M4 and M10).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #39. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #16, #21, #22, #34, #35, #37.

## Acceptance criteria

- [ ] `app/Modules/Contacts` and `app/Modules/Pipelines` exist with a module definition, a service provider and a migrations folder, are registered as core modules (cannot be switched off), and pass the module architecture tests.
- [ ] Migrations create `contacts`, `pipelines`, `pipeline_stages`, `lost_reasons`, `deals` and `deal_stage_changes` with the DES-0007 columns, indexes and foreign keys; `php artisan migrate:fresh` and a rollback both work on SQLite.
- [ ] FULLTEXT indexes on `contacts.display_name` and `deals.title` are created only on MySQL, in the migration that creates the table.
- [ ] `deals.value` is `decimal(19, 4)`; Platform `Data\Money` and the `Data\Casts\AsMoney` cast read and write it as a string, never a float, and round on write as DES-0009 describes (SQLite `int`/`float` reads included).
- [ ] Models `Contact`, `Pipeline`, `PipelineStage`, `LostReason`, `Deal` and `DealStageChange` exist with relations and enums (`StageType`, `DealStatus`, `DealPriority`); `Contact` and `Deal` implement `HasVisibility` (owner and team columns).
- [ ] Morph aliases `contacts.contact`, `pipelines.deal`, `pipelines.pipeline`, `pipelines.stage` and `pipelines.lost_reason` are in the enforced map, and the record types `contacts.contact` and `pipelines.deal` are registered for custom fields and tags; the app starts (the startup alias check passes).
- [ ] Pipelines registers a `StoresMoneyValues` query for `deals.value`.
- [ ] Factories make valid records with useful states (open, won, lost deal; contact with only an email or only a phone).

## Implementation notes

- Files/areas: `app/Modules/Contacts/`, `app/Modules/Pipelines/`, `app/Modules/Platform/Data/Money.php`, `app/Modules/Platform/Data/Casts/AsMoney.php`.
- Follow the schema notes in DES-0007 (keys under 3,072 bytes, `restrictOnDelete`, no DB enums or CHECK constraints, UTC).
- No pages or Actions here; the next tasks add them.
- Depends on: [TASK-0007](TASK-0007-design-crm-core-domain-schema.md), [TASK-0014](TASK-0014-platform-foundation-migrations.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `todo`.
- 2026-12-22 - main session - built the `contacts` and `pipelines` core modules: definitions, providers, the six DES-0007 tables (FULLTEXT on MySQL only), models with `HasVisibility`, custom fields, tags and `RecordsAudit`, the enums, factories with states, morph aliases, both record types, and Platform `Data\Money` with the `Data\Casts\AsMoney` cast (`AsMoney::rounded()` for `deals.value`); Pipelines registers `DealMoneyValues`. Removed the three PHPStan exceptions for the visibility, custom field and tag traits, which are now used. Updated three existing tests that expected no real record types or money stores (MoneyValueLocks, RecordTypeRegistry, ApplyPack). Checked with a throwaway test (12 checks: tables and rollback, factory states, rounding half away from zero for AUD, KWD and JPY, SQLite reads, refusals, audit entries) and by hand; it was deleted. Gate: 1573 tests, Larastan, Pint, `vp check` and `tsc` pass. The fresh migration on the local database was not run (blocked); the suite runs every migration on its own database. MySQL not tried. Tests and QA postponed by the user; missing tests listed on TASK-0043.

## Outcome

Modules `app/Modules/Contacts` and `app/Modules/Pipelines` (core, registered after Integrations in `bootstrap/providers.php`); migrations `2026_12_22_100000` to `100500`; models `Contact`, `Pipeline`, `PipelineStage`, `LostReason`, `Deal`, `DealStageChange`; enums `StageType`, `DealStatus`, `DealPriority`; `Queries\DealMoneyValues`; Platform `Data\Money` and `Data\Casts\AsMoney`; menu icons `contact` and `kanban`.

Notes for the next tasks:

- Pipelines declares only Platform and Contacts as dependencies for now; Automation, Notifications and Activities are added when the code that uses them lands (as Integrations did).
- The record types name `contacts.contact.update` and `pipelines.deal.update`, which TASK-0049 and TASK-0051 declare.
- `Money::of()` refuses a plus sign, exponents, thousands separators and more than four decimal places. `AsMoney::rounded()` needs the install currency; without it, writing a value throws. `DealFactory::withValue()` therefore needs the currency set first.
- The deal factory puts a deal in its pipeline's first open stage, or its won or lost stage, and creates the stage when there is none.
