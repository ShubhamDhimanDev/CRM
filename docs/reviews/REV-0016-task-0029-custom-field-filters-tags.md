---
id: REV-0016
title: QA review - TASK-0029 Custom field filters, document fields and tags
type: review
kind: qa
status: open
verdict: GO WITH FOLLOW-UPS
owner: qa-lead
created: 2026-12-18
updated: 2026-12-21
related:
    [TASK-0029, PLAN-0001, REQ-0001, ADR-0006, ADR-0007, DES-0005, REV-0009]
tags: [m0, platform, custom-fields, tags]
---

# REV-0016: QA review - TASK-0029 Custom field filters, document fields and tags

## Scope

[TASK-0029](../tasks/TASK-0029-custom-field-filters-tags.md), checked against
[DES-0005](../designs/DES-0005-custom-fields-tags-saved-views.md) ("Value
storage and query notes", "Custom field service and rules", "Tags", "Query
pipeline"). The change was uncommitted on `dev` (last commit `f5a93b0`),
next to four other tasks.

- `app/Modules/Platform/Queries/{CustomFieldQuery,TagSearch}.php`,
  `CustomFieldDefinitions::documentValues()`
- `app/Modules/Platform/Contracts/Concerns/{HasTags,TagValidationRules}.php`,
  the new scopes in `HasCustomFields`, the tag rule in `RecordTypeRegistry`
- `app/Modules/Platform/Models/Tag.php` and
  `Actions/{SyncRecordTags,RenameTag,SetTagColour,MergeTags,DeleteTag}.php`
- Tests: `CustomFieldQueryTest`, `CustomFieldDocumentValuesTest`,
  `SyncRecordTagsTest`, `TagManagementTest`, `RecordTypeRegistryTest`

**Not checked:** nothing ran on MySQL 8 (no server on this machine, Docker
not running). Statements about MySQL come from the SQL Laravel generates with
its MySQL grammar and from InnoDB's documented behaviour. Index use was read
from the SQL and the migrations, not from `EXPLAIN`.

## Checks run

| Check                       | Command                                                                                                                   | Result                                                                                                 |
| --------------------------- | ------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------ |
| Targeted tests              | `php artisan test --compact` on the Integrations folder, the five Platform test files above and `tests/Unit/Architecture` | 195 passed (680 assertions); shared run with [REV-0017](REV-0017-task-0031-integration-connections.md) |
| Full gate                   | `composer ci:check`                                                                                                       | Not rerun by QA. The main session reports 1392 tests passed and all checks clean                       |
| Probes (temporary, deleted) | 12 probe cases in `tests/Feature/QaProbeFields/`                                                                          | Results below                                                                                          |

## Probe results

**Holds up**

- **Injection:** text with `%`, `_`, `!`, a backslash and quotes is bound and
  escaped. Malformed numbers, dates, field keys and sort directions are
  refused.
- **Visibility:** in the generated SQL every filter is an `and exists (...)`
  next to the bracketed `OR` group, and the cursor condition is bracketed, so
  none of them escapes the visibility filter.
- **MySQL SQL by reading:** `LIKE ? ESCAPE '!'`, the `CAST(... AS DECIMAL(20, 6))`
  comparisons and the cursor expressions are valid MySQL 8. Filters probe the
  unique (`field_id`, `entity_id`) index.
- **Cursor pagination:** 60 records with ties, gaps and negative numbers, four
  field types, both directions, walked forwards and backwards: same order as
  the unpaginated query, no row lost or repeated. Empty values come last.
- **Documents:** `documentValues()` returned only the flagged field, and
  nothing after that field was archived.
- **Tag names:** case, repeated spaces, non-breaking and zero-width spaces fold
  into one tag.

## Findings

| #   | Severity | Finding                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      | Location                                                                   | Owner                   | Fix task         | Status   |
| --- | -------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------- | ----------------------- | ---------------- | -------- |
| 1   | Major    | Merging or deleting a tag can loop forever on MySQL. Each loop reads "the next rows" with a plain select and relies on its own write to shrink the result. Under REPEATABLE READ, a row that another request detached after the first select stays visible to the select but is not affected by the write, so the same ids return on every pass, with the tag rows locked. Proven on SQLite with triggers that make the write affect no rows (a stand-in for that snapshot): all three loops were still running after 300 queries. Not reproduced on MySQL. Fix: page by `id > last id`, or read the ids with `lockForUpdate()`; add a test that the loops end when a write affects no rows. | `app/Modules/Platform/Actions/MergeTags.php:53`, `:59`; `DeleteTag.php:36` | backend-developer       | TASK-0029        | resolved |
| 2   | Minor    | Criterion 1 asks for a MySQL run, which is still open. It should cover the filters, the cursor sort, tag creation from two connections and finding 1.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        | `CustomFieldQueryTest`, `SyncRecordTagsTest`, `TagManagementTest`          | tester, devops-engineer | - (PM to assign) | open     |
| 3   | Minor    | Tagging a record while that tag is being merged or deleted gives a server error. Only a unique violation is turned into the "changed by someone else" message; a foreign key violation is not. Proven by deleting the tag between the lookup and the insert: `QueryException`.                                                                                                                                                                                                                                                                                                                                                                                                               | `app/Modules/Platform/Actions/SyncRecordTags.php:293`                      | backend-developer       | - (PM to assign) | resolved |
| 4   | Minor    | Two simultaneous tag saves on one record mix, and the audit entry is wrong. Proven by interleaving: replacing the tags with `c` left `c` and `z`, while the audit entry says the record ended with `c` only. Fix: lock the record row before reading its tags.                                                                                                                                                                                                                                                                                                                                                                                                                               | `app/Modules/Platform/Actions/SyncRecordTags.php:109`                      | backend-developer       | - (PM to assign) | resolved |
| 5   | Minor    | A custom field sort breaks other filters that use an unqualified `id` or `created_at`, because the joined value table has the same columns. Proven: `ambiguous column name`. Fix: join a subquery with only `entity_id` and the value, or state the rule where the list registry is built and test it there.                                                                                                                                                                                                                                                                                                                                                                                 | `app/Modules/Platform/Queries/CustomFieldQuery.php:184`                    | backend-developer       | - (PM to assign) | resolved |
| 6   | Minor    | No test combines `visibleTo()` with custom field and tag filters and a custom field sort. The SQL is right today; a test should keep it so.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  | `tests/Feature/Modules/Platform/CustomFieldQueryTest.php`                  | tester                  | - (PM to assign) | resolved |

**Notes, no action now**

- "é" typed as one character and as "e" plus an accent make two tags.
- On MySQL a cursor compares a decimal with a string as floating point, so
  number sorts could skip a row only between values that differ beyond about
  15 digits.

## Deviations from DES-0005

- **Merge and delete are not "queued when large": acceptable for now.** On
  in-memory SQLite, merging a tag on 50,000 records (the S1 volume) took 2.6
  seconds and deleting one 0.8 seconds. Nothing calls either Action yet.
  Measure it on MySQL before tag management gets a page
  ([TASK-0030](../tasks/TASK-0030-custom-fields-tags-ui.md) or later).
- **Operator meanings.** DES-0005 leaves them open. "Is not" and "has none
  of" include records without a value, and "last/next N days" counts today as
  one of the N days, in the install time zone. QA recommends accepting both
  and writing them into DES-0005; the user or `software-architect` decides.
- The nullable actor, the separate `platform.tag.created` entry and the extra
  `key` in `documentValues()` are fine.

## Acceptance criteria coverage (QA)

| Criterion                                                                   | Code                                            | Test                                      | Status                                    |
| --------------------------------------------------------------------------- | ----------------------------------------------- | ----------------------------------------- | ----------------------------------------- |
| A query helper filters and sorts by custom fields (SQLite tests; MySQL run) | `CustomFieldQuery`, scopes in `HasCustomFields` | `CustomFieldQueryTest`                    | Met on SQLite; MySQL run open (finding 2) |
| "Show on documents" fields are returned by one method                       | `CustomFieldDefinitions::documentValues()`      | `CustomFieldDocumentValuesTest`           | Met                                       |
| Records can be tagged and untagged; tags are shared; lists filter by tag    | `HasTags`, `SyncRecordTags`, `TagSearch`        | `SyncRecordTagsTest`, `TagManagementTest` | Met (findings 3, 4)                       |
| Tag and field definition changes are audited                                | The five tag Actions; TASK-0028 Actions         | `SyncRecordTagsTest`, `TagManagementTest` | Met, except under concurrency (finding 4) |

## Verdict

**GO WITH FOLLOW-UPS**, on the condition that finding 1 is fixed before the
commit. It is a small change, and no caller exists yet, so nothing is exposed
today. Findings 2-6 are follow-ups: 3-5 before the first list or tag screen
uses this code, and 2 before the M0 exit review.

QA left the task status at `in-review`; the main session moves it.

## Resolution log

- 2026-12-18 - Review written; findings 1-6 open.
- 2026-12-21 - backend-developer: findings 1 and 3-5 fixed, test for 6 added.
  Finding 2 (MySQL 8 run) stays open for TASK-0040. Main session: checked the fixes and reran the gate, 1508 tests pass.
