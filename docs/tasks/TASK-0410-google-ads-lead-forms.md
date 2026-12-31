---
id: TASK-0410
title: Take in the leads of Google Ads lead forms
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: []
created: 2026-12-31
updated: 2026-12-31
related: [REQ-0001, DES-0041]
tags: [leads, integrations, phase-3]
---

# TASK-0410: Take in the leads of Google Ads lead forms

## Description

Part of feature #15 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). Design: [DES-0041](../designs/DES-0041-more-lead-sources.md).

## Acceptance criteria

- [x] A lead of a form that is on becomes a deal, once, with its campaign and click id.
- [x] A test at Google makes the form known and no lead.
- [x] A call without the right key is refused; the key is not stored.
- [x] Leads of a form that is off can be taken in later.
- [ ] Checked with a real Google Ads account.

## Implementation notes

- Files/areas: `app/Modules/Integrations/Adapters/GoogleAds`, `ReceiveAdLead`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Integrations/GoogleAdsLeadsTest.php`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-31 - main session - created and built. Checked by tests and in a browser with simulated calls, not with a real account.

## Outcome

Admin, Connections; see the design for the limits.
