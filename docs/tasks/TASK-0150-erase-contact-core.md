---
id: TASK-0150
title: Build the erasing of a contact and its audit entries
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [127]
depends_on: [TASK-0149]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, DES-0003, DES-0013]
tags: [m4, contacts, privacy, backend]
---

# TASK-0150: Build the erasing of a contact and its audit entries

## Description

Plan row #127. The Contacts and Platform part: the permission, `erased_at`, the action with its registry of participants, removing values from the audit log, and the daily job for deleted and merged contacts. See [DES-0013](../designs/DES-0013-erase-personal-data.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M4, plan row #127. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md).

## Acceptance criteria

- [x] Erasing removes the details of the contact and of the contacts merged into it, all or nothing.
- [x] The audit log keeps event, time and staff member of these records, but no name or value; nothing else can change an entry.
- [x] An erased contact cannot be changed or used, and appears in no list, search or duplicate check.
- [x] Contacts deleted or merged more than 30 days ago are erased by the daily job.
- [x] Only users with the new permission can erase, after confirming their password.

## Implementation notes

- Files/areas: `app/Modules/Contacts`, `app/Modules/Platform`.
- Depends on: [TASK-0149](TASK-0149-design-erase-personal-data.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager after the user decided that 1.0.0 erases personal data; status `backlog`.
- 2026-12-26 - main session - the user approved DES-0013. Built: `contacts.erased_at`, the permission `contacts.contact.erase`, `EraseContact` with its participants, `EraseRecordTraces`, `ScrubAuditEntries`, `EnsureContactNotErased`, `ContactErased` and the daily command `contacts:erase-deleted`. Erased contacts are left out of lists, searches and duplicate checks.
- 2026-12-26 - main session - Pint, 1618 tests (7112 assertions), PHPStan, tsc, vp check and the production build pass. A throwaway test erased a contact with records in every module and then searched every table for the name, phone number and IP address. Not tried on MySQL. Tests are postponed by the user and listed on [TASK-0043](TASK-0043-foundation-test-audit.md); status `in-review`.

## Outcome

A contact can be erased for good, all or nothing. Contacts deleted or merged more than 30 days ago are erased every night.
