---
id: TASK-0075
title: Build the timeline and the note and call-log forms
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [51]
depends_on: [TASK-0052, TASK-0071]
created: 2026-12-22
updated: 2026-12-23
related: [REQ-0001, DES-0007]
tags: [m1, activities, timeline, ui]
---

# TASK-0075: Build the timeline and the note and call-log forms

## Description

Plan row #51. The timeline on the deal and contact pages, and the forms to add notes and log calls.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #51. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #19.

## Acceptance criteria

- [x] The timeline shows entries newest first with icon, summary, actor and time, and loads more as the user scrolls.
- [x] Users add a note and log a call (direction, outcome, duration, notes) from the deal and contact pages.
- [x] Authors edit their notes and delete their notes and call logs after confirming; system entries have no delete button.
- [x] Entry types use the display component the registry names; unknown types fall back to the summary line.

## Implementation notes

- Files/areas: `resources/js/components/timeline/`.
- Depends on: [TASK-0052](TASK-0052-timeline-backend.md), [TASK-0071](TASK-0071-deal-page-forms-ui.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-23 - main session - moved to `todo`: its dependencies are built (in review). TASK-0071 left a read-only timeline in `components/timeline/timeline.tsx` to build on.
- 2026-12-23 - main session - started (chosen by the user); built the timeline section with the note and call forms on the deal and contact pages.
- 2026-12-23 - main session - found and fixed a bug of TASK-0052: the timeline's cursor lost the milliseconds, so the next page skipped entries of the same second.
- 2026-12-23 - main session - 3 throwaway tests (notes and calls on both records, their messages, call times, pages of older entries, the page props) passed and were deleted; the other 1583 tests passed; PHPStan, Pint, `tsc`, `vp check` and `npm run build` clean. Not opened in a browser; no kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`.

## Outcome

- `components/timeline/record-timeline.tsx` is one section for any record page: it loads the entries itself (`hooks/use-timeline.ts`), loads older ones near the end of the page, and loads again after each change made on the page. The deal page's deferred `timeline` prop is gone.
- A note is written in place; "Log a call" opens a dialog with direction, outcome, minutes, time and notes. The call time is sent in UTC from the user's clock; `GET timeline/{target}/{id}` also returns the call choices (`callOptions`).
- `entry-content.tsx` maps the registry's component names (`activities/note`, `activities/call`, `leads/captured`) to components; any other type shows its summary line and text.
- `components/load-more.tsx` is shared with the board's columns.
- The contact page leaves tasks and timeline out while the Activities module is off. On the deal page the stage history now comes before the timeline, which grows while scrolling.
- Also changed: after a task is cancelled or deleted the focus moves to the list once the dialog has closed (`task-item.tsx`).
- **Open points:** a contact's timeline does not say which deal an entry belongs to; an entry of a deal the user can no longer see still shows its menu there, and the server refuses the change.
