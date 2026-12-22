---
id: TASK-0058
title: Build attribution, channel rules and service areas
type: task
status: backlog
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [55]
depends_on: [TASK-0054]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, leads, attribution, backend]
---

# TASK-0058: Build attribution, channel rules and service areas

## Description

Plan row #55. Store how each lead arrived, derive its channel, and flag leads outside the service areas. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#lead-capture-k8-k9) (channel rules, service areas) and K10.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #55. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #5, #6, #9.

## Acceptance criteria

- [ ] `CaptureLead` stores a `lead_attributions` row for each new deal: source, UTM values, referrer, landing page, click ids, campaign/ad set/ad/form names and ids, postcode and locality.
- [ ] `DeriveChannel` applies the active channel rules in order (first match wins); the `core` pack seeds the DES-0007 defaults; the channel list is the `leads.channels` setting.
- [ ] `MatchServiceArea` matches the postcode exactly, else the normalised locality; with no areas configured nothing is flagged out of area.
- [ ] Leads adds the DES-0007 columns and filters to the `pipelines.deals` list (source, channel, UTM, campaign, service area, out of area) and an "Attribution" panel to the deal page.
- [ ] Admin Actions for channel rules and service areas (`leads.channel_rule.update`, `leads.service_area.update`) are audited; a range such as "2000-2234" is expanded into rows.

## Implementation notes

- Files/areas: `app/Modules/Leads/`.
- Depends on: [TASK-0054](TASK-0054-lead-capture-manual-entry.md).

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
