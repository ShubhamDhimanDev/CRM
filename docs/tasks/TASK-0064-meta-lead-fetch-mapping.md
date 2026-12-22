---
id: TASK-0064
title: Fetch Meta leads and map them into the CRM
type: task
status: backlog
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [62]
depends_on: [TASK-0040, TASK-0063]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007, DES-0004]
tags: [m1, integrations, meta, leads]
---

# TASK-0064: Fetch Meta leads and map them into the CRM

## Description

Part 2 of 2 of plan row #62 (size L). Turn each Meta lead event into exactly one lead with its campaign attribution. See [DES-0004](../designs/DES-0004-integration-adapters-webhooks.md) and [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#lead-capture-k8-k9).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #62. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #8, #9.

## Acceptance criteria

- [ ] The webhook handler fetches the lead by id through `AdLeadSource::fetchLead()` and calls `CaptureLead` with the form's `ad_platform` source; the same lead delivered twice creates one deal.
- [ ] `listForms()` lists the page's lead forms so an admin can map each form's questions to CRM fields; an unmapped or inactive form's leads are stored `rejected_invalid` ("source inactive"), never dropped silently.
- [ ] Campaign, ad set, ad and form names and ids are stored on the attribution and the channel is `paid_social`.
- [ ] A Meta API failure leaves the event for retry; an expired or revoked token marks the connection as needing attention.
- [ ] Checked on staging with Meta's test-lead tool.

## Implementation notes

- Files/areas: `app/Modules/Integrations/` (Meta adapter), `app/Modules/Leads/`.
- Staging (TASK-0040) is needed only for the live check; the code can be built before it.
- Depends on: [TASK-0040](TASK-0040-staging-environment-setup.md), [TASK-0063](TASK-0063-meta-connection-webhook.md).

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
