---
id: TASK-0082
title: Write the M1 tests: visibility, dedupe and assignment edge cases
type: task
status: backlog
owner: tester
priority: high
plan: PLAN-0001
plan_rows: [67]
depends_on: [TASK-0046, TASK-0047, TASK-0048, TASK-0049, TASK-0050, TASK-0051, TASK-0052, TASK-0053, TASK-0054, TASK-0055, TASK-0056, TASK-0057, TASK-0058, TASK-0059, TASK-0060, TASK-0061, TASK-0062, TASK-0063, TASK-0064, TASK-0065, TASK-0066, TASK-0067, TASK-0068, TASK-0069, TASK-0070, TASK-0071, TASK-0072, TASK-0073, TASK-0074, TASK-0075, TASK-0076, TASK-0077, TASK-0078, TASK-0079, TASK-0080, TASK-0081]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, m1-tests]
---

# TASK-0082: Write the M1 tests: visibility, dedupe and assignment edge cases

## Description

Plan row #67. Prove that no list, search or export leaks records, and cover the hard cases of dedupe and assignment. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#authorization--tenancy) (Tests).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #67. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #16, #17, #64.

## Acceptance criteria

- [ ] `own` and `team` isolation is tested on the deal list, board, contact list, task list, quick search and both exports.
- [ ] Dedupe: email vs phone match to different contacts, the dedupe window, the same external id twice, a contact with only a phone.
- [ ] Assignment: round-robin with deactivated users, two leads at the same time, no matching rule, no default owner.
- [ ] The postponed M0 tests on TASK-0043 that M1 code relies on are written if TASK-0043 has not done them.

## Implementation notes

- Files/areas: `tests/Feature/`.
- Depends on every M1 build task (TASK-0046 to TASK-0081).
- Depends on: [TASK-0046](TASK-0046-contacts-pipelines-modules-schema.md), [TASK-0047](TASK-0047-leads-activities-import-schema.md), [TASK-0048](TASK-0048-list-framework-saved-views.md), [TASK-0049](TASK-0049-contacts-backend.md), [TASK-0050](TASK-0050-pipelines-stages-backend.md), [TASK-0051](TASK-0051-deals-backend.md), [TASK-0052](TASK-0052-timeline-backend.md), [TASK-0053](TASK-0053-tasks-backend.md), [TASK-0054](TASK-0054-lead-capture-manual-entry.md), [TASK-0055](TASK-0055-board-backend-move-stage.md), [TASK-0056](TASK-0056-won-lost-reopen-lost-reasons.md), [TASK-0057](TASK-0057-search-providers-quick-search.md), [TASK-0058](TASK-0058-attribution-channels-service-areas.md), [TASK-0059](TASK-0059-form-capture-endpoint-spam.md), [TASK-0060](TASK-0060-embed-script-form-sources.md), [TASK-0061](TASK-0061-duplicates-merge.md), [TASK-0062](TASK-0062-auto-assignment-engine.md), [TASK-0063](TASK-0063-meta-connection-webhook.md), [TASK-0064](TASK-0064-meta-lead-fetch-mapping.md), [TASK-0065](TASK-0065-csv-import.md), [TASK-0066](TASK-0066-csv-export.md), [TASK-0067](TASK-0067-new-lead-alert.md), [TASK-0068](TASK-0068-contacts-ui.md), [TASK-0069](TASK-0069-pipelines-admin-ui.md), [TASK-0070](TASK-0070-deals-list-ui.md), [TASK-0071](TASK-0071-deal-page-forms-ui.md), [TASK-0072](TASK-0072-board-page-ui.md), [TASK-0073](TASK-0073-board-drag-drop-ui.md), [TASK-0074](TASK-0074-won-lost-dialogs-lost-reasons-ui.md), [TASK-0075](TASK-0075-timeline-ui.md), [TASK-0076](TASK-0076-tasks-ui.md), [TASK-0077](TASK-0077-lead-sources-admin-ui.md), [TASK-0078](TASK-0078-merge-ui.md), [TASK-0079](TASK-0079-assignment-rules-ui.md), [TASK-0080](TASK-0080-ad-platform-connection-ui.md), [TASK-0081](TASK-0081-import-export-ui.md).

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
