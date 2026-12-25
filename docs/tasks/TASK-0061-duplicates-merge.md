---
id: TASK-0061
title: Build duplicate detection and contact merge
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [58]
depends_on: [TASK-0049, TASK-0051, TASK-0052, TASK-0053]
created: 2026-12-22
updated: 2026-12-23
related: [REQ-0001, DES-0007]
tags: [m1, contacts, merge, backend]
---

# TASK-0061: Build duplicate detection and contact merge

## Description

Plan row #58. Find likely duplicate contacts and merge two of them. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#duplicates-and-merge-16).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #58. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #16.

## Acceptance criteria

- [x] `DuplicateCandidates(contact)` returns contacts with the same normalised email or E.164 phone that the user may see.
- [x] `MergeContacts(survivor, loser, choices)` locks both rows (lower id first), applies the chosen field values, and calls every `ContactMergeParticipant`: Pipelines moves deals, Activities moves timeline entries and tasks.
- [x] Tags and custom field values are merged (survivor wins on conflict); the loser gets `merged_into_id` and is soft-deleted; an old link to it redirects to the survivor.
- [x] The merge is audited with both records' values, recorded on the timeline (`contacts.merged`) and dispatches `ContactsMerged`.
- [x] Merging needs `contacts.contact.merge` and update access to both contacts.

## Implementation notes

- Files/areas: `app/Modules/Contacts/Actions/MergeContacts.php`, participants in Pipelines and Activities.
- Depends on: [TASK-0049](TASK-0049-contacts-backend.md), [TASK-0051](TASK-0051-deals-backend.md), [TASK-0052](TASK-0052-timeline-backend.md), [TASK-0053](TASK-0053-tasks-backend.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-23 - main session - moved to `todo`: its dependencies are built (in review or done).
- 2026-12-23 - main session - started (chosen by the user); built the duplicate lookup, the merge with its participants, its address and the redirect of old links. DES-0007 amended.
- 2026-12-23 - main session - 4 throwaway tests (78 assertions: fields, custom fields, tags, deals, timeline, tasks, deleted ones and earlier merges move; the audit entry has the values of both; phone numbers keep their country; refusals; who sees which duplicates and who may merge) passed and were deleted. All 1583 existing tests passed; PHPStan, Pint and the build clean. No kept tests and no QA (postponed by the user; listed on TASK-0043); the locks were not tried on MySQL. Moved to `in-review`.

## Outcome

- `DuplicateCandidates` finds contacts with the same email or phone number, says which of the two matches, and shows only contacts the user may see (at most 20 per email and per number).
- `MergeContacts` keeps the survivor's values. Name, email, phone, address and owner can each be taken from the other contact, and so can every custom field; what the survivor does not have is filled in from the other. Tags are combined.
- Deals, timeline entries and tasks move, deleted ones too. The survivor's timeline says "Merged with <contact>", and the audit log keeps the values both had.
- `POST /contacts/{contact}/merge` needs `contacts.contact.merge` (Admin and Manager by default) and edit access to both contacts. A link to a merged contact opens the survivor.
- `ContactMergeParticipant` also counts what would move, for the merge page (TASK-0078).
- **Open points:** a merge cannot be undone. There is no page for it yet (TASK-0078). A lead form that names no existing contact by email or phone still makes a new one, as before.
