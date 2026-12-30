---
id: TASK-0344
title: Send SMS campaigns to customers who agreed
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: [TASK-0340, TASK-0331]
created: 2026-12-30
updated: 2026-12-30
related: [REQ-0001, DES-0034]
tags: [sms, phone, twilio, phase-2]
---

# TASK-0344: Send SMS campaigns to customers who agreed

## Description

The SMS part of feature #56 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). Design: [DES-0034](../designs/DES-0034-sms-and-phone-calls.md).

## Acceptance criteria

- [x] Only customers who agreed to SMS get it, once per number.
- [x] The consent is noted on the contact page, by a tick in a form or by an import.
- [x] STOP and the link in the SMS end it.
- [x] SMS go out from 9:00 to 20:00 only, and a campaign pauses when the service goes away.
- [x] The page shows how many SMS a text takes; the results show how many arrived.
- [ ] Checked with a real Twilio account.

## Implementation notes

- Files/areas: `CampaignAudience`, `SendDueCampaigns`, `MarketingConsent` in Communications.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Communications/SmsMarketingTest.php`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-30 - main session - created and built. Checked by tests with simulated answers of Twilio, not with a real account.

## Outcome

Admin, Campaigns, "New SMS campaign" once a service is connected.
