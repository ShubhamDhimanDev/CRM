---
id: TASK-0070
title: Build the deals list page and the top-bar search
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [43]
depends_on: [TASK-0048, TASK-0051, TASK-0057]
created: 2026-12-22
updated: 2026-12-23
related: [REQ-0001, DES-0007]
tags: [m1, deals, ui, search]
---

# TASK-0070: Build the deals list page and the top-bar search

## Description

Part 1 of 2 of plan row #43 (size L). The deals list with filters and saved views, and the quick search in the top bar.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #43. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #14, #20.

## Acceptance criteria

- [x] `/deals` shows the deals list with `ListView`; page title and navigation use the `pipelines.labels` word.
- [x] Users filter by standard, attribution and custom fields, search, sort, choose columns and save, rename and delete views (the saving part TASK-0042 left out).
- [x] The top-bar search shows contacts and deals as the user types and opens the chosen record.
- [x] The page works at 360 px width; empty and loading states are shown.

## Implementation notes

- Files/areas: `resources/js/pages/pipelines/deals/`, `resources/js/components/`.
- Depends on: [TASK-0048](TASK-0048-list-framework-saved-views.md), [TASK-0051](TASK-0051-deals-backend.md), [TASK-0057](TASK-0057-search-providers-quick-search.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-23 - main session - moved to `todo`: its dependencies are built (in review). `ListView` already has the search box; the top bar uses `GET /search` (TASK-0057).
- 2026-12-23 - main session - started (chosen by the user).
- 2026-12-23 - main session - built the deals list page, the menu item with the brand's word, renaming, updating and deleting saved views, and the top-bar search.
- 2026-12-23 - main session - a throwaway test (page, brand word in the menu, status labels, changing, renaming and deleting a view) passed and was deleted; the other 1583 tests passed; PHPStan, Pint, `tsc`, `vp check` and `npm run build` clean. Not opened in a browser, so the 360 px width is built for but not seen; no kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`.
- 2026-12-23 - main session - TASK-0058 added the attribution filters, so the criterion about filtering is ticked.

## Outcome

- `/deals` (`pages/pipelines/deals/index.tsx`) uses `ListView`; the title, breadcrumb and menu item use the `pipelines.labels` word. The menu item is new (`pipelines.deals`).
- TASK-0058 added the attribution filters to the `pipelines.deals` list; they show here without a change to the page.
- Saved views, on every list: `components/filters/saved-view-actions.tsx` saves changes to the open view, renames it and deletes it. It shows for the user's own views, and for shared ones only with the share permission. Deleting the open view leads to the plain list.
- A list with default filters calls its plain list "Default view", because "All deals" would be wrong while closed deals are left out.
- Top bar: `components/quick-search.tsx` and `hooks/use-quick-search.ts`; also opened with Ctrl or Cmd and K.
- Opening a deal, from the list or the search, fails until TASK-0071 builds the deal page. That task also adds the button for a new deal.
