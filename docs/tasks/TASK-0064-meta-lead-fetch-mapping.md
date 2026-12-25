---
id: TASK-0064
title: Fetch Meta leads and map them into the CRM
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [62]
depends_on: [TASK-0040, TASK-0063]
created: 2026-12-22
updated: 2026-12-23
related: [REQ-0001, DES-0007, DES-0004]
tags: [m1, integrations, meta, leads]
---

# TASK-0064: Fetch Meta leads and map them into the CRM

## Description

Part 2 of 2 of plan row #62 (size L). Turn each Meta lead event into exactly one lead with its campaign attribution. See [DES-0004](../designs/DES-0004-integration-adapters-webhooks.md) and [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#lead-capture-k8-k9).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #62. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #8, #9.

## Acceptance criteria

- [x] The webhook handler fetches the lead by id through `AdLeadSource::fetchLead()` and calls `CaptureLead` with the form's `ad_platform` source; the same lead delivered twice creates one deal.
- [x] `listForms()` lists the page's lead forms so an admin can map each form's questions to CRM fields; an unmapped or inactive form's leads are stored `rejected_invalid` ("source inactive"), never dropped silently.
- [x] Campaign, ad set, ad and form names and ids are stored on the attribution and the channel is `paid_social`.
- [x] A Meta API failure leaves the event for retry; an expired or revoked token marks the connection as needing attention.
- [ ] Checked on staging with Meta's test-lead tool.

## Implementation notes

- Files/areas: `app/Modules/Integrations/` (Meta adapter), `app/Modules/Leads/`.
- Staging (TASK-0040) is needed only for the live check; the code can be built before it.
- Depends on: [TASK-0040](TASK-0040-staging-environment-setup.md), [TASK-0063](TASK-0063-meta-connection-webhook.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-23 - main session - from TASK-0063: `MetaWebhookHandler::process()` gets one event per lead (`leadgen_id`, `page_id`, `form_id`, `ad_id`, `adgroup_id`, `created_time`) and throws `WebhookIgnored` for now; replace that part. Events stored before this task are `ignored` and can be replayed. `MetaGraph::withToken()` with the connection marks it `revoked` on Meta's error 190. Meta's guide shows only ids on a lead (`ad_id`, `form_id`, `field_data`); the names of the campaign, ad set, ad and form may need further calls.
- 2026-12-23 - main session - moved to `todo`: TASK-0063 is built (in review); TASK-0040 is needed only for the live check.
- 2026-12-23 - main session - started (chosen by the user); built `AdLeadSource` with its Meta adapter, one lead source per Meta form with a suggested mapping, and the capture of each lead with its campaign. DES-0004 and DES-0007 amended.
- 2026-12-23 - main session - 3 throwaway tests passed against a faked Meta and were deleted: forms fetched and mapped, a lead delivered twice, its campaign and channel, a form that is unknown or off, taking its leads in later, missing ad permissions, a Meta failure and an expired token. All 1583 existing tests passed, PHPStan, Pint, `tsc`, `vp check` and the build clean. The check on staging with Meta's test-lead tool is not done: there is no staging yet (TASK-0040). No kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`.

## Outcome

- **One source per form:** every Meta form becomes an `ad_platform` lead source (key `meta_{form id}`), switched off. Name, email, phone and address go to the contact by themselves, every other question to the message. The existing source page changes the mapping and switches the form on.
- **Getting the forms:** `POST /admin/lead-sources/ad-forms` fetches the page's active forms. A form that first shows up through a lead is registered then. Fetching again only adds new questions; what the administrator changed or removed stays.
- **A lead:** the webhook fetches it, `ReceiveAdLead` stores it under its form and queues it like a form post, so the map, the 24-hour rule, the assignment rules and the alert apply. Meta's lead id makes a second delivery the same submission.
- **A form that is off:** its leads are stored as refused ("The source was switched off") with their answers, for 30 days. Once the form is on, `php artisan leads:submissions:retry --refused` takes them in.
- **Campaign details:** ids and names of campaign, ad set, ad and form go on the attribution, before any answer mapped there. When Meta refuses the ad details, the lead is fetched without them.
- **Failures:** a failed call is tried five times, then the event is `failed` and can be replayed. Meta's error 190 marks the connection `revoked`, which alerts its managers.
- **Switching on** an ad form now needs a mapped name, email or phone, like a website form.
- **Open points:** Meta's documentation does not describe the names of campaign, ad set and ad on a lead, nor how it lists dependent questions; the live check has to confirm both. A full name is stored as the first name, because the field map has no full-name target. There is no button for fetching the forms or for taking in refused leads yet (TASK-0080).
