---
id: TASK-0058
title: Build attribution, channel rules and service areas
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [55]
depends_on: [TASK-0054]
created: 2026-12-22
updated: 2026-12-23
related: [REQ-0001, DES-0007]
tags: [m1, leads, attribution, backend]
---

# TASK-0058: Build attribution, channel rules and service areas

## Description

Plan row #55. Store how each lead arrived, derive its channel, and flag leads outside the service areas. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#lead-capture-k8-k9) (channel rules, service areas) and K10.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #55. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #5, #6, #9.

## Acceptance criteria

- [x] `CaptureLead` stores a `lead_attributions` row for each new deal: source, UTM values, referrer, landing page, click ids, campaign/ad set/ad/form names and ids, postcode and locality.
- [x] `DeriveChannel` applies the active channel rules in order (first match wins); the `core` pack seeds the DES-0007 defaults; the channel list is the `leads.channels` setting.
- [x] `MatchServiceArea` matches the postcode exactly, else the normalised locality; with no areas configured nothing is flagged out of area.
- [x] Leads adds the DES-0007 columns and filters to the `pipelines.deals` list (source, channel, UTM, campaign, service area, out of area) and an "Attribution" panel to the deal page.
- [x] Admin Actions for channel rules and service areas (`leads.channel_rule.update`, `leads.service_area.update`) are audited; a range such as "2000-2234" is expanded into rows.

## Implementation notes

- Files/areas: `app/Modules/Leads/`.
- Depends on: [TASK-0054](TASK-0054-lead-capture-manual-entry.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-22 - main session - moved to `todo`: its dependencies are built (TASK-0054 in review).
- 2026-12-23 - main session - started (chosen by the user); built the attribution of new deals, the channel rules and their core defaults, the service areas, the admin Actions, the deal page panel and the columns and filters of the deals list.
- 2026-12-23 - main session - 18 throwaway tests (15 channel cases, rule and area Actions with their audit, capture, the panel and every kind of filter) passed and were deleted; the other 1583 tests passed; PHPStan, Pint, `tsc`, `vp check` and `npm run build` clean. Not opened in a browser and not run on MySQL; no kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`; TASK-0059 and TASK-0062 moved to `todo`.

## Outcome

- `LeadData::$attribution` (`AttributionData`) carries what the source reports. TASK-0059 and TASK-0064 fill it; manual entry has none, so its channel is "Direct" unless the source has a default channel. Blank values are dropped and long ones cut.
- `RecordAttribution` writes one row per new deal. Later enquiries added to the deal do not change it. Deals made before this task have no row.
- The place is the one the lead names, else its address, else the contact's.
- Channel rules: all conditions of a rule must hold (`ChannelConditions`); alternatives are separate rules. The `core` pack has 12, so `crm:upgrade` adds them to existing installs. A lead no rule matches is `other`. A referrer on the brand's own site does not count.
- Service areas: a lead is out of area only when the areas list its kind of detail (postcode or locality) and none has it.
- Actions for TASK-0077: `CreateChannelRule`, `UpdateChannelRule`, `ReorderChannelRules`, `SaveServiceArea`, `SetServiceAreaArchived`; `ServiceAreaRules::asRanges()` turns postcodes back into ranges for the form.
- Deals list: `DealAttributionList` adds source, channel, UTM source, medium and campaign, ad campaign, ad set, ad, form, service area and out of area. None is shown by default or sortable.
- **Open points:** no admin pages until TASK-0077, so an install has no service areas until then; no settings page for the channel list (no task); the "escalated" column of DES-0007 waits for the escalation itself (M3).
