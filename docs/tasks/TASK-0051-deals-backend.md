---
id: TASK-0051
title: Build the deals backend: records, owner and team, custom fields and tags
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [42]
depends_on: [TASK-0048, TASK-0049, TASK-0050]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007, DES-0005]
tags: [m1, deals, backend]
---

# TASK-0051: Build the deals backend: records, owner and team, custom fields and tags

## Description

Part 1 of 2 of plan row #42 (size L). Deals as records: create, edit, delete and change owner, the deal list and the deal page props. A captured lead is a deal (K1); the UI word comes from `pipelines.labels` (K3). See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#deal-lifecycle).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #42. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #14, #20.

## Acceptance criteria

- [x] `CreateDeal`, `UpdateDeal`, `ChangeDealOwner` and `DeleteDeal` follow the DES-0007 lifecycle table: first open stage by default, contact required, stage history row, audit and events after commit.
- [x] `DeleteDeal` asks every registered `DealDeletionGuard` and refuses with the guard's message; a deleted deal dispatches `DealDeleted`.
- [x] Values are written through `AsMoney`, rounded to the currency's minor units.
- [x] Custom fields and tags of `pipelines.deal` are validated and saved with the deal.
- [x] Permissions `pipelines.deal.*` are declared with the DES-0007 default grants; an unassigned deal is visible to `.team` users of its team and to `.all`.
- [x] Pipelines implements `ContactAccessContributor`: a user sees a contact when they can see one of its deals.
- [x] The `pipelines.deals` list is defined (default view: open deals, newest first); `GET /deals` and `GET /deals/{deal}` return the page props; a deal page panel registry lets other modules add panels.

## Implementation notes

- Files/areas: `app/Modules/Pipelines/`.
- Creating a deal from the UI goes through `CaptureLead` with the `manual` source (TASK-0054).
- Depends on: [TASK-0048](TASK-0048-list-framework-saved-views.md), [TASK-0049](TASK-0049-contacts-backend.md), [TASK-0050](TASK-0050-pipelines-stages-backend.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-22 - main session - unblocked: TASK-0048, TASK-0049 and TASK-0050 built (`in-review`); moved to `todo`.
- 2026-12-22 - main session - started; built the deal Actions, events, deletion guards, permissions, contact access and deletion rules, the `pipelines.deals` list, the deal panel registry, `DealPolicy`, `DealController` and the `deals.*` routes.
- 2026-12-22 - main session - added default filters to the list framework (Platform: `ListDefinition::$defaultFilters`, `ListSchema`, `ListRegistry`, `ListQuery`, `resources/js/lib/list-state.ts`) and shared filter and column helpers (`ListFilters`, `ListColumn::relation()`); `ContactList` now uses them. Recorded as a DES-0005 amendment; the DES-0007 amendment records the deal rules decided here.
- 2026-12-22 - main session - a throwaway test of the deal paths passed and was deleted; full suite 1583 passed; PHPStan, Pint, `tsc` and `vp check` clean. New kept tests are postponed by the user (listed on TASK-0043); no QA or browser check. Moved to `in-review`.

## Outcome

Built in `app/Modules/Pipelines/` (code only; kept tests postponed, see TASK-0043):

- Actions `CreateDeal(?actor, DealData, ?owner, ?team)`, `UpdateDeal(?actor, deal, title, ?value, priority)`, `ChangeDealOwner(?actor, deal, ?owner, ?team)`, `DeleteDeal(?actor, deal)`, sharing `DealRules`. New deals use the default pipeline unless given, its first active open stage unless given, the contact's name when the title is blank, and the actor as owner when no owner is given. Values must be at least zero and need the install currency set.
- Events `DealCreated`, `DealOwnerChanged(dealId, fromOwnerId, toOwnerId, changedBy)`, `DealDeleted`, dispatched after commit. The timeline entries (`pipelines.owner_changed`) come with TASK-0052, which listens to these.
- `DealDeletionGuard` with the `DealDeletionGuards` registry; `ContactsThroughDeals` (`ContactAccessContributor`) and `ContactsWithDeals` (`ContactDeletionGuard`) registered with Contacts.
- Permissions `pipelines.deal.view|create|update|assign|reopen|delete|export` with the DES-0003 defaults; `Deal::VIEW_PERMISSION`.
- `DealList` (`pipelines.deals`): default filter status = open, newest first.
- `DealPanelRegistry` and `DealPanel` for other modules' deal page panels.
- Routes `deals.index|show|update|owner|destroy`. Pages `pipelines/deals/index` and `pipelines/deals/show` (TASK-0070, TASK-0071) do not exist yet. Props: the list props plus `customFieldLayout` and `labels`; on the page `deal`, `stageHistory` (latest 50), `panels`, `customFieldLayout`, `labels` and `can`.
- No create route: TASK-0054's lead capture creates deals from the UI. Moving stages, won, lost and reopen come with TASK-0055 and TASK-0056.
