---
id: TASK-0342
title: Make leads of missed calls and unknown SMS
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: [TASK-0340]
created: 2026-12-30
updated: 2026-12-30
related: [REQ-0001, DES-0034]
tags: [sms, phone, twilio, phase-2]
---

# TASK-0342: Make leads of missed calls and unknown SMS

## Description

Feature #13 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). Design: [DES-0034](../designs/DES-0034-sms-and-phone-calls.md).

## Acceptance criteria

- [x] Calls to the business number ring the phones of the settings.
- [x] A missed call from an unknown number becomes a lead, once.
- [x] A missed call of a customer with an open deal goes on the deal and its owner is told.
- [x] An SMS from an unknown number becomes a lead; one of a customer goes on the timeline.
- [x] The lead source can be switched off.
- [ ] Checked with a real Twilio account.

## Implementation notes

- Files/areas: `TwilioWebhookHandler`, `CapturePhoneLead` in Leads; page `resources/js/pages/activities/admin/settings/phone.tsx`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Integrations/TwilioWebhookTest.php`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-30 - main session - created and built. Checked by tests with simulated answers of Twilio, not with a real account.

## Outcome

Admin, Phone calls, and the lead source "Missed calls and SMS".
