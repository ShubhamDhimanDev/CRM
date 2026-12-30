---
id: TASK-0343
title: Send booking messages and hot lead alerts by SMS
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

# TASK-0343: Send booking messages and hot lead alerts by SMS

## Description

The SMS parts of #25, #31 and #32 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). Design: [DES-0034](../designs/DES-0034-sms-and-phone-calls.md).

## Acceptance criteria

- [x] The booking messages, "on the way" included, and the acknowledgement of a lead have an SMS text.
- [x] Managers get an SMS about a hot lead once they gave a number, and can switch it off.
- [x] SMS does not show in the preferences while no service is connected.
- [ ] Checked with a real Twilio account.

## Implementation notes

- Files/areas: packs, `StaffSmsChannel` in Communications, `NotificationChannel::Sms`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Leads/LeadScoringTest.php`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-30 - main session - created and built. Checked by tests with simulated answers of Twilio, not with a real account.

## Outcome

Texts under Admin, Message templates; alerts under Settings, Notifications.
