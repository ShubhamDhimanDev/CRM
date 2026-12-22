---
id: TASK-0074
title: Build the won, lost and reopen dialogs and the lost-reason admin page
type: task
status: backlog
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [49]
depends_on: [TASK-0056, TASK-0073]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, pipelines, won-lost, ui]
---

# TASK-0074: Build the won, lost and reopen dialogs and the lost-reason admin page

## Description

Plan row #49. The dialogs that close and reopen deals, from the deal page and the board.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #49. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #34, #35, #37.

## Acceptance criteria

- [ ] The won dialog asks for the final value (and required fields); the lost dialog asks for a reason and a note when the reason needs one.
- [ ] A lost deal offers "Reopen" with a choice of open stage, for users with the reopen permission.
- [ ] Dropping a card on the won or lost column of the board opens the matching dialog; cancelling leaves the card where it was.
- [ ] Admins add, rename, reorder and archive lost reasons and set "note required".

## Implementation notes

- Files/areas: `resources/js/components/deals/`, `resources/js/pages/admin/lost-reasons/`.
- Depends on: [TASK-0056](TASK-0056-won-lost-reopen-lost-reasons.md), [TASK-0073](TASK-0073-board-drag-drop-ui.md).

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
