---
id: TASK-0051
title: Build the deals backend: records, owner and team, custom fields and tags
type: task
status: backlog
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [42]
depends_on: [TASK-0048, TASK-0049, TASK-0050]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, deals, backend]
---

# TASK-0051: Build the deals backend: records, owner and team, custom fields and tags

## Description

Part 1 of 2 of plan row #42 (size L). Deals as records: create, edit, delete and change owner, the deal list and the deal page props. A captured lead is a deal (K1); the UI word comes from `pipelines.labels` (K3). See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#deal-lifecycle).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #42. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #14, #20.

## Acceptance criteria

- [ ] `CreateDeal`, `UpdateDeal`, `ChangeDealOwner` and `DeleteDeal` follow the DES-0007 lifecycle table: first open stage by default, contact required, stage history row, audit and events after commit.
- [ ] `DeleteDeal` asks every registered `DealDeletionGuard` and refuses with the guard's message; a deleted deal dispatches `DealDeleted`.
- [ ] Values are written through `AsMoney`, rounded to the currency's minor units.
- [ ] Custom fields and tags of `pipelines.deal` are validated and saved with the deal.
- [ ] Permissions `pipelines.deal.*` are declared with the DES-0007 default grants; an unassigned deal is visible to `.team` users of its team and to `.all`.
- [ ] Pipelines implements `ContactAccessContributor`: a user sees a contact when they can see one of its deals.
- [ ] The `pipelines.deals` list is defined (default view: open deals, newest first); `GET /deals` and `GET /deals/{deal}` return the page props; a deal page panel registry lets other modules add panels.

## Implementation notes

- Files/areas: `app/Modules/Pipelines/`.
- Creating a deal from the UI goes through `CaptureLead` with the `manual` source (TASK-0054).
- Depends on: [TASK-0048](TASK-0048-list-framework-saved-views.md), [TASK-0049](TASK-0049-contacts-backend.md), [TASK-0050](TASK-0050-pipelines-stages-backend.md).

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
