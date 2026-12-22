---
id: TASK-0075
title: Build the timeline and the note and call-log forms
type: task
status: backlog
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [51]
depends_on: [TASK-0052, TASK-0071]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, activities, timeline, ui]
---

# TASK-0075: Build the timeline and the note and call-log forms

## Description

Plan row #51. The timeline on the deal and contact pages, and the forms to add notes and log calls.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #51. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #19.

## Acceptance criteria

- [ ] The timeline shows entries newest first with icon, summary, actor and time, and loads more as the user scrolls.
- [ ] Users add a note and log a call (direction, outcome, duration, notes) from the deal and contact pages.
- [ ] Authors edit their notes and delete their notes and call logs after confirming; system entries have no delete button.
- [ ] Entry types use the display component the registry names; unknown types fall back to the summary line.

## Implementation notes

- Files/areas: `resources/js/components/timeline/`.
- Depends on: [TASK-0052](TASK-0052-timeline-backend.md), [TASK-0071](TASK-0071-deal-page-forms-ui.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.

## Outcome
