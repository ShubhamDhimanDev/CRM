---
id: TASK-0052
title: Build the timeline backend: notes, call logs and system entries
type: task
status: in-review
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

- [x] `TimelineEntryTypeRegistry` holds the Phase 1 types; `RecordTimelineEntry` writes an entry with subject, context and contact.
- [x] `AddNote`, `UpdateNote` (author only, or `activities.note.manage`), `DeleteNote`, `LogCall` and `DeleteCallLog` work as K17 says; deletions are soft, audited and hidden from timelines; system entries cannot be deleted.
- [x] The `Timeline` query returns a deal's entries (by context) or a contact's (by contact), newest first, 50 per page with a cursor; viewing needs view access to the deal or the contact.
- [x] After commit, `ActivityLogged` makes Pipelines set `first_contacted_at` (once) and `last_activity_at`, and dispatch `DealFirstContacted` the first time.
- [x] Owner changes and stage changes add `pipelines.owner_changed` and `pipelines.stage_changed` entries.

## Implementation notes

- Files/areas: `app/Modules/Activities/`, a listener in `app/Modules/Pipelines/Listeners/`.
- Deleting a call log does not reset `first_contacted_at`.
- Depends on: [TASK-0047](TASK-0047-leads-activities-import-schema.md), [TASK-0051](TASK-0051-deals-backend.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-22 - main session - unblocked: TASK-0047 and TASK-0051 built (`in-review`); moved to `todo`.
- 2026-12-22 - main session - started.
- 2026-12-22 - main session - built the Activities timeline (entry type and target registries, `RecordTimelineEntry`, notes, call logs, `Timeline` query, `ActivityPolicy`, `TimelineController` and routes) and the Pipelines side (`DealTimeline`, `UpdateDealContactTimes`, `DealFirstContacted`, owner-change entries, the deal page's deferred `timeline` prop); Pipelines now declares its hard dependency on Activities (DES-0001 matrix). DES-0007 amended.
- 2026-12-22 - main session - a throwaway end-to-end test (notes, calls, first contact once, owner entries, timeline pages, edit and delete rights, audit rows) passed and was deleted; full suite 1583 passed; PHPStan, Pint and `tsc` clean. No kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`; TASK-0054 and TASK-0055 moved to `todo`.
- 2026-12-22 - main session - correction made in TASK-0055: `pipelines.stage_changed` counts as contact (DES-0007 "Deal lifecycle").
- 2026-12-23 - main session - TASK-0075 fixed the page cursor (it lost the milliseconds) and replaced the deal page's deferred `timeline` prop.

## Outcome

- Activities: `TimelineEntryTypeRegistry` (notes, calls and completed tasks from Activities; stage changed, owner changed, won, lost and reopened from Pipelines). The `leads.*` and `contacts.*` types are registered by TASK-0054 and TASK-0061, which first write them.
- `TimelineTargetRegistry`: the records that have a timeline. Activities registers contacts (timeline by contact), Pipelines registers deals (timeline by context). Viewing the record allows reading its timeline and adding notes and calls.
- Routes: `GET timeline/{target}/{id}` (JSON page with `next_cursor`), `POST .../notes`, `POST .../calls`, `PUT|DELETE notes/{note}`, `DELETE calls/{call}`. The deal page gets the first page as a deferred `timeline` prop.
- Call logs: direction (outgoing, incoming), outcome (connected, no answer, voicemail, busy, wrong number), optional duration and time (not in the future) and notes. A call counts as contact, whatever the outcome.
- Edits and deletions are audited by the actions (`activities.activity.updated` with the old and new text, `.deleted` with type, summary and body), not by `RecordsAudit` on the model, so system entries add no audit rows. `activities.note.manage` goes to Admin by default.
- `last_activity_at` follows the newest entry of any type on the deal's timeline.
- Stage-change entries: `DealTimeline::stageChanged` is ready, but nothing moves a deal between stages yet; TASK-0055 (moving) and TASK-0056 (won, lost, reopen) call it and the matching methods.
- The `sticky-note`, `phone`, `trophy`, `circle-x` and `rotate-ccw` icon keys are not in the frontend icon map yet (TASK-0075).
