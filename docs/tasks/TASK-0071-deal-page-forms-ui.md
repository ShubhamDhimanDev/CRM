---
id: TASK-0071
title: Build the deal page and the create and edit forms
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [43]
depends_on: [TASK-0054, TASK-0070]
created: 2026-12-22
updated: 2026-12-23
related: [REQ-0001, DES-0007]
tags: [m1, deals, ui]
---

# TASK-0071: Build the deal page and the create and edit forms

## Description

Part 2 of 2 of plan row #43 (size L). The deal page and the forms to create and edit a deal.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #43. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #14, #20.

## Acceptance criteria

- [x] The deal page shows title, stage, value, priority, owner, team, contact, custom fields, tags and the panels other modules register (such as Attribution); timeline and tasks are deferred props with a loading skeleton.
- [x] The create form finds an existing contact or enters a new one, then pipeline, title, value, priority, custom fields and tags; it posts to manual entry.
- [x] The edit form changes the same fields; changing the owner needs the assign permission.
- [x] Deleting asks for confirmation and shows the guard's message when refused.
- [ ] Works at 360 px width.

## Implementation notes

- Files/areas: `resources/js/pages/pipelines/deals/`.
- Depends on: [TASK-0054](TASK-0054-lead-capture-manual-entry.md), [TASK-0070](TASK-0070-deals-list-ui.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-23 - main session - moved to `todo`: its dependencies are built (in review). The deals list has no button for a new deal yet; this task adds it.
- 2026-12-23 - main session - started (chosen by the user).
- 2026-12-23 - main session - built the deal page, the forms to add, edit, reassign and delete a deal, and the contact picker.
- 2026-12-23 - main session - a throwaway test (page and deferred timeline, adding with an existing contact, refused entries, editing, owner options and permission, losing access by reassigning, deleting) passed and was deleted; the other 1583 tests passed; PHPStan, Pint, `tsc`, `vp check` and `npm run build` clean. Not opened in a browser, so the 360 px width is built for but not seen; no kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`.
- 2026-12-23 - main session - TASK-0076 added the tasks section, so the first criterion is ticked; the 360 px criterion is unticked until someone has seen it in a browser.

## Outcome

- `pages/pipelines/deals/show.tsx`: details, contact, custom fields, panels of other modules, timeline and stage history; Edit, Change owner and Delete by permission.
- The tasks section was added by TASK-0076; it loads itself after the page instead of as a deferred prop. The Attribution panel comes with TASK-0058.
- **Open point:** the 360 px criterion is built for but not seen in a browser, so it is not ticked.
- The timeline was read-only here; TASK-0075 replaced it with `components/timeline/record-timeline.tsx`, which loads itself.
- `components/pipelines/deals/new-deal-button.tsx` is on the deals list and on the board (with the board's pipeline). It posts to `leads.deals.store`, so the 24-hour rule applies: the entry can join the contact's recent open deal.
- `components/contacts/contact-picker.tsx` finds a contact through `GET /search` with the new `only` parameter, which limits the search to one record type.
- Server: `assignment` (active owners and teams) is an optional prop, sent only when asked for and only to users who may assign. After reassigning, a user who can no longer see the deal goes to the list instead of an error page.
- The page has no button to change the stage; that is done on the board. Won, lost and reopen were added by TASK-0074.
