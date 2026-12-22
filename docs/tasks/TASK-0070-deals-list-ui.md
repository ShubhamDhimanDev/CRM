---
id: TASK-0070
title: Build the deals list page and the top-bar search
type: task
status: backlog
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [43]
depends_on: [TASK-0048, TASK-0051, TASK-0057]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, deals, ui, search]
---

# TASK-0070: Build the deals list page and the top-bar search

## Description

Part 1 of 2 of plan row #43 (size L). The deals list with filters and saved views, and the quick search in the top bar.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #43. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #14, #20.

## Acceptance criteria

- [ ] `/deals` shows the deals list with `ListView`; page title and navigation use the `pipelines.labels` word.
- [ ] Users filter by standard, attribution and custom fields, search, sort, choose columns and save, rename and delete views (the saving part TASK-0042 left out).
- [ ] The top-bar search shows contacts and deals as the user types and opens the chosen record.
- [ ] The page works at 360 px width; empty and loading states are shown.

## Implementation notes

- Files/areas: `resources/js/pages/pipelines/deals/`, `resources/js/components/`.
- Depends on: [TASK-0048](TASK-0048-list-framework-saved-views.md), [TASK-0051](TASK-0051-deals-backend.md), [TASK-0057](TASK-0057-search-providers-quick-search.md).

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
