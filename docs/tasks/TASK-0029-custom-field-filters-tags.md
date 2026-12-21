---
id: TASK-0029
title: Add custom field filtering, document fields and tags
type: task
status: done
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [25]
depends_on: [TASK-0028]
created: 2026-12-10
updated: 2026-12-21
related: [REQ-0001, ADR-0006, ADR-0007]
tags: [m0, platform, custom-fields, tags]
---

# TASK-0029: Add custom field filtering, document fields and tags

## Description

Second half of plan row #25. Add filtering and sorting by custom fields, the "show on documents" flag, and tags.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #25. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #20.

## Acceptance criteria

- [ ] A query helper filters and sorts any custom-field-enabled model by its custom fields (tests on SQLite; MySQL run via Sail). _Built and passing on SQLite; the MySQL run is still open._
- [x] Fields flagged "show on documents" are returned by one method for later PDF use.
- [x] Records can be tagged and untagged; tags are shared per install; lists filter by tag (tests).
- [x] Tag and field definition changes are audited.

## Implementation notes

- Files/areas: `app/Modules/Platform/` (custom fields, tags, queries), `tests/Feature/Modules/Platform/`.
- Depends on: [TASK-0028](TASK-0028-custom-field-definitions-values.md).
- Plan row #25 is split into TASK-0028 and this task.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP; this task's files)
- [ ] `npm run check` / `npm run types:check` clean (frontend) - not applicable, backend only
- [x] Reviewed ([REV-0016](../reviews/REV-0016-task-0029-custom-field-filters-tags.md))

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-17 - main session - unblocked: all dependencies `done`; moved to `todo`.
- 2026-12-18 - backend-developer - started; moved to `in-progress`.
- 2026-12-18 - backend-developer - built the custom field query helper, `documentValues()` and tags; moved to `in-review`. `php artisan test --compact tests/Feature/Modules/Platform tests/Unit`: 1148 passed (3532 assertions). Pint run on this task's files only (shared checkout). `composer types:check`: 4 errors, all in TASK-0027 and TASK-0031 files, none in this task's. MySQL run **not done** (no MySQL or Sail on this machine).
- 2026-12-21 - backend-developer - fixed [REV-0016](../reviews/REV-0016-task-0029-custom-field-filters-tags.md) findings 1, 3, 4 and 5 and added the test asked for in finding 6. The tests for 1, 3, 4 and 5 failed before the fixes. This task's six test files: 125 passed (267 assertions). `php artisan test --compact tests/Feature/Modules/Platform tests/Unit`: 1201 passed (3704 assertions); an earlier run had 17 failures in install, upgrade, pack and `Clock` tests while other sessions were editing those files. `composer types:check`: 0 errors. Pint run on this task's files only. MySQL run (finding 2) still **not done**, so the row locks are only checked as generated SQL.
- 2026-12-21 - main session - moved to `done` on QA verdict GO WITH FOLLOW-UPS (REV-0016) after the findings were fixed; main session reran the gate: 1508 tests pass, static analysis, style and type checks clean. The MySQL 8 part of criterion 1 stays open for TASK-0040.

## Outcome

No routes, pages or migrations: the `tags` and `taggables` tables came with TASK-0014.

**Custom field filters and sorting**

- `app/Modules/Platform/Queries/CustomFieldQuery.php`: `filter()` and `sort()`;
  on models as the `whereCustomField()` and `orderByCustomField()` scopes of
  `HasCustomFields`.
- One custom field sort per query. It adds the attributes `cf_sort_empty` and
  `cf_sort_value` to each row. The joined columns all start with `cf_sort_`, so
  conditions on an unqualified `id` or `created_at` keep working.

**Document fields**

- `Contracts\CustomFields::documentValues(Model)` returns
  `list<{key, label, value}>`, formatted, in layout order. It leaves out archived
  fields, empty values and record types without `onDocuments`.

**Tags**

- `Models/Tag.php`, `Database/Factories/TagFactory.php`, `Queries/TagSearch.php`,
  `Contracts/Concerns/{HasTags,TagValidationRules}.php`,
  `Actions/{SyncRecordTags,RenameTag,SetTagColour,MergeTags,DeleteTag}.php`.
- The record type registry now refuses `tags: true` on a model without `HasTags`.
- `SyncRecordTags` locks the record row, then the tags it uses. A tag deleted or
  merged meanwhile gives a validation error on `tags`. A caller with its own
  transaction must lock the record before reading anything else.
- Audit events: `<entity>.tags_changed`, `platform.tag.created`, `.renamed`,
  `.colour_changed`, `.merged`, `.deleted`.

Callers authorise: the record type's update permission to tag a record,
`platform.tag.update` to manage tags.

**Tests:** `CustomFieldQueryTest`, `CustomFieldDocumentValuesTest`,
`SyncRecordTagsTest`, `TagManagementTest`, `TagConcurrencyTest`; additions to `RecordTypeRegistryTest`
and `CustomFieldValuesAccessTest`.

**Deviations from DES-0005**

- `MergeTags` and `DeleteTag` work in chunks but always run synchronously in one
  transaction; "queued when large" is not built.
- `SyncRecordTags` takes a nullable actor (the design has `User $actor`), like
  `SaveCustomFieldValues`.
- Creating a tag while tagging is audited on its own.
- `documentValues()` also returns `key`.

**Open**

- Run the new tests on MySQL 8.
- Confirm the operator meanings the design leaves open: "is not" and "has none of"
  include records without a value; "last N days" and "next N days" count today as
  one of the N days.
- [REV-0009](../reviews/REV-0009-task-0028-custom-field-definitions.md) finding 7
  (record type alias differing from the morph alias) is still open and would also
  affect filters and tags.
