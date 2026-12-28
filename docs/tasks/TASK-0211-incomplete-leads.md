---
id: TASK-0211
title: Make leads of forms that visitors did not finish
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: []
created: 2026-12-28
updated: 2026-12-28
related: [REQ-0001, DES-0021]
tags: [leads, forms, privacy]
---

# TASK-0211: Make leads of forms that visitors did not finish

## Description

Feature #4 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). Design: [DES-0021](../designs/DES-0021-lead-scoring-incomplete-leads.md).

## Acceptance criteria

- [x] A form that was left with an email address or phone number becomes a lead marked as not finished.
- [x] Nothing is sent or kept without the visitor's yes, and a form asks only when it is switched on.
- [x] Finishing the form leaves one lead, without the mark.
- [x] The privacy guide says what is kept.
- [ ] Tried on the test server.

## Implementation notes

- Files/areas: in `app/Modules/Leads`: `Actions/KeepUnfinishedForm.php`, `Actions/TakeInUnfinishedForms.php`; `resources/js/embed/lead-form.js`; tests in `tests/Feature/Modules/Leads/UnfinishedFormsTest.php`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-28 - main session - created and built. Tried in a browser with a form on another website: no request left the page before the box was ticked.

## Outcome

_Filled in when done or cancelled._
