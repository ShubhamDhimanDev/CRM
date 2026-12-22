---
id: TASK-0054
title: Build lead capture: CaptureLead, manual entry and the LeadCaptured event
type: task
status: backlog
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [42]
depends_on: [TASK-0047, TASK-0051, TASK-0052]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, leads, capture, backend]
---

# TASK-0054: Build lead capture: CaptureLead, manual entry and the LeadCaptured event

## Description

Part 2 of 2 of plan row #42 (size L). `CaptureLead` is the one way a lead comes in: manual entry now, forms, ad platforms and imports later. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#lead-capture-k8-k9), K8 and K9.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #42. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #14, #16.

## Acceptance criteria

- [ ] `CaptureLead` runs in one transaction: find or create the contact, attach to an open deal of the same contact and pipeline created within `leads.capture.dedupe_window_hours` or create one, save custom fields and tags, record `leads.captured` or `leads.resubmitted`.
- [ ] When email and phone match two different contacts, the email match wins and a `contacts.possible_duplicate` entry is recorded.
- [ ] With an external id, capturing the same (source, external id) twice creates one deal.
- [ ] `LeadCaptured(dealId, submissionId, isNewDeal)` is dispatched after commit.
- [ ] Manual entry (`POST /deals`, `pipelines.deal.create`) uses the `manual` source and makes the creator the owner.
- [ ] The `lead_sources` pack section seeds `manual`, `import` (active) and `website` (inactive); `manual` and `import` cannot be deactivated or archived; the `leads.capture` settings group exists.

## Implementation notes

- Files/areas: `app/Modules/Leads/Actions/CaptureLead.php`, `app/Modules/Leads/`.
- "Apply assignment rules" on manual entry comes with TASK-0062.
- Depends on: [TASK-0047](TASK-0047-leads-activities-import-schema.md), [TASK-0051](TASK-0051-deals-backend.md), [TASK-0052](TASK-0052-timeline-backend.md).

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
