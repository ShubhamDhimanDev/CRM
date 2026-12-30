---
id: TASK-0341
title: Call customers from the CRM and log the call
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

# TASK-0341: Call customers from the CRM and log the call

## Description

Feature #12 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). Design: [DES-0034](../designs/DES-0034-sms-and-phone-calls.md).

## Acceptance criteria

- [x] A button on the timeline rings the user, then the customer.
- [x] The call is logged with its result and length.
- [x] Users give their own number in their profile.
- [x] The page says why a call could not start.
- [ ] Checked with a real Twilio account.

## Implementation notes

- Files/areas: `StartPhoneCall`, `EndPhoneCall` in Activities; `resources/js/components/timeline/call-customer.tsx`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Integrations/TwilioServiceTest.php`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-30 - main session - created and built. Checked by tests with simulated answers of Twilio, not with a real account.

## Outcome

"Call the customer" on contacts and deals.
