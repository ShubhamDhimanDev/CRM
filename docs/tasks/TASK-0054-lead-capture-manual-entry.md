---
id: TASK-0054
title: Build lead capture: CaptureLead, manual entry and the LeadCaptured event
type: task
status: in-review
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

- [x] `CaptureLead` runs in one transaction: find or create the contact, attach to an open deal of the same contact and pipeline created within `leads.capture.dedupe_window_hours` or create one, save custom fields and tags, record `leads.captured` or `leads.resubmitted`.
- [x] When email and phone match two different contacts, the email match wins and a `contacts.possible_duplicate` entry is recorded.
- [x] With an external id, capturing the same (source, external id) twice creates one deal.
- [x] `LeadCaptured(dealId, submissionId, isNewDeal)` is dispatched after commit.
- [x] Manual entry (`POST /deals`, `pipelines.deal.create`) uses the `manual` source and makes the creator the owner.
- [x] The `lead_sources` pack section seeds `manual`, `import` (active) and `website` (inactive); `manual` and `import` cannot be deactivated or archived; the `leads.capture` settings group exists.

## Implementation notes

- Files/areas: `app/Modules/Leads/Actions/CaptureLead.php`, `app/Modules/Leads/`.
- "Apply assignment rules" on manual entry comes with TASK-0062.
- Depends on: [TASK-0047](TASK-0047-leads-activities-import-schema.md), [TASK-0051](TASK-0051-deals-backend.md), [TASK-0052](TASK-0052-timeline-backend.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-22 - main session - moved to `todo`: its dependencies are built (TASK-0052 in review).
- 2026-12-22 - main session - started.
- 2026-12-22 - main session - built `CaptureLead`, `CaptureManualLead`, the source Actions and rules, the `leads.capture` settings, the `lead_sources` section in the `core` pack and `POST /deals` (`leads.deals.store`); Contacts gains `Queries\ContactMatches`. Leads now declares its hard dependencies on Contacts and Activities. DES-0007 and DES-0005 amended.
- 2026-12-22 - main session - a throwaway test (sources, manual entry, repeat leads, external ids, possible duplicates, bad custom fields) passed and was deleted; full suite 1583 passed; PHPStan, Pint and `tsc` clean. No kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`; TASK-0058 and TASK-0067 moved to `todo`.
- 2026-12-22 - main session - user decision: a deal added by hand keeps joining the contact's recent open deal (K9). No code change.

## Outcome

- `CaptureLead::handle(LeadSubmission, LeadData, ?User)` returns the deal, the submission and whether the deal is new. TASK-0059 and TASK-0064 map the source's fields into `LeadData` first. An unsaved submission is stored in the same transaction, so a refused manual entry leaves nothing behind.
- Captures run one at a time (a cache lock), so two posts of one form a moment apart do not create two contacts.
- A lead added to an open deal only fills what is empty (value, custom fields) and adds tags; the owner stays.
- Manual entry refuses wrong or missing custom fields. For other sources the values that do not fit are left out and named in the timeline entry (`skipped_fields`), so the lead is kept.
- Manual entry follows the same 24-hour rule: a second deal for a contact with a recent open deal in the pipeline is added to that deal. When the user cannot see that deal they return to the deals list with a message.
- `manual`, `import` and `website` come from the `core` pack, so `crm:upgrade` adds them to existing installs. `SetLeadSourceActive` and `ArchiveLeadSource` hold the K18 rules; their admin pages come with TASK-0060 and TASK-0077.
- `lead_attributions` rows were added by TASK-0058. Not here: a settings page for `leads.capture` (no task yet), and the new-deal form (TASK-0071), which posts to `leads.deals.store`.
