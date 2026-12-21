---
id: TASK-0030
title: Build the custom field admin, field components and tag input
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [26]
depends_on: [TASK-0021, TASK-0029]
created: 2026-12-10
updated: 2026-12-21
related: [REQ-0001, ADR-0006]
tags: [m0, custom-fields, tags, ui]
---

# TASK-0030: Build the custom field admin, field components and tag input

## Description

Build the admin page to define custom fields per entity and the reusable components that render, edit and filter custom fields and tags in any module's forms and lists.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #26. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #20.

## Acceptance criteria

- [ ] Admins add, edit, reorder and retire custom fields per entity, including select options and the "show on documents" flag.
- [ ] A form component renders the right input per field type and shows server validation errors per field.
- [ ] A tag input adds and removes tags with suggestions; a filter component filters by custom fields and tags.
- [ ] `npm run check` and `npm run types:check` pass.

## Implementation notes

- Files/areas: `resources/js/pages/admin/custom-fields/`, `resources/js/components/custom-fields/`, `resources/js/components/tags/`.
- Depends on: [TASK-0021](TASK-0021-admin-panel-shell-settings-ui.md), [TASK-0029](TASK-0029-custom-field-filters-tags.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-21 - main session - unblocked: all dependencies `done`; moved to `todo`.
- 2026-12-21 - main session - built the custom fields admin page with its endpoints, the form and record-page components, the tag input, tag suggestions and the tag filter. Also fixed `UpdateCustomField`: MySQL returns JSON objects with their keys in another order, so saving without a change would have written an audit entry there. One existing test lists the admin menu and was updated for the new "Custom fields" item. Existing checks pass: 1563 tests, Larastan, Pint, `vp check`, `tsc` and the build. No new tests, browser check or QA (postponed by the user): this waits `in-review` for TASK-0043 and TASK-0045.

## Outcome

**Admin page** `/admin/platform/custom-fields/{entity}` (`platform.custom_field.update`): add, edit, move, archive and restore fields; options are archived, not removed, once saved. An empty key and new option values are made from the names. Until M1 registers contacts, deals and items, the page only says that nothing takes custom fields yet.

**For the M1 modules:**

- Send `CustomFields::layoutFor($type, $record)` and `valuesFor($record)` to the page.
- Forms: `CustomFieldInputs`, with the values sent as `custom_fields`; record pages: `CustomFieldValues`.
- Tags: `TagInput`, with the names sent as `tags` for `SyncRecordTags`. It reads `GET /platform/tags/suggestions`, open to every signed-in user because the vocabulary is shared.
- Lists: `FilterBar` (TASK-0042) filters by custom fields and tags. A `tag` filter sends only the tags already chosen as its options; the others are searched on the server.

**Not here:** a page to rename, colour, merge and delete tags (the Actions exist; no task covers the page, and REV-0016 asks to measure merges on MySQL first). Settings of an extension's own field type are kept but not shown in the form.
