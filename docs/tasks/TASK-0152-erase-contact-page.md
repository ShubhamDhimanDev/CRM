---
id: TASK-0152
title: Build the page to erase a contact
type: task
status: in-review
owner: frontend-developer
priority: high
plan: PLAN-0001
plan_rows: [129]
depends_on: [TASK-0151]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, DES-0003, DES-0013]
tags: [m4, contacts, privacy, frontend]
---

# TASK-0152: Build the page to erase a contact

## Description

Plan row #129. The page that shows what is open, what goes and what stays, asks for the name of the contact, and afterwards lists what is left to do outside the CRM. Updates the privacy guide. See [DES-0013](../designs/DES-0013-erase-personal-data.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M4, plan row #129. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md).

## Acceptance criteria

- [x] The page shows open business, counts and possible duplicates before erasing.
- [x] Nothing is erased without the password and the typed name.
- [x] The page of an erased contact shows the date and the documents that stay.
- [x] The privacy guide has the new steps.
- [ ] Works at 360 px width and with the keyboard only.

## Implementation notes

- Files/areas: `resources/js/pages/contacts/`, [privacy guide](../guides/privacy-and-personal-data.md).
- Depends on: [TASK-0151](TASK-0151-erase-records-of-contact.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager after the user decided that 1.0.0 erases personal data; status `backlog`.
- 2026-12-26 - main session - built the pages `contacts/erase` and `contacts/erased`, the button on the contact page, and the new steps in the privacy guide. Pint, 1618 tests (7112 assertions), PHPStan, tsc, vp check and the production build pass. Not opened in a browser, so the last criterion stays open. Tests are postponed by the user and listed on [TASK-0043](TASK-0043-foundation-test-audit.md); status `in-review`.

## Outcome

The page shows what is open, what goes, what stays and what is left to do outside the CRM, and asks for password and name.
