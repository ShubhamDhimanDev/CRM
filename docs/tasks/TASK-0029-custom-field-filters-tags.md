---
id: TASK-0029
title: Add custom field filtering, document fields and tags
type: task
status: todo
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [25]
depends_on: [TASK-0028]
created: 2026-12-10
updated: 2026-12-17
related: [REQ-0001, ADR-0006, ADR-0007]
tags: [m0, platform, custom-fields, tags]
---

# TASK-0029: Add custom field filtering, document fields and tags

## Description

Second half of plan row #25. Add filtering and sorting by custom fields, the "show on documents" flag, and tags.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #25. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #20.

## Acceptance criteria

- [ ] A query helper filters and sorts any custom-field-enabled model by its custom fields (tests on SQLite; MySQL run via Sail).
- [ ] Fields flagged "show on documents" are returned by one method for later PDF use.
- [ ] Records can be tagged and untagged; tags are shared per install; lists filter by tag (tests).
- [ ] Tag and field definition changes are audited.

## Implementation notes

- Files/areas: `app/Modules/Platform/` (custom fields, tags, queries), `tests/Feature/Modules/Platform/`.
- Depends on: [TASK-0028](TASK-0028-custom-field-definitions-values.md).
- Plan row #25 is split into TASK-0028 and this task.

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-17 - main session - unblocked: all dependencies `done`; moved to `todo`.

## Outcome

_Filled in when done or cancelled._
