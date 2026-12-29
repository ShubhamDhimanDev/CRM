---
id: TASK-0260
title: Build companies with contacts and vehicles
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: []
created: 2026-12-29
updated: 2026-12-29
related: [REQ-0001, DES-0026]
tags: [contacts, companies, vehicles]
---

# TASK-0260: Build companies with contacts and vehicles

## Description

Part of feature #23 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md):
companies with their contacts and what they own. The design is
[DES-0026](../designs/DES-0026-company-accounts-assets-credit-terms.md).

## Acceptance criteria

- [x] A company has contacts, vehicles, custom fields and tags, and is found by name, business number and registration.
- [x] A role sees and changes only its companies; whoever sees a contact sees its company.
- [x] A deal says which vehicles of the company it is about.
- [x] What assets are called is a setting; the mobile service pack calls them vehicles.
- [x] Merging, erasing and deleting contacts keep the company right.
- [x] Claude can do the same as the pages.

## Implementation notes

- Files/areas: `app/Modules/Contacts/`, `app/Modules/Pipelines/Access/`, `resources/js/pages/contacts/companies/`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-29 - backend-developer - built; status `in-review`. The whole suite ran on MariaDB 10.11 (2,893 tests) and, before the new tests, on SQLite (2,853 tests); the few failures were in tests, and those pass since they were fixed.

## Outcome

Waiting for review. Tests: `CompanyTest`, `CompanySearchTest` and `RecordToolsTest`. The pages were looked at in a browser, 390 px and
1440 px wide, light and dark.
