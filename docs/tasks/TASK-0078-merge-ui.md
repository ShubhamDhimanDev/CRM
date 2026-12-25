---
id: TASK-0078
title: Build the contact merge page
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [59]
depends_on: [TASK-0061, TASK-0068]
created: 2026-12-22
updated: 2026-12-23
related: [REQ-0001, DES-0007]
tags: [m1, contacts, merge, ui]
---

# TASK-0078: Build the contact merge page

## Description

Plan row #59. Show likely duplicates and merge two contacts.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #59. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #16.

## Acceptance criteria

- [x] The contact page shows likely duplicates when there are any.
- [x] The merge page shows both contacts side by side; the user picks the surviving contact and, per field, which value to keep.
- [x] It says what moves (deals, timeline, tasks) before the user confirms; after merging it opens the surviving contact.

## Implementation notes

- Files/areas: `resources/js/pages/contacts/`.
- Depends on: [TASK-0061](TASK-0061-duplicates-merge.md), [TASK-0068](TASK-0068-contacts-ui.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-23 - main session - moved to `todo`: its dependencies are built (in review).
- 2026-12-23 - main session - started (chosen by the user); built the duplicates on the contact page and the merge page with its address, `GET /contacts/{contact}/merge/{other}`. DES-0007 amended.
- 2026-12-23 - main session - a throwaway test of both pages (who sees what, the counts, a merge, the redirects afterwards) and a script for the comparison of the values passed and were deleted or never committed. All 1583 existing tests passed; PHPStan, Pint, `vp check`, `tsc` and the build clean. Not opened in a browser, no kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`.

## Outcome

- The contact page lists possible duplicates the user may see, says whether the email, the phone number or both match, and offers "Compare and merge" when the user may merge the two.
- The merge page shows both contacts side by side: which one stays, and name, email, phone, address, owner and every custom field with a choice where the two differ. Until the user chooses, the value of the contact that stays is selected, or the other's when it has none; switching the contact that stays keeps the choices made.
- Tags are shown together, because both contacts' tags stay. "What happens" counts the deals, timeline entries and tasks that move and says that a merge cannot be undone.
- After merging, the surviving contact opens; the address of the comparison leads there too.
- **Open points:** the page is reached only from a possible duplicate, so two contacts with different emails and phone numbers cannot be chosen for a merge yet (their address works when typed).
