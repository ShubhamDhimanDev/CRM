---
id: TASK-0340
title: Connect Twilio for SMS and calls
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: [TASK-0119]
created: 2026-12-30
updated: 2026-12-30
related: [REQ-0001, DES-0034]
tags: [sms, phone, twilio, phase-2]
---

# TASK-0340: Connect Twilio for SMS and calls

## Description

The provider behind SMS and calls, chosen by the user. Design: [DES-0034](../designs/DES-0034-sms-and-phone-calls.md).

## Acceptance criteria

- [x] Admins connect it with the Account SID and auth token, which are checked.
- [x] SMS go out, and a report notes whether they arrived.
- [x] Webhooks without a valid signature are refused.
- [x] Without a connection nothing changes for users or customers.
- [ ] Checked with a real Twilio account.

## Implementation notes

- Files/areas: `app/Modules/Integrations/Adapters/Twilio`, `AnswersWebhook`.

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

Admin, Connections, Twilio, with the setup steps on the page.
