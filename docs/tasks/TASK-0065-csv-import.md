---
id: TASK-0065
title: Build CSV import of leads and contacts
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [64]
depends_on: [TASK-0054, TASK-0061]
created: 2026-12-22
updated: 2026-12-23
related: [REQ-0001, DES-0007, DES-0008]
tags: [m1, import, backend]
---

# TASK-0065: Build CSV import of leads and contacts

## Description

Part 1 of 2 of plan row #64 (size L). Import a CSV of leads or contacts in the background with a report. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#lists-record-types-and-exports) (Importers).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #64. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #14.

## Acceptance criteria

- [x] `StartImport` accepts a CSV up to 20 MB and 50,000 rows, shows a 20-row preview and saves the column mapping and options (source, pipeline, default owner, update existing contacts).
- [x] `RunImport` runs on the `imports` queue in chunks of 500 rows, each row in its own transaction; `processed_rows` lets a retried run resume where it stopped.
- [x] The `leads.deals` importer goes through `CaptureLead` with the `import` source, so duplicates follow #16; the `contacts.contacts` importer uses `FindOrCreateContact`.
- [x] A report CSV lists created, updated and rejected rows with reasons; only the user who started the run can download it, through a temporary signed URL.
- [x] Imports need `leads.import.run` and are audited with counts. (Changed: importing contacts has its own permission, `contacts.contact.import`.)

## Implementation notes

- Files/areas: `app/Modules/Platform/` (`Importer` contract, `StartImport`, `RunImport`), importers in Leads and Contacts.
- Files go on the private disk.
- Depends on: [TASK-0054](TASK-0054-lead-capture-manual-entry.md), [TASK-0061](TASK-0061-duplicates-merge.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-23 - main session - from TASK-0067: imported leads send no new-lead alert, whoever owns them. Decide here whether an owner gets one message per import instead.
- 2026-12-23 - main session - moved to `todo`: its dependencies are built (in review).
- 2026-12-23 - main session - from TASK-0066: an exported file starts with a byte order mark, and texts such as `+61412345678` have an apostrophe in front. Remove both on import, so that an exported file can be read again. The report file can use the same disk, signed link and cleanup as exports.
- 2026-12-23 - main session - started (chosen by the user); built the import framework in Platform, the leads and contacts importers, the report, the notification and the daily cleanup. DES-0007 and DES-0008 amended.
- 2026-12-23 - main session - decided on the question from TASK-0067: owners get no message about imported leads; the user who ran the import gets one with the counts and the report.
- 2026-12-23 - main session - 9 throwaway tests passed and were deleted: every kind of result for both importers, wrong mappings and options, refused files, 1,100 rows in three jobs with each row once, technical failures, going on after a failure, cancelling, the report for its user only, and the cleanup. Importing a lead took 13 to 16 ms and 26 queries, so 10,000 take about 3 minutes (local SQLite). Two existing tests that list every notification type got the new one; all 1583 tests passed, PHPStan, Pint, `tsc` and the build clean. Not tried on MySQL, with a real worker or with a file saved by Excel; no kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`.

## Outcome

- **Steps:** `POST /imports` stores a file, `GET /imports/{run}` gives the first 20 rows with a suggested mapping, `PUT /imports/{run}` starts it, and `cancel`, `resume` and `report` go with it. The pages `imports/index` and `imports/show` do not exist yet (TASK-0081), so opening them in a browser fails until then.
- **Files:** CSV with commas, semicolons or tabs, in UTF-8 or as Excel writes it on Windows; up to 20 MB, 50,000 rows and 200 columns. A file exported by the CRM can be imported again.
- **Matching:** a contact with the same email, else the same phone number, only gains details it does not have. Rows of existing contacts can be rejected instead (contacts only). Repeated leads of one contact join its recent open deal, as with any other lead.
- **Rejected rows:** a wrong email, value, priority, date or option, or a missing required field, rejects the row with the reason. The report repeats the whole row, so it can be corrected and imported again.
- **Owner:** the user chosen for the import, who also gets the new contacts; without one the assignment rules decide for leads, and contacts have no owner.
- **Running:** a job handles at most 500 rows or 30 seconds and queues the next one, so other work gets its turn on a single worker. A row that fails three times for a technical reason is rejected; two in a row stop the import, which can then go on where it stopped.
- **Cleanup:** `platform:prune-imports` deletes the file and the report 7 days after the end, daily at 03:00; the run stays as a record.
- **How to add an importer:** implement `Platform\Contracts\Importer` and register the class in `ImporterRegistry`.
- **Open points:**
    - PHP and the web server must allow uploads of 20 MB (`upload_max_filesize`, `post_max_size`; nginx `client_max_body_size`); PHP allows 2 MB by default.
    - The web and worker servers must share the private disk, and it must be a local folder.
    - The stage and the original date of a lead cannot be imported.
    - Imported leads dispatch the same events as others. Automation rules on new leads (M3) have to leave them out, or an import could message thousands of customers.
