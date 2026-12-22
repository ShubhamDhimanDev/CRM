---
id: TASK-0061
title: Build duplicate detection and contact merge
type: task
status: backlog
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [58]
depends_on: [TASK-0049, TASK-0051, TASK-0052, TASK-0053]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, contacts, merge, backend]
---

# TASK-0061: Build duplicate detection and contact merge

## Description

Plan row #58. Find likely duplicate contacts and merge two of them. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#duplicates-and-merge-16).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #58. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #16.

## Acceptance criteria

- [ ] `DuplicateCandidates(contact)` returns contacts with the same normalised email or E.164 phone that the user may see.
- [ ] `MergeContacts(survivor, loser, choices)` locks both rows (lower id first), applies the chosen field values, and calls every `ContactMergeParticipant`: Pipelines moves deals, Activities moves timeline entries and tasks.
- [ ] Tags and custom field values are merged (survivor wins on conflict); the loser gets `merged_into_id` and is soft-deleted; an old link to it redirects to the survivor.
- [ ] The merge is audited with both records' values, recorded on the timeline (`contacts.merged`) and dispatches `ContactsMerged`.
- [ ] Merging needs `contacts.contact.merge` and update access to both contacts.

## Implementation notes

- Files/areas: `app/Modules/Contacts/Actions/MergeContacts.php`, participants in Pipelines and Activities.
- Depends on: [TASK-0049](TASK-0049-contacts-backend.md), [TASK-0051](TASK-0051-deals-backend.md), [TASK-0052](TASK-0052-timeline-backend.md), [TASK-0053](TASK-0053-tasks-backend.md).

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
