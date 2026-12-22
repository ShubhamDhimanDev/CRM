---
id: TASK-0078
title: Build the contact merge page
type: task
status: backlog
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [59]
depends_on: [TASK-0061, TASK-0068]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, contacts, merge, ui]
---

# TASK-0078: Build the contact merge page

## Description

Plan row #59. Show likely duplicates and merge two contacts.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #59. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #16.

## Acceptance criteria

- [ ] The contact page shows likely duplicates when there are any.
- [ ] The merge page shows both contacts side by side; the user picks the surviving contact and, per field, which value to keep.
- [ ] It says what moves (deals, timeline, tasks) before the user confirms; after merging it opens the surviving contact.

## Implementation notes

- Files/areas: `resources/js/pages/contacts/`.
- Depends on: [TASK-0061](TASK-0061-duplicates-merge.md), [TASK-0068](TASK-0068-contacts-ui.md).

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
