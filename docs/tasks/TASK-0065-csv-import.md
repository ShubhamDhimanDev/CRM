---
id: TASK-0065
title: Build CSV import of leads and contacts
type: task
status: backlog
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [64]
depends_on: [TASK-0054, TASK-0061]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, import, backend]
---

# TASK-0065: Build CSV import of leads and contacts

## Description

Part 1 of 2 of plan row #64 (size L). Import a CSV of leads or contacts in the background with a report. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#lists-record-types-and-exports) (Importers).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #64. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #14.

## Acceptance criteria

- [ ] `StartImport` accepts a CSV up to 20 MB and 50,000 rows, shows a 20-row preview and saves the column mapping and options (source, pipeline, default owner, update existing contacts).
- [ ] `RunImport` runs on the `imports` queue in chunks of 500 rows, each row in its own transaction; `processed_rows` lets a retried run resume where it stopped.
- [ ] The `leads.deals` importer goes through `CaptureLead` with the `import` source, so duplicates follow #16; the `contacts.contacts` importer uses `FindOrCreateContact`.
- [ ] A report CSV lists created, updated and rejected rows with reasons; only the user who started the run can download it, through a temporary signed URL.
- [ ] Imports need `leads.import.run` and are audited with counts.

## Implementation notes

- Files/areas: `app/Modules/Platform/` (`Importer` contract, `StartImport`, `RunImport`), importers in Leads and Contacts.
- Files go on the private disk.
- Depends on: [TASK-0054](TASK-0054-lead-capture-manual-entry.md), [TASK-0061](TASK-0061-duplicates-merge.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.

## Outcome
