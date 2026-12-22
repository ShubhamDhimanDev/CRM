---
id: TASK-0052
title: Build the timeline backend: notes, call logs and system entries
type: task
status: todo
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [50]
depends_on: [TASK-0047, TASK-0051]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, activities, timeline, backend]
---

# TASK-0052: Build the timeline backend: notes, call logs and system entries

## Description

Plan row #50. The timeline entry type registry, recording entries, notes and call logs, and the first-response time on deals. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#timeline-and-tasks), K7 and K17.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #50. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #19, #26, #61.

## Acceptance criteria

- [ ] `TimelineEntryTypeRegistry` holds the Phase 1 types; `RecordTimelineEntry` writes an entry with subject, context and contact.
- [ ] `AddNote`, `UpdateNote` (author only, or `activities.note.manage`), `DeleteNote`, `LogCall` and `DeleteCallLog` work as K17 says; deletions are soft, audited and hidden from timelines; system entries cannot be deleted.
- [ ] The `Timeline` query returns a deal's entries (by context) or a contact's (by contact), newest first, 50 per page with a cursor; viewing needs view access to the deal or the contact.
- [ ] After commit, `ActivityLogged` makes Pipelines set `first_contacted_at` (once) and `last_activity_at`, and dispatch `DealFirstContacted` the first time.
- [ ] Owner changes and stage changes add `pipelines.owner_changed` and `pipelines.stage_changed` entries.

## Implementation notes

- Files/areas: `app/Modules/Activities/`, a listener in `app/Modules/Pipelines/Listeners/`.
- Deleting a call log does not reset `first_contacted_at`.
- Depends on: [TASK-0047](TASK-0047-leads-activities-import-schema.md), [TASK-0051](TASK-0051-deals-backend.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-22 - main session - unblocked: TASK-0047 and TASK-0051 built (`in-review`); moved to `todo`.

## Outcome
