---
id: DES-0005
title: Custom fields, tags, saved views and the list registry
type: design
status: approved
owner: software-architect
area: cross-cutting
created: 2026-12-10
updated: 2026-12-22
related:
    [
        TASK-0006,
        REQ-0001,
        PLAN-0001,
        DES-0001,
        DES-0002,
        DES-0003,
        ADR-0004,
        ADR-0006,
        ADR-0007,
        ADR-0009,
        REV-0009,
        TASK-0048,
        TASK-0051,
    ]
amended_by: [REV-0009, TASK-0048, TASK-0051, TASK-0054]
superseded_by:
tags: [platform, custom-fields, tags, saved-views, lists, filters]
---

# DES-0005: Custom fields, tags, saved views and the list registry

> **Amended 2026-12-17 by [REV-0009](../reviews/REV-0009-task-0028-custom-field-definitions.md)
> (finding 6):** custom field definition changes are audited by the five
> definition Actions with `RecordAudit` (named events, explicit actor, one
> entry per reorder), not by the `RecordsAudit` model trait. Only those
> Actions write `custom_fields`. Details:
> [Amendment 2026-12-17: Auditing custom field definitions](#amendment-2026-12-17-auditing-custom-field-definitions).
>
> **Amended 2026-12-22 by [TASK-0054](../tasks/TASK-0054-lead-capture-manual-entry.md):**
> `SaveCustomFieldValues` and `saveCustomFields()` take `requiresAll` (default
> true). Lead capture passes false, so a lead missing a required field is kept.

## Context & goals

Designs the Platform-owned engines behind REQ-0001 #20 ("tags, custom fields
and saved views") for [TASK-0006](../tasks/TASK-0006-design-custom-fields-tags-views.md)
(first half of plan row #6). It also defines the **list registry** (columns
and filters contributed across modules) that
[DES-0001](DES-0001-module-map-phase-1.md) assigned to Platform and
[DES-0002](DES-0002-platform-settings-admin-registries.md) deferred to this
task, because saved views store list filters and columns.

Requirements carried in:

- Admins define fields per entity: text, number, date, select, multi-select,
  boolean; shown, validated and **filterable** (REQ-0001 #20 criterion).
- Fields flagged "show on documents" appear on quotes and invoices (#44).
- Packs seed fields (the first pack seeds vehicle-style fields) and
  extensions may add field types (ADR-0006 section 7).
- No JSON-path filtering; indexes must work on SQLite and MySQL 8 (ADR-0007).
- Every list honours `visibleTo` (ADR-0009, DES-0003); every change is
  audited (DES-0003).

Gates TASK-0014 (Platform migrations), TASK-0028/0029 (custom fields and
tags backend), TASK-0030 (custom fields UI), TASK-0042 (data table and saved
views UI) and plan row 54 (search and saved views backend).

## Decisions

| #   | Decision                                                                                                                                                                                                                                      | Why                                                                                                            |
| --- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- |
| C1  | **Typed EAV storage**: one row per (field, record) in `custom_field_values` with typed columns (`value_string`, `value_number`, `value_date`, `value_bool`); multi-select values in `custom_field_multi_values`, one row per selected option. | Filterable and sortable through ordinary composite indexes on both engines; no runtime DDL, no JSON paths.     |
| C2  | Rejected: JSON column on each entity (needs JSON-path filtering, ADR-0007); real columns added at runtime (`ALTER TABLE` on large MySQL tables from the admin UI); one table per type (more joins and code for no gain at S1-S3).             | -                                                                                                              |
| C3  | **Values carry no entity type column**: the field determines the entity, so `(field_id, entity_id)` is unique.                                                                                                                                | Smaller rows and indexes; no polymorphic mismatch possible.                                                    |
| C4  | **A field's `key` and `type` are immutable** once created; select options are stored by option `value` (slug), so labels can be renamed. Fields and options are archived, never deleted, in Phase 1.                                          | Imports, exports, packs, saved views and documents reference keys; archived values stay readable.              |
| C5  | **One record-type registry** (`RecordTypeRegistry`) declares which models support custom fields, tags and documents; custom fields, tags, lists and the audit viewer all read it.                                                             | One place for morph alias, label, model class and capabilities.                                                |
| C6  | **Custom field types are registry classes mapped onto a fixed set of storage columns and frontend input/display components.** Packs use registered types only; extensions may register new types without frontend code.                       | Extensible (ADR-0006) without a frontend plugin system in Phase 1.                                             |
| C7  | **One shared tag vocabulary** across all record types (polymorphic pivot), unique by lower-cased name.                                                                                                                                        | Matches "tags (shared, polymorphic)"; simple filtering.                                                        |
| C8  | **Lists are declared in a list registry**; filters and columns are addressed by stable keys (`stage`, `cf.<field_key>`, `tags`, `leads.channel`); saved views store only keys, operators and values (JSON, never queried).                    | Saved views survive refactors; modules (and extensions) contribute filters without touching the owning module. |
| C9  | **Saved views never widen access**: every list query applies `visibleTo` first; a shared view only shares the filter.                                                                                                                         | ADR-0009 visibility rule.                                                                                      |

## Domain model

```mermaid
erDiagram
    CUSTOM_FIELD ||--o{ CUSTOM_FIELD_VALUE : "single value per record"
    CUSTOM_FIELD ||--o{ CUSTOM_FIELD_MULTI_VALUE : "one row per selected option"
    TAG ||--o{ TAGGABLE : "attached to records"
    USER ||--o{ SAVED_VIEW : owns
    USER ||--o{ CUSTOM_FIELD : "created/updated by"
    USER ||--o{ TAG : "created by"
```

`CUSTOM_FIELD.entity`, `TAGGABLE.taggable_type` and `SAVED_VIEW.list_key`
point at registry entries (code), not tables.

## Database schema

> **2026-12-10 - database-engineer - schema reviewed:** confirmed the
> architect's draft (written to the DES-0003 conventions: FKs to `users` are
> `restrictOnDelete`, FK columns indexed explicitly, no DB enums or partial
> indexes, JSON only for unfiltered data, UTC). Non-behavioural
> corrections: dropped the redundant (`entity_id`, `field_id`) indexes on both
> value tables (every value query must include `field_id`, so the unique
> index serves it); `taggables` lookup index widened to (`taggable_type`,
> `taggable_id`, `tag_id`) so it covers the lookup; `tags.normalized_name` uses
> `utf8mb4_bin` on MySQL (the default `utf8mb4_unicode_ci` treats "cafe" and
> "café" as equal, SQLite does not); `position` columns get `default(0)`;
> added notes on date storage, SQLite decimals, NULL-safe custom-field
> sorting with cursor pagination, option value length, reserved column names,
> bulk tag operations and the index map. The placement of records without a
> value in a custom-field sort was a question for the user; the user decided
> "last in both directions" on 2026-12-10. Migrations follow in TASK-0014 (Platform module,
> `app/Modules/Platform/Database/Migrations`).

**Custom field definitions**

| Table           | Column                     | Type                      | Null | Index / FK                        | Notes                                                                                                                                               |
| --------------- | -------------------------- | ------------------------- | ---- | --------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| `custom_fields` | `id`                       | bigint unsigned increment | no   | PK                                |                                                                                                                                                     |
| `custom_fields` | `entity`                   | string(100)               | no   | unique (`entity`, `key`)          | Record-type alias, for example `pipelines.deal` (DES-0003 A9)                                                                                       |
| `custom_fields` | `key`                      | string(64)                | no   |                                   | Slug `[a-z][a-z0-9_]*`; immutable; used by packs, imports, saved views                                                                              |
| `custom_fields` | `label`                    | string(100)               | no   |                                   |                                                                                                                                                     |
| `custom_fields` | `type`                     | string(30)                | no   |                                   | Type registry key; immutable                                                                                                                        |
| `custom_fields` | `config`                   | json                      | yes  |                                   | Type settings: max length, min/max, decimals, date range, max selections                                                                            |
| `custom_fields` | `options`                  | json                      | yes  |                                   | Select types: list of `{value, label, colour, archived}`; `value` immutable, slug of at most 64 characters (fits `custom_field_multi_values.value`) |
| `custom_fields` | `is_required`              | boolean                   | no   |                                   | Default false                                                                                                                                       |
| `custom_fields` | `help_text`                | string(255)               | yes  |                                   |                                                                                                                                                     |
| `custom_fields` | `group`                    | string(100)               | yes  |                                   | Layout section label on forms and record pages                                                                                                      |
| `custom_fields` | `position`                 | unsigned integer          | no   | index (`entity`, `position`)      | Order within the entity; `default(0)`                                                                                                               |
| `custom_fields` | `show_on_documents`        | boolean                   | no   |                                   | Default false; used by quote and invoice PDFs                                                                                                       |
| `custom_fields` | `archived_at`              | timestamp                 | yes  |                                   | Archived fields are hidden from forms, lists and filters; values kept                                                                               |
| `custom_fields` | `created_by`, `updated_by` | foreignId -> `users.id`   | yes  | index each; FK `restrictOnDelete` | Null when seeded by a pack                                                                                                                          |
| `custom_fields` | timestamps                 |                           |      |                                   |                                                                                                                                                     |

**Custom field values**

| Table                       | Column         | Type                            | Null | Index / FK                                                       | Notes                                                                    |
| --------------------------- | -------------- | ------------------------------- | ---- | ---------------------------------------------------------------- | ------------------------------------------------------------------------ |
| `custom_field_values`       | `id`           | bigint unsigned increment       | no   | PK                                                               |                                                                          |
| `custom_field_values`       | `field_id`     | foreignId -> `custom_fields.id` | no   | unique (`field_id`, `entity_id`); FK `restrictOnDelete`          | Unique serves upserts, page loads, `EXISTS`/`NOT EXISTS` and sort joins  |
| `custom_field_values`       | `entity_id`    | bigint unsigned                 | no   |                                                                  | Record id (no FK: the field decides the table); bigint like every `id()` |
| `custom_field_values`       | `value_string` | string(255)                     | yes  | index (`field_id`, `value_string`, `entity_id`)                  | text, select (option `value`)                                            |
| `custom_field_values`       | `value_number` | decimal(20, 6)                  | yes  | index (`field_id`, `value_number`, `entity_id`)                  | number                                                                   |
| `custom_field_values`       | `value_date`   | date                            | yes  | index (`field_id`, `value_date`, `entity_id`)                    | date; written as a `Y-m-d` string                                        |
| `custom_field_values`       | `value_bool`   | boolean                         | yes  | index (`field_id`, `value_bool`, `entity_id`)                    | boolean                                                                  |
| `custom_field_values`       | timestamps     |                                 |      |                                                                  |                                                                          |
| `custom_field_multi_values` | `id`           | bigint unsigned increment       | no   | PK                                                               |                                                                          |
| `custom_field_multi_values` | `field_id`     | foreignId -> `custom_fields.id` | no   | unique (`field_id`, `entity_id`, `value`); FK `restrictOnDelete` | Unique serves page loads and per-record `EXISTS` probes                  |
| `custom_field_multi_values` | `entity_id`    | bigint unsigned                 | no   |                                                                  | Record id (no FK)                                                        |
| `custom_field_multi_values` | `value`        | string(64)                      | no   | index (`field_id`, `value`, `entity_id`)                         | Option `value`                                                           |

Exactly one typed column is filled per row, chosen by the field type
(enforced by the type's `toStorage()`; no CHECK constraint, because the
schema builder has no portable API for one). An empty value deletes the row
(no rows holding nulls), so "is empty" is `NOT EXISTS`. Index key sizes stay
within MySQL's 3,072-byte limit (`utf8mb4` string(255) = 1,020 bytes; the
widest key here is 1,036 bytes).

**Value storage and query notes** (for TASK-0014, TASK-0028, TASK-0029):

| Topic                 | Rule                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                 |
| --------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `entity_id` is shared | The same `entity_id` exists for a deal and a contact, so every query on the value tables includes `field_id = ?` or `field_id IN (fields of that entity)`. That is also why no (`entity_id`, ...) index is needed: page loads (`field_id IN (visible columns) AND entity_id IN (page ids)`) and the force-delete purge use the unique index.                                                                                                                                                                                                                                                                                                                                                                                                         |
| Filters               | Correlated `EXISTS`/`NOT EXISTS` probe the unique index; value-driven plans use the typed (`field_id`, `value_*`, `entity_id`) index. `contains` on text (`LIKE '%x%'`) scans that field's index range only; `starts with` is an index range.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        |
| Multi-select          | has any of: `EXISTS ... value IN (...)`; has all of: one `EXISTS` per value; has none of / empty: `NOT EXISTS`. All probe the unique index.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| Sorting               | Custom-field sort is `LEFT JOIN custom_field_values cfv ON cfv.field_id = ? AND cfv.entity_id = <table>.id` (unique index). Cursor pagination cannot compare NULLs, so the query selects two aliased expressions without bindings, an empty flag (`CASE WHEN cfv.id IS NULL THEN 1 ELSE 0 END`) and the typed value wrapped in `COALESCE` with a type constant, and orders by flag, value, then the primary key. Records with no value sort last in both directions: the empty flag is always ordered ascending and only the value and primary key follow the chosen direction (decided by the user, 2026-12-10). Sorting on a custom field sorts all visible rows (no index can drive a left-joined sort); fine at S1-S2, measured in plan row 108. |
| Dates                 | `value_date` is written by the type's `toStorage()` as a `Y-m-d` string. Do not use Eloquent's `date` cast for writing: it stores `Y-m-d H:i:s`, which on SQLite breaks equality and range comparisons with `Y-m-d` values. Relative operators (today, last N days) resolve dates in the install timezone before querying.                                                                                                                                                                                                                                                                                                                                                                                                                           |
| Numbers               | `decimal(20, 6)` is exact on MySQL (14 integer digits, up to 6 decimals; `config.decimals` 0-6). SQLite stores it as REAL (about 15 significant digits), so very long numbers can lose precision in development only. Values are passed as strings (`decimal:<n>` cast), never floats.                                                                                                                                                                                                                                                                                                                                                                                                                                                               |
| Writes                | `SaveCustomFieldValues` uses `upsert()` on the unique (`field_id`, `entity_id`) and deletes emptied rows (ADR-0007: every upsert backed by a unique index). Bulk hard deletes that bypass `HasCustomFields` must purge values themselves (records are soft-deleted in Phase 1).                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| Reserved words        | `key` and `group` (here and in `saved_views`, as in DES-0002 `settings.group`) are MySQL reserved words. The schema and query builders quote them; raw SQL fragments must use `$grammar->wrap()`.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    |

**Tags**

| Table       | Column            | Type                      | Null | Index / FK                                                              | Notes                                                                                       |
| ----------- | ----------------- | ------------------------- | ---- | ----------------------------------------------------------------------- | ------------------------------------------------------------------------------------------- |
| `tags`      | `id`              | bigint unsigned increment | no   | PK                                                                      |                                                                                             |
| `tags`      | `name`            | string(50)                | no   |                                                                         | As entered                                                                                  |
| `tags`      | `normalized_name` | string(50)                | no   | unique                                                                  | Lower-cased, trimmed, single spaces (ADR-0007 case rule); collation `utf8mb4_bin` on MySQL  |
| `tags`      | `colour`          | string(7)                 | yes  |                                                                         | `#RRGGBB`                                                                                   |
| `tags`      | `created_by`      | foreignId -> `users.id`   | yes  | index; FK `restrictOnDelete`                                            | Null when seeded                                                                            |
| `tags`      | timestamps        |                           |      |                                                                         |                                                                                             |
| `taggables` | `id`              | bigint unsigned increment | no   | PK                                                                      |                                                                                             |
| `taggables` | `tag_id`          | foreignId -> `tags.id`    | no   | unique (`tag_id`, `taggable_type`, `taggable_id`); FK `cascadeOnDelete` | Deleting a tag detaches it (audited summary)                                                |
| `taggables` | `taggable_type`   | string(100)               | no   | index (`taggable_type`, `taggable_id`, `tag_id`)                        | Record-type alias (morph map, DES-0003 A9)                                                  |
| `taggables` | `taggable_id`     | bigint unsigned           | no   |                                                                         |                                                                                             |
| `taggables` | `created_at`      | timestamp                 | yes  |                                                                         | Set as a pivot attribute (no `updated_at`, so the relation does not use `withTimestamps()`) |

Tag index use: suggestions (`normalized_name LIKE 'abc%'`) and lookup by
name use the unique index; a record's tags and the page load use
(`taggable_type`, `taggable_id`, `tag_id`), which covers the pivot read; tag
filters (`EXISTS ... tag_id IN (...) AND taggable_type = ? AND taggable_id =
<table>.id`) probe the unique (`tag_id`, `taggable_type`, `taggable_id`).

- `utf8mb4_bin` is set only when the driver is MySQL (SQLite has no such
  collation); the stored value is already lower-cased, so binary comparison
  is exactly "unique by lower-cased name" on both engines. Without it,
  MySQL's accent-insensitive default would treat "cafe" and "café" as the
  same tag while SQLite would not.
- `DeleteTag` and `MergeTags` on a widely used tag work on `taggables` in
  chunks by `id` (queued when large) before the tag row is deleted; the
  `cascadeOnDelete` is a safety net, not the bulk path, so one statement
  never removes millions of rows. Merge skips (deletes) pivot rows whose
  record already has the target tag, because re-pointing them would break
  the unique index.

**Saved views**

| Table         | Column       | Type                      | Null | Index / FK                                            | Notes                                                       |
| ------------- | ------------ | ------------------------- | ---- | ----------------------------------------------------- | ----------------------------------------------------------- |
| `saved_views` | `id`         | bigint unsigned increment | no   | PK                                                    |                                                             |
| `saved_views` | `list_key`   | string(100)               | no   | index (`list_key`, `visibility`, `position`)          | For example `pipelines.deals`                               |
| `saved_views` | `key`        | string(64)                | yes  | unique (`list_key`, `key`)                            | Only for pack-seeded shared views (slug seeding, TASK-0005) |
| `saved_views` | `name`       | string(100)               | no   |                                                       |                                                             |
| `saved_views` | `visibility` | string(20)                | no   |                                                       | PHP enum: `personal`, `shared`                              |
| `saved_views` | `owner_id`   | foreignId -> `users.id`   | yes  | index (`owner_id`, `list_key`); FK `restrictOnDelete` | Creator; null for pack-seeded views                         |
| `saved_views` | `filters`    | json                      | no   |                                                       | List of `{filter, operator, value}`, combined with AND      |
| `saved_views` | `columns`    | json                      | no   |                                                       | Ordered list of column keys (optional width)                |
| `saved_views` | `sort`       | json                      | yes  |                                                       | `{column, direction}`                                       |
| `saved_views` | `position`   | unsigned integer          | no   |                                                       | Order of shared views; `default(0)`                         |
| `saved_views` | timestamps   |                           |      |                                                       |                                                             |

MySQL and SQLite both allow several NULLs in the unique (`list_key`, `key`),
so only seeded views need a key. Index use: the view bar loads shared views
with (`list_key`, `visibility`, `position`) and the user's personal views
with (`owner_id`, `list_key`); pack seeding looks up (`list_key`, `key`).
Saved views are settings-like rows, so deleting a view is a real delete
(nothing references `saved_views`).

## Application structure

All pieces belong to Platform (DES-0001 D10). Other modules use them through
Platform contracts, Data and the traits in `Contracts\Concerns` (DES-0003).

### Record-type registry (C5)

`Contracts\RecordTypeRegistry::register(RecordType)`, called from each
module provider:

| `RecordType` field     | Example                                                                           |
| ---------------------- | --------------------------------------------------------------------------------- |
| `alias`                | `pipelines.deal` (same as the morph alias)                                        |
| `label`, `pluralLabel` | Deal, Deals                                                                       |
| `model`                | `App\Modules\Pipelines\Models\Deal`                                               |
| `customFields`         | true                                                                              |
| `tags`                 | true                                                                              |
| `onDocuments`          | true (its fields may print on quotes/invoices)                                    |
| `updatePermission`     | `pipelines.deal.update` (scoped; editing values and tags needs it on that record) |

Phase 1 record types with custom fields and tags: `contacts.contact`,
`pipelines.deal`, `catalogue.item` (custom fields only). Others are added by
their module designs.

### Custom field types (C6)

`Contracts\CustomFieldType` (registered in `Contracts\CustomFieldTypeRegistry`):

| Method                                 | Purpose                                                        |
| -------------------------------------- | -------------------------------------------------------------- |
| `key()`, `label()`                     | Registry key (`text`, `number`, ...) and admin label           |
| `storage()`                            | `Storage` enum: `String`, `Number`, `Date`, `Boolean`, `Multi` |
| `configRules()`                        | Validation of the definition's `config`/`options`              |
| `valueRules(CustomField)`              | Laravel rules for a submitted value                            |
| `toStorage()`, `fromStorage()`         | Convert between the request/PHP value and the storage column   |
| `operators()`                          | Filter operators the type supports                             |
| `format(mixed, CustomField, Regional)` | Display string for documents, exports and the timeline         |
| `input()`, `display()`                 | Frontend component keys from the fixed set below               |

| Type (core)    | Storage | Config                              | Operators                                                                                | Input / display           |
| -------------- | ------- | ----------------------------------- | ---------------------------------------------------------------------------------------- | ------------------------- |
| `text`         | String  | `max_length` (<= 255)               | equals, contains, starts with, empty, not empty                                          | `text` / `text`           |
| `number`       | Number  | `min`, `max`, `decimals` (0-6)      | =, !=, <, <=, >, >=, between, empty, not empty                                           | `number` / `number`       |
| `date`         | Date    | `min`, `max` (absolute or relative) | on, before, after, between, relative (today, last N days, next N days), empty, not empty | `date` / `date`           |
| `select`       | String  | `options`                           | is, is not, is any of, empty, not empty                                                  | `select` / `badge`        |
| `multi_select` | Multi   | `options`, `max_selections`         | has any of, has all of, has none of, empty, not empty                                    | `multi-select` / `badges` |
| `boolean`      | Boolean | -                                   | is true, is false, empty                                                                 | `checkbox` / `yes-no`     |

Frontend component keys are a fixed map in
`resources/js/components/platform/custom-fields/` (`text`, `number`, `date`,
`select`, `multi-select`, `checkbox`, plus displays `link`, `email`,
`phone`). An extension type (for example `url` or `email`) picks existing
components; custom components are a later step.

Text comparisons use `LIKE` with escaped wildcards, which is case-insensitive
on MySQL's `utf8mb4_unicode_ci` and ASCII-case-insensitive on SQLite
(acceptable for development, per ADR-0007).

### Custom field service and rules

| Piece                                                                                                               | Contract                                                                                                                                                                                            |
| ------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Trait `Contracts\Concerns\HasCustomFields` (on models)                                                              | `customFieldValues()` loader, `customField('key')` accessor; on **force** delete purges its values in the same transaction (soft deletes keep them)                                                 |
| `Contracts\CustomFields` service                                                                                    | `definitions(string $entity): Collection` (cached), `rulesFor(string $entity): array` (rules under `custom_fields.<key>`), `valuesFor(Model): array`, `documentValues(Model): list<{label, value}>` |
| `Actions\SaveCustomFieldValues`                                                                                     | `handle(Model $record, array $values, ?User $actor)`: upserts and deletes rows, then records one audit entry `<entity>.custom_fields_updated` with a key-by-key diff (DES-0003)                     |
| `Actions\CreateCustomField`, `UpdateCustomField`, `ArchiveCustomField`, `RestoreCustomField`, `ReorderCustomFields` | Admin operations, audited; `key` and `type` cannot change                                                                                                                                           |

Owning modules add `rulesFor()` to their Form Requests and call
`SaveCustomFieldValues` inside their create/update Action's transaction.
Required fields are enforced on create and on update when the form includes
custom fields; imports report missing required values as row errors.

**Layout:** forms and record pages show custom fields after the standard
fields, grouped by `group` (groups ordered by their lowest `position`,
fields by `position`). Archived fields are hidden but their values appear in
the audit history.

**Definitions cache:** all definitions in one cache entry
`platform:custom-fields:{version}`; any definition change bumps the version
after commit.

### Tags

| Piece                                                         | Contract                                                                                                                                                               |
| ------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Trait `Contracts\Concerns\HasTags`                            | `tags()` morph-to-many through `taggables`                                                                                                                             |
| `Actions\SyncRecordTags`                                      | `handle(Model $record, list<string> $names, User $actor)`: creates missing tags (normalised), syncs the pivot, audits `<entity>.tags_changed` with added/removed names |
| `Actions\RenameTag`, `MergeTags`, `DeleteTag`, `SetTagColour` | Management, audited; merge re-points pivot rows and deletes the source tag                                                                                             |

Permissions: tagging a record needs that record's update permission (scoped,
from the record-type registry); creating a new tag while tagging is allowed
for the same users; renaming, merging, deleting and colouring tags needs
`platform.tag.update` (DES-0003). Tag suggestions come from
`Queries\TagSearch` (prefix match on `normalized_name`, limit 20).

### List registry (C8)

`Contracts\ListRegistry`:

| Method                                          | Purpose                                                                                                                                                    |
| ----------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `define(ListDefinition)`                        | Owning module declares a list: key, record type, view permission, base columns, base filters, default columns and sort                                     |
| `contribute(string $listKey, ListContribution)` | Other modules (and extensions) add columns and filters, for example Leads adds `leads.channel`, `leads.campaign`, `leads.out_of_area` to `pipelines.deals` |
| `schemaFor(string $listKey, User)`              | Columns and filters the user may use (module enabled, permission), with operators and options, for the frontend                                            |

Platform contributes automatically to every list whose record type has
custom fields (`cf.<key>` columns and filters) or tags (`tags` column and
filter).

**Filter and column definitions** (Data objects): `key`, `label`, `type`
(`text`, `number`, `date`, `select`, `multi`, `boolean`, `user`, `team`,
`tag`), `operators`, `options` (static or a Query for large sets), and an
`apply(Builder $query, Operator $operator, mixed $value)` callback; columns
add `sortable` and a `select`/`join` callback plus a formatter.

**Query pipeline** (`Queries\ListQuery`, used by every list endpoint and by
CSV export):

1. base query of the record type;
2. `visibleTo($user, <view permission>)` (DES-0003);
3. each filter's `apply()` (custom-field filters are `EXISTS` subqueries on
   the typed indexes; tag filters are `EXISTS` on `taggables`);
4. sort (custom-field sort joins `custom_field_values` on
   `(field_id, entity_id)`), always ending with the primary key as a
   tie-breaker;
5. cursor pagination (`cursorPaginate`);
6. eager-load the values of the visible custom-field columns and the tags
   for the page in one query each.

**URL and request format:** `?view=<id>&filters[0][filter]=stage&filters[0][operator]=is&filters[0][value]=…&sort=-created_at&columns=…`;
unknown keys are ignored and reported in a `staleFilters` prop so the UI can
show "some filters no longer apply" (archived field, disabled module).

### Saved views

| Rule          | Design                                                                                                                                                                 |
| ------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Personal      | Any user who can view the list may create, rename, update and delete their own personal views; not audited                                                             |
| Shared        | Visible to everyone who can view the list; creating, editing, reordering and deleting needs the new permission **`platform.saved_view.share`**; audited                |
| Access        | Opening a view runs the normal list pipeline, so results are always limited by `visibleTo` (C9)                                                                        |
| Packs         | May seed shared views by `key` (for example "Paid-social leads not contacted today"); seeding only creates missing keys (TASK-0005)                                    |
| Stale content | Filters or columns whose keys no longer resolve are skipped and reported; the stored JSON is kept until the view is saved again                                        |
| Frontend      | The shared data table (TASK-0042) receives `listSchema`, `rows` (cursor-paginated), `views` (personal + shared) and `activeView`; the view bar saves the current state |

`platform.saved_view.share` is added to the Platform permission list of
DES-0003 (default roles: `admin`, `manager`).

## Request / data flow

```mermaid
sequenceDiagram
  participant B as Browser (data table)
  participant C as DealListController (Pipelines)
  participant R as ListRegistry / ListQuery (Platform)
  participant V as visibleTo (Platform)
  participant DB as MySQL / SQLite
  B->>C: GET /pipelines/deals?view=7&filters[...]
  C->>R: schemaFor('pipelines.deals', user)
  C->>R: run(listKey, filters, sort, cursor)
  R->>V: visibleTo(user, 'pipelines.deal.view')
  R->>DB: base + EXISTS(custom_field_values ...) + EXISTS(taggables ...) + order + cursor
  R->>DB: load cf values and tags for the page (2 queries)
  C-->>B: listSchema, rows, views, activeView, staleFilters
```

## Authorization & tenancy

- No tenancy (ADR-0004).
- Field definitions: `platform.custom_field.update` (DES-0003). Admin page
  `/admin/platform/custom-fields/{entity}` (DES-0002 `general` group).
- Values and tags on a record: the record type's scoped update permission on
  that record (`RecordVisibility::allows`).
- Tag management: `platform.tag.update`. Shared views:
  `platform.saved_view.share` (new). Personal views: owner only.
- Lists: module enabled, list view permission, `visibleTo`; contributed
  filters and columns of disabled modules are hidden.
- Audit (DES-0003): definition changes via `RecordsAudit`; value changes and
  tag changes as one entry per save; tag management and shared-view changes
  audited.

## Performance & scale

- Custom-field filters use `(field_id, value_*, entity_id)` indexes;
  combining several filters is several indexed `EXISTS` probes per candidate
  row. At S1 reference volumes (50,000 leads) this stays well within the
  500 ms list budget (REQ-0001); plan row 108 verifies on MySQL.
- Page loads: definitions from cache; values and tags in one query each for
  the page's ids (no N+1).
- Writes: one upsert/delete set per save inside the owning transaction.
- At S3, lists move to the read replica and search to Scout (ADR-0004); the
  stored filter format does not change.

## Open questions

- None blocking. Whether custom text fields are included in quick search is
  decided with search in TASK-0007.

## Amendment 2026-12-17: Auditing custom field definitions

**Status:** decided by `software-architect` on 2026-12-17 to resolve
[REV-0009](../reviews/REV-0009-task-0028-custom-field-definitions.md)
finding 6. No behaviour change: the code built in TASK-0028 already works
this way, and QA judged it the better design. This replaces "definition
changes via `RecordsAudit`" under "Authorization & tenancy". The text above
is unchanged.

**Rule.** `CustomField` does not use the `RecordsAudit` trait. The
definition Actions audit their own changes with Platform `RecordAudit`,
with an explicit actor (`null` for system work):

| Action                | Audit event                       | Entry                                                                |
| --------------------- | --------------------------------- | -------------------------------------------------------------------- |
| `CreateCustomField`   | `platform.custom_field.created`   | The new definition                                                   |
| `UpdateCustomField`   | `platform.custom_field.updated`   | Changed attributes only; a save that changes nothing records nothing |
| `ArchiveCustomField`  | `platform.custom_field.archived`  | Archiving an archived field records nothing                          |
| `RestoreCustomField`  | `platform.custom_field.restored`  | Restoring an active field records nothing                            |
| `ReorderCustomFields` | `platform.custom_field.reordered` | **One** entry per reorder: the changed positions keyed by field key  |

Why: a reorder is one admin action and gets one audit entry, not one per
field. Event names say what the admin did. Bookkeeping columns such as
`updated_by` do not create noise.

**Who writes `custom_fields`.** Only these five Actions create or change
definition rows; the model factory may do so in tests. Packs seed fields
through `CreateCustomField` with a `null` actor (DES-0006), never through
the model. Other code reads definitions through `Contracts\CustomFields`
and `Queries\CustomFieldDefinitions`.

**Architecture test: yes, recommended, not blocking.** The trait audited
any `save()`; with it gone, a direct write elsewhere would go unaudited.
`tester` adds `tests/Unit/Architecture/CustomFieldWritesTest.php`, using
the token scan from `PermissionWritesTest.php`. It fails when a file in
`app/`, other than the five Actions, `CustomFieldFactory` and the model
itself, contains `new CustomField(`, a static write call on `CustomField`
(`create`, `forceCreate`, `firstOrCreate`, `updateOrCreate`, `insert`,
`insertOrIgnore`, `upsert`, `destroy`), or `DB::table('custom_fields')`.
Do not use `toOnlyBeUsedIn`: field types, validation rules, the reader and
later extension field types read the model legitimately. A static scan
cannot tell an instance `save()` or `update()` on `CustomField` from one on
another model, so those stay a `qa-lead` review item, like other
cross-module writes (DES-0001). The project manager schedules the test no
later than [TASK-0027](../tasks/TASK-0027-crm-install-upgrade-pack-loader.md),
which adds the next code that creates fields (the pack loader).

## Amendment 2026-12-22: Refusing unknown list address keys

**Status:** decided by the main session on 2026-12-22 while building
[TASK-0048](../tasks/TASK-0048-list-framework-saved-views.md), whose
acceptance criteria (from PLAN-0001 row 54) ask for it. This replaces "unknown
keys are ignored and reported in a `staleFilters` prop" under "URL and
request format". The text above is unchanged.

**Rule.**

| Where the key comes from           | Unknown filter, operator, column or sort key, or a value of the wrong shape                                             |
| ---------------------------------- | ----------------------------------------------------------------------------------------------------------------------- |
| The page address or a save request | A validation error keyed by the part (`filters.0.filter`, `filters.0.operator`, `filters.0.value`, `columns`, `sort`)   |
| A saved view                       | Left out and listed in `staleFilters` (the "Stale content" rule); the stored JSON is kept until the view is saved again |

A typed or old link is corrected by the user; a view whose field was archived
or whose module was switched off still opens. With `?view=<id>`, an address
part that is missing means "as saved" and a part that is present but empty
means "none" (no filters, no sort, the default columns).

Built with it in TASK-0048: a saved view's visibility does not change after
it is created (a personal state is shared by saving it as a new shared view),
and reordering shared views is not built yet.

## Amendment 2026-12-22: Default filters and shared filter helpers

**Status:** decided by the main session on 2026-12-22 while building
[TASK-0051](../tasks/TASK-0051-deals-backend.md), whose acceptance criteria
ask for a deals list that opens on open deals. The text above is unchanged.

**Default filters.** A list definition may name default filters
(`ListDefinition::$defaultFilters`, a list of `ActiveFilter`). They apply when
the address names no filters and no saved view is open, and they are sent to
the page as `listSchema.defaultFilters`. `ListRegistry::define()` refuses a
default filter that is not one of the list's own filters with that operator;
a default whose filter the user cannot use is left out. Without a saved view,
the page address leaves out filters equal to the defaults and sends an empty
`filters` part for "no filters". Saved views are not affected: a view keeps
the filters it was saved with.

**Shared helpers.** `ListFilters` builds the common filters on a list
model's own columns (text with escaped `LIKE`, a fixed set of options, ids,
owner, team and dates in the install timezone), and `ListColumn::relation()`
shows one attribute of a related record. Module lists use them instead of
writing their own.
